package ops

// PHP yönetimi (karar #31): sürüm kur/kaldır/güncelle, eklenti aç/kapat, php.ini ayarları.
// Paket işlemleri arka planda systemd birimi olarak çalışır (dnf uzun sürebilir).

import (
	"context"
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

// Destek bitiş tarihleri (php.net/supported-versions). Yeni sürüm çıktıkça güncellenir.
var phpEOL = map[string]string{
	"5.6": "2018-12-31", "7.0": "2019-01-10", "7.1": "2019-12-01", "7.2": "2020-11-30", "7.3": "2021-12-06",
	"7.4": "2022-11-28", "8.0": "2023-11-26", "8.1": "2025-12-31", "8.2": "2026-12-31", "8.3": "2027-12-31",
	"8.4": "2028-12-31", "8.5": "2029-12-31", "8.6": "2030-12-31",
}

// Yeni kurulan sürümle gelen eklentiler (çoğu sitenin ihtiyacı)
var phpBasePackages = []string{"fpm", "cli", "common", "mysqlnd", "mbstring", "xml", "gd", "intl", "opcache", "process", "bcmath", "sodium", "pecl-zip", "soap"}

var (
	rePHPPkg     = regexp.MustCompile(`^php([5-9][0-9])-php-([a-z0-9][a-z0-9_-]*)$`)
	reExtLine    = regexp.MustCompile(`^\s*(;\s*NonePanel kapattı:\s*)?(zend_extension|extension)\s*=\s*"?([A-Za-z0-9_./-]+?)(\.so)?"?\s*$`)
	reIniName    = regexp.MustCompile(`^[0-9]{2}-[a-z0-9_]+\.ini$`)
	phpJobsMu    sync.Mutex
	phpJobs      = map[string]phpJob{} // sürüm → son iş
	phpRepoMu    sync.Mutex
	phpRepoCache = map[string]repoCache{}
)

type phpJob struct {
	Unit    string    `json:"unit"`
	Op      string    `json:"op"` // install | remove | update | ext-install | ext-remove
	Target  string    `json:"target,omitempty"`
	Started time.Time `json:"started"`
}

type repoCache struct {
	at   time.Time
	pkgs map[string]string // paket → özet
}

func init() {
	register(Op{Name: "php.versions", ReadOnly: true, Run: phpVersions})
	register(Op{Name: "php.install", Run: phpInstall})
	register(Op{Name: "php.remove", Run: phpRemove})
	register(Op{Name: "php.update", Run: phpUpdate})
	register(Op{Name: "php.extensions", ReadOnly: true, Run: phpExtensions})
	register(Op{Name: "php.extension.set", Run: phpExtensionSet})
	register(Op{Name: "php.ini.get", ReadOnly: true, Run: phpIniGet})
	register(Op{Name: "php.ini.set", Run: phpIniSet})
}

func phpDir(v string) string       { return "/opt/remi/php" + strings.ReplaceAll(v, ".", "") }
func phpEtc(v string) string       { return "/etc/opt/remi/php" + strings.ReplaceAll(v, ".", "") }
func phpCLI(v string) string       { return phpDir(v) + "/root/usr/bin/php" }
func phpPrefix(v string) string    { return "php" + strings.ReplaceAll(v, ".", "") + "-php-" }
func phpGlobalFPM(v string) string { return "php" + strings.ReplaceAll(v, ".", "") + "-php-fpm" }
func phpInstalled(v string) bool   { _, err := os.Stat(phpFPMBinary(v)); return err == nil }

// ------------------------------------------------------------------ iş takibi

func jobStatus(ctx context.Context, unit string) (running bool, result string) {
	props := showProps(ctx, unit+".service", "ActiveState", "Result", "LoadState", "Job")
	// systemd-run --no-block: birim başlamadan önce işi kuyrukta bekler (ActiveState=inactive, Job dolu)
	if props["Job"] != "" && props["Job"] != "0" {
		return true, ""
	}
	switch props["ActiveState"] {
	case "activating", "active", "reloading", "deactivating":
		return true, ""
	}
	if props["Result"] == "success" || props["LoadState"] == "not-found" {
		return false, "success" // başarılı geçici birimler bitince temizlenir
	}
	return false, "failed"
}

// anyPackageJob: aynı anda tek dnf işlemi (OS güncellemesi dahil)
func anyPackageJob(ctx context.Context) bool {
	if updatesRunning(ctx) || compRunning(ctx) {
		return true
	}
	phpJobsMu.Lock()
	defer phpJobsMu.Unlock()
	for _, j := range phpJobs {
		if running, _ := jobStatus(ctx, j.Unit); running {
			return true
		}
	}
	return false
}

// startPHPJob dnf'i arka planda çalıştırır; bitince bu sürümü kullanan PHP-FPM'ler yeni ikiliyle yeniden yüklenir.
func startPHPJob(ctx context.Context, v, op, target string, dnfArgs ...string) (*phpJob, *Error) {
	if anyPackageJob(ctx) {
		return nil, Errf("busy", "başka bir paket işlemi sürüyor; bitmesini bekle")
	}
	unit := fmt.Sprintf("nonepanel-php%s-%s-%d", strings.ReplaceAll(v, ".", ""), op, time.Now().Unix())
	args := []string{"--unit=" + unit, "--property=Type=oneshot", "--no-block",
		// hesapların FPM'i ve sürümün ortak FPM'i (panel 8.4 kullanır): kesintisiz yeniden yükleme
		"--property=ExecStartPost=-/usr/bin/systemctl try-reload-or-restart nonepanel-fpm@*.service " + phpGlobalFPM(v) + ".service",
		"--", "/usr/bin/dnf", "-y", "-q"}
	args = append(args, dnfArgs...)
	r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemd-run", args...)
	if err != nil || r.ExitCode != 0 {
		return nil, Errf("start_failed", "iş başlatılamadı: %s", firstLine(r.Stderr))
	}
	j := phpJob{Unit: unit, Op: op, Target: target, Started: time.Now()}
	phpJobsMu.Lock()
	phpJobs[v] = j
	phpJobsMu.Unlock()
	phpRepoMu.Lock()
	delete(phpRepoCache, v)
	phpRepoMu.Unlock()
	return &j, nil
}

// ------------------------------------------------------------------ depo

// repoPackages sürümün depodaki eklenti paketleri (1 saat önbellek)
func repoPackages(ctx context.Context, v string) map[string]string {
	phpRepoMu.Lock()
	c, ok := phpRepoCache[v]
	phpRepoMu.Unlock()
	if ok && time.Since(c.at) < time.Hour {
		return c.pkgs
	}
	out := map[string]string{}
	r, err := execx.Run(ctx, 60*time.Second, "/usr/bin/dnf", "-q", "repoquery", "--qf", "%{name}|%{summary}\n", phpPrefix(v)+"*")
	if err == nil {
		for _, line := range strings.Split(r.Stdout, "\n") {
			name, sum, ok := strings.Cut(strings.TrimSpace(line), "|")
			if ok && extensionPackage(name) {
				out[name] = sum
			}
		}
	}
	phpRepoMu.Lock()
	phpRepoCache[v] = repoCache{at: time.Now(), pkgs: out}
	phpRepoMu.Unlock()
	return out
}

// extensionPackage: eklenti sayılmayan paketleri (geliştirme, hata ayıklama, çalıştırıcılar) ele
func extensionPackage(name string) bool {
	m := rePHPPkg.FindStringSubmatch(name)
	if m == nil {
		return false
	}
	short := m[2]
	for _, suf := range []string{"-devel", "-debuginfo", "-debugsource", "-dbg", "-tests", "-doc"} {
		if strings.HasSuffix(short, suf) {
			return false
		}
	}
	switch short {
	case "cli", "fpm", "common", "cgi", "embedded", "litespeed", "phpdbg", "dbg", "devel", "zts", "pear":
		return false
	}
	return true
}

func installedPackages(ctx context.Context, v string) map[string]string {
	out := map[string]string{}
	r, err := execx.Run(ctx, 20*time.Second, "/usr/bin/rpm", "-qa", "--qf", "%{NAME}|%{VERSION}\n", phpPrefix(v)+"*")
	if err != nil {
		return out
	}
	for _, line := range strings.Split(r.Stdout, "\n") {
		if n, ver, ok := strings.Cut(strings.TrimSpace(line), "|"); ok {
			out[n] = ver
		}
	}
	return out
}

// ------------------------------------------------------------------ php.versions

type PHPVersion struct {
	Version    string   `json:"version"`
	Installed  bool     `json:"installed"`
	Available  bool     `json:"available"`
	Patch      string   `json:"patch,omitempty"` // 8.4.28
	EOL        string   `json:"eol,omitempty"`
	EOLPassed  bool     `json:"eol_passed"`
	Accounts   []string `json:"accounts"`
	PanelUses  bool     `json:"panel_uses"` // sürümün ortak FPM'i çalışıyor (panel 8.4 ile çalışır)
	Job        *phpJob  `json:"job,omitempty"`
	JobRunning bool     `json:"job_running"`
	JobResult  string   `json:"job_result,omitempty"`
	UpdatesFor int      `json:"updates"` // bekleyen paket güncellemesi
	Missing    bool     `json:"missing"` // hesaplar kullanıyor ama kurulu değil (panel dışında kaldırılmış)
	Protected  bool     `json:"protected"`
}

func phpVersions(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Refresh bool `json:"refresh"` // depo bilgisini yeniden indir (yeni sürüm yayınlandı mı?)
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	lvl := CPULevel()
	if phpMode(lvl) != "full" {
		return map[string]any{"mode": phpMode(lvl), "cpu_level": lvl, "versions": []PHPVersion{}}, nil
	}
	vers := map[string]*PHPVersion{}
	get := func(v string) *PHPVersion {
		if vers[v] == nil {
			vers[v] = &PHPVersion{Version: v, Accounts: []string{}}
		}
		return vers[v]
	}
	rq := []string{"-q", "repoquery", "--qf", "%{name}\n", "php[5-9][0-9]-php-fpm"}
	if p.Refresh {
		rq = append([]string{"--refresh"}, rq...)
		phpRepoMu.Lock()
		phpRepoCache = map[string]repoCache{}
		phpRepoMu.Unlock()
	}
	if r, err := execx.Run(ctx, 120*time.Second, "/usr/bin/dnf", rq...); err == nil {
		for _, n := range strings.Fields(r.Stdout) {
			if m := rePHPPkg.FindStringSubmatch(n); m != nil {
				get(m[1][:1] + "." + m[1][1:]).Available = true
			}
		}
	}
	bins, _ := filepath.Glob("/opt/remi/php[0-9][0-9]/root/usr/sbin/php-fpm")
	for _, b := range bins {
		d := strings.TrimPrefix(strings.Split(b, "/")[3], "php")
		get(d[:1] + "." + d[1:]).Installed = true
	}
	states, _ := allStates()
	for _, s := range states {
		get(s.PHP).Accounts = append(get(s.PHP).Accounts, s.Username)
	}
	// bekleyen güncellemeler (OS güncelleme taramasının önbelleğinden)
	pending := map[string]int{}
	updMu.Lock()
	defer updMu.Unlock()
	if updCache != nil {
		for _, pk := range updCache.Packages {
			if m := rePHPPkg.FindStringSubmatch(pk.Name); m != nil {
				pending[m[1][:1]+"."+m[1][1:]]++
			}
		}
	}
	today := time.Now().Format("2006-01-02")
	_ = syncProtected(ctx)
	protected := map[string]bool{}
	for _, v := range phpInUse(ctx) {
		protected[v] = true
	}
	for v, pv := range vers {
		pv.Missing = !pv.Installed && len(pv.Accounts) > 0
		pv.Protected = protected[v] && pv.Installed
		pv.EOL = phpEOL[v]
		pv.EOLPassed = pv.EOL != "" && pv.EOL < today
		pv.UpdatesFor = pending[v]
		if pv.Installed {
			pv.PanelUses = serviceState(ctx, phpGlobalFPM(v)) == "active"
			if r, err := execx.Run(ctx, 10*time.Second, phpCLI(v), "-r", "echo PHP_VERSION;"); err == nil && r.ExitCode == 0 {
				pv.Patch = strings.TrimSpace(r.Stdout)
			}
		}
		phpJobsMu.Lock()
		if j, ok := phpJobs[v]; ok {
			jj := j
			pv.Job = &jj
		}
		phpJobsMu.Unlock()
		if pv.Job != nil {
			pv.JobRunning, pv.JobResult = jobStatus(ctx, pv.Job.Unit)
		}
	}
	list := make([]PHPVersion, 0, len(vers))
	for _, pv := range vers {
		list = append(list, *pv)
	}
	sort.Slice(list, func(i, j int) bool { return versionLess(list[j].Version, list[i].Version) })
	return map[string]any{"mode": "full", "cpu_level": lvl, "versions": list, "busy": anyPackageJob(ctx)}, nil
}

func versionLess(a, b string) bool {
	pa, pb := strings.Split(a, "."), strings.Split(b, ".")
	for i := 0; i < 2; i++ {
		x, _ := strconv.Atoi(pa[i])
		y, _ := strconv.Atoi(pb[i])
		if x != y {
			return x < y
		}
	}
	return false
}

type versionParam struct {
	Version string `json:"version"`
}

func decodeVersion(raw json.RawMessage) (string, *Error) {
	var p versionParam
	if e := decodeParams(raw, &p); e != nil {
		return "", e
	}
	if err := validate.PHPVersion(p.Version); err != nil {
		return "", Errf("invalid_params", "%v", err)
	}
	if phpMode(CPULevel()) != "full" {
		return "", Errf("limited_mode", "bu işlemci çoklu PHP sürümünü desteklemiyor (x86-64-v3 gerekli)")
	}
	return p.Version, nil
}

func phpInstall(ctx context.Context, raw json.RawMessage) (any, *Error) {
	v, e := decodeVersion(raw)
	if e != nil {
		return nil, e
	}
	if phpInstalled(v) {
		return nil, Errf("conflict", "PHP %s zaten kurulu", v)
	}
	pkgs := []string{"install", "--setopt=strict=0"} // depoda olmayan eklenti tüm kurulumu durdurmasın (dnf 4)
	for _, b := range phpBasePackages {
		pkgs = append(pkgs, phpPrefix(v)+b)
	}
	j, e := startPHPJob(ctx, v, "install", "", pkgs...)
	if e != nil {
		return nil, e
	}
	return j, nil
}

func phpUpdate(ctx context.Context, raw json.RawMessage) (any, *Error) {
	v, e := decodeVersion(raw)
	if e != nil {
		return nil, e
	}
	if !phpInstalled(v) {
		return nil, Errf("not_found", "PHP %s kurulu değil", v)
	}
	j, e := startPHPJob(ctx, v, "update", "", "upgrade", phpPrefix(v)+"*", "php"+strings.ReplaceAll(v, ".", "")+"-runtime")
	if e != nil {
		return nil, e
	}
	updMu.Lock()
	updCache = nil // bitince OS güncelleme taraması yenilensin
	updMu.Unlock()
	return j, nil
}

func phpRemove(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Version string `json:"version"`
		Confirm string `json:"confirm"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	v, e := decodeVersion(json.RawMessage(fmt.Sprintf(`{"version":%q}`, p.Version)))
	if e != nil {
		return nil, e
	}
	if p.Confirm != v {
		return nil, Errf("confirm_required", "confirm alanı sürümle aynı olmalı")
	}
	if !phpInstalled(v) {
		return nil, Errf("not_found", "PHP %s kurulu değil", v)
	}
	states, _ := allStates()
	var users []string
	for _, s := range states {
		if s.PHP == v {
			users = append(users, s.Username)
		}
	}
	if len(users) > 0 {
		return nil, Errf("in_use", "PHP %s şu hesaplarda kullanılıyor: %s", v, strings.Join(users, ", "))
	}
	if serviceState(ctx, phpGlobalFPM(v)) == "active" {
		return nil, Errf("in_use", "PHP %s'in ortak FPM'i çalışıyor (panelin kendisi bu sürümü kullanıyor olabilir)", v)
	}
	n := strings.ReplaceAll(v, ".", "")
	j, e := startPHPJob(ctx, v, "remove", "", "remove", "php"+n+"-*", "php"+n)
	if e != nil {
		return nil, e
	}
	return j, nil
}

// ------------------------------------------------------------------ eklentiler

type PHPExtension struct {
	Name    string `json:"name"`    // ini'deki modül adı (redis, imagick)
	Ini     string `json:"ini"`     // 40-redis.ini
	Enabled bool   `json:"enabled"` // ini satırı etkin
}

type PHPExtPackage struct {
	Package    string         `json:"package"` // php84-php-pecl-redis6
	Short      string         `json:"short"`   // pecl-redis6
	Summary    string         `json:"summary"`
	Installed  bool           `json:"installed"`
	Version    string         `json:"version,omitempty"`
	Base       bool           `json:"base"` // temel paket: kaldırılması önerilmez
	Extensions []PHPExtension `json:"extensions"`
}

// iniExtensions bir ini dosyasındaki extension satırlarını okur
func iniExtensions(path string) []PHPExtension {
	b, err := os.ReadFile(path)
	if err != nil {
		return nil
	}
	var out []PHPExtension
	for _, line := range strings.Split(string(b), "\n") {
		m := reExtLine.FindStringSubmatch(line)
		if m == nil {
			continue
		}
		commented := m[1] != ""
		if !commented && strings.HasPrefix(strings.TrimSpace(line), ";") {
			continue // dağıtımın kendi yorumu: modül zaten kapalı gelmiş, saymıyoruz
		}
		out = append(out, PHPExtension{Name: filepath.Base(m[3]), Ini: filepath.Base(path), Enabled: !commented})
	}
	return out
}

func phpExtensions(ctx context.Context, raw json.RawMessage) (any, *Error) {
	v, e := decodeVersion(raw)
	if e != nil {
		return nil, e
	}
	if !phpInstalled(v) {
		return nil, Errf("not_found", "PHP %s kurulu değil", v)
	}
	inst := installedPackages(ctx, v)
	repo := repoPackages(ctx, v)
	// ini dosyası → sahibi paket
	owner := map[string]string{}
	inis, _ := filepath.Glob(filepath.Join(phpEtc(v), "php.d", "*.ini"))
	if len(inis) > 0 {
		args := append([]string{"-qf", "--qf", "%{NAME}\n"}, inis...)
		if r, err := execx.Run(ctx, 20*time.Second, "/usr/bin/rpm", args...); err == nil {
			names := strings.Split(strings.TrimSpace(r.Stdout), "\n")
			for i, f := range inis {
				if i < len(names) {
					owner[f] = names[i]
				}
			}
		}
	}
	base := map[string]bool{}
	for _, b := range phpBasePackages {
		base[phpPrefix(v)+b] = true
	}
	byPkg := map[string]*PHPExtPackage{}
	add := func(name string) *PHPExtPackage {
		if byPkg[name] == nil {
			byPkg[name] = &PHPExtPackage{Package: name, Short: strings.TrimPrefix(name, phpPrefix(v)), Summary: repo[name], Base: base[name], Extensions: []PHPExtension{}}
		}
		return byPkg[name]
	}
	for name, sum := range repo {
		add(name).Summary = sum
	}
	for name, ver := range inst {
		if !extensionPackage(name) {
			continue
		}
		p := add(name)
		p.Installed, p.Version = true, ver
	}
	for _, f := range inis {
		if pkg, ok := owner[f]; ok && byPkg[pkg] != nil {
			byPkg[pkg].Extensions = append(byPkg[pkg].Extensions, iniExtensions(f)...)
		}
	}
	list := make([]PHPExtPackage, 0, len(byPkg))
	for _, p := range byPkg {
		list = append(list, *p)
	}
	sort.Slice(list, func(i, j int) bool {
		if list[i].Installed != list[j].Installed {
			return list[i].Installed
		}
		return list[i].Short < list[j].Short
	})
	phpJobsMu.Lock()
	j, hasJob := phpJobs[v]
	phpJobsMu.Unlock()
	res := map[string]any{"version": v, "packages": list, "busy": anyPackageJob(ctx)}
	if hasJob {
		running, result := jobStatus(ctx, j.Unit)
		res["job"], res["job_running"], res["job_result"] = j, running, result
	}
	return res, nil
}

type extSetParams struct {
	Version string `json:"version"`
	Package string `json:"package"`
	Action  string `json:"action"` // install | remove | enable | disable
	Name    string `json:"name"`   // enable/disable: modül adı
}

func phpExtensionSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p extSetParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	v, e := decodeVersion(json.RawMessage(fmt.Sprintf(`{"version":%q}`, p.Version)))
	if e != nil {
		return nil, e
	}
	if !phpInstalled(v) {
		return nil, Errf("not_found", "PHP %s kurulu değil", v)
	}
	if m := rePHPPkg.FindStringSubmatch(p.Package); m == nil || !strings.HasPrefix(p.Package, phpPrefix(v)) || !extensionPackage(p.Package) {
		return nil, Errf("invalid_params", "geçersiz paket: %q", p.Package)
	}

	switch p.Action {
	case "install":
		if _, ok := repoPackages(ctx, v)[p.Package]; !ok {
			return nil, Errf("not_found", "depoda yok: %s", p.Package)
		}
		return startPHPJob(ctx, v, "ext-install", p.Package, "install", p.Package)
	case "remove":
		for _, b := range phpBasePackages {
			if p.Package == phpPrefix(v)+b {
				return nil, Errf("invalid_params", "temel paket kaldırılamaz; gerekiyorsa modülü kapat")
			}
		}
		return startPHPJob(ctx, v, "ext-remove", p.Package, "remove", p.Package)
	case "enable", "disable":
		return toggleExtension(ctx, v, p.Package, p.Name, p.Action == "enable")
	}
	return nil, Errf("invalid_params", "action install, remove, enable ya da disable olmalı")
}

// toggleExtension ini satırını yorumlar/açar; PHP açılışta uyarı verirse geri alır.
func toggleExtension(ctx context.Context, v, pkg, name string, enable bool) (any, *Error) {
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/rpm", "-ql", pkg)
	if err != nil || r.ExitCode != 0 {
		return nil, Errf("not_found", "paket kurulu değil: %s", pkg)
	}
	var target string
	for _, f := range strings.Split(r.Stdout, "\n") {
		f = strings.TrimSpace(f)
		if filepath.Dir(f) != filepath.Join(phpEtc(v), "php.d") || !reIniName.MatchString(filepath.Base(f)) {
			continue
		}
		for _, x := range iniExtensions(f) {
			if x.Name == name {
				target = f
			}
		}
	}
	if target == "" {
		return nil, Errf("not_found", "%s paketinde %q modülü yok", pkg, name)
	}
	orig, err := os.ReadFile(target)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	lines := strings.Split(string(orig), "\n")
	for i, line := range lines {
		m := reExtLine.FindStringSubmatch(line)
		if m == nil || filepath.Base(m[3]) != name {
			continue
		}
		clean := strings.TrimSpace(line)
		if m[1] != "" {
			clean = strings.TrimSpace(strings.TrimPrefix(clean, strings.TrimSpace(m[1])))
		}
		if enable {
			lines[i] = clean
		} else {
			lines[i] = "; NonePanel kapattı: " + clean
		}
	}
	if err := writeFileAtomic(target, []byte(strings.Join(lines, "\n")), 0o644); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = run(ctx, "/usr/sbin/restorecon", target)
	if warn := phpStartupWarnings(ctx, v); warn != "" {
		_ = writeFileAtomic(target, orig, 0o644)
		return nil, Errf("php_startup", "değişiklik geri alındı, PHP açılışta uyardı: %s", warn)
	}
	reloadPHP(ctx, v)
	return map[string]any{"version": v, "name": name, "enabled": enable}, nil
}

// phpStartupWarnings PHP'yi çalıştırıp açılış uyarılarını yakalar (eksik bağımlılık, hatalı ini)
func phpStartupWarnings(ctx context.Context, v string) string {
	r, err := execx.Run(ctx, 15*time.Second, phpCLI(v), "-d", "display_startup_errors=1", "-r", "echo 'ok';")
	if err != nil {
		return err.Error()
	}
	out := r.Stdout + r.Stderr
	if r.ExitCode != 0 || strings.Contains(out, "Warning") || strings.Contains(out, "Fatal") || strings.Contains(out, "Unable to load") {
		return firstLine(strings.TrimSpace(strings.Replace(out, "ok", "", 1)))
	}
	return ""
}

// reloadPHP bu sürümü kullanan hesapların FPM'ini ve sürümün ortak FPM'ini kesintisiz yeniden yükler
func reloadPHP(ctx context.Context, v string) {
	// eklentisi kapalı hesapların ini klasörü sürümün yeni php.d'siyle eşlensin (#138); onları syncPHPScans yeniden başlatır
	syncPHPScans(ctx)
	units := []string{phpGlobalFPM(v) + ".service"}
	if states, err := allStates(); err == nil {
		for _, s := range states {
			if s.PHP == v && s.Status == "active" {
				units = append(units, "nonepanel-fpm@"+s.Username+".service")
			}
		}
	}
	_ = systemctl(ctx, append([]string{"try-reload-or-restart"}, units...)...)
}

// ------------------------------------------------------------------ php.ini

type iniDef struct {
	Kind string // size | int | bool | tz
	Min  int64
	Max  int64
}

// Panelden değiştirilebilen ayarlar. Değerler sürümün 99-nonepanel.ini dosyasına yazılır.
var iniDefs = map[string]iniDef{
	"memory_limit":                  {"size", 16, 8192},
	"upload_max_filesize":           {"size", 1, 8192},
	"post_max_size":                 {"size", 1, 8192},
	"max_execution_time":            {"int", 0, 3600},
	"max_input_time":                {"int", -1, 3600},
	"max_input_vars":                {"int", 100, 100000},
	"max_file_uploads":              {"int", 1, 1000},
	"default_socket_timeout":        {"int", 1, 600},
	"session.gc_maxlifetime":        {"int", 60, 2592000},
	"opcache.memory_consumption":    {"int", 16, 4096},
	"opcache.max_accelerated_files": {"int", 200, 1000000},
	"opcache.revalidate_freq":       {"int", 0, 3600},
	"realpath_cache_size":           {"size", 1, 64},
	"display_errors":                {"bool", 0, 0},
	"log_errors":                    {"bool", 0, 0},
	"short_open_tag":                {"bool", 0, 0},
	"allow_url_fopen":               {"bool", 0, 0},
	"opcache.enable":                {"bool", 0, 0},
	"opcache.validate_timestamps":   {"bool", 0, 0},
	"zlib.output_compression":       {"bool", 0, 0},
	"date.timezone":                 {"tz", 0, 0},
}

var reSize = regexp.MustCompile(`^([0-9]{1,5})([MG])$`)

// normalizeIni değeri doğrular ve standart biçime çevirir
func normalizeIni(key, val string) (string, error) {
	d, ok := iniDefs[key]
	if !ok {
		return "", errf("bu ayar panelden değiştirilemez: %s", key)
	}
	val = strings.TrimSpace(val)
	switch d.Kind {
	case "size":
		m := reSize.FindStringSubmatch(strings.ToUpper(val))
		if m == nil {
			return "", errf("%s: 128M ya da 1G biçiminde olmalı", key)
		}
		n, _ := strconv.ParseInt(m[1], 10, 64)
		mb := n
		if m[2] == "G" {
			mb = n * 1024
		}
		if mb < d.Min || mb > d.Max {
			return "", errf("%s: %d MB ile %d MB arasında olmalı", key, d.Min, d.Max)
		}
		return m[1] + m[2], nil
	case "int":
		n, err := strconv.ParseInt(val, 10, 64)
		if err != nil || n < d.Min || n > d.Max {
			return "", errf("%s: %d ile %d arasında tam sayı olmalı", key, d.Min, d.Max)
		}
		return strconv.FormatInt(n, 10), nil
	case "bool":
		switch strings.ToLower(val) {
		case "1", "on", "true", "yes":
			return "On", nil
		case "0", "off", "false", "no", "":
			return "Off", nil
		}
		return "", errf("%s: On ya da Off olmalı", key)
	case "tz":
		if _, err := time.LoadLocation(val); err != nil || val == "" || val == "Local" {
			return "", errf("%s: geçerli bir saat dilimi değil", key)
		}
		return val, nil
	}
	return "", errf("bilinmeyen tür")
}

func iniOverridePath(v string) string { return filepath.Join(phpEtc(v), "php.d", "99-nonepanel.ini") }

func readOverrides(v string) map[string]string {
	out := map[string]string{}
	b, err := os.ReadFile(iniOverridePath(v))
	if err != nil {
		return out
	}
	for _, line := range strings.Split(string(b), "\n") {
		if k, val, ok := strings.Cut(line, "="); ok && !strings.HasPrefix(strings.TrimSpace(line), ";") {
			out[strings.TrimSpace(k)] = strings.Trim(strings.TrimSpace(val), `"`)
		}
	}
	return out
}

func phpIniGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	v, e := decodeVersion(raw)
	if e != nil {
		return nil, e
	}
	if !phpInstalled(v) {
		return nil, Errf("not_found", "PHP %s kurulu değil", v)
	}
	keys := make([]string, 0, len(iniDefs))
	for k := range iniDefs {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	// Varsayılanlar PHP'den (ini_get), ayar dosyalarındaki değerler doğrudan dosyalardan okunur:
	// CLI bazı ayarları (max_execution_time=0 vb.) kendisi ezdiği için sitelerin (FPM) gördüğü değeri vermez.
	code := "$o=[];foreach(" + phpArray(keys) + " as $k){$v=ini_get($k);$o[$k]=$v===false?null:(string)$v;}echo json_encode($o);"
	r, err := execx.Run(ctx, 15*time.Second, phpCLI(v), "-r", code)
	if err != nil || r.ExitCode != 0 {
		return nil, Errf("failed", "PHP okunamadı: %s", firstLine(r.Stderr))
	}
	var eff map[string]*string
	if err := json.Unmarshal([]byte(r.Stdout), &eff); err != nil {
		return nil, Errf("failed", "PHP çıktısı çözülemedi")
	}
	fileVals := iniFileValues(v)
	loaded := loadedModules(ctx, v)
	type item struct {
		Key       string `json:"key"`
		Kind      string `json:"kind"`
		Value     string `json:"value"`     // sitelerin gördüğü değer
		Override  string `json:"override"`  // panelin yazdığı (yoksa boş)
		Available bool   `json:"available"` // eklentisi yüklü değilse (opcache) false
	}
	ov := readOverrides(v)
	items := []item{}
	for _, k := range keys {
		it := item{Key: k, Kind: iniDefs[k].Kind, Override: ov[k], Available: !strings.HasPrefix(k, "opcache.") || loaded["zend opcache"]}
		if fv, ok := fileVals[k]; ok {
			it.Value = fv
		} else if eff[k] != nil {
			it.Value = *eff[k]
		}
		if it.Available {
			if it.Kind == "bool" {
				it.Value = map[bool]string{true: "On", false: "Off"}[it.Value == "1" || strings.EqualFold(it.Value, "on")]
			}
		}
		items = append(items, it)
	}
	return map[string]any{"version": v, "settings": items}, nil
}

// iniFileValues php.ini ve php.d/*.ini'deki ayarları PHP'nin okuduğu sırayla okur (sonraki kazanır)
func iniFileValues(v string) map[string]string {
	out := map[string]string{}
	files := []string{filepath.Join(phpEtc(v), "php.ini")}
	more, _ := filepath.Glob(filepath.Join(phpEtc(v), "php.d", "*.ini"))
	sort.Strings(more)
	for _, f := range append(files, more...) {
		b, err := os.ReadFile(f)
		if err != nil {
			continue
		}
		for _, line := range strings.Split(string(b), "\n") {
			t := strings.TrimSpace(line)
			if t == "" || t[0] == ';' || t[0] == '[' {
				continue
			}
			k, val, ok := strings.Cut(t, "=")
			if !ok {
				continue
			}
			k = strings.TrimSpace(k)
			if _, want := iniDefs[k]; !want {
				continue
			}
			if i := strings.Index(val, ";"); i >= 0 && !strings.Contains(val[:i], `"`) {
				val = val[:i]
			}
			out[k] = strings.Trim(strings.TrimSpace(val), `"`)
		}
	}
	return out
}

func loadedModules(ctx context.Context, v string) map[string]bool {
	out := map[string]bool{}
	if r, err := execx.Run(ctx, 15*time.Second, phpCLI(v), "-m"); err == nil {
		for _, l := range strings.Split(r.Stdout, "\n") {
			if l = strings.TrimSpace(l); l != "" && l[0] != '[' {
				out[strings.ToLower(l)] = true
			}
		}
	}
	return out
}

func phpArray(keys []string) string {
	q := make([]string, len(keys))
	for i, k := range keys {
		q[i] = "'" + k + "'"
	}
	return "[" + strings.Join(q, ",") + "]"
}

func phpIniSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Version  string            `json:"version"`
		Settings map[string]string `json:"settings"` // "" = panel ayarını kaldır (varsayılana dön)
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	v, e := decodeVersion(json.RawMessage(fmt.Sprintf(`{"version":%q}`, p.Version)))
	if e != nil {
		return nil, e
	}
	if !phpInstalled(v) {
		return nil, Errf("not_found", "PHP %s kurulu değil", v)
	}
	ov := readOverrides(v)
	for k, val := range p.Settings {
		if _, ok := iniDefs[k]; !ok {
			return nil, Errf("invalid_params", "bu ayar panelden değiştirilemez: %s", k)
		}
		if strings.TrimSpace(val) == "" {
			delete(ov, k)
			continue
		}
		n, err := normalizeIni(k, val)
		if err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		ov[k] = n
	}
	// post_max_size, upload_max_filesize'dan küçükse yüklemeler sessizce başarısız olur
	if up, post := ov["upload_max_filesize"], ov["post_max_size"]; up != "" && post != "" && sizeMB(post) < sizeMB(up) {
		return nil, Errf("invalid_params", "post_max_size, upload_max_filesize'dan küçük olamaz")
	}
	keys := make([]string, 0, len(ov))
	for k := range ov {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	var b strings.Builder
	b.WriteString("; NonePanel tarafından üretildi — PHP > php.ini ayarları\n")
	for _, k := range keys {
		if iniDefs[k].Kind == "tz" {
			b.WriteString(k + " = \"" + ov[k] + "\"\n")
		} else {
			b.WriteString(k + " = " + ov[k] + "\n")
		}
	}
	path := iniOverridePath(v)
	orig, _ := os.ReadFile(path)
	if err := writeFileAtomic(path, []byte(b.String()), 0o644); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = run(ctx, "/usr/sbin/restorecon", path)
	if warn := phpStartupWarnings(ctx, v); warn != "" {
		if orig == nil {
			_ = os.Remove(path)
		} else {
			_ = writeFileAtomic(path, orig, 0o644)
		}
		return nil, Errf("php_startup", "değişiklik geri alındı, PHP uyardı: %s", warn)
	}
	reloadPHP(ctx, v)
	return map[string]any{"version": v, "settings": ov}, nil
}

func sizeMB(s string) int64 {
	m := reSize.FindStringSubmatch(strings.ToUpper(s))
	if m == nil {
		return 0
	}
	n, _ := strconv.ParseInt(m[1], 10, 64)
	if m[2] == "G" {
		return n * 1024
	}
	return n
}
