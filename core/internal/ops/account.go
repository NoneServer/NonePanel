package ops

// Hesap yönetimi — "Hesap = Kafes" (ARCHITECTURE.md, 6 katman).
//
// Her hesap için NoneCore şunları kurar ve geri alabilir:
//   1. Dosya   : Linux kullanıcısı (uid 10000+), home root:<grup> 0750 (+ nginx için yalnızca x ACL),
//                hesaba özel SELinux etiketi (public_html/tmp/logs → httpd_user_rw_content_t)
//   2. Süreç   : hesaba ait PHP-FPM ana süreci (nonepanel-fpm@<ad>), systemd sandbox ile
//   3. Kaynak  : nonepanel-u-<ad>.slice (CPU/RAM/IO/işlem) + SFTP oturumları için user-<uid>.slice
//   4. Ağ      : nftables, meta skuid ile hesap bazlı çıkış kuralları
//   5. Erişim  : yalnızca kafesli SFTP (sshd Match Group nonepanel-users), shell yok
//   + XFS kullanıcı kotası, birincil alan adı için HTTP vhost
//
// Doğruluk kaynağı /etc/nonepanel/accounts/<ad>.json dosyalarıdır; nftables kural seti
// her değişiklikte bu dosyalardan baştan üretilir.

import (
	"context"
	"encoding/json"
	"fmt"
	"log"
	"net/netip"
	"os"
	"os/user"
	"path/filepath"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

var (
	AccountsDir   = "/etc/nonepanel/accounts"
	fpmConfDir    = "/etc/nonepanel/fpm"
	nftFile       = "/etc/nonepanel/nft/nonepanel.nft"
	vhostDir      = "/etc/nginx/nonepanel/vhosts"
	systemdDir    = "/etc/systemd/system"
	homeRoot      = "/home"
	quarantineDir = "/home/.nonepanel-quarantine"
)

const (
	acctGroup = "nonepanel-users"
	uidMin    = 10000
	uidMax    = 59999
	cmdT      = 60 * time.Second
)

// acctMu hesap işlemlerini sıraya sokar: iki işlem aynı anda nft/nginx dosyası üretmesin.
var acctMu sync.Mutex

// Unlimited sınır değeri: -1 = sınırsız (0 "belirtilmedi, varsayılanı kullan" anlamında kalır)
const Unlimited = -1

type Limits struct {
	DiskMB      int `json:"disk_mb"`
	Inodes      int `json:"inodes"`
	CPUPercent  int `json:"cpu_percent"`
	MemoryMB    int `json:"memory_mb"`
	Tasks       int `json:"tasks"`
	IOWeight    int `json:"io_weight"`
	FPMChildren int `json:"fpm_children"`
}

func (l *Limits) defaults() {
	def := func(v *int, d int) {
		if *v == 0 {
			*v = d
		}
	}
	def(&l.DiskMB, 1024)
	def(&l.Inodes, 100000)
	def(&l.CPUPercent, 100)
	def(&l.MemoryMB, 512)
	def(&l.Tasks, 128)
	def(&l.IOWeight, 100)
	def(&l.FPMChildren, 10)
}

func (l Limits) check() *Error {
	in := func(name string, v, lo, hi int) *Error {
		if v < lo || v > hi {
			return Errf("invalid_params", "%s %d–%d aralığında olmalı (gelen: %d)", name, lo, hi, v)
		}
		return nil
	}
	// -1 = sınırsız (0.1.8): disk/dosya kotası, CPU, bellek ve işlem sayısı sınırı konmaz
	inU := func(name string, v, lo, hi int) *Error {
		if v == Unlimited {
			return nil
		}
		return in(name, v, lo, hi)
	}
	for _, e := range []*Error{
		inU("disk_mb", l.DiskMB, 50, 4_000_000),
		inU("inodes", l.Inodes, 1000, 50_000_000),
		inU("cpu_percent", l.CPUPercent, 10, 6400),
		inU("memory_mb", l.MemoryMB, 64, 262_144),
		inU("tasks", l.Tasks, 16, 10_000),
		in("io_weight", l.IOWeight, 1, 10_000),
		in("fpm_children", l.FPMChildren, 1, 500),
	} {
		if e != nil {
			return e
		}
	}
	return nil
}

type AccountState struct {
	Username     string                `json:"username"`
	UID          int                   `json:"uid"`
	GID          int                   `json:"gid"`
	Domain       string                `json:"domain"`
	PHP          string                `json:"php"`
	Limits       Limits                `json:"limits"`
	Status       string                `json:"status"`                  // active | suspended
	OutboundDB   bool                  `json:"outbound_db,omitempty"`   // dış veritabanı portlarına (1433/3306/5432) çıkış izni
	OutboundMail bool                  `json:"outbound_mail,omitempty"` // dış SMTP sunucularına (25/465/587/2525) çıkış izni (karar #136)
	BackupDays   int                   `json:"backup_days,omitempty"`   // hesabın arşivleri en fazla kaç gün saklanır; 0 = sunucu ayarı (karar #136)
	PHPOff       []string              `json:"php_off,omitempty"`       // hesapta kapatılan PHP eklentileri (karar #138)
	PHPIni       map[string]string     `json:"php_ini,omitempty"`       // hesabın PHP ayarları (izin listesi, karar #138)
	PHPMailHour  *int                  `json:"php_mail_hour,omitempty"` // PHP mail() saatlik alıcı sınırı; nil = 100, 0 kapalı, -1 sınırsız (karar #144)
	IP           string                `json:"ip,omitempty"`            // boş = ana (paylaşımlı) IP
	DedicatedIP  bool                  `json:"dedicated_ip,omitempty"`  // özel IP: site yalnızca bu IP\'de, çıkış bu IP\'den
	OldIP        string                `json:"old_ip,omitempty"`        // IP değişiminden sonra geçiş süresince eski adreste de yanıt ver
	OldDedicated bool                  `json:"old_dedicated,omitempty"` // eski adres özel IP miydi (boş/paylaşımlı = tüm adresler)
	OldIPUntil   *time.Time            `json:"old_ip_until,omitempty"`  // geçiş süresinin sonu
	SSL          *SSLState             `json:"ssl,omitempty"`
	NoAutoSSL    []string              `json:"no_auto_ssl,omitempty"` // sertifikası elle kaldırılan alan adları: otomatik SSL dokunmaz
	Domains      []SiteDomain          `json:"domains,omitempty"`     // ek alan adları ve alt alan adları
	Redirects    []Redirect            `json:"redirects,omitempty"`   // yönlendirmeler
	Rules        map[string]SiteRules  `json:"rules,omitempty"`       // alan adı → web sunucusu kuralları
	Access       map[string]SiteAccess `json:"access,omitempty"`      // alan adı → klasör koruması ve hotlink (#106)
	Apache       []string              `json:"apache,omitempty"`      // Apache uyumluluk modundaki alan adları (#109)
	ApachePort   int                   `json:"apache_port,omitempty"` // hesabın Apache'sinin 127.0.0.1 portu (#109)
	Apps         []PyApp               `json:"apps,omitempty"`        // Python uygulamaları (#110)
	Repos        []GitRepo             `json:"repos,omitempty"`       // Git ile yayınlama (#111)
	WebApps      []WebApp              `json:"webapps,omitempty"`     // hazır uygulamalar (#149)
	Reason       string                `json:"reason,omitempty"`
	CreatedAt    time.Time             `json:"created_at"`
	UpdatedAt    time.Time             `json:"updated_at"`
}

func init() {
	register(Op{Name: "account.create", Run: accountCreate})
	register(Op{Name: "account.list", ReadOnly: true, Run: accountList})
	register(Op{Name: "account.suspend", Run: accountSuspend})
	register(Op{Name: "account.unsuspend", Run: accountUnsuspend})
	register(Op{Name: "account.delete", Run: accountDelete})
	register(Op{Name: "account.password", Run: accountPassword})
	register(Op{Name: "account.update", Run: accountUpdate})
	register(Op{Name: "account.access", Run: accountAccess})
}

// ------------------------------------------------------------------ durum dosyaları

func statePath(u string) string { return filepath.Join(AccountsDir, u+".json") }

func loadState(u string) (AccountState, *Error) {
	var s AccountState
	b, err := os.ReadFile(statePath(u))
	if os.IsNotExist(err) {
		return s, Errf("not_found", "hesap yok: %s", u)
	}
	if err != nil {
		return s, Errf("internal", "hesap durumu okunamadı: %v", err)
	}
	if err := json.Unmarshal(b, &s); err != nil {
		return s, Errf("internal", "hesap durumu bozuk: %v", err)
	}
	return s, nil
}

func saveState(s AccountState) error {
	s.UpdatedAt = time.Now().UTC()
	b, _ := json.MarshalIndent(s, "", "  ")
	return writeFileAtomic(statePath(s.Username), append(b, '\n'), 0o600)
}

func allStates() ([]AccountState, error) {
	files, err := filepath.Glob(filepath.Join(AccountsDir, "*.json"))
	if err != nil {
		return nil, err
	}
	out := make([]AccountState, 0, len(files))
	for _, f := range files {
		u := strings.TrimSuffix(filepath.Base(f), ".json")
		if validate.Username(u) != nil {
			continue
		}
		s, e := loadState(u)
		if e != nil {
			return nil, e
		}
		out = append(out, s)
	}
	sort.Slice(out, func(i, j int) bool { return out[i].Username < out[j].Username })
	return out, nil
}

// writeFileAtomic geçici dosyaya yazıp rename eder: yarım dosya hiçbir zaman görünmez.
func writeFileAtomic(path string, data []byte, mode os.FileMode) error {
	if err := os.MkdirAll(filepath.Dir(path), 0o755); err != nil {
		return err
	}
	tmp, err := os.CreateTemp(filepath.Dir(path), "."+filepath.Base(path)+".tmp*")
	if err != nil {
		return err
	}
	defer os.Remove(tmp.Name())
	if _, err := tmp.Write(data); err != nil {
		tmp.Close()
		return err
	}
	if err := tmp.Chmod(mode); err != nil {
		tmp.Close()
		return err
	}
	if err := tmp.Sync(); err != nil {
		tmp.Close()
		return err
	}
	if err := tmp.Close(); err != nil {
		return err
	}
	return os.Rename(tmp.Name(), path)
}

// ------------------------------------------------------------------ komut yardımcıları

// run komutu çalıştırır, sıfırdan farklı çıkışı hataya çevirir.
func run(ctx context.Context, bin string, args ...string) error {
	r, err := execx.Run(ctx, cmdT, bin, args...)
	if err != nil {
		return err
	}
	if r.ExitCode != 0 {
		msg := strings.TrimSpace(r.Stderr)
		if msg == "" {
			msg = strings.TrimSpace(r.Stdout)
		}
		if len(msg) > 400 {
			msg = msg[:400]
		}
		return errf("%s %s: çıkış %d: %s", filepath.Base(bin), strings.Join(args, " "), r.ExitCode, msg)
	}
	return nil
}

func systemctl(ctx context.Context, args ...string) error {
	return run(ctx, "/usr/bin/systemctl", args...)
}

// undoStack başarısız bir oluşturmada yapılan adımları ters sırada geri alır.
type undoStack struct{ fns []func() }

func (u *undoStack) push(f func()) { u.fns = append(u.fns, f) }
func (u *undoStack) run() {
	for i := len(u.fns) - 1; i >= 0; i-- {
		u.fns[i]()
	}
}

// detached: panel bağlantıyı kesse bile işlem yarıda kalmasın (yarım hesap = güvenlik açığı).
func detached(ctx context.Context) (context.Context, context.CancelFunc) {
	return context.WithTimeout(context.WithoutCancel(ctx), 4*time.Minute)
}

func phpFPMBinary(v string) string {
	return "/opt/remi/php" + strings.ReplaceAll(v, ".", "") + "/root/usr/sbin/php-fpm"
}

// ------------------------------------------------------------------ şablonlar

func renderFPMConf(s AccountState) string {
	u, h := s.Username, filepath.Join(homeRoot, s.Username)
	return fmt.Sprintf(`; NonePanel tarafından üretildi — elle yapılan değişiklikler üzerine yazılır
[global]
pid = /run/nonepanel-fpm/%[1]s/php-fpm.pid
error_log = syslog
syslog.ident = nonepanel-fpm-%[1]s
daemonize = no

[%[1]s]
user = %[1]s
group = %[1]s
listen = /run/nonepanel-fpm/%[1]s/php.sock
listen.owner = %[1]s
listen.group = nginx
listen.mode = 0660
pm = ondemand
pm.max_children = %[3]d
pm.process_idle_timeout = 30s
pm.max_requests = 500
chdir = %[2]s
security.limit_extensions = .php
clear_env = yes
php_admin_value[open_basedir] = %[2]s/:/tmp/
php_admin_value[upload_tmp_dir] = %[2]s/tmp
php_admin_value[session.save_path] = %[2]s/tmp
php_admin_value[sys_temp_dir] = %[2]s/tmp
php_admin_value[error_log] = %[2]s/logs/php-error.log
php_admin_flag[log_errors] = on
php_admin_flag[allow_url_include] = off
php_admin_flag[expose_php] = off
php_admin_value[disable_functions] = exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec,pcntl_fork,dl,posix_kill,posix_setuid,posix_setgid,putenv
php_admin_value[sendmail_path] = /usr/bin/nonecore sendmail -t -i
`, u, h, s.Limits.FPMChildren) + renderPHPIni(s)
}

func renderFPMDropIn(s AccountState) string {
	env := ""
	if len(s.PHPOff) > 0 { // hesapta kapatılan eklentiler: kendi ini klasörü (karar #138)
		env = "Environment=PHP_INI_SCAN_DIR=" + phpScanDir(s.Username) + "\n"
	}
	return fmt.Sprintf("# NonePanel: hesabın PHP sürümü\n[Service]\n%sExecStart=\nExecStart=%s --nodaemonize --fpm-config %s\n",
		env, phpFPMBinary(s.PHP), filepath.Join(fpmConfDir, s.Username, "php-fpm.conf"))
}

func renderSlice(l Limits) string {
	return "# NonePanel: hesap kaynak sınırları\n[Slice]\n" + strings.Join(sliceProps(l), "\n") + "\n"
}

// systemd değerleri; sınırsızda CPUQuota boş (kaldırılır), bellek ve işlem "infinity"
func cpuQuotaProp(l Limits) string {
	if l.CPUPercent == Unlimited {
		return "CPUQuota="
	}
	return fmt.Sprintf("CPUQuota=%d%%", l.CPUPercent)
}

func memMaxProp(l Limits) string {
	if l.MemoryMB == Unlimited {
		return "MemoryMax=infinity"
	}
	return fmt.Sprintf("MemoryMax=%dM", l.MemoryMB)
}

func tasksMaxProp(l Limits) string {
	if l.Tasks == Unlimited {
		return "TasksMax=infinity"
	}
	return fmt.Sprintf("TasksMax=%d", l.Tasks)
}

// vhostListen özel IP'li hesap yalnızca kendi IP'sinde dinler; diğerleri tüm adreslerde
func vhostListen(s AccountState, port string) string {
	ssl := ""
	if port == "443" {
		ssl = " ssl"
	}
	all := "    listen " + port + ssl + ";\n    listen [::]:" + port + ssl + ";\n"
	if s.DedicatedIP && s.IP != "" {
		if out := listenAddr(s.IP, port, ssl); out != "" {
			// IP değişiminden sonraki geçiş süresi: DNS önbellekleri eski adresi gösterdiği sürece site orada da açılır
			if s.OldIPUntil != nil && time.Now().Before(*s.OldIPUntil) && s.OldIP != s.IP {
				if old := listenAddr(s.OldIP, port, ssl); s.OldDedicated && old != "" {
					out += old
				} else {
					out += all
				}
			}
			return out
		}
	}
	return all
}

func listenAddr(ip, port, ssl string) string {
	a, err := netip.ParseAddr(ip)
	if err != nil {
		return ""
	}
	if a.Is4() {
		return "    listen " + a.String() + ":" + port + ssl + ";\n"
	}
	return "    listen [" + a.String() + "]:" + port + ssl + ";\n"
}

const acmeLocation = `    location ^~ /.well-known/acme-challenge/ {
        auth_basic off;
        alias /var/lib/nonepanel/acme-challenge/;
        default_type text/plain;
    }
`

// askı sayfası NonePanel sayfalarından (#117); 503 + Retry-After yok: askı süresi bilinmiyor
const suspendedBody = `    error_page 503 ` + pagesLocation + `suspended.html;
    location ^~ ` + pagesLocation + ` { internal; ssi on; alias ` + pagesDir + `/; }
    location / { return 503; }
`

func siteBody(root, u string) string { return siteBodyRules(root, u, SiteRules{}, "") }

// siteBodyRules sitenin içeriği; kurallar (karar #71) gizli dosya engelinden SONRA eklenir
// (ör. /.git/x.js statik önbellek konumuna düşmesin).
// extra: erişim koruması (#106) — gizli dosya engelinden sonra, diğer konumlardan önce
func siteBodyRules(root, u string, r SiteRules, extra string) string {
	upload := 64
	if r.UploadMB > 0 {
		upload = r.UploadMB
	}
	var b strings.Builder
	fmt.Fprintf(&b, "    root %s;\n    index index.php index.html;\n    client_max_body_size %dm;\n", root, upload)
	// symlink ile başka hesabın dosyasını okumayı engelle: bağlantı ile hedefin sahibi aynı olmalı
	b.WriteString("    disable_symlinks if_not_owner from=$document_root;\n")
	b.WriteString(r.headRules())
	b.WriteString("\n    location ~ /\\.(?!well-known/) { deny all; }\n")
	b.WriteString(extra)
	b.WriteString(r.locationRules())
	b.WriteString("    location / { try_files $uri $uri/ /index.php?$args; }\n")
	b.WriteString(phpLocation(u, "    "))
	return b.String()
}

// resolvers /etc/resolv.conf'taki nameserver'ları döndürür (hesaplar yalnızca bunlara DNS sorgusu atabilir).
func resolvers() (v4, v6 []string) {
	b, err := os.ReadFile("/etc/resolv.conf")
	if err != nil {
		return
	}
	for _, line := range strings.Split(string(b), "\n") {
		f := strings.Fields(line)
		if len(f) < 2 || f[0] != "nameserver" {
			continue
		}
		ip := f[1]
		if strings.Contains(ip, "%") { // link-local zone, nft kabul etmez
			continue
		}
		if strings.Contains(ip, ":") {
			v6 = append(v6, ip)
		} else if !strings.HasPrefix(ip, "127.") { // loopback zaten serbest
			v4 = append(v4, ip)
		}
	}
	return
}

func nftSet(name, typ string, elems []string) string {
	if len(elems) == 0 {
		return fmt.Sprintf("    set %s { type %s; }\n", name, typ)
	}
	return fmt.Sprintf("    set %s { type %s; elements = { %s } }\n", name, typ, strings.Join(elems, ", "))
}

// renderNft tüm hesap durumlarından çıkış kurallarını üretir. Tek nft -f = atomik geçiş.
func renderNft(states []AccountState, r4, r6 []string) string {
	var uids, susp, dbOut, mailOut, snat []string
	for _, s := range states {
		if s.DedicatedIP && s.IP != "" {
			if a, err := netip.ParseAddr(s.IP); err == nil {
				fam, ip := "ipv4", "ip"
				if a.Is6() {
					fam, ip = "ipv6", "ip6"
				}
				snat = append(snat, fmt.Sprintf("        meta skuid %d meta nfproto %s counter snat %s to %s\n", s.UID, fam, ip, a))
			}
		}
		uids = append(uids, strconv.Itoa(s.UID))
		if s.Status == "suspended" {
			susp = append(susp, strconv.Itoa(s.UID))
		}
		if s.OutboundDB {
			dbOut = append(dbOut, strconv.Itoa(s.UID))
		}
		if s.OutboundMail {
			mailOut = append(mailOut, strconv.Itoa(s.UID))
		}
	}
	var b strings.Builder
	b.WriteString("# NonePanel tarafından üretildi — /etc/nonepanel/accounts/*.json'dan; elle düzenlemeyin\n")
	b.WriteString("destroy table inet nonepanel\n")
	b.WriteString("table inet nonepanel {\n")
	b.WriteString(nftSet("accounts", "uid", uids))
	b.WriteString(nftSet("suspended", "uid", susp))
	b.WriteString(nftSet("outbound_db", "uid", dbOut))
	b.WriteString(nftSet("outbound_mail", "uid", mailOut))
	b.WriteString(nftSet("resolvers4", "ipv4_addr", r4))
	b.WriteString(nftSet("resolvers6", "ipv6_addr", r6))
	b.WriteString(`    chain egress {
        type filter hook output priority filter; policy accept;
        meta skuid != @accounts accept
        meta skuid @suspended counter drop
        ct state established,related accept
        # çekirdeğin hesap soketleri adına gönderdiği IPv6 komşu/çoklu yayın duyuruları (engellenip konsolu doldurmasın)
        icmpv6 type { nd-neighbor-solicit, nd-neighbor-advert, nd-router-solicit, mld-listener-report, mld2-listener-report } accept
        # sunucunun kendisi: yalnızca izinli yerel servisler (NoneCore 7443 vb. kapalı). 25 bilerek yok: yerel
        # SMTP kimlik sormadan kabul eder; siteler e-postayı kutu parolasıyla 587/465'ten gönderir (saldırı testi 2, S1)
        oif "lo" tcp dport { 53, 80, 443, 465, 587, 3306, 5432 } accept
        oif "lo" udp dport 53 accept
        oif "lo" counter drop
        ip daddr @resolvers4 meta l4proto { tcp, udp } th dport 53 accept
        ip6 daddr @resolvers6 meta l4proto { tcp, udp } th dport 53 accept
        tcp dport { 80, 443 } accept
        meta skuid @outbound_db tcp dport { 1433, 3306, 5432 } accept
        meta skuid @outbound_mail tcp dport { 25, 465, 587, 2525 } accept
        limit rate 6/minute burst 3 packets log prefix "nonepanel-egress-drop " level info
        counter drop
    }
`)
	// özel IP'li hesapların dışarı giden bağlantıları kendi IP'lerinden çıkar
	b.WriteString("    chain egress_nat {\n        type nat hook postrouting priority srcnat; policy accept;\n        oif \"lo\" return\n")
	for _, r := range snat {
		b.WriteString(r)
	}
	b.WriteString("    }\n}\n")
	return b.String()
}

// SyncAccounts NoneCore açılışında çağrılır: ağ kuralları her zaman hesap kayıtlarıyla aynı olsun
// (resolv.conf değişmiş ya da kural seti elle bozulmuş olabilir).
func SyncAccounts(ctx context.Context) error {
	acctMu.Lock()
	defer acctMu.Unlock()
	if _, err := os.Stat(filepath.Dir(nftFile)); err != nil {
		return nil // hesap altyapısı kurulmamış (installer 40-accounts.sh)
	}
	_ = syncProtected(ctx)
	quietConsole()
	ensureStatsConfig() // vhost'lar "np" günlük biçimini kullanır (#128)
	apacheSyncAll(ctx)  // Apache arkasındaki siteler nginx'ten önce hazır olsun (#109)
	appSyncAll(ctx)     // Python uygulamalarının servis dosyaları (#110)
	syncVhosts(ctx)
	syncPHPScans(ctx) // hesap eklenti klasörleri sürüm/eklenti değişikliğinden sonra güncel kalsın (#138)
	syncFPMConfs(ctx) // havuz şablonu yeni sürümde değiştiyse (ör. PHP mail(), #144) hesaplara uygulanır
	return applyNft(ctx, nil, "")
}

// syncVhosts vhost dosyalarını hesap kayıtlarından yeniden üretir (yeni sürümde şablon değiştiyse
// ya da dosya elle bozulduysa). nginx testi geçmezse eski dosyalar geri konur.
func syncVhosts(ctx context.Context) {
	states, err := allStates()
	if err != nil {
		return
	}
	old := map[string][]byte{}
	for _, s := range states {
		p := filepath.Join(vhostDir, s.Username+".conf")
		cur, _ := os.ReadFile(p)
		_ = writeAccessFiles(s) // klasör koruması parola dosyaları (#106)
		want := []byte(renderVhost(s))
		if string(cur) == string(want) {
			continue
		}
		old[p] = cur
		if err := writeFileAtomic(p, want, 0o644); err != nil {
			log.Printf("vhost %s yazılamadı: %v", s.Username, err)
		}
	}
	waf := false
	if wafInstalled() && wafDisabledReason() == "" {
		waf = wafWrite() == nil // WAF site dosyaları hesap kayıtlarıyla eşlenir (#103)
	}
	if len(old) == 0 && !waf {
		return
	}
	if err := reloadNginx(ctx); err != nil {
		log.Printf("UYARI: yeniden üretilen vhost'lar nginx testini geçmedi, eskileri geri konuyor: %v", err)
		for p, b := range old {
			if b == nil {
				_ = os.Remove(p)
			} else {
				_ = writeFileAtomic(p, b, 0o644)
			}
		}
		_ = reloadNginx(ctx)
		return
	}
	log.Printf("%d vhost yeniden üretildi", len(old))
}

// applyNft kural setini mevcut durum dosyalarından (+ isteğe bağlı ek/çıkarma) üretip yükler.
func applyNft(ctx context.Context, extra *AccountState, without string) error {
	states, err := allStates()
	if err != nil {
		return err
	}
	var list []AccountState
	for _, s := range states {
		if s.Username == without || (extra != nil && s.Username == extra.Username) {
			continue
		}
		list = append(list, s)
	}
	if extra != nil {
		list = append(list, *extra)
	}
	r4, r6 := resolvers()
	if err := writeFileAtomic(nftFile, []byte(renderNft(list, r4, r6)), 0o600); err != nil {
		return err
	}
	return run(ctx, "/usr/sbin/nft", "-f", nftFile)
}

func reloadNginx(ctx context.Context) error {
	if err := run(ctx, "/usr/sbin/nginx", "-t", "-q"); err != nil {
		// WAF modülü nginx güncellemesiyle uyumsuz kaldıysa WAF kapatılır, siteler çalışmaya devam eder (#103)
		if !wafGuardFix(ctx) {
			return errf("nginx yapılandırma testi başarısız: %w", err)
		}
		if err := run(ctx, "/usr/sbin/nginx", "-t", "-q"); err != nil {
			return errf("nginx yapılandırma testi başarısız: %w", err)
		}
	}
	return systemctl(ctx, "reload", "nginx")
}

func setQuota(ctx context.Context, u string, l Limits) error {
	b, i := quotaWant(l)
	return run(ctx, "/usr/sbin/xfs_quota", "-x", "-c",
		fmt.Sprintf("limit -u bsoft=%dm bhard=%dm isoft=%d ihard=%d %s", b, b, i, i, u), homeRoot)
}

// quotaWant xfs_quota değerleri (MB, dosya); sınırsız = 0 (xfs'te 0 sınır yok demektir)
func quotaWant(l Limits) (int, int) {
	b, i := l.DiskMB, l.Inodes
	if b == Unlimited {
		b = 0
	}
	if i == Unlimited {
		i = 0
	}
	return b, i
}

// fcontextSpec hesabın web klasörlerine yazma izni veren SELinux kuralı: public_html, tmp, logs
// ve alan adı klasörleri (/home/<hesap>/<ad.uzantı>, nokta içeren adlar; .ssh gibi gizliler hariç).
func fcontextSpec(u string) string {
	return "/home/" + u + `/(public_html|tmp|logs|[^/.][^/]*\.[^/]+)(/.*)?`
}

// legacyFcontextSpec alan adı desteğinden önceki kural (silerken ve yükseltirken kaldırılır)
func legacyFcontextSpec(u string) string { return "/home/" + u + "/(public_html|tmp|logs)(/.*)?" }

// ensureFcontext hesabın güncel SELinux kuralını ekler, eskisini kaldırır.
func ensureFcontext(ctx context.Context, u string) error {
	r, err := execx.Run(ctx, 30*time.Second, "/usr/sbin/semanage", "fcontext", "-l", "-C")
	if err != nil {
		return err
	}
	if strings.Contains(r.Stdout, legacyFcontextSpec(u)+" ") {
		_ = run(ctx, "/usr/sbin/semanage", "fcontext", "-d", legacyFcontextSpec(u))
	}
	if strings.Contains(r.Stdout, fcontextSpec(u)+" ") {
		return nil
	}
	return run(ctx, "/usr/sbin/semanage", "fcontext", "-a", "-t", "httpd_user_rw_content_t", fcontextSpec(u))
}

// ------------------------------------------------------------------ account.create

type createParams struct {
	Username string `json:"username"`
	Domain   string `json:"domain"`
	PHP      string `json:"php"`
	Password string `json:"password"`
	Limits   Limits `json:"limits"`
}

func accountCreate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p createParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	p.Domain = strings.ToLower(strings.TrimSpace(strings.TrimPrefix(p.Domain, "www.")))
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if err := validate.Domain(p.Domain); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if err := validate.PHPVersion(p.PHP); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if p.Password != "" && (len(p.Password) < 12 || len(p.Password) > 128 || strings.ContainsAny(p.Password, ":\n\r")) {
		return nil, Errf("invalid_params", "parola 12–128 karakter olmalı, ':' ve satır sonu içermemeli")
	}
	p.Limits.defaults()
	if e := p.Limits.check(); e != nil {
		return nil, e
	}
	if _, err := os.Stat(phpFPMBinary(p.PHP)); err != nil {
		return nil, Errf("php_not_installed", "PHP %s kurulu değil", p.PHP)
	}

	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()

	if err := validate.UsernameFree(p.Username); err != nil {
		return nil, Errf("conflict", "%v", err)
	}
	if _, err := user.LookupGroup(p.Username); err == nil {
		return nil, Errf("conflict", "aynı adda bir sistem grubu var: %s", p.Username)
	}
	if _, err := os.Stat(statePath(p.Username)); err == nil {
		return nil, Errf("conflict", "hesap kaydı zaten var: %s", p.Username)
	}
	home := filepath.Join(homeRoot, p.Username)
	if _, err := os.Lstat(home); err == nil {
		return nil, Errf("conflict", "%s zaten var", home)
	}
	states, err := allStates()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	for _, n := range []string{p.Domain, "www." + p.Domain} {
		if owner := domainOwner(states, n); owner != "" {
			return nil, Errf("conflict", "%s alan adı %s hesabında kullanılıyor", n, owner)
		}
	}
	if e := domainClaimConflict(states, p.Domain, p.Username); e != nil {
		return nil, e
	}
	if _, err := os.Stat(filepath.Join(vhostDir, p.Username+".conf")); err == nil {
		return nil, Errf("conflict", "vhost dosyası zaten var: %s", p.Username)
	}

	var undo undoStack
	fail := func(step string, err error) (any, *Error) {
		undo.run()
		return nil, Errf("create_failed", "%s: %v (yapılan adımlar geri alındı)", step, err)
	}

	// 1. kullanıcı
	if err := run(ctx, "/usr/sbin/useradd",
		"-K", fmt.Sprintf("UID_MIN=%d", uidMin), "-K", fmt.Sprintf("UID_MAX=%d", uidMax),
		"-K", fmt.Sprintf("GID_MIN=%d", uidMin), "-K", fmt.Sprintf("GID_MAX=%d", uidMax),
		"-M", "-d", home, "-s", "/sbin/nologin", "-G", acctGroup, "-U", "-c", "NonePanel "+p.Domain, p.Username); err != nil {
		return fail("kullanıcı oluşturulamadı", err)
	}
	undo.push(func() {
		_ = run(ctx, "/usr/bin/pkill", "-KILL", "-u", p.Username)
		_ = run(ctx, "/usr/sbin/userdel", p.Username)
	})
	uu, err := user.Lookup(p.Username)
	if err != nil {
		return fail("kullanıcı bulunamadı", err)
	}
	uid, _ := strconv.Atoi(uu.Uid)
	gid, _ := strconv.Atoi(uu.Gid)
	if uid < uidMin || uid > uidMax {
		return fail("uid aralık dışında", errf("uid %d", uid))
	}

	// 2. home: root:<grup> 0750 — sahibi root olduğu için SFTP chroot'a uygun, kullanıcı kökü değiştiremez
	if err := os.Mkdir(home, 0o750); err != nil {
		return fail("home oluşturulamadı", err)
	}
	undo.push(func() { _ = os.RemoveAll(home) })
	if err := os.Chown(home, 0, gid); err != nil {
		return fail("home sahipliği", err)
	}
	_ = os.Chmod(home, 0o750)
	for _, d := range []struct {
		name string
		mode os.FileMode
	}{{"public_html", 0o755}, {"logs", 0o750}, {"tmp", 0o700}, {".ssh", 0o700}} {
		path := filepath.Join(home, d.name)
		if err := os.Mkdir(path, d.mode); err != nil {
			return fail("dizin oluşturulamadı", err)
		}
		_ = os.Chmod(path, d.mode)
		if err := os.Chown(path, uid, gid); err != nil {
			return fail("dizin sahipliği", err)
		}
	}
	idx := filepath.Join(home, "public_html", "index.html")
	if err := os.WriteFile(idx, []byte(welcomeFor(p.Domain)), 0o644); err == nil {
		_ = os.Chmod(idx, 0o644) // NoneCore'un umask'ı dar (0077); izin açıkça verilir
		_ = os.Chown(idx, uid, gid)
	}
	// nginx yalnızca home'dan geçebilir (x), listeleyemez
	if err := run(ctx, "/usr/bin/setfacl", "-m", "u:nginx:x", home); err != nil {
		return fail("ACL", err)
	}

	// 3. SELinux: hesabın web dizinleri PHP tarafından yazılabilir
	if err := run(ctx, "/usr/sbin/semanage", "fcontext", "-a", "-t", "httpd_user_rw_content_t", fcontextSpec(p.Username)); err != nil {
		return fail("SELinux etiketi", err)
	}
	undo.push(func() { _ = run(ctx, "/usr/sbin/semanage", "fcontext", "-d", fcontextSpec(p.Username)) })
	if err := run(ctx, "/usr/sbin/restorecon", "-RF", home); err != nil {
		return fail("SELinux etiketleme", err)
	}

	// 4. parola (yalnızca SFTP için). Argüman değil stdin: /proc'ta görünmez
	if p.Password != "" {
		r, err := execx.RunInput(ctx, cmdT, p.Username+":"+p.Password+"\n", "/usr/sbin/chpasswd")
		if err == nil && r.ExitCode != 0 {
			err = errf("çıkış %d", r.ExitCode)
		}
		if err != nil {
			return fail("parola ayarlanamadı", err)
		}
	}

	// 5. disk kotası
	if err := setQuota(ctx, p.Username, p.Limits); err != nil {
		return fail("disk kotası", err)
	}
	undo.push(func() { _ = setQuota(ctx, p.Username, Limits{}) })

	st := AccountState{
		Username: p.Username, UID: uid, GID: gid, Domain: p.Domain, PHP: p.PHP,
		Limits: p.Limits, Status: "active", CreatedAt: time.Now().UTC(),
	}
	st.UpdatedAt = st.CreatedAt

	// 6. kaynak sınırları: PHP slice'ı + SFTP oturumları (logind user-<uid>.slice)
	slicePath := filepath.Join(systemdDir, "nonepanel-u-"+p.Username+".slice")
	userSliceDir := filepath.Join(systemdDir, fmt.Sprintf("user-%d.slice.d", uid))
	fpmDropDir := filepath.Join(systemdDir, "nonepanel-fpm@"+p.Username+".service.d")
	undo.push(func() {
		_ = os.Remove(slicePath)
		_ = os.RemoveAll(userSliceDir)
		_ = os.RemoveAll(fpmDropDir)
		_ = os.RemoveAll(filepath.Join(fpmConfDir, p.Username))
		_ = systemctl(ctx, "daemon-reload")
	})
	if err := writeFileAtomic(slicePath, []byte(renderSlice(p.Limits)), 0o644); err != nil {
		return fail("slice", err)
	}
	if err := writeFileAtomic(filepath.Join(userSliceDir, "50-nonepanel.conf"), []byte(renderSlice(p.Limits)), 0o644); err != nil {
		return fail("oturum slice'ı", err)
	}

	// 7. PHP-FPM (hesaba ait, sandbox'lı)
	if err := writeFileAtomic(filepath.Join(fpmConfDir, p.Username, "php-fpm.conf"), []byte(renderFPMConf(st)), 0o644); err != nil {
		return fail("FPM yapılandırması", err)
	}
	_ = writePHPScan(st)
	if err := writeFileAtomic(filepath.Join(fpmDropDir, "10-php.conf"), []byte(renderFPMDropIn(st)), 0o644); err != nil {
		return fail("FPM birimi", err)
	}
	if err := systemctl(ctx, "daemon-reload"); err != nil {
		return fail("systemd", err)
	}
	unit := "nonepanel-fpm@" + p.Username + ".service"
	undo.push(func() { _ = systemctl(ctx, "disable", "--now", unit) })
	if err := systemctl(ctx, "enable", "--now", unit); err != nil {
		return fail("PHP-FPM başlatılamadı", err)
	}

	// 8. ağ: çıkış kuralları
	undo.push(func() { _ = applyNft(ctx, nil, p.Username) })
	if err := applyNft(ctx, &st, ""); err != nil {
		return fail("nftables", err)
	}

	// 9. vhost
	vh := filepath.Join(vhostDir, p.Username+".conf")
	undo.push(func() { _ = os.Remove(vh); _ = reloadNginx(ctx) })
	if err := writeFileAtomic(vh, []byte(renderVhost(st)), 0o644); err != nil {
		return fail("vhost", err)
	}
	if err := reloadNginx(ctx); err != nil {
		return fail("nginx", err)
	}

	// 10. kayıt — bundan sonra hesap "var"
	if err := saveState(st); err != nil {
		return fail("hesap kaydı", err)
	}
	_ = syncProtected(ctx)
	// 11. DNS bölgesi (ayar açıksa; hata hesabı durdurmaz)
	dnsAutoCreate(ctx, st.Domain, st.IP)
	return st, nil
}

// ------------------------------------------------------------------ account.list

type AccountInfo struct {
	AccountState
	DiskUsedMB int64  `json:"disk_used_mb"`
	DiskUsedKB int64  `json:"disk_used_kb"`
	InodesUsed int64  `json:"inodes_used"`
	MainIP     string `json:"main_ip,omitempty"` // özel IP'si olmayan hesabın sitelerinin yayınlandığı sunucu IP'si
	SFTPPort   int    `json:"sftp_port"`
	MemoryMB   int64  `json:"memory_mb_used"`
	FPMState   string `json:"fpm_state"`
	PHPMissing bool   `json:"php_missing"` // sürüm sunucudan (panel dışında) kaldırılmış
	Tasks      int64  `json:"tasks_used"`
}

func accountList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	states, err := allStates()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	usage := quotaUsage(ctx)
	mainIP, sftp := primaryIP(), 22
	if ps := sshPorts(ctx); len(ps) > 0 {
		sftp = ps[0]
	}
	out := make([]AccountInfo, 0, len(states))
	for _, s := range states {
		i := AccountInfo{AccountState: s, SFTPPort: sftp}
		if s.IP == "" {
			i.MainIP = mainIP
		}
		if q, ok := usage[s.UID]; ok {
			i.DiskUsedMB, i.DiskUsedKB, i.InodesUsed = q[0]/1024, q[0], q[1]
		}
		props := showProps(ctx, "nonepanel-u-"+s.Username+".slice", "MemoryCurrent", "TasksCurrent")
		i.MemoryMB = parseInt(props["MemoryCurrent"]) / (1 << 20)
		i.Tasks = parseInt(props["TasksCurrent"])
		i.FPMState = showProps(ctx, "nonepanel-fpm@"+s.Username+".service", "ActiveState")["ActiveState"]
		i.PHPMissing = !phpInstalled(s.PHP)
		out = append(out, i)
	}
	return map[string]any{"accounts": out}, nil
}

// quotaUsage uid → [kullanılan KiB, kullanılan inode]
func quotaUsage(ctx context.Context) map[int][2]int64 {
	out := map[int][2]int64{}
	r, err := execx.Run(ctx, 20*time.Second, "/usr/sbin/xfs_quota", "-x", "-c", "report -u -n -N -b -i", homeRoot)
	if err != nil || r.ExitCode != 0 {
		return out
	}
	for _, line := range strings.Split(r.Stdout, "\n") {
		f := strings.Fields(line)
		// #uid  bused bsoft bhard bwarn [grace]  iused isoft ihard iwarn [grace] — süre alanı "[--------]" ya da
		// "[7 days]" gibi boşluklu olabildiğinden yalnızca sayı alanları sırayla okunur (kullanıcı bildirimi: inode 0)
		if len(f) < 8 || !strings.HasPrefix(f[0], "#") {
			continue
		}
		uid, err := strconv.Atoi(strings.TrimPrefix(f[0], "#"))
		if err != nil {
			continue
		}
		nums := []int64{}
		inBracket := false
		for _, x := range f[1:] {
			if strings.HasPrefix(x, "[") {
				inBracket = !strings.HasSuffix(x, "]")
				continue
			}
			if inBracket {
				inBracket = !strings.HasSuffix(x, "]")
				continue
			}
			if n, err := strconv.ParseInt(x, 10, 64); err == nil {
				nums = append(nums, n)
			}
		}
		if len(nums) >= 5 {
			out[uid] = [2]int64{nums[0], nums[4]}
		}
	}
	return out
}

func showProps(ctx context.Context, unit string, props ...string) map[string]string {
	args := []string{"show", unit}
	for _, p := range props {
		args = append(args, "-p", p)
	}
	out := map[string]string{}
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/systemctl", args...)
	if err != nil {
		return out
	}
	for _, line := range strings.Split(r.Stdout, "\n") {
		if k, v, ok := strings.Cut(line, "="); ok {
			out[k] = v
		}
	}
	return out
}

func parseInt(s string) int64 {
	n, err := strconv.ParseInt(strings.TrimSpace(s), 10, 64)
	if err != nil || n < 0 {
		return 0
	}
	return n
}

// ------------------------------------------------------------------ askıya alma

type userParams struct {
	Username string `json:"username"`
	Reason   string `json:"reason"`
}

func loadForChange(raw json.RawMessage) (userParams, AccountState, *Error) {
	var p userParams
	if e := decodeParams(raw, &p); e != nil {
		return p, AccountState{}, e
	}
	if err := validate.Username(p.Username); err != nil {
		return p, AccountState{}, Errf("invalid_params", "%v", err)
	}
	if len(p.Reason) > 200 {
		return p, AccountState{}, Errf("invalid_params", "neden en fazla 200 karakter")
	}
	s, e := loadState(p.Username)
	return p, s, e
}

func accountSuspend(rctx context.Context, raw json.RawMessage) (any, *Error) {
	acctMu.Lock()
	defer acctMu.Unlock()
	p, s, e := loadForChange(raw)
	if e != nil {
		return nil, e
	}
	if s.Status == "suspended" {
		return s, nil
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	s.Status, s.Reason = "suspended", p.Reason
	var warn []string
	note := func(err error) {
		if err != nil {
			warn = append(warn, err.Error())
		}
	}
	// önce ağ (anında), sonra giriş, süreçler ve site
	note(applyNft(ctx, &s, ""))
	note(run(ctx, "/usr/sbin/usermod", "-e", "1", s.Username)) // hesap süresi doldu: parola + anahtar girişi kapalı
	note(systemctl(ctx, "stop", "nonepanel-fpm@"+s.Username+".service"))
	note(writeApache(ctx, s))        // askıda: hesabın Apache'si durur (#109); pkill'den önce, yoksa systemd yeniden başlatır
	appsStop(ctx, s)                 // Python uygulamaları da (#110)
	pgSuspend(ctx, s.Username, true) // PostgreSQL kullanıcıları giriş yapamaz (#113)
	_ = run(ctx, "/usr/bin/pkill", "-KILL", "-u", s.Username)
	note(writeFileAtomic(filepath.Join(vhostDir, s.Username+".conf"), []byte(renderVhost(s)), 0o644))
	note(reloadNginx(ctx))
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "durum kaydedilemedi: %v", err)
	}
	acronSync(s.Username)                              // askıdaki hesabın zamanlanmış görevleri çalışmaz (#96)
	ftpApply(ctx, s.Username)                          // FTP girişleri reddedilir (#99)
	go func() { _ = mailSync(context.Background()) }() // askıda hesabın kutuları giriş yapamaz (#124)
	return map[string]any{"account": s, "warnings": warn}, nil
}

func accountUnsuspend(rctx context.Context, raw json.RawMessage) (any, *Error) {
	acctMu.Lock()
	defer acctMu.Unlock()
	_, s, e := loadForChange(raw)
	if e != nil {
		return nil, e
	}
	if s.Status == "active" {
		return s, nil
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	s.Status, s.Reason = "active", ""
	var warn []string
	note := func(err error) {
		if err != nil {
			warn = append(warn, err.Error())
		}
	}
	note(run(ctx, "/usr/sbin/usermod", "-e", "", s.Username))
	note(systemctl(ctx, "start", "nonepanel-fpm@"+s.Username+".service"))
	note(writeApache(ctx, s)) // Apache uyumluluk modu (#109)
	appsStart(ctx, s)         // Python uygulamaları (#110)
	pgSuspend(ctx, s.Username, false)
	note(writeFileAtomic(filepath.Join(vhostDir, s.Username+".conf"), []byte(renderVhost(s)), 0o644))
	note(reloadNginx(ctx))
	note(applyNft(ctx, &s, ""))
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "durum kaydedilemedi: %v", err)
	}
	acronSync(s.Username)                              // müşteri zamanlanmış görevleri yeniden etkin (#96)
	ftpApply(ctx, s.Username)                          // FTP hesapları yeniden açık (#99)
	go func() { _ = mailSync(context.Background()) }() // askıda hesabın kutuları giriş yapamaz (#124)
	return map[string]any{"account": s, "warnings": warn}, nil
}

// ------------------------------------------------------------------ parola

func accountPassword(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Password string `json:"password"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if len(p.Password) < 12 || len(p.Password) > 128 || strings.ContainsAny(p.Password, ":\n\r") {
		return nil, Errf("invalid_params", "parola 12–128 karakter olmalı, ':' ve satır sonu içermemeli")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	if _, e := loadState(p.Username); e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	r, err := execx.RunInput(ctx, cmdT, p.Username+":"+p.Password+"\n", "/usr/sbin/chpasswd")
	if err != nil || r.ExitCode != 0 {
		return nil, Errf("failed", "parola değiştirilemedi")
	}
	return map[string]any{"username": p.Username, "changed": true}, nil
}

// ------------------------------------------------------------------ silme

func accountDelete(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Confirm  string `json:"confirm"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if p.Confirm != p.Username {
		return nil, Errf("confirm_required", "silme için confirm alanı kullanıcı adıyla aynı olmalı")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	u := s.Username
	home := filepath.Join(homeRoot, u)
	var warn []string
	note := func(err error) {
		if err != nil {
			warn = append(warn, err.Error())
		}
	}

	// 1. dışarıyla bağlantıyı ve girişi kes, süreçleri durdur
	s.Status = "suspended"
	note(applyNft(ctx, &s, ""))
	_ = run(ctx, "/usr/sbin/usermod", "-e", "1", u)
	_ = systemctl(ctx, "disable", "--now", "nonepanel-fpm@"+u+".service")
	_ = systemctl(ctx, "stop", fmt.Sprintf("user@%d.service", s.UID))
	_ = run(ctx, "/usr/bin/pkill", "-KILL", "-u", u)

	// 2. site ve yapılandırmalar
	_ = os.Remove(filepath.Join(vhostDir, u+".conf"))
	apacheRemoveAccount(ctx, u) // Apache uyumluluk modu (#109)
	appsPurge(ctx, u)           // Python uygulamaları (#110)
	waPurge(u)                  // hazır uygulamalar (#149)
	mailExternalForget(u, "")   // e-postası dışarıdaki alan adları (#157)
	note(reloadNginx(ctx))
	_ = os.RemoveAll(filepath.Join(systemdDir, "nonepanel-fpm@"+u+".service.d"))
	_ = os.Remove(filepath.Join(systemdDir, "nonepanel-u-"+u+".slice"))
	_ = os.RemoveAll(filepath.Join(systemdDir, fmt.Sprintf("user-%d.slice.d", s.UID)))
	_ = os.RemoveAll(filepath.Join(fpmConfDir, u))
	_ = os.RemoveAll(filepath.Join(sslDir, u))
	note(systemctl(ctx, "daemon-reload"))
	note(setQuota(ctx, u, Limits{}))
	note(run(ctx, "/usr/sbin/semanage", "fcontext", "-d", fcontextSpec(u)))
	_ = run(ctx, "/usr/sbin/semanage", "fcontext", "-d", legacyFcontextSpec(u))

	// 2b. veritabanları: yedeklenip silinir, kullanıcılar kaldırılır
	dbBackups, dbWarn := dropAccountDatabases(ctx, u)
	pgBackups, pgWarn := pgDropAccount(ctx, u) // PostgreSQL (#113): dökümler karantinaya
	dbBackups, dbWarn = append(dbBackups, pgBackups...), append(dbWarn, pgWarn...)
	warn = append(warn, dbWarn...)

	// 3. home → karantina. Sahiplik root'a çevrilir: uid ileride başka hesaba verilirse eski dosyalara erişemesin
	var moved string
	if fi, err := os.Lstat(home); err == nil && fi.IsDir() {
		if err := os.MkdirAll(quarantineDir, 0o700); err == nil {
			_ = os.Chmod(quarantineDir, 0o700)
			moved = filepath.Join(quarantineDir, u+"-"+time.Now().UTC().Format("20060102T150405Z"))
			if err := os.Rename(home, moved); err != nil {
				note(errf("karantinaya taşınamadı: %w", err))
				moved = ""
			} else {
				qDisown(moved)
				_ = run(ctx, "/usr/bin/setfacl", "-b", moved)
			}
		}
	}

	// 4. kullanıcı
	if err := run(ctx, "/usr/sbin/userdel", u); err != nil {
		note(err)
	}

	// 5. kayıt ve ağ kuralları
	if err := os.Remove(statePath(u)); err != nil && !os.IsNotExist(err) {
		note(err)
	}
	note(applyNft(ctx, nil, u))
	_ = syncProtected(ctx)
	acronPurge(u) // müşteri zamanlanmış görevleri (#96)
	ftpPurge(ctx, u)
	scanPurge(u)   // tarama sonuçları ve karantina (#102)
	accessPurge(u) // klasör koruması parola dosyaları (#106)
	// 6. DNS bölgeleri (yedeklenip kaldırılır)
	dnsAutoDelete(ctx, s.Domain)
	for _, d := range s.Domains {
		if d.Kind == "addon" {
			dnsAutoDelete(ctx, d.Name)
		}
	}
	MailAccountGone(context.Background(), u, "") // e-posta kayıtları (#124); kutuların dosyaları ana dizinle karantinada
	return map[string]any{"username": u, "deleted": true, "quarantine": moved, "db_backups": dbBackups, "warnings": warn}, nil
}

// ------------------------------------------------------------------ account.update

type updateParams struct {
	Username string  `json:"username"`
	Limits   *Limits `json:"limits"`
	PHP      string  `json:"php"`
}

// sliceProps çalışan cgroup'a anında uygulanacak özellikler. daemon-reload slice
// sınırlarını canlı cgroup'a uygulamaz; set-property --runtime uygular (dosya kalıcılık içindir).
func sliceProps(l Limits) []string {
	return []string{
		cpuQuotaProp(l),
		memMaxProp(l),
		"MemorySwapMax=0",
		tasksMaxProp(l),
		fmt.Sprintf("IOWeight=%d", l.IOWeight),
	}
}

func accountUpdate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p updateParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if p.Limits == nil && p.PHP == "" {
		return nil, Errf("invalid_params", "değiştirilecek bir şey yok (limits ya da php)")
	}
	if p.Limits != nil {
		p.Limits.defaults()
		if e := p.Limits.check(); e != nil {
			return nil, e
		}
	}
	if p.PHP != "" {
		if err := validate.PHPVersion(p.PHP); err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		if _, err := os.Stat(phpFPMBinary(p.PHP)); err != nil {
			return nil, Errf("php_not_installed", "PHP %s kurulu değil", p.PHP)
		}
	}

	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	old := s
	unit := "nonepanel-fpm@" + s.Username + ".service"
	fpmConf := filepath.Join(fpmConfDir, s.Username, "php-fpm.conf")
	dropIn := filepath.Join(systemdDir, "nonepanel-fpm@"+s.Username+".service.d", "10-php.conf")
	var changed []string

	// 1. kaynak sınırları ve kota
	if p.Limits != nil && *p.Limits != s.Limits {
		s.Limits = *p.Limits
		if err := setQuota(ctx, s.Username, s.Limits); err != nil {
			return nil, Errf("update_failed", "disk kotası: %v", err)
		}
		files := map[string]string{
			filepath.Join(systemdDir, "nonepanel-u-"+s.Username+".slice"):                         "nonepanel-u-" + s.Username + ".slice",
			filepath.Join(systemdDir, fmt.Sprintf("user-%d.slice.d", s.UID), "50-nonepanel.conf"): fmt.Sprintf("user-%d.slice", s.UID),
		}
		for path, sliceUnit := range files {
			if err := writeFileAtomic(path, []byte(renderSlice(s.Limits)), 0o644); err != nil {
				_ = setQuota(ctx, s.Username, old.Limits)
				return nil, Errf("update_failed", "slice: %v", err)
			}
			// oturum slice'ı yalnızca kullanıcı SFTP'deyken yüklüdür; yüklü değilse hata önemsiz
			args := append([]string{"set-property", "--runtime", sliceUnit}, sliceProps(s.Limits)...)
			if err := systemctl(ctx, args...); err != nil && !strings.HasPrefix(sliceUnit, "user-") {
				return nil, Errf("update_failed", "canlı sınır uygulanamadı: %v", err)
			}
		}
		_ = systemctl(ctx, "daemon-reload")
		changed = append(changed, "limits")
	}

	// 2. PHP sürümü / işçi sayısı → FPM yapılandırması
	phpChanged := p.PHP != "" && p.PHP != s.PHP
	childrenChanged := s.Limits.FPMChildren != old.Limits.FPMChildren
	if phpChanged || childrenChanged {
		oldConf, _ := os.ReadFile(fpmConf)
		oldDrop, _ := os.ReadFile(dropIn)
		if phpChanged {
			s.PHP = p.PHP
		}
		revert := func() {
			_ = writeFileAtomic(fpmConf, oldConf, 0o644)
			_ = writeFileAtomic(dropIn, oldDrop, 0o644)
			_ = systemctl(ctx, "daemon-reload")
			if old.Status == "active" {
				_ = systemctl(ctx, "restart", unit)
			}
		}
		if err := writeFileAtomic(fpmConf, []byte(renderFPMConf(s)), 0o644); err != nil {
			return nil, Errf("update_failed", "FPM yapılandırması: %v", err)
		}
		_ = writePHPScan(s)
		if err := writeFileAtomic(dropIn, []byte(renderFPMDropIn(s)), 0o644); err != nil {
			revert()
			return nil, Errf("update_failed", "FPM birimi: %v", err)
		}
		if err := systemctl(ctx, "daemon-reload"); err != nil {
			revert()
			return nil, Errf("update_failed", "systemd: %v", err)
		}
		// askıdaki hesabın FPM'i kapalı kalır; yeni ayar etkinleştirilince devreye girer
		if s.Status == "active" {
			action := "reload" // yalnızca işçi sayısı: kesintisiz
			if phpChanged {
				action = "restart" // farklı ikili: yeniden başlatma şart
			}
			if err := systemctl(ctx, action, unit); err != nil {
				revert()
				if p.Limits != nil {
					_ = setQuota(ctx, s.Username, old.Limits)
				}
				return nil, Errf("update_failed", "PHP-FPM yeni ayarla başlamadı, eski ayara dönüldü: %v", err)
			}
		}
		if phpChanged {
			changed = append(changed, "php")
		}
	}

	if len(changed) == 0 {
		return map[string]any{"account": s, "changed": changed}, nil
	}
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "durum kaydedilemedi: %v", err)
	}
	_ = syncProtected(ctx)
	return map[string]any{"account": s, "changed": changed}, nil
}

// ------------------------------------------------------------------ account.access

// noSFTPGroup üyeleri sshd'de DenyGroups ile reddedilir (installer/steps/40-accounts.sh)
const noSFTPGroup = "nonepanel-nosftp"

func inGroup(ctx context.Context, user, group string) bool {
	g, err := os.ReadFile("/etc/group")
	if err != nil {
		return false
	}
	for _, line := range strings.Split(string(g), "\n") {
		f := strings.Split(line, ":")
		if len(f) == 4 && f[0] == group {
			for _, m := range strings.Split(f[3], ",") {
				if m == user {
					return true
				}
			}
		}
	}
	return false
}

// accountAccess hesap bazında erişim özellikleri (karar #24). Şimdilik: SFTP.
func accountAccess(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username     string `json:"username"`
		SFTP         *bool  `json:"sftp"`
		OutboundDB   *bool  `json:"outbound_db"`
		OutboundMail *bool  `json:"outbound_mail"`
		BackupDays   *int   `json:"backup_days"` // 0 ya da -1 = sunucu ayarı

		PHPMailHour *int `json:"php_mail_hour"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	st, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	if p.BackupDays != nil && (*p.BackupDays < -1 || *p.BackupDays > 3650) {
		return nil, Errf("invalid_params", "yedek tutma süresi 0–3650 gün olmalı")
	}
	netChanged := (p.OutboundDB != nil && *p.OutboundDB != st.OutboundDB) || (p.OutboundMail != nil && *p.OutboundMail != st.OutboundMail)
	if p.OutboundDB != nil {
		st.OutboundDB = *p.OutboundDB
	}
	if p.OutboundMail != nil {
		st.OutboundMail = *p.OutboundMail
	}
	changed := netChanged
	if p.PHPMailHour != nil {
		v := max(*p.PHPMailHour, -1)
		if st.PHPMailHour == nil || *st.PHPMailHour != v {
			st.PHPMailHour = &v
			changed = true
		}
	}
	if p.BackupDays != nil {
		d := max(*p.BackupDays, 0)
		changed = changed || d != st.BackupDays
		st.BackupDays = d
	}
	if netChanged {
		if err := applyNft(ctx, &st, ""); err != nil {
			return nil, Errf("failed", "ağ kuralı: %v", err)
		}
	}
	if changed {
		if err := saveState(st); err != nil {
			return nil, Errf("internal", "%v", err)
		}
	}
	if p.SFTP != nil {
		blocked := inGroup(ctx, p.Username, noSFTPGroup)
		switch {
		case !*p.SFTP && !blocked:
			if err := run(ctx, "/usr/bin/gpasswd", "-a", p.Username, noSFTPGroup); err != nil {
				return nil, Errf("failed", "%v", err)
			}
			// açık SFTP oturumlarını kapat (yalnızca sshd oturum süreçleri; PHP işçilerine dokunulmaz)
			_ = run(ctx, "/usr/bin/pkill", "-u", p.Username, "-x", "sshd-session")
		case *p.SFTP && blocked:
			if err := run(ctx, "/usr/bin/gpasswd", "-d", p.Username, noSFTPGroup); err != nil {
				return nil, Errf("failed", "%v", err)
			}
		}
	}
	return map[string]any{"username": p.Username, "sftp": !inGroup(ctx, p.Username, noSFTPGroup), "outbound_db": st.OutboundDB, "outbound_mail": st.OutboundMail, "backup_days": st.BackupDays}, nil
}

// quietConsole çekirdek kayıtlarından (ör. güvenlik duvarının düşürdüğü paket kayıtları) yalnızca hata ve
// üstünü yerel konsola (tty) basar; hepsi yine journal'da durur. Kullanıcı bildirimi: SSH/konsolda kayıt akışı.
func quietConsole() {
	const f = "/etc/sysctl.d/90-nonepanel-console.conf"
	if _, err := os.Stat(f); err != nil {
		_ = os.WriteFile(f, []byte("# NonePanel: konsola yalnızca hata ve üstü çekirdek mesajları (hepsi journal'da)\nkernel.printk = 3 4 1 3\n"), 0o644)
	}
	if b, err := os.ReadFile("/proc/sys/kernel/printk"); err == nil && !strings.HasPrefix(strings.TrimSpace(string(b)), "3") {
		_ = os.WriteFile("/proc/sys/kernel/printk", []byte("3 4 1 3\n"), 0o644)
	}
}

// syncFPMConfs hesap PHP-FPM havuz dosyalarını kayıtlardan yeniden üretir; değişen hesabın FPM'i kesintisiz yeniden yüklenir
func syncFPMConfs(ctx context.Context) {
	states, err := allStates()
	if err != nil {
		return
	}
	for _, s := range states {
		p := filepath.Join(fpmConfDir, s.Username, "php-fpm.conf")
		want := renderFPMConf(s)
		if !fileDiffers(p, want) {
			continue
		}
		if err := writeFileAtomic(p, []byte(want), 0o644); err != nil {
			log.Printf("FPM yapılandırması %s: %v", s.Username, err)
			continue
		}
		if s.Status == "active" {
			_ = systemctl(ctx, "reload", "nonepanel-fpm@"+s.Username+".service")
		}
	}
}
