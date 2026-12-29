package ops

// İsteğe bağlı bileşenler (karar #98): panelden kurulup kaldırılabilen sunucu yazılımları. Kurulum ve
// kaldırma arka planda, ayrı bir systemd birimiyle "nonecore component-setup <anahtar> <install|remove>"
// olarak çalışır (dnf + bileşene özel ayar); aynı anda tek paket işi (OS güncellemesi, PHP dahil).

import (
	"context"
	"crypto/sha512"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"os"
	"os/exec"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

type compDef struct {
	Key       string
	Title     string
	Desc      string
	Group     string   // server | tool | security
	Packages  []string // dnf paketleri
	Check     string   // kurulu sayılması için var olması gereken dosya
	Units     []string // kurulunca etkinleştirilen servisler
	Builtin   bool     // panelin parçası, kaldırılamaz
	Note      string
	Rebuild   func() bool                     // kuruluyken yeniden kurulum (güncelleme/derleme) gerekiyor mu
	Installed func() bool                     // Check yerine: kurulu mu (aynı dosyayı veren iki seçenek için)
	Conflicts string                          // birlikte kurulamayan bileşen (önce o kaldırılmalı)
	post      func(ctx context.Context) error // kurulumdan sonra (birimin içinde)
	preRemove func(ctx context.Context) error
}

var components = []compDef{
	{Key: "ftp", Title: "FTP sunucusu (Pure-FTPd)", Group: "server", Packages: []string{"pure-ftpd"}, Check: "/usr/sbin/pure-ftpd",
		Desc: "Müşterilerin FTP hesaplarıyla dosya yüklemesi. Varsayılan olarak yalnızca şifreli bağlantı (FTPS); hesaplar kendi klasörüne kapalı.",
		Note: "SFTP her zaman açık ve daha güvenlidir; FTP yalnızca gerekirse kurulmalı.", post: ftpSetup, preRemove: ftpTeardown},
	{Key: "clamav", Title: "ClamAV virüs tarayıcı", Group: "security", Packages: []string{"clamav", "clamd", "clamav-freshclam"}, Check: "/usr/bin/clamscan",
		Desc: "Hesap dosyalarında virüs ve web shell taraması (Güvenlik → Zararlı yazılım taraması). İmza veritabanı her gün güncellenir.",
		Note: "Yaklaşık 1 GB bellek kullanır; ilk imza indirmesi birkaç dakika sürer.", Units: []string{"clamav-freshclam.service"}, post: clamavSetup},
	{Key: "waf", Title: "Web uygulama güvenlik duvarı (ModSecurity + OWASP CRS)", Group: "security", Check: "/usr/lib64/nginx/modules/ngx_http_modsecurity_module.so",
		Desc:    "Sitelere gelen saldırıları (SQL enjeksiyonu, XSS, dosya yolu ve komut enjeksiyonu, tarayıcı botlar) nginx'te durdurur. Ayarlar: Güvenlik → Web güvenlik duvarı.",
		Note:    "Sunucuda kaynak koddan derlenir (5–10 dakika); derleme araçları iş bitince kaldırılır. İlk kurulumda yalnızca izleme modunda açılır.",
		Rebuild: wafNeedsBuild, post: wafInstall, preRemove: wafRemove},
	{Key: "apache", Title: "Apache uyumluluk modu (httpd)", Group: "server", Packages: []string{"httpd"}, Check: apacheModules,
		Desc: ".htaccess dosyası gereken siteler (WordPress, OpenCart, PrestaShop, CWP/cPanel'den taşınanlar) alan adı bazında nginx'in arkasındaki Apache'ye alınır. PHP yine hesabın kendi havuzunda çalışır. Ayar: Alan adları → Apache modu.",
		Note: "Her hesabın kendi Apache süreci olur (hesabın kullanıcısıyla, yalnızca 127.0.0.1'de); TLS, WAF ve engeller nginx'te kalır. Kaldırmadan önce tüm siteler nginx'e döndürülmeli.",
		post: apacheSetup, preRemove: apacheTeardown}, // Units yok: dağıtımın httpd.service'i kullanılmaz (80'i nginx tutar); her hesabın kendi nonepanel-httpd@ birimi var
	{Key: "mail", Title: "E-posta (Postfix, Dovecot, Rspamd, Roundcube)", Group: "server", Packages: []string{"postfix", "postfix-lmdb", "dovecot", "dovecot-pigeonhole", "roundcubemail", "valkey"},
		Check: "/etc/nonepanel/mail/installed",
		Desc:  "Alan adlarına e-posta: kutular (IMAP/POP3), gönderim (SMTP), spam süzgeci ve DKIM imzası (Rspamd), webmail (Roundcube, mail.<alan adı>). Kutular hesabın klasöründe durur ve disk kotasından düşer. Yönetim: E-posta.",
		Note:  "25, 465, 587, 143, 993, 110 ve 995 portları açılır. Sunucunun IP'si için ters DNS (PTR) kaydı sunucu adını göstermeli; yoksa gönderilen e-postalar spama düşebilir.",
		post:  mailSetup, preRemove: mailTeardown},
	{Key: "python", Title: "Ek Python sürümleri (3.13, 3.14)", Group: "tool", Packages: []string{"python3.13", "python3.14"}, Check: "/usr/bin/python3.14",
		Desc: "Python uygulamaları için 3.12'ye ek olarak 3.13 ve 3.14. Uygulama başına sürüm seçilir (Python uygulamaları)."},
	{Key: "postgresql", Title: "PostgreSQL", Group: "server", Packages: []string{"postgresql-server", "postgresql-contrib"}, Check: "/usr/bin/postgres",
		Desc:  "İkinci veritabanı sunucusu (yalnızca 127.0.0.1). Hesaplar kendi PostgreSQL veritabanlarını ve kullanıcılarını açar; yedeklemeye dahildir. Yönetim: Veritabanları → PostgreSQL.",
		Units: []string{"postgresql.service"}, post: pgSetup, Rebuild: pgNeedsSetup,
		Note: "Kaldırılınca veriler /var/lib/pgsql altında kalır."},
	{Key: "imagemagick", Title: "ImageMagick", Group: "tool", Packages: []string{"ImageMagick"}, Check: "/usr/bin/magick",
		Desc: "Komut satırından resim işleme (convert / magick). PHP eklentisi (imagick) için PHP → Eklentiler."},
	{Key: "ffmpeg", Title: "FFmpeg (sınırlı, EPEL)", Group: "tool", Packages: []string{"ffmpeg-free"}, Check: "/usr/bin/ffmpeg", Installed: rpmInstalled("ffmpeg-free"), Conflicts: "ffmpeg-full",
		Desc: "Video ve ses dönüştürme, küçük resim ve önizleme çıkarma (ffmpeg, ffprobe). Medya eklentileri ve uygulamalar kullanır; terminal ve zamanlanmış görevlerde de çalışır.",
		Note: "Resmi EPEL deposundaki ffmpeg-free kurulur. Patent nedeniyle H.264 ve H.265 videoları okuyamaz ve üretemez (sıradan MP4 videoların çoğu); VP9, AV1, Opus, MP3 çalışır. Her biçim gerekiyorsa tam sürümü kur."},
	{Key: "ffmpeg-full", Title: "FFmpeg (tam, RPM Fusion)", Group: "tool", Check: "/usr/bin/ffmpeg", Installed: rpmInstalled("ffmpeg"), Conflicts: "ffmpeg",
		Desc: "FFmpeg'in tüm biçimleri destekleyen sürümü: H.264, H.265, AAC ve diğerleri dahil. Video küçük resmi, dönüştürme ve önizleme için.",
		Note: "Kurulurken RPM Fusion \"free\" deposu (üçüncü taraf, yaygın kullanılan, paketleri GPG imzalı) sunucuya eklenir; sınırlı sürüm kuruluysa onunla değiştirilir. Kaldırınca depo da kaldırılır. Bazı biçimler ülkene göre patent lisansı gerektirebilir.",
		post: ffmpegFullInstall, preRemove: ffmpegFullRemove},
	{Key: "wpcli", Title: "WP-CLI", Group: "tool", Check: "/usr/local/bin/wp",
		Desc: "WordPress'i komut satırından yönetme (eklenti, güncelleme, yedek). Terminal ve zamanlanmış görevlerde kullanılabilir.",
		post: wpcliInstall, preRemove: wpcliRemove},
	{Key: "composer", Title: "Composer", Group: "tool", Check: "/usr/bin/composer", Builtin: true, Desc: "PHP paket yöneticisi."},
	{Key: "git", Title: "Git", Group: "tool", Check: "/usr/bin/git", Builtin: true, Desc: "Sürüm kontrolü; terminal ve zamanlanmış görevlerde kullanılabilir."},
	{Key: "nodejs", Title: "Node.js", Group: "tool", Check: "/usr/bin/node", Builtin: true, Desc: "JavaScript çalışma ortamı (panelin derlemesi için de kullanılır)."},
	{Key: "bubblewrap", Title: "Bubblewrap", Group: "security", Check: "/usr/bin/bwrap", Builtin: true, Desc: "Web terminali ve zamanlanmış görevlerin kafesi."},
}

func findComponent(k string) (compDef, bool) {
	for _, c := range components {
		if c.Key == k {
			return c, true
		}
	}
	return compDef{}, false
}

var (
	compMu   sync.Mutex
	compJobs = map[string]compJob{}
)

type compJob struct {
	Unit    string    `json:"unit"`
	Op      string    `json:"op"`
	Started time.Time `json:"started"`
}

func init() {
	register(Op{Name: "component.list", ReadOnly: true, Run: componentList})
	register(Op{Name: "component.install", Run: componentAction("install")})
	register(Op{Name: "component.remove", Run: componentAction("remove")})
}

func compInstalled(c compDef) bool {
	if c.Installed != nil {
		return c.Installed()
	}
	if c.Check == "" {
		return false
	}
	_, err := os.Stat(c.Check)
	return err == nil
}

func compRunning(ctx context.Context) bool {
	compMu.Lock()
	defer compMu.Unlock()
	for _, j := range compJobs {
		if r, _ := jobStatus(ctx, j.Unit); r {
			return true
		}
	}
	return false
}

func componentList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	out := []map[string]any{}
	for _, c := range components {
		m := map[string]any{"key": c.Key, "title": T(ctx, c.Title), "desc": T(ctx, c.Desc), "note": "", "group": c.Group,
			"installed": compInstalled(c), "builtin": c.Builtin, "job": nil, "last": "", "rebuild": c.Rebuild != nil && compInstalled(c) && c.Rebuild()}
		if c.Note != "" {
			m["note"] = T(ctx, c.Note)
		}
		compMu.Lock()
		j, ok := compJobs[c.Key]
		compMu.Unlock()
		if ok {
			running, result := jobStatus(ctx, j.Unit)
			if running {
				m["job"] = map[string]any{"unit": j.Unit, "op": j.Op, "started": j.Started, "line": jobLastLine(ctx, j.Unit)}
			} else {
				m["last"] = j.Op + ":" + result
			}
		}
		if c.Key == "ftp" && compInstalled(c) {
			m["state"] = ftpStatus(ctx)
		}
		out = append(out, m)
	}
	return map[string]any{"components": out, "busy": anyPackageJob(ctx)}, nil
}

func componentAction(op string) func(context.Context, json.RawMessage) (any, *Error) {
	return func(ctx context.Context, raw json.RawMessage) (any, *Error) {
		var p struct {
			Key string `json:"key"`
		}
		if e := decodeParams(raw, &p); e != nil {
			return nil, e
		}
		c, ok := findComponent(p.Key)
		if !ok {
			return nil, Errf("not_found", "bileşen bulunamadı: %s", p.Key)
		}
		if c.Builtin {
			return nil, Errf("forbidden", "bu bileşen panelin parçası; kaldırılamaz")
		}
		if op == "install" && compInstalled(c) && (c.Rebuild == nil || !c.Rebuild()) {
			return nil, Errf("conflict", "zaten kurulu")
		}
		if op == "install" && c.Conflicts != "" {
			if o, ok := findComponent(c.Conflicts); ok && compInstalled(o) && c.Key != "ffmpeg-full" { // tam sürüm sınırlıyı kendisi değiştirir
				return nil, Errf("conflict", "önce %s bileşenini kaldır", T(ctx, o.Title))
			}
		}
		if op == "remove" && !compInstalled(c) {
			return nil, Errf("conflict", "kurulu değil")
		}
		if op == "remove" && c.Key == "apache" {
			if in := apacheInUse(); len(in) > 0 {
				return nil, Errf("in_use", "Apache arkasında %d site var (%s); önce Alan adları → Apache modu'ndan nginx'e döndür", len(in), strings.Join(in, ", "))
			}
		}
		if anyPackageJob(ctx) {
			return nil, Errf("busy", "başka bir paket işlemi sürüyor; bitmesini bekle")
		}
		unit := fmt.Sprintf("nonepanel-comp-%s-%s-%d", c.Key, op, time.Now().Unix())
		r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemd-run", "--unit="+unit, "--property=Type=oneshot", "--no-block",
			"--property=TimeoutStartSec=45min", "--", fmBin, "component-setup", c.Key, op)
		if err != nil || r.ExitCode != 0 {
			return nil, Errf("start_failed", "iş başlatılamadı: %s", firstLine(r.Stderr))
		}
		j := compJob{Unit: unit, Op: op, Started: time.Now()}
		compMu.Lock()
		compJobs[c.Key] = j
		compMu.Unlock()
		return j, nil
	}
}

// ComponentSetup "nonecore component-setup <anahtar> <install|remove>" (systemd birimi içinde, root)
func ComponentSetup(args []string) int {
	if os.Geteuid() != 0 || len(args) != 2 {
		fmt.Fprintln(os.Stderr, "kullanım: nonecore component-setup <bileşen> <install|remove>")
		return 2
	}
	c, ok := findComponent(args[0])
	if !ok || c.Builtin {
		fmt.Fprintln(os.Stderr, "bilinmeyen bileşen")
		return 2
	}
	ctx := context.Background()
	run := func(name string, a ...string) error {
		cmd := exec.CommandContext(ctx, name, a...)
		cmd.Stdout, cmd.Stderr = os.Stdout, os.Stderr
		return cmd.Run()
	}
	switch args[1] {
	case "install":
		if len(c.Packages) > 0 {
			if err := run("/usr/bin/dnf", append([]string{"-y", "-q", "install"}, c.Packages...)...); err != nil {
				fmt.Fprintln(os.Stderr, "dnf:", err)
				return 1
			}
		}
		if c.post != nil {
			if err := c.post(ctx); err != nil {
				fmt.Fprintln(os.Stderr, "ayar:", err)
				return 1
			}
		}
		for _, u := range c.Units {
			_ = run("/usr/bin/systemctl", "enable", "--now", u)
		}
	case "remove":
		if c.preRemove != nil {
			if err := c.preRemove(ctx); err != nil {
				fmt.Fprintln(os.Stderr, "kaldırma:", err)
			}
		}
		for _, u := range c.Units {
			_ = run("/usr/bin/systemctl", "disable", "--now", u)
		}
		if len(c.Packages) > 0 {
			if err := run("/usr/bin/dnf", append([]string{"-y", "-q", "remove"}, c.Packages...)...); err != nil {
				return 1
			}
		}
	default:
		return 2
	}
	fmt.Println("tamam:", c.Key, args[1])
	return 0
}

// ------------------------------------------------------------------ bileşene özel ayarlar

func rpmInstalled(pkg string) func() bool {
	return func() bool { return exec.Command("/usr/bin/rpm", "-q", "--quiet", pkg).Run() == nil }
}

const rpmfusionFree = "https://mirrors.rpmfusion.org/free/el/rpmfusion-free-release-10.noarch.rpm"

// ffmpegFullInstall RPM Fusion free deposunu ekler ve tam ffmpeg'i kurar (sınırlı sürüm varsa değiştirir).
// Depo yapılandırma paketi HTTPS ile alınır; depodaki paketler onun getirdiği anahtarla GPG denetimiyle kurulur.
func ffmpegFullInstall(ctx context.Context) error {
	run := func(a ...string) error {
		cmd := exec.CommandContext(ctx, "/usr/bin/dnf", a...)
		cmd.Stdout, cmd.Stderr = os.Stdout, os.Stderr
		return cmd.Run()
	}
	if !rpmInstalled("rpmfusion-free-release")() {
		if err := run("-y", "-q", "install", "--nogpgcheck", rpmfusionFree); err != nil {
			return fmt.Errorf("RPM Fusion deposu eklenemedi: %w", err)
		}
	}
	if rpmInstalled("ffmpeg-free")() {
		return run("-y", "-q", "swap", "ffmpeg-free", "ffmpeg", "--allowerasing")
	}
	return run("-y", "-q", "install", "ffmpeg")
}

func ffmpegFullRemove(ctx context.Context) error {
	for _, a := range [][]string{{"-y", "-q", "remove", "ffmpeg", "ffmpeg-libs"}, {"-y", "-q", "remove", "rpmfusion-free-release"}} {
		cmd := exec.CommandContext(ctx, "/usr/bin/dnf", a...)
		cmd.Stdout, cmd.Stderr = os.Stdout, os.Stderr
		if err := cmd.Run(); err != nil {
			return err
		}
	}
	return nil
}

func clamavSetup(ctx context.Context) error {
	// imzaları hemen indir; günlük güncelleme clamav-freshclam servisiyle
	cmd := exec.CommandContext(ctx, "/usr/bin/freshclam", "--quiet")
	cmd.Stdout, cmd.Stderr = os.Stdout, os.Stderr
	if err := cmd.Run(); err != nil {
		fmt.Fprintln(os.Stderr, "freshclam (ilk indirme; servis yeniden deneyecek):", err)
	}
	return nil
}

const (
	wpcliURL  = "https://raw.githubusercontent.com/wp-cli/builds/gh-pages/phar/wp-cli.phar"
	wpcliDir  = "/usr/local/share/wp-cli"
	wpcliWrap = "/usr/local/bin/wp"
)

func wpcliInstall(ctx context.Context) error {
	get := func(u string) ([]byte, error) {
		c, cancel := context.WithTimeout(ctx, 5*time.Minute)
		defer cancel()
		req, _ := http.NewRequestWithContext(c, "GET", u, nil)
		resp, err := http.DefaultClient.Do(req)
		if err != nil {
			return nil, err
		}
		defer resp.Body.Close()
		if resp.StatusCode != 200 {
			return nil, fmt.Errorf("%s: HTTP %d", u, resp.StatusCode)
		}
		return io.ReadAll(io.LimitReader(resp.Body, 64<<20))
	}
	phar, err := get(wpcliURL)
	if err != nil {
		return err
	}
	sum, err := get(wpcliURL + ".sha512")
	if err != nil {
		return err
	}
	h := sha512.Sum512(phar)
	if want := strings.Fields(string(sum)); len(want) == 0 || !strings.EqualFold(want[0], hex.EncodeToString(h[:])) {
		return fmt.Errorf("wp-cli özeti tutmuyor")
	}
	if err := os.MkdirAll(wpcliDir, 0o755); err != nil {
		return err
	}
	// NoneCore 0077 umask'la çalışır: klasör 0700 kalırsa hesaplar (kafeste kendi kullanıcısıyla) phar'ı okuyamaz
	if err := os.Chmod(wpcliDir, 0o755); err != nil {
		return err
	}
	if err := writeFileAtomic(wpcliDir+"/wp-cli.phar", phar, 0o644); err != nil {
		return err
	}
	// hesabın PHP'si yerine varsayılan PHP ile çalışır; "php84 /usr/local/share/wp-cli/wp-cli.phar" ile sürüm seçilebilir
	return writeFileAtomic(wpcliWrap, []byte("#!/bin/sh\n# NonePanel: WP-CLI\nexec /usr/local/bin/php "+wpcliDir+"/wp-cli.phar \"$@\"\n"), 0o755)
}

func wpcliRemove(ctx context.Context) error {
	_ = os.Remove(wpcliWrap)
	return os.RemoveAll(wpcliDir)
}

// jobLastLine geçici birimin günlüğündeki son anlamlı satır (panelde "şu an ne yapıyor" için)
func jobLastLine(ctx context.Context, unit string) string {
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/journalctl", "_SYSTEMD_UNIT="+unit+".service", "-n", "30", "-o", "cat", "--no-pager")
	if err != nil {
		return ""
	}
	lines := strings.Split(strings.TrimSpace(r.Stdout), "\n")
	for i := len(lines) - 1; i >= 0; i-- {
		l := strings.TrimSpace(lines[i])
		if l == "" || strings.HasPrefix(l, "-- ") || strings.Trim(l, "=-") == "" {
			continue
		}
		if len(l) > 160 {
			l = l[:160]
		}
		return l
	}
	return ""
}
