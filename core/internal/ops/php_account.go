package ops

// Hesap başına PHP eklentileri ve ayarları (karar #138, cPanel "Select PHP Extensions" / "MultiPHP INI Editor" benzeri).
// Her hesabın kendi PHP-FPM ana süreci var; bu yüzden:
//   - Eklentiler: sunucuda (root) açık olan eklentilerden müşteri istediklerini kapatabilir. Kapatılan eklenti varsa
//     hesabın FPM'i PHP_INI_SCAN_DIR=/etc/nonepanel/php-scan/<hesap> ile başlar; klasördeki ini dosyaları sürümün
//     php.d'sinin kopyasıdır, kapatılan satırlar yorumlanır. Yeni eklenti açmak (sunucuda kurulu olmayan) yalnızca root.
//   - Ayarlar: izin listesindeki php.ini değerleri havuzda php_value/php_flag olarak yazılır (uygulama ini_set ile
//     değiştirebilir; güvenlik ayarları php_admin_* olarak kalır ve müşteri onlara dokunamaz). Sınırlar hesabın
//     kaynaklarıyla (bellek) ve sabit üst sınırlarla denetlenir.
// Değişiklik önce PHP CLI ile denenir (eklenti bağımlılığı uyarısı varsa reddedilir), FPM yeni ayarla başlamazsa eskiye dönülür.

import (
	"context"
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"slices"
	"sort"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

const phpScanRoot = "/etc/nonepanel/php-scan"

func phpScanDir(u string) string { return filepath.Join(phpScanRoot, u) }

// phpIniKey bir hesap ayarının tanımı
type phpIniKey struct {
	Kind    string // size (MB) | int | bool | tz
	Min     int
	Max     int
	Default string
}

var phpIniKeys = map[string]phpIniKey{
	"memory_limit":           {"size", 32, 2048, "128M"},
	"upload_max_filesize":    {"size", 2, 2048, "64M"},
	"post_max_size":          {"size", 2, 2048, "64M"},
	"max_execution_time":     {"int", 10, 600, "30"},
	"max_input_time":         {"int", 10, 600, "60"},
	"max_input_vars":         {"int", 1000, 100000, "1000"},
	"session.gc_maxlifetime": {"int", 300, 604800, "1440"},
	"display_errors":         {"bool", 0, 0, "Off"},
	"short_open_tag":         {"bool", 0, 0, "Off"},
	"allow_url_fopen":        {"bool", 0, 0, "On"},
	"date.timezone":          {"tz", 0, 0, ""},
}

var reExtFail = regexp.MustCompile(`(?:Unable to load dynamic library '([A-Za-z0-9_]+)'|Cannot load module "([A-Za-z0-9_]+)")`)
var reIniSize = regexp.MustCompile(`^(\d{1,5})[Mm]$`)
var reTZ = regexp.MustCompile(`^[A-Za-z]+(/[A-Za-z0-9_+-]+){0,2}$|^UTC$`)

// renderPHPIni havuz dosyasına eklenecek satırlar (anahtarlar sıralı: dosya her seferinde aynı)
func renderPHPIni(s AccountState) string {
	if len(s.PHPIni) == 0 {
		return ""
	}
	keys := make([]string, 0, len(s.PHPIni))
	for k := range s.PHPIni {
		if _, ok := phpIniKeys[k]; ok {
			keys = append(keys, k)
		}
	}
	sort.Strings(keys)
	var b strings.Builder
	b.WriteString("; hesabın PHP ayarları (müşteri panelinden, karar #138)\n")
	for _, k := range keys {
		if phpIniKeys[k].Kind == "bool" {
			fmt.Fprintf(&b, "php_flag[%s] = %s\n", k, strings.ToLower(s.PHPIni[k]))
		} else {
			fmt.Fprintf(&b, "php_value[%s] = %s\n", k, s.PHPIni[k])
		}
	}
	return b.String()
}

// checkPHPIni değerleri doğrular ve düzgün biçime çevirir; memMB hesabın bellek sınırı (0 = sınırsız)
func checkPHPIni(in map[string]string, memMB int) (map[string]string, *Error) {
	out := map[string]string{}
	for k, v := range in {
		d, ok := phpIniKeys[k]
		if !ok {
			return nil, Errf("invalid_params", "bu ayar değiştirilemez: %s", k)
		}
		v = strings.TrimSpace(v)
		if v == "" {
			continue // boş = sunucunun değeri
		}
		switch d.Kind {
		case "size":
			m := reIniSize.FindStringSubmatch(v)
			if m == nil {
				if n, err := strconv.Atoi(v); err == nil {
					m = []string{v, strconv.Itoa(n)}
				} else {
					return nil, Errf("invalid_params", "%s megabayt olarak yazılmalı (ör. 256M)", k)
				}
			}
			n, _ := strconv.Atoi(m[1])
			max := d.Max
			if k == "memory_limit" && memMB > 0 && memMB < max {
				max = memMB
			}
			if n < d.Min || n > max {
				return nil, Errf("invalid_params", "%s %d–%d MB arasında olmalı", k, d.Min, max)
			}
			out[k] = strconv.Itoa(n) + "M"
		case "int":
			n, err := strconv.Atoi(v)
			if err != nil || n < d.Min || n > d.Max {
				return nil, Errf("invalid_params", "%s %d–%d arasında olmalı", k, d.Min, d.Max)
			}
			out[k] = strconv.Itoa(n)
		case "bool":
			switch strings.ToLower(v) {
			case "on", "1", "true":
				out[k] = "On"
			case "off", "0", "false":
				out[k] = "Off"
			default:
				return nil, Errf("invalid_params", "%s açık ya da kapalı olmalı", k)
			}
		case "tz":
			if !reTZ.MatchString(v) {
				return nil, Errf("invalid_params", "geçersiz saat dilimi: %s", v)
			}
			if _, err := time.LoadLocation(v); err != nil {
				return nil, Errf("invalid_params", "geçersiz saat dilimi: %s", v)
			}
			out[k] = v
		}
	}
	// gönderi boyutu yükleme boyutundan küçük olamaz (boş bırakılmışsa sunucunun küçük değeri yüklemeyi keserdi)
	if u, p := iniMB(out["upload_max_filesize"]), iniMB(out["post_max_size"]); u > 0 && p < u {
		out["post_max_size"] = out["upload_max_filesize"]
	}
	return out, nil
}

func iniMB(v string) int {
	n, _ := strconv.Atoi(strings.TrimSuffix(v, "M"))
	return n
}

// phpModules sürümün php.d'sinde (root tarafından) açık eklentiler: modül → ini dosyası
func phpModules(v string) (map[string]string, []string) {
	files, _ := filepath.Glob(filepath.Join(phpEtc(v), "php.d", "*.ini"))
	sort.Strings(files)
	mods := map[string]string{}
	for _, f := range files {
		for _, x := range iniExtensions(f) {
			if x.Enabled {
				mods[x.Name] = filepath.Base(f)
			}
		}
	}
	return mods, files
}

// renderPHPScan hesabın ini klasörünün içeriği (dosya adı → içerik)
func renderPHPScan(v string, off []string) map[string]string {
	_, files := phpModules(v)
	out := map[string]string{}
	for _, f := range files {
		b, err := os.ReadFile(f)
		if err != nil {
			continue
		}
		lines := strings.Split(string(b), "\n")
		for i, line := range lines {
			m := reExtLine.FindStringSubmatch(line)
			if m == nil || m[1] != "" || strings.HasPrefix(strings.TrimSpace(line), ";") {
				continue
			}
			if slices.Contains(off, filepath.Base(m[3])) {
				lines[i] = "; NonePanel: hesapta kapalı: " + line
			}
		}
		out[filepath.Base(f)] = strings.Join(lines, "\n")
	}
	return out
}

// writePHPScan hesabın ini klasörünü yazar (kapalı eklenti yoksa klasör kaldırılır)
func writePHPScan(s AccountState) error {
	dir := phpScanDir(s.Username)
	if len(s.PHPOff) == 0 {
		return os.RemoveAll(dir)
	}
	want := renderPHPScan(s.PHP, s.PHPOff)
	if err := os.MkdirAll(dir, 0o755); err != nil {
		return err
	}
	ents, _ := os.ReadDir(dir)
	for _, e := range ents {
		if _, ok := want[e.Name()]; !ok {
			_ = os.Remove(filepath.Join(dir, e.Name()))
		}
	}
	for name, body := range want {
		if err := writeFileAtomic(filepath.Join(dir, name), []byte(body), 0o644); err != nil {
			return err
		}
	}
	return nil
}

// syncPHPScans açılışta: kapalı eklentisi olan hesapların klasörü sürümün güncel php.d'siyle eşlenir
func syncPHPScans(ctx context.Context) {
	states, err := allStates()
	if err != nil {
		return
	}
	for _, s := range states {
		if len(s.PHPOff) == 0 {
			continue
		}
		before := renderPHPScan(s.PHP, s.PHPOff)
		cur := map[string]string{}
		ents, _ := os.ReadDir(phpScanDir(s.Username))
		for _, e := range ents {
			b, _ := os.ReadFile(filepath.Join(phpScanDir(s.Username), e.Name()))
			cur[e.Name()] = string(b)
		}
		if fmt.Sprint(before) == fmt.Sprint(cur) {
			continue
		}
		_ = writePHPScan(s)
		if s.Status == "active" {
			_ = systemctl(ctx, "restart", "nonepanel-fpm@"+s.Username+".service")
		}
	}
}

// phpScanCheck kapatılan eklentilerle PHP'nin uyarısız açıldığını denetler (bağımlılık: ör. mysqlnd kapanınca mysqli)
func phpScanCheck(ctx context.Context, v string, off []string) *Error {
	if len(off) == 0 {
		return nil
	}
	dir, err := os.MkdirTemp("", "np-phpscan-")
	if err != nil {
		return Errf("internal", "%v", err)
	}
	defer os.RemoveAll(dir)
	for name, body := range renderPHPScan(v, off) {
		_ = os.WriteFile(filepath.Join(dir, name), []byte(body), 0o644)
	}
	r, err := execx.RunIO(ctx, 30*time.Second, execx.IO{Env: []string{"PHP_INI_SCAN_DIR=" + dir}}, phpCLI(v), "-d", "display_startup_errors=1", "-m")
	if err != nil {
		return Errf("failed", "%v", err)
	}
	var deps, other []string
	for _, l := range strings.Split(r.Stdout+"\n"+r.Stderr, "\n") {
		l = strings.TrimSpace(l)
		if m := reExtFail.FindStringSubmatch(l); m != nil {
			if n := m[1] + m[2]; !slices.Contains(deps, n) {
				deps = append(deps, n)
			}
		} else if strings.Contains(l, "Warning") {
			other = append(other, l)
		}
	}
	if len(deps) > 0 {
		return Errf("invalid_params", "kapatmak istediğin eklentiye başka eklentiler bağlı: %s. Bunları da kapat ya da bu eklentiyi açık bırak.", strings.Join(deps, ", "))
	}
	if len(other) > 0 {
		return Errf("invalid_params", "PHP bu ayarla uyarı verdi: %s", strings.Join(other, " · "))
	}
	return nil
}

func init() {
	register(Op{Name: "php.account.get", ReadOnly: true, Run: phpAccountGet})
	register(Op{Name: "php.account.set", Run: phpAccountSet})
}

func phpAccountGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	mods, _ := phpModules(s.PHP)
	list := []map[string]any{}
	names := make([]string, 0, len(mods))
	for n := range mods {
		names = append(names, n)
	}
	sort.Strings(names)
	for _, n := range names {
		list = append(list, map[string]any{"name": n, "ini": mods[n], "enabled": !slices.Contains(s.PHPOff, n)})
	}
	// sunucunun (sürümün) varsayılan değerleri: php.ini + php.d
	defs := map[string]string{}
	keys := make([]string, 0, len(phpIniKeys))
	for k := range phpIniKeys {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	script := "foreach (['" + strings.Join(keys, "','") + "'] as $k) echo $k, '=', ini_get($k), \"\\n\";"
	if r, err := execx.Run(ctx, 20*time.Second, phpCLI(s.PHP), "-r", script); err == nil {
		for _, l := range strings.Split(r.Stdout, "\n") {
			if k, v, ok := strings.Cut(l, "="); ok {
				defs[k] = v
			}
		}
	}
	ini := []map[string]any{}
	for _, k := range keys {
		d := phpIniKeys[k]
		max := d.Max
		if k == "memory_limit" && s.Limits.MemoryMB > 0 && s.Limits.MemoryMB < max {
			max = s.Limits.MemoryMB
		}
		ini = append(ini, map[string]any{"key": k, "kind": d.Kind, "min": d.Min, "max": max, "value": s.PHPIni[k], "server": defs[k]})
	}
	return map[string]any{"php": s.PHP, "extensions": list, "ini": ini}, nil
}

func phpAccountSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string            `json:"username"`
		Off      *[]string         `json:"off"`
		Ini      map[string]string `json:"ini"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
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
	if p.Off != nil {
		mods, _ := phpModules(s.PHP)
		off := []string{}
		for _, n := range *p.Off {
			if _, ok := mods[n]; !ok {
				return nil, Errf("invalid_params", "bu sürümde açık bir eklenti değil: %s", n)
			}
			if !slices.Contains(off, n) {
				off = append(off, n)
			}
		}
		sort.Strings(off)
		if e := phpScanCheck(ctx, s.PHP, off); e != nil {
			return nil, e
		}
		s.PHPOff = off
	}
	if p.Ini != nil {
		ini, e := checkPHPIni(p.Ini, s.Limits.MemoryMB)
		if e != nil {
			return nil, e
		}
		s.PHPIni = ini
	}
	unit := "nonepanel-fpm@" + s.Username + ".service"
	fpmConf := filepath.Join(fpmConfDir, s.Username, "php-fpm.conf")
	dropIn := filepath.Join(systemdDir, "nonepanel-fpm@"+s.Username+".service.d", "10-php.conf")
	oldConf, _ := os.ReadFile(fpmConf)
	oldDrop, _ := os.ReadFile(dropIn)
	revert := func() {
		_ = writeFileAtomic(fpmConf, oldConf, 0o644)
		_ = writeFileAtomic(dropIn, oldDrop, 0o644)
		_ = writePHPScan(old)
		_ = systemctl(ctx, "daemon-reload")
		if old.Status == "active" {
			_ = systemctl(ctx, "restart", unit)
		}
	}
	if err := writePHPScan(s); err != nil {
		revert()
		return nil, Errf("failed", "eklenti klasörü: %v", err)
	}
	if err := writeFileAtomic(fpmConf, []byte(renderFPMConf(s)), 0o644); err != nil {
		revert()
		return nil, Errf("failed", "FPM yapılandırması: %v", err)
	}
	if err := writeFileAtomic(dropIn, []byte(renderFPMDropIn(s)), 0o644); err != nil {
		revert()
		return nil, Errf("failed", "FPM birimi: %v", err)
	}
	_ = systemctl(ctx, "daemon-reload")
	if s.Status == "active" {
		if err := systemctl(ctx, "restart", unit); err != nil {
			revert()
			return nil, Errf("failed", "PHP-FPM yeni ayarla başlamadı, eski ayara dönüldü: %v", err)
		}
	}
	if err := saveState(s); err != nil {
		revert()
		return nil, Errf("internal", "%v", err)
	}
	// yükleme sınırı yükseldiyse nginx'in istek gövdesi sınırı da (vhost) güncellenir
	if iniMB(s.PHPIni["upload_max_filesize"]) != iniMB(old.PHPIni["upload_max_filesize"]) || iniMB(s.PHPIni["post_max_size"]) != iniMB(old.PHPIni["post_max_size"]) {
		if err := writeVhostReload(ctx, s); err != nil {
			return map[string]any{"username": s.Username, "warning": T(rctx, "PHP ayarlandı ama web sunucusu yükleme sınırı güncellenemedi: %v", err)}, nil
		}
	}
	return map[string]any{"username": s.Username, "off": s.PHPOff, "ini": s.PHPIni}, nil
}
