package ops

// Python uygulamaları (karar #110): Django, Flask, FastAPI vb. hesabın ~/apps/ klasöründen, bağlı alan adında
// nginx → uygulama (127.0.0.1'de hesaba ayrılan port) olarak sunulur.
//
// Yalıtım: her uygulama ayrı systemd servisi (nonepanel-app-<hesap>-<ad>): hesabın kullanıcısıyla, hesabın
// diliminde (kaynak sınırları), PHP-FPM ile aynı kafeste (yalnızca kendi home'u, yetki yok). SELinux, systemd'nin
// home'daki bir dosyayı doğrudan çalıştırmasına izin vermez: ExecStart /usr/bin/env üzerinden başlar.
// Kod yalnızca ~/apps/ altında olabilir (public_html altında kaynak ve .env web'den indirilebilirdi).
// Ortam değişkenleri /etc/nonepanel/apps/<hesap>/<ad>.env (root, 0600): systemd root olarak okur; dosya hesabın
// klasöründe olsaydı bağlantıyla başka dosyalar okutulabilirdi. Kurulum (venv + requirements.txt + gunicorn/
// uvicorn) aynı kafeste geçici birimle; çıktısı günlükte.

import (
	"context"
	"encoding/json"
	"fmt"
	"net"
	"os"
	"path"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/fm"
	"noneserver.com/nonecore/internal/validate"
)

const (
	appPortMin  = 19000
	appPortMax  = 19499
	appMaxCount = 10
	appMaxEnv   = 50
	appEnvDir   = "/etc/nonepanel/apps"
	appUnitDir  = "/etc/systemd/system"
	appUnitPfx  = "nonepanel-app-"
)

// PyApp hesabın Python uygulaması
type PyApp struct {
	Name      string    `json:"name"`
	Host      string    `json:"host,omitempty"` // bağlı alan adı (boş = yalnızca çalışır, yayında değil)
	Root      string    `json:"root"`           // home'a göre: apps/<ad>
	Python    string    `json:"python"`         // 3.12 | 3.13 | 3.14
	Kind      string    `json:"kind"`           // wsgi (gunicorn) | asgi (uvicorn)
	Entry     string    `json:"entry"`          // modül:nesne, ör. proje.wsgi:application, main:app, app:create_app()
	Workers   int       `json:"workers"`        // 1–8
	Port      int       `json:"port"`           // 127.0.0.1
	StaticURL string    `json:"static_url,omitempty"`
	StaticDir string    `json:"static_dir,omitempty"` // home'a göre
	Enabled   bool      `json:"enabled"`              // çalışıyor olmalı mı (askıdan dönüşte, açılışta)
	Install   string    `json:"install,omitempty"`    // son kurulum biriminin adı
	CreatedAt time.Time `json:"created_at"`
}

var (
	reAppName   = regexp.MustCompile(`^[a-z][a-z0-9-]{1,29}$`)
	reAppRoot   = regexp.MustCompile(`^apps/[a-z0-9._-]+(/[a-z0-9._-]+){0,3}$`)
	reAppEntry  = regexp.MustCompile(`^[A-Za-z_][A-Za-z0-9_.]*:[A-Za-z_][A-Za-z0-9_.]*(\(\))?$`)
	reAppStatic = regexp.MustCompile(`^/[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+)*/$`)
	reAppRel    = regexp.MustCompile(`^[A-Za-z0-9._-]+(/[A-Za-z0-9._-]+){0,8}$`)
	reEnvKey    = regexp.MustCompile(`^[A-Za-z_][A-Za-z0-9_]{0,63}$`)
	appPythons  = []string{"3.12", "3.13", "3.14"}
	envReserved = map[string]bool{"PATH": true, "HOME": true, "VIRTUAL_ENV": true, "PYTHONHOME": true}
)

func init() {
	register(Op{Name: "app.list", ReadOnly: true, Run: appList})
	register(Op{Name: "app.save", Run: appSave})
	register(Op{Name: "app.remove", Run: appRemove})
	register(Op{Name: "app.control", Run: appControl})
	register(Op{Name: "app.install", Run: appInstall})
	register(Op{Name: "app.log", ReadOnly: true, Run: appLog})
}

func appUnit(u, name string) string { return appUnitPfx + u + "-" + name + ".service" }
func appEnvFile(u, name string) string {
	return filepath.Join(appEnvDir, u, name+".env")
}

// appPythonsInstalled sunucuda kurulu sürümler
func appPythonsInstalled() []string {
	out := []string{}
	for _, v := range appPythons {
		if _, err := os.Stat("/usr/bin/python" + v); err == nil {
			out = append(out, v)
		}
	}
	return out
}

func (s AccountState) appFor(host string) *PyApp {
	for i := range s.Apps {
		if s.Apps[i].Host != "" && s.Apps[i].Host == host {
			return &s.Apps[i]
		}
	}
	return nil
}

func (s AccountState) appByName(name string) (int, *PyApp) {
	for i := range s.Apps {
		if s.Apps[i].Name == name {
			return i, &s.Apps[i]
		}
	}
	return -1, nil
}

// proxyPortFor site Apache'nin ya da bir Python uygulamasının arkasındaysa onun portu, değilse 0 (#109, #110)
func (s AccountState) proxyPortFor(host string) int {
	if a := s.appFor(host); a != nil && a.Port > 0 && s.Status != "suspended" {
		return a.Port
	}
	return s.apachePortFor(host)
}

// ------------------------------------------------------------------ nginx ve systemd

// appBody uygulamaya bağlı sitenin nginx gövdesi: isteğe bağlı statik klasör, gerisi uygulamaya
func appBody(s AccountState, a PyApp, r SiteRules, extra string) string {
	upload := 64
	if r.UploadMB > 0 {
		upload = r.UploadMB
	}
	var b strings.Builder
	fmt.Fprintf(&b, "    root /usr/share/nginx/html;\n    client_max_body_size %dm;\n", upload)
	fmt.Fprintf(&b, "    # Python uygulaması %s (karar #110)\n", a.Name)
	b.WriteString(r.headRules())
	b.WriteString("\n    location ~ /\\.(?!well-known/) { deny all; }\n")
	b.WriteString(extra)
	if a.StaticURL != "" && a.StaticDir != "" {
		dir := filepath.Join(homeRoot, s.Username, a.StaticDir)
		fmt.Fprintf(&b, "    location ^~ %s {\n        alias %s/;\n        disable_symlinks if_not_owner from=%s;\n        expires 7d; add_header Cache-Control \"public\";\n        location ~ /\\. { deny all; }\n    }\n", a.StaticURL, dir, dir)
	}
	b.WriteString(r.locationRulesMode(a.Port))
	b.WriteString("    location / {\n")
	b.WriteString(apacheProxy(a.Port, "        "))
	b.WriteString("    }\n")
	return b.String()
}

func renderAppUnit(s AccountState, a PyApp) string {
	root := filepath.Join(homeRoot, s.Username, a.Root)
	venv := filepath.Join(root, ".venv")
	var exec string
	if a.Kind == "asgi" {
		entry, factory := strings.TrimSuffix(a.Entry, "()"), ""
		if strings.HasSuffix(a.Entry, "()") {
			factory = " --factory"
		}
		exec = fmt.Sprintf("%s/bin/uvicorn %s%s --host 127.0.0.1 --port %d --workers %d --proxy-headers --forwarded-allow-ips 127.0.0.1", venv, entry, factory, a.Port, a.Workers)
	} else {
		exec = fmt.Sprintf("%s/bin/gunicorn --bind 127.0.0.1:%d --workers %d --timeout 120 --forwarded-allow-ips 127.0.0.1 --access-logfile - --error-logfile - %s", venv, a.Port, a.Workers, a.Entry)
	}
	return fmt.Sprintf(`# NonePanel: Python uygulaması (karar #110) — NoneCore üretir, elle değiştirmeyin
[Unit]
Description=NonePanel Python app %[2]s (%[1]s)
After=network.target nonepanel-nft.service
PartOf=nonepanel-accounts.target
StartLimitIntervalSec=120
StartLimitBurst=5

[Service]
Type=simple
User=%[1]s
Group=%[1]s
WorkingDirectory=%[3]s
Environment=HOME=%[3]s PATH=%[4]s/bin:/usr/bin:/bin VIRTUAL_ENV=%[4]s PYTHONUNBUFFERED=1
EnvironmentFile=-%[5]s
# SELinux: systemd home'daki dosyayı doğrudan çalıştıramaz; sistem programı üzerinden
ExecStart=/usr/bin/env %[6]s
UMask=0027
Slice=nonepanel-u-%[1]s.slice
OOMScoreAdjust=300
PrivateTmp=yes
PrivateDevices=yes
ProtectSystem=strict
ProtectHome=tmpfs
BindPaths=/home/%[1]s
ReadWritePaths=/home/%[1]s
ProtectProc=invisible
ProcSubset=pid
ProtectKernelTunables=yes
ProtectKernelModules=yes
ProtectKernelLogs=yes
ProtectControlGroups=yes
ProtectClock=yes
ProtectHostname=yes
RestrictNamespaces=yes
RestrictRealtime=yes
RestrictSUIDSGID=yes
LockPersonality=yes
NoNewPrivileges=yes
RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6
SystemCallArchitectures=native
CapabilityBoundingSet=
AmbientCapabilities=
OOMPolicy=continue
Restart=on-failure
RestartSec=3

[Install]
WantedBy=nonepanel-accounts.target
`, s.Username, a.Name, root, venv, appEnvFile(s.Username, a.Name), exec)
}

func appVenvReady(s AccountState, a PyApp) bool {
	bin := "gunicorn"
	if a.Kind == "asgi" {
		bin = "uvicorn"
	}
	fi, err := os.Lstat(filepath.Join(homeRoot, s.Username, a.Root, ".venv", "bin", bin))
	return err == nil && fi.Mode().IsRegular()
}

func writeAppUnit(ctx context.Context, s AccountState, a PyApp) error {
	if err := writeFileAtomic(filepath.Join(appUnitDir, appUnit(s.Username, a.Name)), []byte(renderAppUnit(s, a)), 0o644); err != nil {
		return err
	}
	return systemctl(ctx, "daemon-reload")
}

// appApply uygulamanın servisini kayda göre başlatır/durdurur
func appApply(ctx context.Context, s AccountState, a PyApp) error {
	unit := appUnit(s.Username, a.Name)
	if !a.Enabled || s.Status == "suspended" || !appVenvReady(s, a) {
		_ = systemctl(ctx, "disable", "--now", unit)
		return nil
	}
	_ = systemctl(ctx, "reset-failed", unit)
	if err := systemctl(ctx, "enable", unit); err != nil {
		return err
	}
	return systemctl(ctx, "restart", unit)
}

func appWriteEnv(s AccountState, name string, env map[string]string) error {
	dir := filepath.Join(appEnvDir, s.Username)
	if err := os.MkdirAll(dir, 0o700); err != nil {
		return err
	}
	keys := make([]string, 0, len(env))
	for k := range env {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	var b strings.Builder
	b.WriteString("# NonePanel: uygulama ortam değişkenleri (panelden düzenlenir)\n")
	for _, k := range keys {
		v := strings.NewReplacer(`\`, `\\`, `"`, `\"`).Replace(env[k])
		fmt.Fprintf(&b, "%s=\"%s\"\n", k, v)
	}
	return writeFileAtomic(appEnvFile(s.Username, name), []byte(b.String()), 0o600)
}

func appReadEnv(u, name string) map[string]string {
	out := map[string]string{}
	b, err := os.ReadFile(appEnvFile(u, name))
	if err != nil {
		return out
	}
	for _, l := range strings.Split(string(b), "\n") {
		k, v, ok := strings.Cut(l, "=")
		if !ok || strings.HasPrefix(l, "#") {
			continue
		}
		v = strings.TrimSuffix(strings.TrimPrefix(v, `"`), `"`)
		out[k] = strings.NewReplacer(`\"`, `"`, `\\`, `\`).Replace(v)
	}
	return out
}

func appPortFree(self string, taken map[int]bool) (int, error) {
	used := map[int]bool{}
	for p := range taken {
		used[p] = true
	}
	if states, err := allStates(); err == nil {
		for _, x := range states {
			for _, a := range x.Apps {
				used[a.Port] = true
			}
		}
	}
	for p := appPortMin; p <= appPortMax; p++ {
		if used[p] {
			continue
		}
		if l, err := net.Listen("tcp", "127.0.0.1:"+strconv.Itoa(p)); err == nil {
			l.Close()
			return p, nil
		}
	}
	return 0, errf("uygulamalar için boş port kalmadı (%d-%d)", appPortMin, appPortMax)
}

// appPortLabel uygulama portları SELinux'ta web portu (nginx bağlanabilsin); bir kez yapılır
func appPortLabel(ctx context.Context) {
	mark := filepath.Join(appEnvDir, ".port-etiketi")
	if _, err := os.Stat(mark); err == nil {
		return
	}
	rng := fmt.Sprintf("%d-%d", appPortMin, appPortMax)
	if run(ctx, "/usr/sbin/semanage", "port", "-a", "-t", "http_port_t", "-p", "tcp", rng) != nil {
		_ = run(ctx, "/usr/sbin/semanage", "port", "-m", "-t", "http_port_t", "-p", "tcp", rng)
	}
	_ = os.MkdirAll(appEnvDir, 0o700)
	_ = os.WriteFile(mark, []byte(rng+"\n"), 0o600)
}

// appsDir hesabın ~/apps klasörü (home root'a ait; hesap kendisi oluşturamaz)
func appsDir(ctx context.Context, s AccountState) error {
	d := filepath.Join(homeRoot, s.Username, "apps")
	if fi, err := os.Lstat(d); err == nil {
		if !fi.IsDir() || fi.Mode()&os.ModeSymlink != 0 {
			return errf("~/apps bir klasör değil")
		}
		return nil
	}
	if err := os.Mkdir(d, 0o755); err != nil {
		return err
	}
	_ = os.Chown(d, s.UID, s.GID)
	_ = os.Chmod(d, 0o755)
	_ = run(ctx, "/usr/sbin/restorecon", "-R", d)
	return nil
}

// appsStop / appsStart askıya alma, açma ve hesap silme için
func appsStop(ctx context.Context, s AccountState) {
	for _, a := range s.Apps {
		_ = systemctl(ctx, "stop", appUnit(s.Username, a.Name))
	}
}

func appsStart(ctx context.Context, s AccountState) {
	for _, a := range s.Apps {
		_ = appApply(ctx, s, a)
	}
}

func appsPurge(ctx context.Context, u string) {
	ents, _ := os.ReadDir(appUnitDir)
	for _, e := range ents {
		if strings.HasPrefix(e.Name(), appUnitPfx+u+"-") && strings.HasSuffix(e.Name(), ".service") {
			_ = systemctl(ctx, "disable", "--now", e.Name())
			_ = os.Remove(filepath.Join(appUnitDir, e.Name()))
		}
	}
	_ = os.RemoveAll(filepath.Join(appEnvDir, u))
	_ = systemctl(ctx, "daemon-reload")
}

// appSyncAll açılışta: servis dosyaları kayıtlarla eşlenir, fazlalar kaldırılır
func appSyncAll(ctx context.Context) {
	states, err := allStates()
	if err != nil {
		return
	}
	want := map[string]bool{}
	changed := false
	for _, s := range states {
		for _, a := range s.Apps {
			n := appUnit(s.Username, a.Name)
			want[n] = true
			p := filepath.Join(appUnitDir, n)
			if cur, _ := os.ReadFile(p); string(cur) != renderAppUnit(s, a) {
				_ = writeFileAtomic(p, []byte(renderAppUnit(s, a)), 0o644)
				changed = true
			}
		}
	}
	ents, _ := os.ReadDir(appUnitDir)
	for _, e := range ents {
		if strings.HasPrefix(e.Name(), appUnitPfx) && strings.HasSuffix(e.Name(), ".service") && !want[e.Name()] {
			_ = systemctl(ctx, "disable", "--now", e.Name())
			_ = os.Remove(filepath.Join(appUnitDir, e.Name()))
			changed = true
		}
	}
	if changed {
		_ = systemctl(ctx, "daemon-reload")
	}
}

// ------------------------------------------------------------------ işlemler

func appLoad(raw json.RawMessage, p any, user *string) (AccountState, *Error) {
	if e := decodeParams(raw, p); e != nil {
		return AccountState{}, e
	}
	if err := validate.Username(*user); err != nil {
		return AccountState{}, Errf("invalid_params", "%v", err)
	}
	return loadState(*user)
}

func appView(ctx context.Context, s AccountState, a PyApp) map[string]any {
	st := showProps(ctx, appUnit(s.Username, a.Name), "ActiveState", "SubState", "NRestarts", "ActiveEnterTimestamp")
	inst := map[string]any{"running": false, "result": ""}
	if a.Install != "" {
		r, res := jobStatus(ctx, a.Install)
		inst = map[string]any{"running": r, "result": res}
	}
	env := appReadEnv(s.Username, a.Name)
	return map[string]any{"name": a.Name, "host": a.Host, "root": a.Root, "python": a.Python, "kind": a.Kind, "entry": a.Entry,
		"workers": a.Workers, "port": a.Port, "static_url": a.StaticURL, "static_dir": a.StaticDir, "enabled": a.Enabled,
		"state": st["ActiveState"], "sub": st["SubState"], "since": st["ActiveEnterTimestamp"], "installed": appVenvReady(s, a),
		"install": inst, "env": env}
}

func appList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	s, e := appLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	apps := []map[string]any{}
	for _, a := range s.Apps {
		apps = append(apps, appView(ctx, s, a))
	}
	hosts := []map[string]any{}
	for _, st := range s.sites() {
		hosts = append(hosts, map[string]any{"host": st.Host, "apache": s.apacheOn(st.Host)})
	}
	return map[string]any{"apps": apps, "pythons": appPythonsInstalled(), "hosts": hosts, "max": appMaxCount}, nil
}

func appSave(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username  string            `json:"username"`
		Name      string            `json:"name"`
		Create    bool              `json:"create"`
		Host      string            `json:"host"`
		Root      string            `json:"root"`
		Python    string            `json:"python"`
		Kind      string            `json:"kind"`
		Entry     string            `json:"entry"`
		Workers   int               `json:"workers"`
		StaticURL string            `json:"static_url"`
		StaticDir string            `json:"static_dir"`
		Env       map[string]string `json:"env"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := appLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	// doğrulama
	if !reAppName.MatchString(p.Name) {
		return nil, Errf("invalid_params", "uygulama adı küçük harf, rakam ve tire olmalı (2–30 karakter, harfle başlar)")
	}
	idx, cur := s.appByName(p.Name)
	if p.Create && cur != nil {
		return nil, Errf("exists", "bu adla bir uygulama zaten var")
	}
	if !p.Create && cur == nil {
		return nil, Errf("not_found", "uygulama yok: %s", p.Name)
	}
	if p.Create && len(s.Apps) >= appMaxCount {
		return nil, Errf("limit", "bir hesapta en fazla %d uygulama olabilir", appMaxCount)
	}
	if !contains(appPythonsInstalled(), p.Python) {
		return nil, Errf("invalid_params", "Python %s bu sunucuda kurulu değil", p.Python)
	}
	if p.Kind != "wsgi" && p.Kind != "asgi" {
		return nil, Errf("invalid_params", "tür wsgi ya da asgi olmalı")
	}
	if !reAppEntry.MatchString(p.Entry) {
		return nil, Errf("invalid_params", "giriş noktası modül:nesne biçiminde olmalı (ör. proje.wsgi:application ya da main:app)")
	}
	if p.Workers < 1 || p.Workers > 8 {
		return nil, Errf("invalid_params", "işçi sayısı 1 ile 8 arasında olmalı")
	}
	root := p.Root
	if cur != nil {
		root = cur.Root // kök klasör sonradan değişmez (venv ona bağlı)
	} else if root == "" {
		root = "apps/" + p.Name
	}
	if !reAppRoot.MatchString(root) || strings.Contains(root, "..") {
		return nil, Errf("invalid_params", "uygulama klasörü ~/apps/ altında olmalı (ör. apps/%s)", p.Name)
	}
	if (p.StaticURL == "") != (p.StaticDir == "") {
		return nil, Errf("invalid_params", "statik dosyalar için adres ve klasör birlikte verilmeli")
	}
	if p.StaticURL != "" {
		if !reAppStatic.MatchString(p.StaticURL) {
			return nil, Errf("invalid_params", "statik adres / ile başlayıp / ile bitmeli (ör. /static/)")
		}
		if !reAppRel.MatchString(p.StaticDir) || strings.Contains(p.StaticDir, "..") || !strings.HasPrefix(p.StaticDir, root+"/") {
			return nil, Errf("invalid_params", "statik klasör uygulama klasörünün içinde olmalı (ör. %s/staticfiles)", root)
		}
	}
	p.Host = cleanDomain(p.Host)
	if p.Host != "" {
		if !s.hasHost(p.Host) {
			return nil, Errf("not_found", "%s bu hesapta yok", p.Host)
		}
		if s.apacheOn(p.Host) {
			return nil, Errf("conflict", "%s Apache modunda; önce nginx'e döndür", p.Host)
		}
		if o := s.appFor(p.Host); o != nil && o.Name != p.Name {
			return nil, Errf("conflict", "%s zaten %s uygulamasına bağlı", p.Host, o.Name)
		}
	}
	if len(p.Env) > appMaxEnv {
		return nil, Errf("invalid_params", "en fazla %d ortam değişkeni", appMaxEnv)
	}
	for k, v := range p.Env {
		if !reEnvKey.MatchString(k) || envReserved[strings.ToUpper(k)] {
			return nil, Errf("invalid_params", "geçersiz ya da ayrılmış değişken adı: %s", k)
		}
		if len(v) > 4096 || strings.ContainsAny(v, "\n\r\x00") {
			return nil, Errf("invalid_params", "%s: değer tek satır olmalı (en fazla 4096 karakter)", k)
		}
	}

	old := s
	a := PyApp{Name: p.Name, Host: p.Host, Root: root, Python: p.Python, Kind: p.Kind, Entry: p.Entry, Workers: p.Workers,
		StaticURL: p.StaticURL, StaticDir: p.StaticDir, Enabled: true, CreatedAt: time.Now().UTC()}
	if cur != nil {
		a.Port, a.Enabled, a.Install, a.CreatedAt = cur.Port, cur.Enabled, cur.Install, cur.CreatedAt
		if cur.Python != a.Python && appVenvReady(s, *cur) {
			return nil, Errf("conflict", "Python sürümü değişince sanal ortam yeniden kurulmalı: önce \"Yeniden kur\" ile kur, sonra kaydet")
		}
	} else {
		port, err := appPortFree(s.Username, nil)
		if err != nil {
			return nil, Errf("failed", "%v", err)
		}
		a.Port = port
		appPortLabel(ctx)
		if err := appsDir(ctx, s); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		// uygulama klasörü hesabın kimliğiyle (bağlantı izlenmez)
		for _, d := range appDirChain(root) {
			if _, e := runFM(ctx, s, fm.Request{Op: "mkdir", Path: d}, nil, nil, 15*time.Second); e != nil && e.Code != "conflict" {
				return nil, e
			}
		}
	}
	apps := append([]PyApp{}, s.Apps...)
	if idx >= 0 {
		apps[idx] = a
	} else {
		apps = append(apps, a)
	}
	sort.Slice(apps, func(i, j int) bool { return apps[i].Name < apps[j].Name })
	s.Apps = apps

	if err := appWriteEnv(s, a.Name, p.Env); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := writeAppUnit(ctx, s, a); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := appApply(ctx, s, a); err != nil {
		return nil, Errf("failed", "uygulama başlatılamadı: %v", err)
	}
	if cur == nil || cur.Host != a.Host || cur.StaticURL != a.StaticURL || cur.StaticDir != a.StaticDir {
		if err := writeVhostReload(ctx, s); err != nil {
			_ = writeVhostReload(ctx, old)
			return nil, Errf("failed", "nginx bu ayarı kabul etmedi: %v", err)
		}
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return appView(ctx, s, a), nil
}

// appDirChain apps/a/b → [apps/a, apps/a/b] (apps kökü root tarafından oluşturulur)
func appDirChain(root string) []string {
	parts := strings.Split(root, "/")
	var out []string
	for i := 2; i <= len(parts); i++ {
		out = append(out, path.Join(parts[:i]...))
	}
	return out
}

func appRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := appLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	idx, a := s.appByName(p.Name)
	if a == nil {
		return nil, Errf("not_found", "uygulama yok: %s", p.Name)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	removed := *a
	s.Apps = append(append([]PyApp{}, s.Apps[:idx]...), s.Apps[idx+1:]...)
	if removed.Host != "" {
		if err := writeVhostReload(ctx, s); err != nil {
			return nil, Errf("failed", "nginx: %v", err)
		}
	}
	unit := appUnit(s.Username, removed.Name)
	_ = systemctl(ctx, "disable", "--now", unit)
	_ = os.Remove(filepath.Join(appUnitDir, unit))
	_ = os.Remove(appEnvFile(s.Username, removed.Name))
	_ = systemctl(ctx, "daemon-reload")
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"removed": removed.Name, "root": removed.Root}, nil
}

func appControl(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Action   string `json:"action"` // start | stop | restart
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := appLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	idx, a := s.appByName(p.Name)
	if a == nil {
		return nil, Errf("not_found", "uygulama yok: %s", p.Name)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	switch p.Action {
	case "start", "restart":
		if s.Status == "suspended" {
			return nil, Errf("suspended", "hesap askıda")
		}
		if !appVenvReady(s, *a) {
			return nil, Errf("not_installed", "önce uygulamayı kur (sanal ortam ve uygulama sunucusu)")
		}
		s.Apps[idx].Enabled = true
	case "stop":
		s.Apps[idx].Enabled = false
	default:
		return nil, Errf("invalid_params", "işlem start, stop ya da restart olmalı")
	}
	if err := appApply(ctx, s, s.Apps[idx]); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return appView(ctx, s, s.Apps[idx]), nil
}

// kurulum betiği: parametreler argüman olarak (kabuk enjeksiyonu yok), adımlar günlüğe yazılır
const appInstallScript = `set -e
PY="$1"; PKG="$2"; NEW="$3"
if [ "$NEW" = "1" ] && [ -e .venv ]; then echo "== eski sanal ortam kaldırılıyor"; rm -rf .venv; fi
if [ ! -x .venv/bin/python ]; then echo "== sanal ortam: $PY"; "$PY" -m venv .venv; fi
echo "== pip güncelleniyor"; .venv/bin/python -m pip install --disable-pip-version-check -q --upgrade pip
if [ -f requirements.txt ]; then echo "== requirements.txt kuruluyor"; .venv/bin/python -m pip install --disable-pip-version-check -r requirements.txt; else echo "== requirements.txt yok, atlandı"; fi
echo "== uygulama sunucusu: $PKG"; .venv/bin/python -m pip install --disable-pip-version-check -q "$PKG"
echo "== tamam"
`

func appInstall(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Recreate bool   `json:"recreate"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := appLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	idx, a := s.appByName(p.Name)
	if a == nil {
		return nil, Errf("not_found", "uygulama yok: %s", p.Name)
	}
	if s.Status == "suspended" {
		return nil, Errf("suspended", "hesap askıda")
	}
	if a.Install != "" {
		if r, _ := jobStatus(rctx, a.Install); r {
			return nil, Errf("busy", "kurulum sürüyor")
		}
	}
	if !contains(appPythonsInstalled(), a.Python) {
		return nil, Errf("invalid_params", "Python %s bu sunucuda kurulu değil", a.Python)
	}
	root := filepath.Join(homeRoot, s.Username, a.Root)
	if fi, err := os.Lstat(root); err != nil || !fi.IsDir() || fi.Mode()&os.ModeSymlink != 0 {
		return nil, Errf("not_found", "uygulama klasörü yok: ~/%s", a.Root)
	}
	pkg := "gunicorn"
	if a.Kind == "asgi" {
		pkg = "uvicorn[standard]"
	}
	recreate := "0"
	if p.Recreate {
		recreate = "1"
	}
	unit := fmt.Sprintf("nonepanel-appinst-%s-%s-%d", s.Username, a.Name, time.Now().Unix())
	home := "/home/" + s.Username
	args := []string{"--unit=" + unit, "--no-block", "--uid=" + s.Username, "--gid=" + s.Username,
		"--property=Slice=nonepanel-u-" + s.Username + ".slice", "--property=WorkingDirectory=" + root,
		"--property=PrivateTmp=yes", "--property=ProtectSystem=strict", "--property=ProtectHome=tmpfs",
		"--property=BindPaths=" + home, "--property=ReadWritePaths=" + home, "--property=NoNewPrivileges=yes", "--property=OOMScoreAdjust=300",
		"--property=CapabilityBoundingSet=", "--property=RuntimeMaxSec=1800", "--property=UMask=0022",
		"--setenv=HOME=" + root, "--setenv=PIP_NO_INPUT=1",
		"--", "/bin/sh", "-c", appInstallScript, "sh", "/usr/bin/python" + a.Python, pkg, recreate}
	r, err := execx.Run(rctx, 15*time.Second, "/usr/bin/systemd-run", args...)
	if err != nil || r.ExitCode != 0 {
		return nil, Errf("start_failed", "kurulum başlatılamadı: %s", firstLine(r.Stderr))
	}
	s.Apps[idx].Install = unit
	s.Apps[idx].Python = a.Python
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"unit": unit}, nil
}

func appLog(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Kind     string `json:"kind"` // run | install
	}
	s, e := appLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	_, a := s.appByName(p.Name)
	if a == nil {
		return nil, Errf("not_found", "uygulama yok: %s", p.Name)
	}
	// uygulama: servisin çıktısı + systemd'nin onunla ilgili satırları (çöktü, yeniden başladı);
	// kurulum: yalnızca betiğin çıktısı (systemd'nin "Started … /bin/sh -c …" satırı gürültü)
	match := []string{"-u", appUnit(s.Username, a.Name)}
	if p.Kind == "install" {
		if a.Install == "" {
			return map[string]any{"lines": []string{}}, nil
		}
		match = []string{"_SYSTEMD_UNIT=" + a.Install + ".service"}
	}
	r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/journalctl", append(match, "-n", "200", "-o", "cat", "--no-pager")...)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	lines := []string{}
	for _, l := range strings.Split(strings.TrimRight(r.Stdout, "\n"), "\n") {
		if l == "" || l == "-- No entries --" {
			continue
		}
		if len(l) > 500 {
			l = l[:500]
		}
		lines = append(lines, l)
	}
	out := map[string]any{"lines": lines}
	if p.Kind == "install" {
		running, result := jobStatus(ctx, a.Install)
		out["running"], out["result"] = running, result
	}
	return out, nil
}
