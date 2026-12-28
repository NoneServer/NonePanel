package ops

// Hazır uygulama kurulumu (karar #149): WordPress, WooCommerce, OpenCart, PrestaShop, Joomla, Drupal, Laravel,
// Nextcloud, phpBB.
//
//   - Sürüm ve paket her zaman resmi kaynaktan: WordPress.org API, GitHub sürümleri (özet: GitHub'ın sha256
//     özeti), download.nextcloud.com / download.phpbb.com (.sha256 dosyası), Packagist (Composer kilit özetleri).
//     Arşiv root tarafından indirilir, özeti tutmazsa kurulum başlamaz (/var/cache/nonepanel/webapps).
//   - Kurulum, güncelleme ve tüm dosya işlemleri hesabın kimliğiyle, Git yayınıyla aynı kafeste geçici birimde
//     çalışır (dosyalar hesabındır, kaynak sınırları geçerli, başka hesap görünmez).
//   - Veritabanını ve kullanıcısını NoneCore açar; parolası root'a ait /etc/nonepanel/webapps/<hesap>/<id>.json
//     dosyasında durur (güncelleme öncesi yedek için). Gizli değerler birime systemd kimlik bilgisi olarak geçer
//     (LoadCredential: root'a ait /run/nonepanel/webapps/<hesap>-<id>.env → yalnızca birimin okuyabildiği
//     $CREDENTIALS_DIRECTORY/np; birim bitince silinir): komut satırında ve systemd özelliklerinde görünmez.
//   - Güncellemeden önce site dosyaları ve veritabanı ~/.app-backups/<id> altına yedeklenir; adımlardan biri
//     başarısız olursa betik yedeği geri yükler.

import (
	"context"
	crand "crypto/rand"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"os"
	"path/filepath"
	"regexp"
	"slices"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/fm"
	"noneserver.com/nonecore/internal/validate"
)

const (
	waCacheDir  = "/var/cache/nonepanel-webapps" // herkese açık arşivler: kafesteki birim okuyabilmeli
	waSecretDir = "/etc/nonepanel/webapps"
	waRunDir    = "/run/nonepanel/webapps"
	waMax       = 20
	waUnitPfx   = "nonepanel-webapp-"
	waTTL       = 6 * time.Hour
)

// WebApp hesaba kurulmuş hazır uygulama
type WebApp struct {
	ID        string    `json:"id"`
	App       string    `json:"app"`
	Host      string    `json:"host"`
	Path      string    `json:"path,omitempty"` // alt klasör ("" = alan adının kökü)
	Dir       string    `json:"dir"`            // home'a göre kurulum klasörü
	DataDir   string    `json:"data_dir,omitempty"`
	DB        string    `json:"db"`
	DBUser    string    `json:"db_user"`
	Version   string    `json:"version,omitempty"`
	Locale    string    `json:"locale"`
	Admin     string    `json:"admin,omitempty"`      // yönetici kullanıcı adı
	AdminPath string    `json:"admin_path,omitempty"` // yönetim paneli yolu (kuruluma göre)
	OldRoot   string    `json:"old_root,omitempty"`   // kendi kökü olan uygulamalar: alan adının önceki klasörü
	Status    string    `json:"status"`               // installing | ready | failed
	Action    string    `json:"action,omitempty"`     // sürmekte olan iş: install | update
	Unit      string    `json:"unit,omitempty"`
	Target    string    `json:"target,omitempty"` // iş başladığında hedeflenen sürüm
	LastError string    `json:"last_error,omitempty"`
	CreatedAt time.Time `json:"created_at"`
	UpdatedAt time.Time `json:"updated_at"`
}

type waDef struct {
	Key     string
	Title   string
	PHPMin  string
	Ext     []string
	Root    string // "public" / "web": kendi klasörü olan bir alan adı ister, alan adının kökü buraya taşınır
	Update  bool   // tek tıkla güncellenebilir
	Locale  bool   // Türkçe kurulabilir
	Admin   string // yönetim yolu (kuruluma göre)
	VerFile string
	VerRe   *regexp.Regexp
	Archive bool // arşivle kurulur (indirme + özet), değilse WP-CLI / Composer
	Files   int  // yaklaşık dosya sayısı (inode) — kurulumdan önce hesabın sınırına bakılır
	MB      int  // yaklaşık disk kullanımı (MB)
}

var waDefs = []waDef{
	{Key: "wordpress", Files: 6000, MB: 90, Title: "WordPress", PHPMin: "7.4", Ext: []string{"mysqli"}, Update: true, Locale: true, Admin: "wp-admin/",
		VerFile: "wp-includes/version.php", VerRe: regexp.MustCompile(`\$wp_version\s*=\s*'([^']+)'`)},
	{Key: "woocommerce", Files: 16000, MB: 220, Title: "WooCommerce", PHPMin: "7.4", Ext: []string{"mysqli", "curl", "gd", "mbstring", "xml"}, Update: true, Locale: true,
		Admin: "wp-admin/admin.php?page=wc-admin", VerFile: "wp-content/plugins/woocommerce/woocommerce.php", VerRe: regexp.MustCompile(`(?m)^\s*\*\s*Version:\s*(\S+)`)},
	{Key: "opencart", Files: 6000, MB: 130, Title: "OpenCart", PHPMin: "8.0", Ext: []string{"mysqli", "gd", "curl", "zip", "mbstring"}, Admin: "admin/", Archive: true,
		VerFile: "index.php", VerRe: regexp.MustCompile(`define\('VERSION',\s*'([^']+)'\)`)},
	{Key: "prestashop", Files: 32000, MB: 450, Title: "PrestaShop", PHPMin: "8.1", Ext: []string{"pdo_mysql", "gd", "intl", "zip", "curl", "mbstring", "dom", "simplexml", "fileinfo"}, Locale: true, Archive: true,
		VerFile: "src/Core/Version.php", VerRe: regexp.MustCompile(`const VERSION = '([^']+)'`)},
	{Key: "joomla", Files: 15000, MB: 160, Title: "Joomla", PHPMin: "8.3", Ext: []string{"mysqli", "json", "simplexml", "dom", "zlib", "gd", "zip"}, Update: true, Admin: "administrator/", Archive: true,
		VerFile: "libraries/src/Version.php"},
	{Key: "drupal", Files: 36000, MB: 260, Title: "Drupal", PHPMin: "8.3", Ext: []string{"pdo_mysql", "gd", "dom", "simplexml", "xml", "mbstring"}, Root: "web", Update: true, Locale: true, Admin: "user/login",
		VerFile: "web/core/lib/Drupal.php", VerRe: regexp.MustCompile(`const VERSION = '([^']+)'`)},
	{Key: "laravel", Files: 12000, MB: 130, Title: "Laravel", PHPMin: "8.2", Ext: []string{"pdo_mysql", "mbstring", "dom", "xml", "fileinfo", "tokenizer", "ctype"}, Root: "public",
		VerFile: "vendor/laravel/framework/src/Illuminate/Foundation/Application.php", VerRe: regexp.MustCompile(`const VERSION = '([^']+)'`)},
	{Key: "nextcloud", Files: 24000, MB: 750, Title: "Nextcloud", PHPMin: "8.2", Ext: []string{"pdo_mysql", "gd", "zip", "intl", "mbstring", "dom", "xml", "xmlreader", "xmlwriter", "simplexml", "curl", "posix", "fileinfo"},
		Update: true, Locale: true, Archive: true, VerFile: "version.php", VerRe: regexp.MustCompile(`\$OC_VersionString\s*=\s*'([^']+)'`)},
	{Key: "phpbb", Files: 6000, MB: 70, Title: "phpBB", PHPMin: "7.2", Ext: []string{"mysqli", "json", "xml", "mbstring"}, Update: true, Admin: "adm/", Archive: true,
		VerFile: "includes/constants.php", VerRe: regexp.MustCompile(`define\('PHPBB_VERSION',\s*'([^']+)'\)`)},
}

func waDefFor(key string) *waDef {
	for i := range waDefs {
		if waDefs[i].Key == key {
			return &waDefs[i]
		}
	}
	return nil
}

var (
	reWAPath   = regexp.MustCompile(`^[a-z0-9][a-z0-9_-]{0,39}(/[a-z0-9][a-z0-9_-]{0,39}){0,2}$`)
	reWAUser   = regexp.MustCompile(`^[A-Za-z0-9][A-Za-z0-9_.-]{2,31}$`)
	reWAMail   = regexp.MustCompile(`^[A-Za-z0-9._%+-]{1,64}@[A-Za-z0-9.-]{1,190}\.[A-Za-z]{2,24}$`)
	reWAID     = regexp.MustCompile(`^[a-f0-9]{8}$`)
	reWAVer    = regexp.MustCompile(`^v?[0-9]+(\.[0-9]+){0,3}([.-][A-Za-z0-9]+)?$`)
	rePHPMin   = regexp.MustCompile(`^[>=^~ ]*([0-9]+\.[0-9]+)`)
	reWAAdmin  = regexp.MustCompile(`^admin[a-f0-9]{10}/$`)
	reJoomlaV  = regexp.MustCompile(`(?m)const (MAJOR|MINOR|PATCH)_VERSION\s*=\s*(\d+);`)
	waReserved = map[string]bool{"admin": true, "administrator": true, "root": true}
)

func init() {
	register(Op{Name: "webapp.catalog", ReadOnly: true, Run: waCatalog})
	register(Op{Name: "webapp.list", ReadOnly: true, Run: waList})
	register(Op{Name: "webapp.install", Run: waInstall})
	register(Op{Name: "webapp.update", Run: waUpdate})
	register(Op{Name: "webapp.remove", Run: waRemove})
	register(Op{Name: "webapp.log", ReadOnly: true, Run: waLog})
}

// ------------------------------------------------------------------ en son sürümler (resmi kaynaklar)

type waRelease struct {
	Version string    `json:"version"`
	URL     string    `json:"url,omitempty"`
	SHA256  string    `json:"sha256,omitempty"`
	PHPMin  string    `json:"php_min,omitempty"`
	At      time.Time `json:"at"`
	Err     string    `json:"err,omitempty"`
}

var (
	waRelMu   sync.Mutex
	waRels    = map[string]waRelease{}
	waRelBusy bool
	waHTTP    = &http.Client{Timeout: 30 * time.Second}
)

func waGet(ctx context.Context, url string, limit int64) ([]byte, error) {
	req, err := http.NewRequestWithContext(ctx, "GET", url, nil)
	if err != nil {
		return nil, err
	}
	req.Header.Set("User-Agent", "NonePanel/"+Version+" (curl-compatible)") // download.phpbb.com yalnızca curl/wget benzeri istemcilere yanıt veriyor
	if strings.HasPrefix(url, "https://api.github.com/") {
		req.Header.Set("Accept", "application/vnd.github+json")
		if t := os.Getenv("NP_GITHUB_TOKEN"); t != "" { // yalnızca site bilgisi üretimi (GitHub Actions); sunucularda tanımlı değil
			req.Header.Set("Authorization", "Bearer "+t)
		}
	}
	resp, err := waHTTP.Do(req)
	if err != nil {
		return nil, err
	}
	defer resp.Body.Close()
	if resp.StatusCode != 200 {
		return nil, errf("%s: HTTP %d", url, resp.StatusCode)
	}
	b, err := io.ReadAll(io.LimitReader(resp.Body, limit+1))
	if err != nil {
		return nil, err
	}
	if int64(len(b)) > limit {
		return nil, errf("%s: yanıt çok büyük", url)
	}
	return b, nil
}

// waGitHub deponun en son kararlı sürümü ve adı kalıba uyan arşivi (GitHub'ın sha256 özetiyle)
func waGitHub(ctx context.Context, repo string, asset *regexp.Regexp) (waRelease, error) {
	b, err := waGet(ctx, "https://api.github.com/repos/"+repo+"/releases/latest", 4<<20)
	if err != nil {
		return waRelease{}, err
	}
	var r struct {
		Tag    string `json:"tag_name"`
		Assets []struct {
			Name   string `json:"name"`
			URL    string `json:"browser_download_url"`
			Digest string `json:"digest"`
		} `json:"assets"`
	}
	if err := json.Unmarshal(b, &r); err != nil {
		return waRelease{}, err
	}
	out := waRelease{Version: strings.TrimPrefix(r.Tag, "v")}
	if asset == nil {
		return out, nil
	}
	for _, a := range r.Assets {
		if asset.MatchString(a.Name) {
			out.URL = a.URL
			out.SHA256 = strings.TrimPrefix(a.Digest, "sha256:")
			return out, nil
		}
	}
	return waRelease{}, errf("%s %s sürümünde kurulum arşivi bulunamadı", repo, r.Tag)
}

// waGitHubAny kurulum arşivi (özetli) olan en yeni kararlı sürüm
func waGitHubAny(ctx context.Context, repo string, asset *regexp.Regexp) (waRelease, error) {
	b, err := waGet(ctx, "https://api.github.com/repos/"+repo+"/releases?per_page=40", 16<<20)
	if err != nil {
		return waRelease{}, err
	}
	var rs []struct {
		Tag    string `json:"tag_name"`
		Pre    bool   `json:"prerelease"`
		Draft  bool   `json:"draft"`
		Assets []struct {
			Name   string `json:"name"`
			URL    string `json:"browser_download_url"`
			Digest string `json:"digest"`
		} `json:"assets"`
	}
	if err := json.Unmarshal(b, &rs); err != nil {
		return waRelease{}, err
	}
	best := waRelease{}
	for _, r := range rs {
		if r.Pre || r.Draft {
			continue
		}
		v := strings.TrimPrefix(r.Tag, "v")
		for _, a := range r.Assets {
			if asset.MatchString(a.Name) && strings.HasPrefix(a.Digest, "sha256:") && (best.Version == "" || waVerLess(best.Version, v)) {
				best = waRelease{Version: v, URL: a.URL, SHA256: strings.TrimPrefix(a.Digest, "sha256:")}
			}
		}
	}
	if best.Version == "" {
		return best, errf("%s: kararlı sürüm bulunamadı", repo)
	}
	return best, nil
}

func waSumFile(ctx context.Context, url string) (string, error) {
	b, err := waGet(ctx, url, 4096)
	if err != nil {
		return "", err
	}
	f := strings.Fields(string(b))
	if len(f) == 0 || len(f[0]) != 64 {
		return "", errf("%s: özet okunamadı", url)
	}
	return strings.ToLower(f[0]), nil
}

// waPackagist paketin en son kararlı sürümü ve istediği en düşük PHP (">=8.3.0", "^8.3" → "8.3")
func waPackagist(ctx context.Context, pkg string) (string, string, error) {
	b, err := waGet(ctx, "https://repo.packagist.org/p2/"+pkg+".json", 32<<20)
	if err != nil {
		return "", "", err
	}
	var r struct {
		Packages map[string][]struct {
			Version string            `json:"version"`
			Require map[string]string `json:"require"`
		} `json:"packages"`
	}
	if err := json.Unmarshal(b, &r); err != nil {
		return "", "", err
	}
	php := ""
	for _, v := range r.Packages[pkg] {
		// p2 biçimi sıkıştırılmıştır: değişmeyen alanlar önceki sürümden devralınır
		if c, ok := v.Require["php"]; ok {
			php = c
		}
		if reWAVer.MatchString(v.Version) && !strings.ContainsAny(v.Version, "-") {
			if m := rePHPMin.FindStringSubmatch(php); m != nil {
				php = m[1]
			} else {
				php = ""
			}
			return strings.TrimPrefix(v.Version, "v"), php, nil
		}
	}
	return "", "", errf("%s: kararlı sürüm bulunamadı", pkg)
}

// waPackagistFor paketin, verilen PHP sürümüyle kurulabilen en yeni kararlı sürümü ve en az PHP'si
func waPackagistFor(ctx context.Context, pkg, php string) (string, string, error) {
	b, err := waGet(ctx, "https://repo.packagist.org/p2/"+pkg+".json", 32<<20)
	if err != nil {
		return "", "", err
	}
	var r struct {
		Packages map[string][]struct {
			Version string            `json:"version"`
			Require map[string]string `json:"require"`
		} `json:"packages"`
	}
	if err := json.Unmarshal(b, &r); err != nil {
		return "", "", err
	}
	req := ""
	for _, v := range r.Packages[pkg] {
		if c, ok := v.Require["php"]; ok {
			req = c
		}
		if !reWAVer.MatchString(v.Version) || strings.ContainsAny(v.Version, "-") {
			continue
		}
		min := ""
		if m := rePHPMin.FindStringSubmatch(req); m != nil {
			min = m[1]
		}
		if min == "" || !versionLess(php, min) {
			return strings.TrimPrefix(v.Version, "v"), min, nil
		}
	}
	return "", "", errf("%s: PHP %s ile kurulabilen kararlı sürüm yok", pkg, php)
}

var (
	waCompatMu    sync.Mutex
	waCompatCache = map[string]waRelease{}
)

// waCompat en yeni sürüm hesabın PHP'sinden daha yenisini istiyorsa (Drupal 12 → PHP 8.5 gibi) Composer ile
// kurulan uygulamalarda o PHP'yle çalışan en yeni sürüme düşer; olmazsa en yeni sürümü olduğu gibi döner
func waCompat(ctx context.Context, d waDef, rel waRelease, php string) waRelease {
	if (d.Key != "drupal" && d.Key != "laravel") || rel.Version == "" || php == "" || !versionLess(php, waPHPMin(d, rel)) {
		return rel
	}
	k := d.Key + "|" + php
	waCompatMu.Lock()
	c, ok := waCompatCache[k]
	waCompatMu.Unlock()
	if ok && time.Since(c.At) < 6*time.Hour {
		if c.Version == "" {
			return rel
		}
		return c
	}
	pkg := map[string]string{"drupal": "drupal/core", "laravel": "laravel/laravel"}[d.Key]
	cctx, cancel := context.WithTimeout(ctx, 30*time.Second)
	defer cancel()
	v, min, err := waPackagistFor(cctx, pkg, php)
	c = waRelease{At: time.Now()}
	if err == nil && waVerLess(v, rel.Version) {
		c.Version, c.PHPMin = v, min
	}
	waCompatMu.Lock()
	waCompatCache[k] = c
	waCompatMu.Unlock()
	if c.Version == "" {
		return rel
	}
	return c
}

func waResolve(ctx context.Context, key string) (waRelease, error) {
	var r waRelease
	var err error
	switch key {
	case "wordpress":
		var b []byte
		if b, err = waGet(ctx, "https://api.wordpress.org/core/version-check/1.7/", 1<<20); err == nil {
			var v struct {
				Offers []struct {
					Current string `json:"current"`
					PHP     string `json:"php_version"`
				} `json:"offers"`
			}
			if err = json.Unmarshal(b, &v); err == nil {
				if len(v.Offers) == 0 {
					err = errf("WordPress sürümü okunamadı")
				} else {
					r = waRelease{Version: v.Offers[0].Current, PHPMin: v.Offers[0].PHP}
				}
			}
		}
	case "woocommerce":
		var b []byte
		if b, err = waGet(ctx, "https://api.wordpress.org/plugins/info/1.0/woocommerce.json", 8<<20); err == nil {
			var v struct {
				Version string `json:"version"`
			}
			if err = json.Unmarshal(b, &v); err == nil {
				r = waRelease{Version: v.Version}
			}
		}
	case "opencart":
		r, err = waGitHub(ctx, "opencart/opencart", regexp.MustCompile(`^opencart-[0-9.]+\.zip$`))
	case "prestashop":
		// PrestaShop 9 yalnızca prestashop.com'dan, özet yayımlanmadan dağıtılıyor; doğrulanabilir son sürüm
		// GitHub'daki bakımı süren 8.2 dalı (sha256 özetli)
		r, err = waGitHubAny(ctx, "PrestaShop/PrestaShop", regexp.MustCompile(`^prestashop_[0-9.]+\.zip$`))
	case "joomla":
		r, err = waGitHub(ctx, "joomla/joomla-cms", regexp.MustCompile(`^Joomla_[0-9.]+-Stable-Full_Package\.zip$`))
	case "drupal":
		var v, php string
		if v, _, err = waPackagist(ctx, "drupal/recommended-project"); err == nil {
			r = waRelease{Version: v}
			if _, php, err = waPackagist(ctx, "drupal/core"); err == nil {
				r.PHPMin = php
			}
		}
	case "laravel":
		var v, php string
		if v, php, err = waPackagist(ctx, "laravel/laravel"); err == nil {
			r = waRelease{Version: v, PHPMin: php}
		}
	case "nextcloud":
		if r, err = waGitHub(ctx, "nextcloud/server", nil); err == nil {
			r.URL = "https://download.nextcloud.com/server/releases/nextcloud-" + r.Version + ".zip"
			r.SHA256, err = waSumFile(ctx, r.URL+".sha256")
		}
	case "phpbb":
		var b []byte
		if b, err = waGet(ctx, "https://version.phpbb.com/phpbb/versions.json", 1<<20); err == nil {
			var v struct {
				Stable map[string]struct {
					Current string `json:"current"`
				} `json:"stable"`
			}
			if err = json.Unmarshal(b, &v); err == nil {
				best := ""
				for _, x := range v.Stable {
					if best == "" || waVerLess(best, x.Current) {
						best = x.Current
					}
				}
				if best == "" {
					err = errf("phpBB sürümü okunamadı")
				} else {
					mm := strings.Join(strings.Split(best, ".")[:2], ".")
					r = waRelease{Version: best, URL: "https://download.phpbb.com/pub/release/" + mm + "/" + best + "/phpBB-" + best + ".zip"}
					r.SHA256, err = waSumFile(ctx, r.URL+".sha256")
				}
			}
		}
	default:
		err = errf("bilinmeyen uygulama: %s", key)
	}
	if err == nil && !reWAVer.MatchString(r.Version) {
		err = errf("%s: beklenmeyen sürüm biçimi: %q", key, r.Version)
	}
	if err == nil && r.URL != "" && !strings.HasPrefix(r.URL, "https://") {
		err = errf("%s: arşiv adresi https değil", key)
	}
	return r, err
}

// waLatest önbellekteki en son sürüm; fresh=true ise eskiyse hemen yeniler (kurulum, güncelleme)
func waLatest(ctx context.Context, key string, fresh bool) (waRelease, error) {
	waRelMu.Lock()
	r, ok := waRels[key]
	waRelMu.Unlock()
	if ok && r.Err == "" && time.Since(r.At) < waTTL && (!fresh || time.Since(r.At) < 10*time.Minute) {
		return r, nil
	}
	if !fresh {
		return r, nil
	}
	c, cancel := context.WithTimeout(ctx, 40*time.Second)
	defer cancel()
	nr, err := waResolve(c, key)
	nr.At = time.Now()
	if err != nil {
		nr.Err = err.Error()
	}
	waRelMu.Lock()
	if err == nil || !ok {
		waRels[key] = nr
	}
	waRelMu.Unlock()
	return nr, err
}

// waRefreshAll eskimiş sürüm bilgilerini arka planda yeniler (listeyi bekletmez)
func waRefreshAll() {
	waRelMu.Lock()
	if waRelBusy {
		waRelMu.Unlock()
		return
	}
	stale := false
	for _, d := range waDefs {
		if r, ok := waRels[d.Key]; !ok || time.Since(r.At) > waTTL || (r.Err != "" && time.Since(r.At) > 15*time.Minute) {
			stale = true
		}
	}
	if !stale {
		waRelMu.Unlock()
		return
	}
	waRelBusy = true
	waRelMu.Unlock()
	go func() {
		defer func() { waRelMu.Lock(); waRelBusy = false; waRelMu.Unlock() }()
		var wg sync.WaitGroup
		for _, d := range waDefs {
			wg.Add(1)
			go func(k string) {
				defer wg.Done()
				c, cancel := context.WithTimeout(context.Background(), 40*time.Second)
				defer cancel()
				nr, err := waResolve(c, k)
				nr.At = time.Now()
				if err != nil {
					nr.Err = err.Error()
				}
				waRelMu.Lock()
				if old, ok := waRels[k]; err == nil || !ok || old.Version == "" {
					waRels[k] = nr
				} else {
					old.At, old.Err = nr.At, nr.Err
					waRels[k] = old
				}
				waRelMu.Unlock()
			}(d.Key)
		}
		wg.Wait()
	}()
}

func waVerLess(a, b string) bool {
	pa := strings.FieldsFunc(strings.TrimPrefix(a, "v"), func(r rune) bool { return r == '.' || r == '-' })
	pb := strings.FieldsFunc(strings.TrimPrefix(b, "v"), func(r rune) bool { return r == '.' || r == '-' })
	for i := 0; i < max(len(pa), len(pb)); i++ {
		var x, y int
		if i < len(pa) {
			x, _ = strconv.Atoi(pa[i])
		}
		if i < len(pb) {
			y, _ = strconv.Atoi(pb[i])
		}
		if x != y {
			return x < y
		}
	}
	return false
}

// waFetch arşivi indirir ve özetini doğrular (root; önbellekte doğrulanmış kopya varsa onu kullanır)
func waFetch(ctx context.Context, key string, r waRelease, logf func(string, ...any)) (string, error) {
	if err := os.MkdirAll(waCacheDir, 0o755); err != nil {
		return "", err
	}
	_ = os.Chmod(waCacheDir, 0o755)
	dst := filepath.Join(waCacheDir, key+"-"+r.Version+".zip")
	if b, err := os.ReadFile(dst + ".sha256"); err == nil && fileSHA256(dst) == strings.TrimSpace(string(b)) && (r.SHA256 == "" || strings.EqualFold(r.SHA256, strings.TrimSpace(string(b)))) {
		logf("arşiv önbellekte, özeti doğrulandı")
		_ = os.Chmod(dst, 0o644)
		return dst, nil
	}
	// eski sürümlerin arşivleri silinir (her uygulamadan yalnızca son indirilen kalır)
	if old, _ := filepath.Glob(filepath.Join(waCacheDir, key+"-*.zip*")); len(old) > 0 {
		for _, f := range old {
			_ = os.Remove(f)
		}
	}
	logf("indiriliyor: %s", r.URL)
	c, cancel := context.WithTimeout(ctx, 20*time.Minute)
	defer cancel()
	req, err := http.NewRequestWithContext(c, "GET", r.URL, nil)
	if err != nil {
		return "", err
	}
	req.Header.Set("User-Agent", "NonePanel/"+Version+" (curl-compatible)") // download.phpbb.com yalnızca curl/wget benzeri istemcilere yanıt veriyor
	resp, err := (&http.Client{}).Do(req)
	if err != nil {
		return "", err
	}
	defer resp.Body.Close()
	if resp.StatusCode != 200 {
		return "", errf("%s: HTTP %d", r.URL, resp.StatusCode)
	}
	tmp := dst + ".part"
	f, err := os.OpenFile(tmp, os.O_CREATE|os.O_TRUNC|os.O_WRONLY, 0o644)
	if err != nil {
		return "", err
	}
	h := sha256.New()
	n, err := io.Copy(io.MultiWriter(f, h), io.LimitReader(resp.Body, 1<<30))
	f.Close()
	if err != nil {
		os.Remove(tmp)
		return "", err
	}
	sum := hex.EncodeToString(h.Sum(nil))
	if r.SHA256 == "" {
		os.Remove(tmp)
		return "", errf("%s için yayımlanmış bir özet (sha256) yok; doğrulanamayan paket kurulmaz", key)
	}
	if !strings.EqualFold(sum, r.SHA256) {
		os.Remove(tmp)
		return "", errf("indirilen arşivin özeti tutmuyor (beklenen %s, gelen %s); kurulmadı", r.SHA256, sum)
	}
	_ = os.Chmod(tmp, 0o644) // NoneCore'un umask'ı 077: kafesteki birim (hesap kullanıcısı) okuyabilmeli
	if err := os.Rename(tmp, dst); err != nil {
		return "", err
	}
	_ = os.WriteFile(dst+".sha256", []byte(sum+"\n"), 0o644)
	_ = os.Chmod(dst+".sha256", 0o644)
	logf("indirildi (%.1f MB), sha256 özeti doğrulandı", float64(n)/(1<<20))
	return dst, nil
}

func fileSHA256(p string) string {
	f, err := os.Open(p)
	if err != nil {
		return ""
	}
	defer f.Close()
	h := sha256.New()
	if _, err := io.Copy(h, f); err != nil {
		return ""
	}
	return hex.EncodeToString(h.Sum(nil))
}

// ------------------------------------------------------------------ hesap durumu ve yardımcılar

func (s AccountState) webappByID(id string) (int, *WebApp) {
	for i := range s.WebApps {
		if s.WebApps[i].ID == id {
			return i, &s.WebApps[i]
		}
	}
	return -1, nil
}

func waSecretPath(u, id string) string { return filepath.Join(waSecretDir, u, id+".json") }

type waSecret struct {
	DBPass string `json:"db_pass"`
}

func waSaveSecret(u, id string, sec waSecret) error {
	if err := os.MkdirAll(filepath.Join(waSecretDir, u), 0o700); err != nil {
		return err
	}
	_ = os.Chmod(waSecretDir, 0o700)
	b, _ := json.Marshal(sec)
	return writeFileAtomic(waSecretPath(u, id), b, 0o600)
}

func waLoadSecret(u, id string) (waSecret, error) {
	var sec waSecret
	b, err := os.ReadFile(waSecretPath(u, id))
	if err != nil {
		return sec, err
	}
	return sec, json.Unmarshal(b, &sec)
}

// waPurge hesap silinirken (dosyalar ve veritabanları zaten gidiyor)
func waPurge(u string) {
	_ = os.RemoveAll(filepath.Join(waSecretDir, u))
	if fs, _ := filepath.Glob(filepath.Join(waRunDir, u+"-*.env")); len(fs) > 0 {
		for _, f := range fs {
			_ = os.Remove(f)
		}
	}
}

// waSite alan adının sitesi ve home'a göre kök klasörü
func waSite(s AccountState, host string) (site, string, bool) {
	home := filepath.Join(homeRoot, s.Username)
	for _, st := range s.sites() {
		if st.Host == host {
			rel, _ := filepath.Rel(home, st.Root)
			return st, rel, true
		}
	}
	return site{}, "", false
}

func waHasSSL(st site) bool {
	return st.SSL != nil && time.Now().Before(st.SSL.NotAfter)
}

func waURL(s AccountState, w WebApp) string {
	st, _, ok := waSite(s, w.Host)
	scheme := "http://"
	if ok && waHasSSL(st) {
		scheme = "https://"
	}
	u := scheme + w.Host
	if w.Path != "" {
		u += "/" + w.Path
	}
	return u
}

// waModules hesabın PHP sürümünde (hesapta kapatılan eklentiler hariç) yüklü eklentiler
func waModules(ctx context.Context, s AccountState) map[string]bool {
	out := map[string]bool{}
	o := execx.IO{}
	if len(s.PHPOff) > 0 {
		o.Env = []string{"PHP_INI_SCAN_DIR=" + phpScanDir(s.Username)}
	}
	if r, err := execx.RunIO(ctx, 20*time.Second, o, phpCLI(s.PHP), "-m"); err == nil {
		for _, l := range strings.Split(r.Stdout, "\n") {
			if l = strings.TrimSpace(l); l != "" && l[0] != '[' {
				out[strings.ToLower(l)] = true
			}
		}
	}
	return out
}

// waRoom hesabın disk ve dosya sayısı sınırında uygulamaya yer var mı
func waRoom(ctx context.Context, s AccountState, d waDef) *Error {
	used, ok := quotaUsage(ctx)[s.UID]
	if !ok {
		return nil
	}
	if lim := s.Limits.Inodes; lim > 0 && used[1]+int64(d.Files) > int64(lim) {
		return Errf("limit", "%s yaklaşık %d dosya içerir; hesabın dosya sayısı sınırında %d yer kaldı (sınır %d). Paketin dosya sayısı sınırını artır ya da yer aç.",
			d.Title, d.Files, max(int64(lim)-used[1], 0), lim)
	}
	if lim := s.Limits.DiskMB; lim > 0 && used[0]/1024+int64(d.MB) > int64(lim) {
		return Errf("limit", "%s yaklaşık %d MB yer kaplar; hesabın disk kotasında %d MB yer kaldı.", d.Title, d.MB, max(int64(lim)-used[0]/1024, 0))
	}
	return nil
}

func waMissing(d waDef, mods map[string]bool) []string {
	miss := []string{}
	for _, e := range d.Ext {
		if !mods[e] {
			miss = append(miss, e)
		}
	}
	return miss
}

func waPHPMin(d waDef, rel waRelease) string {
	if rel.PHPMin != "" && waVerLess(d.PHPMin, rel.PHPMin) {
		return rel.PHPMin
	}
	return d.PHPMin
}

// waReadVersion kurulu sürümü uygulamanın kendi dosyasından okur (hesabın kimliğiyle, bağlantı izlenmez)
func waReadVersion(ctx context.Context, s AccountState, w WebApp) string {
	d := waDefFor(w.App)
	if d == nil {
		return ""
	}
	raw, e := runFM(ctx, s, fm.Request{Op: "read", Path: w.Dir + "/" + d.VerFile}, nil, nil, 15*time.Second)
	if e != nil {
		return ""
	}
	var r struct {
		Content string `json:"content"`
	}
	if json.Unmarshal(raw, &r) != nil {
		return ""
	}
	if w.App == "joomla" {
		v := map[string]string{}
		for _, m := range reJoomlaV.FindAllStringSubmatch(r.Content, -1) {
			v[m[1]] = m[2]
		}
		if v["MAJOR"] == "" {
			return ""
		}
		return v["MAJOR"] + "." + v["MINOR"] + "." + v["PATCH"]
	}
	if m := d.VerRe.FindStringSubmatch(r.Content); m != nil && reWAVer.MatchString(m[1]) {
		return strings.TrimPrefix(m[1], "v")
	}
	return ""
}

func waGenPass(n int) string {
	const abc = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789" // 56 harf: bayt%56 sapması önemsiz
	b := make([]byte, n)
	_, _ = crand.Read(b)
	for i := range b {
		b[i] = abc[int(b[i])%len(abc)]
	}
	return string(b)
}

func waEnvLine(k, v string) string { return k + "=" + shellQuoteWA(v) + "\n" }

func shellQuoteWA(s string) string { return "'" + strings.ReplaceAll(s, "'", `'\''`) + "'" }

// waWriteEnv birime giden gizli değerleri root'a ait 0600 bir dosyaya yazar; birim onu kimlik bilgisi olarak okur
func waWriteEnv(s AccountState, id string, kv [][2]string) (string, error) {
	if err := os.MkdirAll(waRunDir, 0o700); err != nil {
		return "", err
	}
	_ = os.Chmod(waRunDir, 0o700)
	p := filepath.Join(waRunDir, s.Username+"-"+id+".env")
	var b strings.Builder
	for _, x := range kv {
		b.WriteString(waEnvLine(x[0], x[1]))
	}
	_ = os.Remove(p)
	f, err := os.OpenFile(p, os.O_CREATE|os.O_EXCL|os.O_WRONLY, 0o600)
	if err != nil {
		return "", err
	}
	if _, err := f.WriteString(b.String()); err != nil {
		f.Close()
		return "", err
	}
	return p, f.Close()
}

// waUserDir home'un kökünde hesaba ait bir klasör açar (home root'a aittir; hesap orada klasör açamaz)
func waUserDir(ctx context.Context, s AccountState, name string, mode os.FileMode) error {
	p := filepath.Join(homeRoot, s.Username, name)
	fi, err := os.Lstat(p)
	switch {
	case err == nil:
		if fi.Mode()&os.ModeSymlink != 0 || !fi.IsDir() {
			return errf("~/%s klasör değil", name)
		}
	case os.IsNotExist(err):
		if err := os.Mkdir(p, mode); err != nil {
			return err
		}
		if err := os.Chown(p, s.UID, s.GID); err != nil {
			return err
		}
		_ = run(ctx, "/usr/sbin/restorecon", "-F", p)
	default:
		return err
	}
	return os.Chmod(p, mode)
}

// waStart işi kafeste başlatır
func waStart(ctx context.Context, s AccountState, w *WebApp, action string, env string) error {
	if err := waUserDir(ctx, s, ".app-backups", 0o700); err != nil {
		return err
	}
	if w.DataDir != "" && action == "install" {
		if err := waUserDir(ctx, s, w.DataDir, 0o770); err != nil {
			return err
		}
	}
	unit := fmt.Sprintf("%s%s-%s-%d", waUnitPfx, s.Username, w.ID, time.Now().Unix())
	home := filepath.Join(homeRoot, s.Username)
	args := gitSandbox(s, unit, home)
	args = append(args, "--no-block", "--property=RuntimeMaxSec=3600", "--property=ProtectProc=invisible",
		"--setenv=COMPOSER_NO_AUDIT=1",
		"--property=LoadCredential=np:"+env, "--property=ExecStopPost=+/bin/rm -f "+env)
	if len(s.PHPOff) > 0 {
		args = append(args, "--setenv=PHP_INI_SCAN_DIR="+phpScanDir(s.Username))
	}
	args = append(args, "--", "/bin/sh", "-c", waScript, "sh", action)
	r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemd-run", args...)
	if err != nil || r.ExitCode != 0 {
		_ = os.Remove(env)
		return errf("iş başlatılamadı: %s", firstLine(r.Stderr))
	}
	w.Unit, w.Action, w.UpdatedAt = unit, action, time.Now().UTC()
	return nil
}

// bekleme aşaması (indirme) günlüğü: birim başlamadan önceki satırlar
var (
	waPreMu  sync.Mutex
	waPre    = map[string][]string{}  // hesap/id → satırlar
	waActive = map[string]bool{}      // arka planda hazırlanan işler
	waVerAt  = map[string]time.Time{} // kurulu sürümün son okunduğu an
)

func waPreLog(key, line string) {
	waPreMu.Lock()
	defer waPreMu.Unlock()
	waPre[key] = append(waPre[key], "== "+line)
	if len(waPre[key]) > 50 {
		waPre[key] = waPre[key][len(waPre[key])-50:]
	}
}

// ------------------------------------------------------------------ kafesteki betik

// waScript: $1 = install | update; değişkenler $CREDENTIALS_DIRECTORY/np. "NP-…" satırları panelde gösterilmez.
const waScript = `set -eu
set -a
. "$CREDENTIALS_DIRECTORY/np"
set +a
ACTION="$1"
umask 0022
REL="$(printf '%s' "$DIR" | sed "s|^$HOME/||")"
export WP_CLI_CACHE_DIR="$HOME/tmp/.wp-cli-cache" WP_CLI_CONFIG_PATH=/dev/null
export PATH="$(dirname "$PHP"):/usr/bin:/bin" MYSQL_PWD="$DBP"
say() { if [ "$NPL" = en ]; then printf '== %s\n' "$2"; else printf '== %s\n' "$1"; fi; }
# Drush'ın PHP giriş dosyası sürüme göre değişir (12: drush.php, 13–14: drush). Drush 15 "drush"u kaldırıp "dr"ye
# geçti; kurulum bu yüzden ^13 || ^14 ister. vendor/bin vekili kabuk betiği olabilir, PHP dosyası doğrudan çağrılır
drush_bin() { if [ -f vendor/drush/drush/drush.php ]; then echo vendor/drush/drush/drush.php; else echo vendor/drush/drush/drush; fi; }
die() { if [ "$NPL" = en ]; then printf 'ERROR: %s\n' "$2"; else printf 'HATA: %s\n' "$1"; fi; exit 3; }
PHPX="$PHP -d memory_limit=1024M -d max_execution_time=0 -d display_errors=stderr"
WP="$PHPX $WPCLI --path=$DIR --no-color"
COMPOSER="$PHPX /usr/bin/composer --no-interaction --no-ansi"
T="$(mktemp -d)"
trap 'rm -rf "$T"' EXIT
yq() { printf "'%s'" "$(printf '%s' "$1" | sed "s/'/''/g")"; }
unpack() { # arşivi $T/x içine açar
  say "Arşiv açılıyor" "Extracting the archive"
  mkdir -p "$T/x"; unzip -q "$ARCHIVE" -d "$T/x"
}
copyin() { cp -Rp "$1/." "$DIR/"; } # -a değil: SELinux etiketi /tmp'den taşınmasın

ensure_empty() {
  if [ -d "$DIR" ]; then
    if [ -f "$DIR/index.html" ] && grep -qE "np-welcome|<title>Site hazır</title>" "$DIR/index.html"; then rm -f "$DIR/index.html"; fi
    if [ -n "$(ls -A "$DIR")" ]; then
      die "hedef klasör boş değil: ~/$REL (içindekileri taşı ya da başka bir klasör seç)" "the target folder isn't empty: ~/$REL (move its contents or choose another folder)"
    fi
  else
    mkdir -p "$DIR"
  fi
}

install_app() {
  case "$APP" in
  wordpress|woocommerce)
    LOC=en_US; [ "$LOCALE" = tr ] && LOC=tr_TR
    ensure_empty
    say "WordPress $WPVER indiriliyor (özetler WordPress.org'dan doğrulanır)" "Downloading WordPress $WPVER (checksums verified against WordPress.org)"
    $WP core download --version="$WPVER" --locale="$LOC"
    say "wp-config.php yazılıyor" "Writing wp-config.php"
    $WP config create --dbname="$DBN" --dbuser="$DBU" --dbpass="$DBP" --dbhost=localhost --locale="$LOC" --skip-check >/dev/null
    chmod 0600 "$DIR/wp-config.php"
    say "Kuruluyor" "Installing"
    $WP core install --url="$URL" --title="$TITLE" --admin_user="$AUSER" --admin_password="$APASS" --admin_email="$AMAIL" --skip-email
    if [ "$APP" = woocommerce ]; then
      say "WooCommerce kuruluyor" "Installing WooCommerce"
      $WP plugin install woocommerce --activate
      if [ "$LOCALE" = tr ]; then $WP language plugin install woocommerce tr_TR || true; fi
    fi
    ;;
  opencart)
    ensure_empty; unpack
    SRC="$(find "$T/x" -maxdepth 3 -type d -name upload | head -1)"
    [ -n "$SRC" ] || die "arşivde upload klasörü yok" "no upload folder in the archive"
    copyin "$SRC"
    cd "$DIR"
    cp config-dist.php config.php; cp admin/config-dist.php admin/config.php
    say "OpenCart kuruluyor" "Installing OpenCart"
    $PHPX install/cli_install.php install --username "$AUSER" --password "$APASS" --email "$AMAIL" --http_server "$URL/" \
      --db_driver mysqli --db_hostname localhost --db_username "$DBU" --db_password "$DBP" --db_database "$DBN" --db_port 3306 --db_prefix oc_ | tee "$T/oc.log"
    grep -q "DB_DATABASE', '$DBN'" config.php || die "OpenCart kurulumu tamamlanmadı (yukarıdaki çıktıya bak)" "the OpenCart installation didn't complete (see the output above)"
    rm -rf install
    chmod 0600 config.php admin/config.php
    ;;
  prestashop)
    ensure_empty; unpack
    if [ -f "$T/x/prestashop.zip" ]; then unzip -q "$T/x/prestashop.zip" -d "$DIR"; else copyin "$T/x"; fi
    cd "$DIR"
    L=en; C=us; FN=Site; LN=Admin
    if [ "$LOCALE" = tr ]; then L=tr; C=tr; LN=Yonetici; fi
    say "PrestaShop kuruluyor (birkaç dakika sürebilir)" "Installing PrestaShop (this can take a few minutes)"
    # PrestaShop'un kendi kurulumu zararsız PHP uyarıları basıyor (ör. "theme_name" on null); günlüğü kirletmesin
    $PHPX -d "error_reporting=E_ALL & ~E_WARNING & ~E_NOTICE & ~E_DEPRECATED & ~E_USER_DEPRECATED" install/index_cli.php --domain="$HOSTP" --base_uri="$BASE" --db_server=localhost --db_name="$DBN" --db_user="$DBU" --db_password="$DBP" \
      --prefix=ps_ --email="$AMAIL" --password="$APASS" --firstname="$FN" --lastname="$LN" --name="$TITLE" --language="$L" --country="$C" \
      --ssl="$SSL" --newsletter=0 --send_email=0
    rm -rf install
    ADM="admin$(od -An -N5 -tx1 /dev/urandom | tr -d ' \n')"
    for a in admin admin-dev; do if [ -d "$a" ]; then mv "$a" "$ADM"; echo "NP-ADMIN=$ADM/"; break; fi; done
    ;;
  joomla)
    ensure_empty; unpack; copyin "$T/x"
    cd "$DIR"
    say "Joomla kuruluyor" "Installing Joomla"
    $PHPX installation/joomla.php install --site-name="$TITLE" --admin-user="$AUSER" --admin-username="$AUSER" --admin-password="$APASS" \
      --admin-email="$AMAIL" --db-type=mysqli --db-host=localhost --db-user="$DBU" --db-pass="$DBP" --db-name="$DBN" --db-prefix=jos_ --db-encryption=0
    rm -rf installation
    if [ -f configuration.php ]; then chmod 0600 configuration.php; fi
    ;;
  drupal)
    if [ -e "$DIR" ] && [ -n "$(ls -A "$DIR" 2>/dev/null)" ]; then die "hedef klasör boş değil: ~/$REL" "the target folder isn't empty: ~/$REL"; fi
    # Drush (komut satırı kurulumu) yeni ana sürümü bazen geç destekler: uyumlu Drush yoksa bir önceki ana sürüm
    MAJ="$(printf '%s' "$VER" | cut -d. -f1)"
    for M in "$MAJ" "$((MAJ - 1))"; do
      say "Drupal $M indiriliyor (Composer)" "Downloading Drupal $M (Composer)"
      $COMPOSER create-project "drupal/recommended-project:^$M" "$DIR"
      cd "$DIR"
      say "Drush kuruluyor" "Installing Drush"
      if $COMPOSER require "drush/drush:^13 || ^14"; then break; fi
      cd "$HOME"; rm -rf "$DIR"
      if [ "$M" != "$MAJ" ]; then die "uyumlu Drush bulunamadı" "no compatible Drush found"; fi
      say "Drupal $M için henüz uyumlu Drush yok; Drupal $((MAJ - 1)) kurulacak" "There's no compatible Drush for Drupal $M yet; installing Drupal $((MAJ - 1))"
    done
    DL=""; if [ "$LOCALE" = tr ]; then DL="--locale=tr"; fi
    say "Drupal kuruluyor" "Installing Drupal"
    $PHPX "$(drush_bin)" site:install standard -y --db-url="mysql://$DBU:$DBP@localhost/$DBN" --account-name="$AUSER" --account-pass="$APASS" \
      --account-mail="$AMAIL" --site-mail="$AMAIL" --site-name="$TITLE" $DL
    chmod u+w web/sites/default web/sites/default/settings.php
    $PHPX -r '$h = preg_quote(getenv("HOSTP")); file_put_contents("web/sites/default/settings.php", "\n\$settings[\"trusted_host_patterns\"] = [\"^" . $h . "\$\", \"^www\\\\." . $h . "\$\"];\n", FILE_APPEND);'

    chmod 0440 web/sites/default/settings.php; chmod 0555 web/sites/default
    ;;
  laravel)
    if [ -e "$DIR" ] && [ -n "$(ls -A "$DIR" 2>/dev/null)" ]; then die "hedef klasör boş değil: ~/$REL" "the target folder isn't empty: ~/$REL"; fi
    say "Laravel indiriliyor (Composer)" "Downloading Laravel (Composer)"
    $COMPOSER create-project laravel/laravel "$DIR"
    cd "$DIR"
    say ".env ayarlanıyor" "Configuring .env"
    $PHPX -r '
      $f = ".env"; $s = file_get_contents($f);
      $set = ["APP_NAME" => getenv("TITLE"), "APP_ENV" => "production", "APP_DEBUG" => "false", "APP_URL" => getenv("URL"),
        "APP_LOCALE" => getenv("LOCALE") === "tr" ? "tr" : "en", "DB_CONNECTION" => "mysql", "DB_HOST" => "localhost", "DB_PORT" => "3306",
        "DB_DATABASE" => getenv("DBN"), "DB_USERNAME" => getenv("DBU"), "DB_PASSWORD" => getenv("DBP")];
      foreach ($set as $k => $v) {
        $v = "\"" . addcslashes($v, "\"\\$") . "\"";
        $s = preg_match("/^#?\s*$k=.*$/m", $s) ? preg_replace_callback("/^#?\s*$k=.*$/m", fn () => "$k=$v", $s, 1) : $s . "\n$k=$v";
      }
      file_put_contents($f, $s);'
    chmod 0600 .env
    say "Veritabanı tabloları oluşturuluyor" "Creating the database tables"
    $PHPX artisan migrate --force
    $PHPX artisan storage:link || true
    rm -f database/database.sqlite
    ;;
  nextcloud)
    ensure_empty; unpack; copyin "$T/x/nextcloud"
    cd "$DIR"
    [ -n "$(ls -A "$DATA")" ] && die "veri klasörü boş değil: $DATA" "the data folder isn't empty: $DATA"
    say "Nextcloud kuruluyor" "Installing Nextcloud"
    $PHPX occ maintenance:install --no-interaction --database=mysql --database-name="$DBN" --database-user="$DBU" --database-pass="$DBP" \
      --database-host=localhost --admin-user="$AUSER" --admin-pass="$APASS" --admin-email="$AMAIL" --data-dir="$DATA"
    $PHPX occ config:system:set trusted_domains 0 --value="$HOSTP"
    $PHPX occ config:system:set trusted_domains 1 --value="www.$HOSTP"
    $PHPX occ config:system:set overwrite.cli.url --value="$URL"
    if [ -n "$SUB" ]; then $PHPX occ config:system:set overwritewebroot --value="/$SUB"; fi
    if [ "$LOCALE" = tr ]; then
      $PHPX occ config:system:set default_language --value=tr
      $PHPX occ config:system:set default_locale --value=tr_TR
      $PHPX occ config:system:set default_phone_region --value=TR
    fi
    chmod 0600 config/config.php
    ;;
  phpbb)
    ensure_empty; unpack; copyin "$T/x/phpBB3"
    cd "$DIR"
    PORT=80; PROTO=http://; SEC=false
    if [ "$SSL" = 1 ]; then PORT=443; PROTO=https://; SEC=true; fi
    SP="/$SUB"; if [ -z "$SUB" ]; then SP=/; fi
    cat > "$T/install.yml" <<EOF
installer:
    admin:
        name: $(yq "$AUSER")
        password: $(yq "$APASS")
        email: $(yq "$AMAIL")
    board:
        lang: en
        name: $(yq "$TITLE")
        description: $(yq "$TITLE")
    database:
        dbms: mysqli
        dbhost: localhost
        dbport: ~
        dbuser: $(yq "$DBU")
        dbpasswd: $(yq "$DBP")
        dbname: $(yq "$DBN")
        table_prefix: phpbb_
    email:
        enabled: false
        smtp_delivery: false
    server:
        cookie_secure: $SEC
        server_protocol: $PROTO
        force_server_vars: false
        server_name: $(yq "$HOSTP")
        server_port: $PORT
        script_path: $(yq "$SP")
EOF
    say "phpBB kuruluyor" "Installing phpBB"
    $PHPX install/phpbbcli.php install "$T/install.yml"
    rm -rf install
    chmod 0600 config.php
    ;;
  *) die "bilinmeyen uygulama" "unknown application";;
  esac
}

backup() {
  B="$HOME/.app-backups/$ID"
  rm -rf "$B"; mkdir -p "$B"; chmod 0700 "$B"
  say "Yedek alınıyor: ~/.app-backups/$ID" "Taking a backup: ~/.app-backups/$ID"
  # alt klasörlerdeki diğer uygulamalar (EXCL) yedeğe girmez; geri dönüşte yerlerinde kalır
  set -- ; for n in $EXCL; do set -- "$@" "--exclude=$(basename "$DIR")/$n"; done
  tar -C "$(dirname "$DIR")" "$@" -czf "$B/files.tar.gz" "$(basename "$DIR")"
  mariadb-dump --single-transaction --no-tablespaces --routines -u"$DBU" "$DBN" | gzip > "$B/db.sql.gz"
}

restore() {
  B="$HOME/.app-backups/$ID"
  say "Güncelleme başarısız; yedekten geri dönülüyor" "The update failed; restoring the backup"
  # klasörün kendisi taşınamaz (alan adının kökü home'un kökünde olabilir, home root'a aittir): içi boşaltılır;
  # alt klasörlerdeki diğer uygulamalar (EXCL) yerinde kalır
  cd "$DIR"
  for f in * .[!.]* ..?*; do
    [ -e "$f" ] || [ -L "$f" ] || continue
    keep=0
    for n in $EXCL; do if [ "$f" = "$(printf '%s' "$n" | cut -d/ -f1)" ]; then keep=1; fi; done
    if [ "$keep" = 0 ]; then rm -rf "$f"; fi
  done
  cd "$HOME"
  tar -C "$(dirname "$DIR")" -xzf "$B/files.tar.gz"
  gunzip -c "$B/db.sql.gz" | mariadb -u"$DBU" "$DBN"
  say "Geri dönüldü; site güncelleme öncesindeki hâlinde" "Restored; the site is as it was before the update"
}

update_app() {
  cd "$DIR"
  case "$APP" in
  wordpress|woocommerce)
    say "WordPress güncelleniyor" "Updating WordPress"
    $WP core update --version="$WPVER"
    $WP core update-db
    $WP language core update || true
    if [ "$APP" = woocommerce ]; then
      say "WooCommerce güncelleniyor" "Updating WooCommerce"
      $WP plugin update woocommerce
      $WP wc update 2>/dev/null || true
      $WP language plugin update woocommerce || true
    fi
    ;;
  joomla)
    say "Joomla güncelleniyor" "Updating Joomla"
    $PHPX cli/joomla.php core:update
    ;;
  drupal)
    chmod u+w web/sites/default
    say "Drupal güncelleniyor (Composer)" "Updating Drupal (Composer)"
    $COMPOSER update "drupal/core-*" --with-all-dependencies
    $PHPX "$(drush_bin)" updatedb -y
    $PHPX "$(drush_bin)" cache:rebuild
    chmod 0555 web/sites/default
    ;;
  nextcloud)
    say "Nextcloud güncelleniyor" "Updating Nextcloud"
    $PHPX updater/updater.phar --no-interaction
    $PHPX occ maintenance:mode --off || true
    ;;
  phpbb)
    unpack
    N="$T/x/phpBB3"
    say "Dosyalar değiştiriliyor" "Replacing the files"
    for f in "$N"/* "$N"/.[!.]*; do
      [ -e "$f" ] || continue
      b="$(basename "$f")"
      case "$b" in config.php|files|images|store) continue;; esac
      if [ "$b" = ext ]; then rm -rf ext/phpbb; cp -Rp "$N/ext/phpbb" ext/; continue; fi
      rm -rf "$b"; cp -Rp "$f" "$b"
    done
    printf 'updater:\n    type: all\n' > "$T/update.yml"
    say "Veritabanı güncelleniyor" "Updating the database"
    $PHPX install/phpbbcli.php update "$T/update.yml"
    rm -rf install
    ;;
  *) die "bu uygulama tek tıkla güncellenmez" "this application can't be updated with one click";;
  esac
}

if [ "$ACTION" = install ]; then
  install_app
  say "Kurulum tamamlandı" "Installation complete"
else
  backup
  # "if ! ( … )" içinde set -e çalışmaz (POSIX): alt kabuk koşul dışında çalıştırılır, çıkış kodu sonra okunur
  set +e
  ( set -e; update_app )
  RC=$?
  set -e
  if [ "$RC" -ne 0 ]; then
    restore
    exit 5
  fi
  say "Güncelleme tamamlandı" "Update complete"
fi
`

// ------------------------------------------------------------------ nginx

// webappRules site gövdesine eklenecek uygulama kuralları (gizli dosya engelinden sonra, genel PHP konumundan önce)
func webappRules(s AccountState, host string) string {
	var b strings.Builder
	for _, w := range s.WebApps {
		if w.Host != host {
			continue
		}
		pre := "/"
		if w.Path != "" {
			pre = "/" + w.Path + "/"
		}
		q := regexp.QuoteMeta(strings.TrimSuffix(pre, "/"))
		fmt.Fprintf(&b, "    # %s (karar #149)\n", w.App)
		switch w.App {
		case "nextcloud":
			if w.Path == "" {
				b.WriteString("    location = /.well-known/carddav { return 301 /remote.php/dav/; }\n    location = /.well-known/caldav { return 301 /remote.php/dav/; }\n")
			}
			fmt.Fprintf(&b, "    location ~ ^%s/(?:build|tests|config|lib|3rdparty|templates|data)(?:$|/) { return 404; }\n", q)
			fmt.Fprintf(&b, "    location ~ ^%s/(?:autotest|occ|issue|indie|db_|console) { return 404; }\n", q)
			fmt.Fprintf(&b, "    location ~ ^%s/(?:index|remote|public|cron|core/ajax/update|status|ocs/v[12]|updater/.+|ocs-provider/.+|.+/richdocumentscode(?:_arm64)?/proxy)\\.php(?:$|/) {\n", q)
			fmt.Fprintf(&b, `        fastcgi_split_path_info ^(.+?\.php)(/.*)$;
        set $np_path_info $fastcgi_path_info;
        try_files $fastcgi_script_name =404;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
        fastcgi_param PATH_INFO $np_path_info;
        fastcgi_param HTTPS $https if_not_empty;
        fastcgi_param modHeadersAvailable true;
        fastcgi_pass unix:/run/nonepanel-fpm/%s/php.sock;
        fastcgi_read_timeout 300;
        fastcgi_request_buffering off;
    }
`, s.Username)
			if w.Path != "" {
				fmt.Fprintf(&b, "    location %s { try_files $uri $uri/ %sindex.php$request_uri; }\n", pre, pre)
			}
		case "phpbb":
			fmt.Fprintf(&b, "    location ~ ^%s/(?:config\\.php|common\\.php|cache|files|store|includes|vendor|phpbb(?!\\w+)|images/avatars/upload)(?:$|/) { deny all; }\n", q)
			if w.Path != "" {
				fmt.Fprintf(&b, "    location %s { try_files $uri $uri/ %sapp.php$is_args$args; }\n", pre, pre)
			}
		case "opencart":
			fmt.Fprintf(&b, "    location ~ ^%s/system/(?:storage|config)/ { deny all; }\n", q)
			if w.Path != "" {
				fmt.Fprintf(&b, "    location %s { try_files $uri $uri/ %sindex.php?$args; }\n", pre, pre)
			}
		case "prestashop":
			fmt.Fprintf(&b, "    location ~ ^%s/(?:app|bin|cache|config|download|docs|log|mails|src|translations|upload|var|vendor)/ { deny all; }\n", q)
			if w.Path != "" {
				fmt.Fprintf(&b, "    location %s { try_files $uri $uri/ %sindex.php?$args; }\n", pre, pre)
			}
		case "laravel", "drupal":
			// kökü public/ ya da web/ olan alan adı: genel kurallar yeter
		default:
			if w.Path != "" {
				fmt.Fprintf(&b, "    location %s { try_files $uri $uri/ %sindex.php?$args; }\n", pre, pre)
			}
		}
	}
	return b.String()
}

// ------------------------------------------------------------------ işlemler

func waLoad(raw json.RawMessage, p any, user *string) (AccountState, *Error) {
	if e := decodeParams(raw, p); e != nil {
		return AccountState{}, e
	}
	if err := validate.Username(*user); err != nil {
		return AccountState{}, Errf("invalid_params", "%v", err)
	}
	return loadState(*user)
}

func waCatalog(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	s, e := waLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	waRefreshAll()
	mods := waModules(ctx, s)
	apps := []map[string]any{}
	for _, d := range waDefs {
		rel, _ := waLatest(ctx, d.Key, false)
		rel = waCompat(ctx, d, rel, s.PHP)
		min := waPHPMin(d, rel)
		room := ""
		if e := waRoom(ctx, s, d); e != nil {
			room = T(ctx, e.format, e.args...)
		}
		apps = append(apps, map[string]any{"key": d.Key, "title": d.Title, "latest": rel.Version, "php_min": min, "room": room, "files": d.Files, "mb": d.MB,
			"php_ok": !versionLess(s.PHP, min), "missing": waMissing(d, mods), "own_domain": d.Root != "",
			"update": d.Update, "locale": d.Locale})
	}
	sites := []map[string]any{}
	home := filepath.Join(homeRoot, s.Username)
	for _, st := range s.sites() {
		rel, _ := filepath.Rel(home, st.Root)
		kind := "primary"
		if st.Host != s.Domain {
			kind = "addon"
		}
		busy := ""
		switch {
		case s.appFor(st.Host) != nil:
			busy = "python"
		case s.apachePortFor(st.Host) > 0:
			busy = "apache"
		}
		sites = append(sites, map[string]any{"host": st.Host, "root": rel, "kind": kind, "ssl": waHasSSL(st), "busy": busy})
	}
	return map[string]any{"apps": apps, "sites": sites, "php": s.PHP, "max": waMax}, nil
}

// waReconcile biten işlerin sonucunu duruma işler (liste ve günlük çağrılarında). acctMu tutulmalı.
func waReconcile(ctx context.Context, s *AccountState) bool {
	changed := false
	for i := range s.WebApps {
		w := &s.WebApps[i]
		if w.Unit == "" || w.Action == "" {
			continue
		}
		key := s.Username + "/" + w.ID
		waPreMu.Lock()
		prep := waActive[key]
		waPreMu.Unlock()
		if prep {
			continue
		}
		if w.Unit == "pending" { // hazırlık (indirme) NoneCore yeniden başlarken yarıda kaldı
			w.Unit, w.LastError = "", T(ctx, "hazırlık yarıda kaldı; yeniden dene")
			if w.Action == "install" {
				w.Status = "failed"
			}
			w.Action, changed = "", true
			continue
		}
		running, result := jobStatus(ctx, w.Unit)
		if running {
			continue
		}
		lines := waJournal(ctx, w.Unit, "-g", "^NP-")
		for _, l := range lines {
			if v, ok := strings.CutPrefix(l, "NP-ADMIN="); ok && reWAAdmin.MatchString(v) {
				w.AdminPath = v
			}
		}
		_ = os.Remove(filepath.Join(waRunDir, s.Username+"-"+w.ID+".env"))
		// dosyaların SELinux etiketi (arşivden ya da yedekten gelen dosyalar yanlış etiket taşımasın)
		for _, rel := range []string{w.Dir, w.DataDir} {
			if rel != "" {
				_ = run(ctx, "/usr/sbin/restorecon", "-RF", filepath.Join(homeRoot, s.Username, rel))
			}
		}
		if result == "success" {
			if w.Action == "install" {
				if d := waDefFor(w.App); d != nil && d.Root != "" {
					if err := waSetRoot(ctx, s, w, w.Dir+"/"+d.Root); err != nil {
						w.LastError = err.Error()
					}
				}
				w.Status = "ready"
			}
			w.LastError = ""
		} else {
			msg := waLastError(ctx, w.Unit)
			if w.Action == "install" {
				w.Status = "failed"
				w.LastError = T(ctx, "kurulum başarısız: %s", msg)
			} else {
				w.LastError = T(ctx, "güncelleme başarısız, yedekten geri dönüldü: %s", msg)
			}
		}
		if v := waReadVersion(ctx, *s, *w); v != "" {
			w.Version = v
		}
		w.Action, w.UpdatedAt = "", time.Now().UTC()
		changed = true
	}
	return changed
}

func waJournal(ctx context.Context, unit string, extra ...string) []string {
	args := append([]string{"_SYSTEMD_UNIT=" + unit + ".service", "-o", "cat", "--no-pager"}, extra...)
	r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/journalctl", args...)
	if err != nil {
		return nil
	}
	out := []string{}
	for _, l := range strings.Split(strings.TrimRight(r.Stdout, "\n"), "\n") {
		if l != "" && l != "-- No entries --" {
			out = append(out, l)
		}
	}
	return out
}

func waLastError(ctx context.Context, unit string) string {
	lines := waJournal(ctx, unit, "-n", "60")
	for i := len(lines) - 1; i >= 0; i-- {
		l := strings.TrimSpace(lines[i])
		if strings.HasPrefix(l, "HATA: ") || strings.HasPrefix(l, "ERROR: ") {
			return strings.SplitN(l, ": ", 2)[1]
		}
	}
	for i := len(lines) - 1; i >= 0; i-- {
		l := strings.TrimSpace(lines[i])
		if l != "" && !strings.HasPrefix(l, "== ") && !strings.HasPrefix(l, "NP-") {
			if len(l) > 300 {
				l = l[:300]
			}
			return l
		}
	}
	return T(ctx, "ayrıntı için günlüğe bak")
}

// waSetRoot alan adının kökünü uygulamanın public/ ya da web/ klasörüne taşır (yalnızca ek ve alt alan adları)
func waSetRoot(ctx context.Context, s *AccountState, w *WebApp, rel string) error {
	i := slices.IndexFunc(s.Domains, func(d SiteDomain) bool { return d.Name == w.Host })
	if i < 0 {
		return errf("%s bu hesapta yok", w.Host)
	}
	clean, err := cleanDocRoot(rel)
	if err != nil {
		return err
	}
	old := *s
	old.Domains = slices.Clone(s.Domains)
	w.OldRoot = s.Domains[i].DocRoot
	s.Domains = slices.Clone(s.Domains)
	s.Domains[i].DocRoot = clean
	home := filepath.Join(homeRoot, s.Username)
	if _, err := ensureDocRoot(home, clean, s.UID, s.GID); err != nil {
		*s = old
		return err
	}
	_ = run(ctx, "/usr/sbin/restorecon", "-RF", filepath.Join(home, w.Dir))
	if err := writeVhostReload(ctx, *s); err != nil {
		*s = old
		_ = writeVhostReload(ctx, old)
		return err
	}
	return nil
}

func waView(ctx context.Context, s AccountState, w WebApp) map[string]any {
	d := waDefFor(w.App)
	rel, _ := waLatest(ctx, w.App, false)
	url := waURL(s, w)
	admin := ""
	if d != nil && w.Status == "ready" {
		switch {
		case w.AdminPath != "":
			admin = url + "/" + w.AdminPath
		case d.Admin != "":
			admin = url + "/" + d.Admin
		case w.App == "nextcloud":
			admin = url + "/"
		}
	}
	if d != nil && !d.Update && w.App == "laravel" {
		rel.Version = "" // Laravel iskeleti ile çatı sürümü ayrı; güncelleme geliştiricinin işi (composer update)
	}
	upd := ""
	if w.Status == "ready" && w.Version != "" && rel.Version != "" && waVerLess(w.Version, rel.Version) {
		upd = rel.Version
		// Drupal ana sürüm yükseltmesi bir proje işidir (modüller ve tema uyumu); tek tıkla yalnızca aynı ana sürüm içinde
		if w.App == "drupal" && strings.Split(w.Version, ".")[0] != strings.Split(rel.Version, ".")[0] {
			upd = ""
		}
	}
	return map[string]any{"id": w.ID, "app": w.App, "title": d.Title, "host": w.Host, "path": w.Path, "dir": w.Dir, "data_dir": w.DataDir,
		"db": w.DB, "db_user": w.DBUser, "version": w.Version, "latest": rel.Version, "update_to": upd, "can_update": d.Update,
		"status": w.Status, "action": w.Action, "running": w.Action != "", "url": url, "admin_url": admin, "admin": w.Admin,
		"locale": w.Locale, "error": w.LastError, "created_at": w.CreatedAt, "updated_at": w.UpdatedAt}
}

func waList(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	waRefreshAll()
	acctMu.Lock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		acctMu.Unlock()
		return nil, e
	}
	changed := waReconcile(ctx, &s)
	// kurulu sürüm uygulamanın kendi dosyasından (WordPress kendini güncelleyebilir, müşteri elle güncelleyebilir)
	for i := range s.WebApps {
		w := &s.WebApps[i]
		key := s.Username + "/" + w.ID
		waPreMu.Lock()
		due := w.Status == "ready" && w.Action == "" && time.Since(waVerAt[key]) > 10*time.Minute
		if due {
			waVerAt[key] = time.Now()
		}
		waPreMu.Unlock()
		if due {
			if v := waReadVersion(ctx, s, *w); v != "" && v != w.Version {
				w.Version, changed = v, true
			}
		}
	}
	if changed {
		s.UpdatedAt = time.Now().UTC()
		_ = saveState(s)
	}
	acctMu.Unlock()
	out := []map[string]any{}
	for _, w := range s.WebApps {
		out = append(out, waView(ctx, s, w))
	}
	sort.SliceStable(out, func(i, j int) bool { return out[i]["created_at"].(time.Time).Before(out[j]["created_at"].(time.Time)) })
	return map[string]any{"apps": out, "max": waMax}, nil
}

type waInstallParams struct {
	Username  string `json:"username"`
	App       string `json:"app"`
	Host      string `json:"host"`
	Path      string `json:"path"`
	Title     string `json:"title"`
	AdminUser string `json:"admin_user"`
	AdminPass string `json:"admin_pass"`
	AdminMail string `json:"admin_mail"`
	Locale    string `json:"locale"`
}

func waValidate(p *waInstallParams) *Error {
	p.Path = strings.Trim(strings.TrimSpace(strings.ToLower(p.Path)), "/")
	p.Title = strings.TrimSpace(p.Title)
	p.AdminUser = strings.TrimSpace(p.AdminUser)
	p.AdminMail = strings.TrimSpace(p.AdminMail)
	if p.Locale != "en" {
		p.Locale = "tr"
	}
	if p.Path != "" && !reWAPath.MatchString(p.Path) {
		return Errf("invalid_params", "alt klasör yalnızca küçük harf, rakam, - ve _ içerebilir (ör. magaza ya da blog)")
	}
	if p.Path != "" && slices.Contains([]string{"cgi-bin", "well-known", "nonepanel"}, strings.Split(p.Path, "/")[0]) {
		return Errf("invalid_params", "bu klasör adı kullanılamaz: %s", p.Path)
	}
	if p.Title == "" || len([]rune(p.Title)) > 80 || strings.ContainsAny(p.Title, "\x00\r\n\t") {
		return Errf("invalid_params", "site adı 1–80 karakter olmalı")
	}
	if !reWAUser.MatchString(p.AdminUser) {
		return Errf("invalid_params", "yönetici kullanıcı adı 3–32 karakter olmalı; harf, rakam, nokta, - ve _ kullanılabilir")
	}
	if waReserved[strings.ToLower(p.AdminUser)] {
		return Errf("invalid_params", "%q tahmin edilmesi kolay bir yönetici adı; başka bir ad seç", p.AdminUser)
	}
	if !reWAMail.MatchString(p.AdminMail) {
		return Errf("invalid_params", "geçerli bir e-posta adresi gir")
	}
	pw := p.AdminPass
	if len(pw) < 12 || len(pw) > 72 || strings.ContainsAny(pw, "\x00\r\n'\"\\ ") {
		return Errf("invalid_params", "yönetici parolası 12–72 karakter olmalı; boşluk, tırnak ve \\ içeremez")
	}
	var lower, upper, digit bool
	for _, c := range pw {
		switch {
		case c >= 'a' && c <= 'z':
			lower = true
		case c >= 'A' && c <= 'Z':
			upper = true
		case c >= '0' && c <= '9':
			digit = true
		}
	}
	if !lower || !upper || !digit {
		return Errf("invalid_params", "yönetici parolasında küçük harf, büyük harf ve rakam olmalı")
	}
	return nil
}

func waInstall(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p waInstallParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	d := waDefFor(p.App)
	if d == nil {
		return nil, Errf("invalid_params", "bilinmeyen uygulama: %s", p.App)
	}
	if e := waValidate(&p); e != nil {
		return nil, e
	}
	p.Host = cleanDomain(p.Host)
	ctx, cancel := detached(rctx)
	defer cancel()

	// en son sürüm (ağ) kilit dışında
	rel, err := waLatest(ctx, d.Key, true)
	if err != nil {
		return nil, Errf("failed", "%s en son sürüm bilgisi alınamadı: %v", d.Title, err)
	}
	wpRel := waRelease{}
	if d.Key == "woocommerce" {
		if wpRel, err = waLatest(ctx, "wordpress", true); err != nil {
			return nil, Errf("failed", "WordPress en son sürüm bilgisi alınamadı: %v", err)
		}
	}

	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	if s.Status == "suspended" {
		return nil, Errf("suspended", "hesap askıda")
	}
	if len(s.WebApps) >= waMax {
		return nil, Errf("limit", "hesap başına en fazla %d uygulama kurulabilir", waMax)
	}
	st, siteRel, ok := waSite(s, p.Host)
	if !ok {
		return nil, Errf("not_found", "%s bu hesapta yok", p.Host)
	}
	if s.appFor(p.Host) != nil {
		return nil, Errf("conflict", "%s bir Python uygulamasına bağlı; önce bağlantıyı kaldır", p.Host)
	}
	rel = waCompat(ctx, *d, rel, s.PHP)
	min := waPHPMin(*d, rel)
	if versionLess(s.PHP, min) {
		return nil, Errf("php", "%s %s, en az PHP %s ister; hesabın PHP sürümü %s (PHP sayfasından değiştirebilirsin)", d.Title, rel.Version, min, s.PHP)
	}
	if e := waRoom(ctx, s, *d); e != nil {
		return nil, e
	}
	if miss := waMissing(*d, waModules(ctx, s)); len(miss) > 0 {
		return nil, Errf("php", "PHP %s için gereken eklentiler açık değil: %s (sunucu yöneticisi PHP → Eklentiler'den kurabilir)", s.PHP, strings.Join(miss, ", "))
	}
	dir := siteRel
	if d.Root != "" {
		if p.Path != "" {
			return nil, Errf("invalid_params", "%s alt klasöre kurulamaz; kendi alan adı ya da alt alan adı gerekir", d.Title)
		}
		if p.Host == s.Domain {
			return nil, Errf("invalid_params", "%s ana alan adına kurulamaz (sitenin kökü public/ klasörü olmalı); bir alt alan adı (ör. app.%s) ya da ek alan adı seç", d.Title, s.Domain)
		}
		dir = p.Host + "/" + d.Key
	} else if p.Path != "" {
		dir = siteRel + "/" + p.Path
	}
	for _, w := range s.WebApps {
		if w.Host != p.Host {
			continue
		}
		if w.Path == p.Path {
			return nil, Errf("conflict", "%s%s adresinde zaten bir uygulama var (%s)", p.Host, "/"+p.Path, w.App)
		}
		if dd := waDefFor(w.App); dd != nil && dd.Root != "" {
			return nil, Errf("conflict", "%s kökü %s uygulamasına ayrılmış; başka bir alan adı seç", p.Host, dd.Title)
		}
	}
	// klasör home içinde, bağlantı (symlink) değil
	home := filepath.Join(homeRoot, s.Username)
	if d.Root == "" {
		parts := strings.Split(dir, "/")
		for i := 1; i <= len(parts); i++ {
			if fi, err := os.Lstat(filepath.Join(home, strings.Join(parts[:i], "/"))); err == nil && fi.Mode()&os.ModeSymlink != 0 {
				return nil, Errf("invalid_params", "~/%s bir bağlantı (symlink); kurulamaz", strings.Join(parts[:i], "/"))
			}
		}
	}

	id := randHex(4)
	short := map[string]string{"wordpress": "wp", "woocommerce": "wc", "opencart": "oc", "prestashop": "ps", "joomla": "jm",
		"drupal": "dr", "laravel": "lv", "nextcloud": "nc", "phpbb": "bb"}[d.Key]
	dbn, e := fullName(s.Username, short+"_"+id[:6])
	if e != nil {
		return nil, e
	}
	dbp := waGenPass(24)
	if _, err := sql(ctx, "CREATE DATABASE "+sqlIdent(dbn)+" CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); err != nil {
		return nil, Errf("failed", "veritabanı oluşturulamadı: %v", err)
	}
	var q strings.Builder
	for _, h := range dbHosts {
		fmt.Fprintf(&q, "CREATE USER %s@%s IDENTIFIED BY %s WITH MAX_USER_CONNECTIONS %d;\n", sqlStr(dbn), sqlStr(h), sqlStr(dbp), dbMaxUserConn)
		fmt.Fprintf(&q, "GRANT ALL PRIVILEGES ON %s.* TO %s@%s;\n", sqlIdent(dbn), sqlStr(dbn), sqlStr(h))
	}
	dropDB := func() {
		_, _ = sql(ctx, "DROP USER IF EXISTS "+sqlStr(dbn)+"@'localhost', "+sqlStr(dbn)+"@'127.0.0.1'")
		_, _ = sql(ctx, "DROP DATABASE IF EXISTS "+sqlIdent(dbn))
	}
	if _, err := sql(ctx, q.String()); err != nil {
		dropDB()
		return nil, Errf("failed", "veritabanı kullanıcısı oluşturulamadı: %v", err)
	}
	if err := waSaveSecret(s.Username, id, waSecret{DBPass: dbp}); err != nil {
		dropDB()
		return nil, Errf("internal", "%v", err)
	}
	now := time.Now().UTC()
	w := WebApp{ID: id, App: d.Key, Host: p.Host, Path: p.Path, Dir: dir, DB: dbn, DBUser: dbn, Locale: p.Locale, Admin: p.AdminUser,
		Status: "installing", Action: "install", Unit: "pending", Target: rel.Version, CreatedAt: now, UpdatedAt: now}
	if d.Key == "laravel" {
		w.Admin = "" // iskelette yönetici hesabı yok
	}
	if d.Key == "nextcloud" {
		// adında nokta olan üst klasör hesabın SELinux kuralına girer (httpd_user_rw_content_t): PHP-FPM okuyabilir
		w.DataDir = "nextcloud-data." + id
	}
	old := s
	s.WebApps = append(slices.Clone(s.WebApps), w)
	if err := writeVhostReload(ctx, s); err != nil {
		dropDB()
		_ = os.Remove(waSecretPath(s.Username, id))
		return nil, Errf("failed", "nginx: %v", err)
	}
	s.UpdatedAt = now
	if err := saveState(s); err != nil {
		_ = writeVhostReload(ctx, old)
		dropDB()
		return nil, Errf("internal", "%v", err)
	}

	ssl := "0"
	if waHasSSL(st) {
		ssl = "1"
	}
	base := "/"
	if p.Path != "" {
		base = "/" + p.Path + "/"
	}
	wpVer, data := wpRel.Version, ""
	if d.Key == "wordpress" {
		wpVer = rel.Version
	}
	if w.DataDir != "" {
		data = filepath.Join(home, w.DataDir)
	}
	kv := [][2]string{{"ID", id}, {"APP", d.Key}, {"VER", rel.Version}, {"WPVER", wpVer}, {"DIR", filepath.Join(home, dir)},
		{"DATA", data}, {"URL", waURL(s, w)}, {"HOSTP", p.Host}, {"SUB", p.Path}, {"BASE", base}, {"SSL", ssl},
		{"DBN", dbn}, {"DBU", dbn}, {"DBP", dbp}, {"AUSER", p.AdminUser}, {"APASS", p.AdminPass}, {"AMAIL", p.AdminMail},
		{"TITLE", p.Title}, {"LOCALE", p.Locale}, {"NPL", Lang(ctx)}, {"PHP", phpCLI(s.PHP)}, {"WPCLI", wpcliDir + "/wp-cli.phar"}}
	go waPrepare(s.Username, id, d, rel, kv, "install")
	return map[string]any{"id": id}, nil
}

// waPrepare arka planda arşivi indirir (gerekirse), sonra işi kafeste başlatır
func waPrepare(user, id string, d *waDef, rel waRelease, kv [][2]string, action string) {
	key := user + "/" + id
	waPreMu.Lock()
	waActive[key] = true
	waPre[key] = nil
	waPreMu.Unlock()
	defer func() {
		waPreMu.Lock()
		delete(waActive, key)
		waPreMu.Unlock()
	}()
	ctx, cancel := context.WithTimeout(context.Background(), 30*time.Minute)
	defer cancel()
	lang := "tr"
	for _, x := range kv {
		if x[0] == "NPL" {
			lang = x[1]
		}
	}
	ctx = WithLang(ctx, lang)
	logf := func(f string, a ...any) { waPreLog(key, T(ctx, f, a...)) }
	fail := func(err error) {
		acctMu.Lock()
		defer acctMu.Unlock()
		waPreLog(key, T(ctx, "HATA: %v", err))
		s, e := loadState(user)
		if e != nil {
			return
		}
		if i, w := s.webappByID(id); w != nil {
			if action == "install" {
				s.WebApps[i].Status = "failed"
				s.WebApps[i].LastError = T(ctx, "kurulum başarısız: %s", err.Error())
			} else {
				s.WebApps[i].LastError = T(ctx, "güncelleme başlatılamadı: %s", err.Error())
			}
			s.WebApps[i].Unit, s.WebApps[i].Action = "", ""
			_ = saveState(s)
		}
	}
	if d.Key == "wordpress" || d.Key == "woocommerce" {
		_ = os.Chmod(wpcliDir, 0o755) // 0.1.1 klasörü 0700 açıyordu
		if _, err := os.Stat(wpcliDir + "/wp-cli.phar"); err != nil {
			logf("WP-CLI kuruluyor")
			if err := wpcliInstall(ctx); err != nil {
				fail(errf("WP-CLI kurulamadı: %v", err))
				return
			}
		}
	}
	archive := ""
	if d.Archive && (action == "install" || d.Key == "phpbb") {
		var err error
		if archive, err = waFetch(ctx, d.Key, rel, logf); err != nil {
			fail(err)
			return
		}
	}
	kv = append(kv, [2]string{"ARCHIVE", archive})
	err := func() error {
		acctMu.Lock()
		defer acctMu.Unlock()
		s, e := loadState(user)
		if e != nil {
			return e
		}
		i, w := s.webappByID(id)
		if w == nil {
			return nil
		}
		env, err := waWriteEnv(s, id, kv)
		if err != nil {
			return err
		}
		if err := waStart(ctx, s, &s.WebApps[i], action, env); err != nil {
			return err
		}
		s.WebApps[i].Target = rel.Version
		return saveState(s)
	}()
	if err != nil {
		fail(err)
	}
}

func waUpdate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		ID       string `json:"id"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil || !reWAID.MatchString(p.ID) {
		return nil, Errf("invalid_params", "geçersiz istek")
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	s0, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	_, w0 := s0.webappByID(p.ID)
	if w0 == nil {
		return nil, Errf("not_found", "uygulama yok")
	}
	d := waDefFor(w0.App)
	if d == nil || !d.Update {
		return nil, Errf("invalid_params", "%s tek tıkla güncellenmez; kendi yönetim panelinden güncelle", w0.App)
	}
	rel, err := waLatest(ctx, d.Key, true)
	if err != nil {
		return nil, Errf("failed", "%s en son sürüm bilgisi alınamadı: %v", d.Title, err)
	}
	wpRel := rel
	if d.Key == "woocommerce" {
		if wpRel, err = waLatest(ctx, "wordpress", true); err != nil {
			return nil, Errf("failed", "WordPress en son sürüm bilgisi alınamadı: %v", err)
		}
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	waReconcile(ctx, &s)
	i, w := s.webappByID(p.ID)
	if w == nil {
		return nil, Errf("not_found", "uygulama yok")
	}
	if s.Status == "suspended" {
		return nil, Errf("suspended", "hesap askıda")
	}
	if w.Action != "" {
		return nil, Errf("busy", "bu uygulamada bir iş sürüyor")
	}
	if w.Status != "ready" {
		return nil, Errf("invalid_params", "kurulumu tamamlanmamış uygulama güncellenemez")
	}
	if min := waPHPMin(*d, rel); versionLess(s.PHP, min) {
		return nil, Errf("php", "%s %s, en az PHP %s ister; hesabın PHP sürümü %s", d.Title, rel.Version, min, s.PHP)
	}
	sec, err := waLoadSecret(s.Username, w.ID)
	if err != nil {
		return nil, Errf("failed", "veritabanı bilgisi okunamadı: %v", err)
	}
	home := filepath.Join(homeRoot, s.Username)
	st, _, _ := waSite(s, w.Host)
	ssl := "0"
	if waHasSSL(st) {
		ssl = "1"
	}
	kv := [][2]string{{"ID", w.ID}, {"APP", w.App}, {"VER", rel.Version}, {"WPVER", wpRel.Version}, {"DIR", filepath.Join(home, w.Dir)},
		{"DATA", ""}, {"URL", waURL(s, *w)}, {"HOSTP", w.Host}, {"SUB", w.Path}, {"BASE", "/"}, {"SSL", ssl},
		{"DBN", w.DB}, {"DBU", w.DBUser}, {"DBP", sec.DBPass}, {"AUSER", ""}, {"APASS", ""}, {"AMAIL", ""},
		{"TITLE", ""}, {"LOCALE", w.Locale}, {"NPL", Lang(ctx)}, {"PHP", phpCLI(s.PHP)}, {"WPCLI", wpcliDir + "/wp-cli.phar"}}
	excl := []string{}
	for _, o := range s.WebApps {
		if o.ID != w.ID && strings.HasPrefix(o.Dir, w.Dir+"/") {
			excl = append(excl, strings.TrimPrefix(o.Dir, w.Dir+"/"))
		}
	}
	kv = append(kv, [2]string{"EXCL", strings.Join(excl, " ")})
	s.WebApps[i].Action, s.WebApps[i].Unit, s.WebApps[i].LastError, s.WebApps[i].Target = "update", "pending", "", rel.Version
	s.WebApps[i].UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	go waPrepare(s.Username, w.ID, d, rel, kv, "update")
	return map[string]any{"id": w.ID, "to": rel.Version}, nil
}

func waRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		ID       string `json:"id"`
		KeepDB   bool   `json:"keep_db"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil || !reWAID.MatchString(p.ID) {
		return nil, Errf("invalid_params", "geçersiz istek")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	waReconcile(ctx, &s)
	i, w := s.webappByID(p.ID)
	if w == nil {
		return nil, Errf("not_found", "uygulama yok")
	}
	if w.Action != "" {
		return nil, Errf("busy", "bu uygulamada bir iş sürüyor; bitmesini bekle")
	}
	wa := *w
	if wa.Path == "" {
		for _, o := range s.WebApps {
			if o.ID != wa.ID && o.Host == wa.Host && o.Path != "" {
				return nil, Errf("conflict", "%s/%s altındaki %s bu uygulamanın klasöründe duruyor; önce onu kaldır", o.Host, o.Path, o.App)
			}
		}
	}
	home := filepath.Join(homeRoot, s.Username)
	notes := []string{}
	// 1. alan adının kökü eski hâline
	if d := waDefFor(wa.App); d != nil && d.Root != "" {
		if j := slices.IndexFunc(s.Domains, func(x SiteDomain) bool { return x.Name == wa.Host }); j >= 0 && strings.HasPrefix(s.Domains[j].DocRoot, wa.Dir+"/") {
			s.Domains = slices.Clone(s.Domains)
			s.Domains[j].DocRoot = wa.OldRoot
			_, _ = ensureDocRoot(home, s.Domains[j].relRoot(), s.UID, s.GID)
		}
	}
	s.WebApps = slices.Delete(slices.Clone(s.WebApps), i, i+1)
	if err := writeVhostReload(ctx, s); err != nil {
		return nil, Errf("failed", "nginx: %v", err)
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	// 2. dosyalar karantinaya (silinmez; Karantina'dan geri alınabilir)
	q := func(rel, tag string) {
		if rel == "" {
			return
		}
		path := filepath.Join(home, rel)
		fi, err := os.Lstat(path)
		if err != nil || !fi.IsDir() || fi.Mode()&os.ModeSymlink != 0 {
			return
		}
		dst, err := moveDirToQuarantine(path, s.Username+"-"+wa.App+"-"+tag+"-"+wa.ID)
		if err != nil {
			notes = append(notes, T(ctx, "~/%s karantinaya taşınamadı: %v", rel, err))
			return
		}
		notes = append(notes, T(ctx, "dosyalar karantinada: %s", filepath.Base(dst)))
	}
	q(wa.Dir, "files")
	q(wa.DataDir, "data")
	if wa.Path == "" && waDefFor(wa.App) != nil && waDefFor(wa.App).Root == "" {
		// alan adının kökü taşındı: boş kök yeniden oluşur
		_, _ = ensureDocRoot(home, wa.Dir, s.UID, s.GID)
		_ = run(ctx, "/usr/sbin/restorecon", "-RF", filepath.Join(home, wa.Dir))
	}
	_ = os.RemoveAll(filepath.Join(home, ".app-backups", wa.ID))
	// alan adının kökü boş kaldıysa "site hazır" sayfası geri konur (boş klasör 403 verirdi)
	if wa.Path == "" {
		waRestoreWelcome(ctx, s, wa.Host)
	}
	// 3. veritabanı (yedeği karantinaya alınır)
	if !p.KeepDB && wa.DB != "" {
		if dump, err := dumpDB(ctx, wa.DB); err != nil {
			notes = append(notes, T(ctx, "veritabanı yedeklenemediği için silinmedi: %v", err))
		} else {
			_, _ = sql(ctx, "DROP DATABASE IF EXISTS "+sqlIdent(wa.DB))
			_, _ = sql(ctx, "DROP USER IF EXISTS "+sqlStr(wa.DBUser)+"@'localhost', "+sqlStr(wa.DBUser)+"@'127.0.0.1'")
			notes = append(notes, T(ctx, "veritabanı silindi, yedeği: %s", filepath.Base(dump)))
		}
	}
	_ = os.Remove(waSecretPath(s.Username, wa.ID))
	return map[string]any{"removed": wa.ID, "notes": notes}, nil
}

// waRestoreWelcome alan adının web kökü tamamen boşsa varsayılan karşılama sayfasını yazar
func waRestoreWelcome(ctx context.Context, s AccountState, host string) {
	for _, st := range s.sites() {
		if st.Host != host {
			continue
		}
		ents, err := os.ReadDir(st.Root)
		if err != nil || len(ents) > 0 {
			return
		}
		idx := filepath.Join(st.Root, "index.html")
		if os.WriteFile(idx, []byte(welcomeFor(host)), 0o644) == nil {
			_ = os.Chmod(idx, 0o644) // NoneCore'un umask'ı dar
			_ = os.Chown(idx, s.UID, s.GID)
			_ = run(ctx, "/usr/sbin/restorecon", "-F", idx)
		}
		return
	}
}

func waLog(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		ID       string `json:"id"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil || !reWAID.MatchString(p.ID) {
		return nil, Errf("invalid_params", "geçersiz istek")
	}
	acctMu.Lock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		acctMu.Unlock()
		return nil, e
	}
	if waReconcile(ctx, &s) {
		_ = saveState(s)
	}
	acctMu.Unlock()
	_, w := s.webappByID(p.ID)
	if w == nil {
		return nil, Errf("not_found", "uygulama yok")
	}
	key := s.Username + "/" + w.ID
	waPreMu.Lock()
	lines := slices.Clone(waPre[key])
	waPreMu.Unlock()
	unit := w.Unit
	if unit != "" && unit != "pending" {
		for _, l := range waJournal(ctx, unit, "-n", "300") {
			if strings.HasPrefix(l, "NP-") || strings.Contains(l, "MYSQL_PWD") {
				continue
			}
			if len(l) > 500 {
				l = l[:500]
			}
			lines = append(lines, l)
		}
	}
	return map[string]any{"lines": lines, "running": w.Action != "", "status": w.Status, "error": w.LastError}, nil
}
