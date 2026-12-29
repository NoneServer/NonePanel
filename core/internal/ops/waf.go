package ops

// Web uygulama güvenlik duvarı (karar #103): ModSecurity v3 (libmodsecurity) + nginx bağlayıcısı + OWASP CRS.
// Dağıtımda paket olmadığı için bileşen kurulurken sunucuda, sabitlenmiş ve SHA-256 ile doğrulanmış
// kaynaklardan derlenir (wafbuild.sh, NoneCore'a gömülü); nginx modülü dağıtımın nginx-mod-devel'iyle (aynı ABI).
// nginx'te WAF varsayılan kapalıdır; yalnızca hesap sitelerinin vhost'larına site dosyası eklenir
// (panel portları dışarıda). Modül nginx'le uyumsuz kalırsa (nginx güncellemesi) "waf-guard" WAF'ı kapatıp
// nginx'in çalışmaya devam etmesini sağlar ve yeniden derlemeyi başlatır: site kapanmaz, WAF kısa süre devre dışı kalır.

import (
	"bufio"
	"context"
	_ "embed"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

//go:embed wafbuild.sh
var wafBuildScript string

var (
	wafPrefix    = "/opt/nonepanel/waf"
	wafModule    = "/usr/lib64/nginx/modules/ngx_http_modsecurity_module.so"
	wafLoadConf  = "/usr/share/nginx/modules/mod-nonepanel-modsecurity.conf"
	wafHTTPConf  = "/etc/nginx/conf.d/nonepanel-waf.conf"
	wafSiteDir   = "/etc/nginx/nonepanel-waf"
	wafEtc       = "/etc/nonepanel/waf"
	wafVarDir    = "/var/lib/nonepanel/waf"
	wafLogDir    = "/var/log/nginx/waf"
	wafLog       = "/var/log/nginx/waf/audit.log"
	wafCRS       = "/usr/share/nonepanel/crs"
	wafDropIn    = "/etc/systemd/system/nginx.service.d/nonepanel-waf.conf"
	wafLogrotate = "/etc/logrotate.d/nonepanel-waf"
	reWafPin     = regexp.MustCompile(`(?m)^(MODSEC_VER|CONN_VER|CRS_VER|WP_VER)=(\S+)$`)
	reWafRuleID  = regexp.MustCompile(`^[1-9][0-9]{5}$`)
)

type WafSettings struct {
	Mode      string `json:"mode"`      // off | detect | on
	Paranoia  int    `json:"paranoia"`  // 1 | 2
	Threshold int    `json:"threshold"` // 5 | 7 | 10 | 15
	WordPress bool   `json:"wordpress"`
}

type WafSite struct {
	Mode    string `json:"mode"` // "" (genel ayar) | off | detect | on
	Exclude []int  `json:"exclude"`
}

func init() {
	register(Op{Name: "waf.status", ReadOnly: true, Run: wafStatus})
	register(Op{Name: "waf.settings", Run: wafSettingsSet})
	register(Op{Name: "waf.sites", ReadOnly: true, Run: wafSites})
	register(Op{Name: "waf.site.set", Run: wafSiteSet})
	register(Op{Name: "waf.events", ReadOnly: true, Run: wafEvents})
}

func wafInstalled() bool {
	_, err := os.Stat(wafModule)
	_, err2 := os.Stat(filepath.Join(wafPrefix, "lib"))
	return err == nil && err2 == nil
}

func wafPins() map[string]string {
	m := map[string]string{}
	for _, x := range reWafPin.FindAllStringSubmatch(wafBuildScript, -1) {
		m[x[1]] = x[2]
	}
	return map[string]string{"modsecurity": m["MODSEC_VER"], "connector": m["CONN_VER"], "crs": m["CRS_VER"], "wordpress": m["WP_VER"]}
}

func wafBuild() map[string]string {
	b := map[string]string{}
	readJSON(filepath.Join(wafVarDir, "build.json"), &b)
	return b
}

// wafNeedsBuild: kurulu ama sabitlenen sürümlerden eski ya da koruyucu tarafından kapatılmış
func wafNeedsBuild() bool {
	if !wafInstalled() {
		return false
	}
	b, p := wafBuild(), wafPins()
	for _, k := range []string{"modsecurity", "connector", "crs", "wordpress"} {
		if b[k] != p[k] {
			return true
		}
	}
	return wafDisabledReason() != ""
}

func wafDisabledReason() string {
	var s struct {
		Reason string `json:"reason"`
	}
	readJSON(filepath.Join(wafVarDir, "disabled.json"), &s)
	return s.Reason
}

func loadWafSettings() WafSettings {
	s := WafSettings{Mode: "detect", Paranoia: 1, Threshold: 5, WordPress: true}
	readJSON(filepath.Join(wafVarDir, "settings.json"), &s)
	return s
}

func loadWafSites() map[string]WafSite {
	m := map[string]WafSite{}
	readJSON(filepath.Join(wafVarDir, "sites.json"), &m)
	return m
}

func wafEffective(g WafSettings, s WafSite) string {
	if s.Mode != "" {
		return s.Mode
	}
	return g.Mode
}

// ------------------------------------------------------------------ yapılandırma

const wafBaseConf = `# NonePanel WAF temel ayarları (karar #103) — NoneCore üretir, elle düzenleme
SecRuleEngine On
SecRequestBodyAccess On
SecRule REQUEST_HEADERS:Content-Type "^(?:application(?:/soap\+|/)|text/)xml" "id:200000,phase:1,t:none,t:lowercase,pass,nolog,ctl:requestBodyProcessor=XML"
SecRule REQUEST_HEADERS:Content-Type "^application/json" "id:200001,phase:1,t:none,t:lowercase,pass,nolog,ctl:requestBodyProcessor=JSON"
SecRequestBodyLimit 13107200
SecRequestBodyNoFilesLimit 1048576
SecRequestBodyLimitAction ProcessPartial
SecRequestBodyJsonDepthLimit 512
SecArgumentsLimit 1000
SecRule &ARGS "@ge 1000" "id:200007,phase:2,t:none,log,deny,status:400,msg:'Failed to fully parse request body due to large argument count',severity:2"
SecRule REQBODY_ERROR "!@eq 0" "id:200002,phase:2,t:none,log,deny,status:400,msg:'Failed to parse request body.',logdata:'%{reqbody_error_msg}',severity:2"
SecRule MULTIPART_STRICT_ERROR "!@eq 0" "id:200003,phase:2,t:none,log,deny,status:400,msg:'Multipart request body failed strict validation.'"
SecPcreMatchLimit 1000
SecPcreMatchLimitRecursion 1000
SecResponseBodyAccess Off
SecAuditEngine RelevantOnly
SecAuditLogRelevantStatus "^(?:5|4(?!04))"
SecAuditLogParts ABHZ
SecAuditLogType Serial
SecAuditLogFormat JSON
SecAuditLog /var/log/nginx/waf/audit.log
SecArgumentSeparator &
SecCookieFormat 0
SecUnicodeMapFile /opt/nonepanel/waf/unicode.mapping 20127
SecStatusEngine Off
`

func wafSiteConf(mode string, ex []int) string {
	if mode == "off" || mode == "" {
		return ""
	}
	var b strings.Builder
	b.WriteString("# NonePanel WAF (karar #103) — NoneCore üretir\nmodsecurity on;\n")
	if mode == "detect" {
		b.WriteString("modsecurity_rules 'SecRuleEngine DetectionOnly';\n")
	}
	if len(ex) > 0 {
		ids := make([]string, len(ex))
		for i, x := range ex {
			ids[i] = strconv.Itoa(x)
		}
		fmt.Fprintf(&b, "modsecurity_rules 'SecRuleRemoveById %s';\n", strings.Join(ids, " "))
	}
	return b.String()
}

// wafHostList hesap sitelerinin ad → hesap eşlemesi
func wafHostList() (map[string]string, []string) {
	m := map[string]string{}
	var order []string
	states, _ := allStates()
	for _, s := range states {
		for _, st := range s.sites() {
			m[st.Host] = s.Username
			order = append(order, st.Host)
		}
	}
	return m, order
}

// wafWrite yapılandırma dosyalarını yazar (nginx'i yeniden yüklemez)
func wafWrite() error {
	g := loadWafSettings()
	if !wafInstalled() {
		_ = os.Remove(wafHTTPConf)
		_ = os.RemoveAll(wafSiteDir)
		return nil
	}
	if err := os.MkdirAll(wafEtc, 0o755); err != nil {
		return err
	}
	ex, err := os.ReadFile(filepath.Join(wafCRS, "crs-setup.conf.example"))
	if err != nil {
		return fmt.Errorf("CRS bulunamadı: %v", err)
	}
	setup := string(ex) + fmt.Sprintf("\n# NonePanel ayarları\nSecAction \"id:900000,phase:1,pass,t:none,nolog,tag:'OWASP_CRS',setvar:tx.blocking_paranoia_level=%d\"\n"+
		"SecAction \"id:900110,phase:1,pass,t:none,nolog,tag:'OWASP_CRS',setvar:tx.inbound_anomaly_score_threshold=%d,setvar:tx.outbound_anomaly_score_threshold=4\"\n",
		g.Paranoia, g.Threshold)
	main := "# NonePanel WAF (karar #103) — NoneCore üretir, elle düzenleme\n" +
		"Include " + wafEtc + "/base.conf\nInclude " + wafEtc + "/crs-setup.conf\n"
	if g.WordPress {
		main += "Include " + wafCRS + "/nonepanel-plugins/*-config.conf\nInclude " + wafCRS + "/nonepanel-plugins/*-before.conf\n"
	}
	main += "Include " + wafCRS + "/rules/*.conf\n"
	for f, c := range map[string]string{"base.conf": wafBaseConf, "crs-setup.conf": setup, "main.conf": main} {
		if err := writeFileAtomic(filepath.Join(wafEtc, f), []byte(c), 0o644); err != nil {
			return err
		}
	}
	if err := writeFileAtomic(wafLoadConf, []byte("load_module \""+wafModule+"\";\n"), 0o644); err != nil {
		return err
	}
	_ = os.Remove(wafLoadConf + ".off")
	if err := os.MkdirAll(wafLogDir, 0o700); err != nil {
		return err
	}
	// denetim günlüğünü nginx'in ana süreci (root) açar, işçiler dosya tanıtıcısını devralır: klasör root'un
	_ = os.Chown(wafLogDir, 0, 0)
	_ = os.Chmod(wafLogDir, 0o700)
	if err := writeFileAtomic(wafHTTPConf, []byte("# NonePanel WAF (karar #103): kurallar bir kez yüklenir; siteler kendi dosyasıyla açar\nmodsecurity off;\nmodsecurity_rules_file "+wafEtc+"/main.conf;\n"), 0o644); err != nil {
		return err
	}
	// site dosyaları: yeni klasöre yazılıp yer değiştirilir
	tmp := wafSiteDir + ".new"
	_ = os.RemoveAll(tmp)
	if err := os.MkdirAll(tmp, 0o755); err != nil {
		return err
	}
	hosts, _ := wafHostList()
	sites := loadWafSites()
	if wafDisabledReason() == "" {
		for h := range hosts {
			if c := wafSiteConf(wafEffective(g, sites[h]), sites[h].Exclude); c != "" {
				if err := os.WriteFile(filepath.Join(tmp, h+".conf"), []byte(c), 0o644); err != nil {
					return err
				}
			}
		}
	}
	_ = os.RemoveAll(wafSiteDir + ".old")
	if _, err := os.Stat(wafSiteDir); err == nil {
		if err := os.Rename(wafSiteDir, wafSiteDir+".old"); err != nil {
			return err
		}
	}
	if err := os.Rename(tmp, wafSiteDir); err != nil {
		return err
	}
	_ = os.RemoveAll(wafSiteDir + ".old")
	return nil
}

func userIDs(name string) ([2]int, error) {
	b, err := os.ReadFile("/etc/passwd")
	if err != nil {
		return [2]int{}, err
	}
	for _, l := range strings.Split(string(b), "\n") {
		f := strings.Split(l, ":")
		if len(f) > 3 && f[0] == name {
			u, _ := strconv.Atoi(f[2])
			g, _ := strconv.Atoi(f[3])
			return [2]int{u, g}, nil
		}
	}
	return [2]int{}, fmt.Errorf("kullanıcı yok: %s", name)
}

// wafApply yazar ve nginx'i yeniden yükler; nginx testi geçmezse WAF yapılandırmasını kaldırır (siteler açık kalır)
func wafApply(ctx context.Context) error {
	if err := wafWrite(); err != nil {
		return err
	}
	if err := reloadNginx(ctx); err != nil {
		_ = os.Remove(wafHTTPConf)
		_ = os.RemoveAll(wafSiteDir)
		_ = reloadNginx(ctx)
		return fmt.Errorf("WAF yapılandırması nginx testinden geçmedi; WAF kapatıldı: %v", err)
	}
	return nil
}

// ------------------------------------------------------------------ koruyucu (nginx güncellemesi)

// wafGuardFix nginx testi modül yüzünden başarısızsa WAF'ı kapatır ve yeniden derlemeyi başlatır; düzelttiyse true
func wafGuardFix(ctx context.Context) bool {
	if _, err := os.Stat(wafLoadConf); err != nil {
		return false
	}
	r, err := execx.Run(ctx, 30*time.Second, "/usr/sbin/nginx", "-t")
	if err == nil && r.ExitCode == 0 {
		return false
	}
	out := strings.ToLower(r.Stderr + r.Stdout)
	if !strings.Contains(out, "modsecurity") {
		return false
	}
	_ = os.Rename(wafLoadConf, wafLoadConf+".off")
	_ = os.Remove(wafHTTPConf)
	_ = os.RemoveAll(wafSiteDir)
	_ = writeJSON(filepath.Join(wafVarDir, "disabled.json"), map[string]any{"reason": firstLine(r.Stderr), "at": time.Now().UTC()})
	// yeniden derleme (sabit birim adı: aynı anda bir kez)
	_, _ = execx.Run(ctx, 15*time.Second, "/usr/bin/systemd-run", "--unit=nonepanel-waf-rebuild", "--property=Type=oneshot", "--no-block",
		"--property=TimeoutStartSec=45min", "--", fmBin, "component-setup", "waf", "install")
	fmt.Fprintln(os.Stderr, "nonepanel-waf: modül nginx ile uyumsuz; WAF geçici olarak kapatıldı, yeniden derleniyor")
	return true
}

// WafGuard "nonecore waf-guard" (nginx ExecStartPre)
func WafGuard(args []string) int {
	ctx, cancel := context.WithTimeout(context.Background(), time.Minute)
	defer cancel()
	wafGuardFix(ctx)
	return 0
}

// ------------------------------------------------------------------ bileşen kancaları

// wafLogrotateConf: günlük root'a ait (bkz. wafWrite); "su nginx" ile döndürülemiyordu (güvenlik testi 0.1.4)
var wafLogrotateConf = wafLogDir + "/*.log {\n    daily\n    rotate 7\n    maxsize 100M\n    missingok\n    notifempty\n    compress\n    delaycompress\n    copytruncate\n    su root root\n}\n"

// EnsureWafLogrotate eski kurulumlarda günlük klasörünü ve döndürme ayarını düzeltir
func EnsureWafLogrotate() {
	if _, err := os.Stat(wafLogrotate); err != nil {
		return
	}
	if b, _ := os.ReadFile(wafLogrotate); string(b) != wafLogrotateConf {
		_ = writeFileAtomic(wafLogrotate, []byte(wafLogrotateConf), 0o644)
	}
	if fi, err := os.Stat(wafLogDir); err == nil && fi.IsDir() {
		_ = os.Chown(wafLogDir, 0, 0)
		_ = os.Chmod(wafLogDir, 0o700)
	}
}

func wafInstall(ctx context.Context) error {
	f, err := os.CreateTemp("", "np-wafbuild-*.sh")
	if err != nil {
		return err
	}
	defer os.Remove(f.Name())
	if _, err := f.WriteString(wafBuildScript); err != nil {
		return err
	}
	f.Close()
	cmd := exec.CommandContext(ctx, "/usr/bin/bash", f.Name())
	cmd.Stdout, cmd.Stderr = os.Stdout, os.Stderr
	cmd.Env = []string{"PATH=/usr/sbin:/usr/bin", "LANG=C.UTF-8", "HOME=/root"}
	if err := cmd.Run(); err != nil {
		return fmt.Errorf("WAF derlemesi başarısız: %v", err)
	}
	_ = os.Remove(filepath.Join(wafVarDir, "disabled.json"))
	_ = os.MkdirAll(filepath.Dir(wafDropIn), 0o755)
	// koruyucu pid dosyası silinmeden ÖNCE çalışır: kendi "nginx -t"si pid dosyasını başka SELinux etiketiyle yaratırsa
	// ardından gelen rm onu temizler (yoksa nginx'in kendi testi /run/nginx.pid'i açamaz)
	drop := "# NonePanel WAF (karar #103): modül nginx ile uyumsuzsa WAF'ı kapatıp nginx'in açılmasını sağlar\n[Service]\n" +
		"ExecStartPre=\nExecStartPre=-" + fmBin + " waf-guard\nExecStartPre=/usr/bin/rm -f /run/nginx.pid\nExecStartPre=/usr/sbin/nginx -t\n"
	if err := writeFileAtomic(wafDropIn, []byte(drop), 0o644); err != nil {
		return err
	}
	_ = writeFileAtomic(wafLogrotate, []byte(wafLogrotateConf), 0o644)
	_, _ = execx.Run(ctx, 30*time.Second, "/usr/bin/systemctl", "daemon-reload")
	_, _ = execx.Run(ctx, 60*time.Second, "/usr/sbin/restorecon", "-RF", wafPrefix, wafModule, wafCRS)
	if _, err := os.Stat(filepath.Join(wafVarDir, "settings.json")); err != nil {
		// ilk kurulum: önce yalnızca izle (yanlış alarmları görmek için)
		_ = writeJSON(filepath.Join(wafVarDir, "settings.json"), WafSettings{Mode: "detect", Paranoia: 1, Threshold: 5, WordPress: true})
	}
	return wafApply(ctx)
}

func wafRemove(ctx context.Context) error {
	_ = os.Remove(wafHTTPConf)
	_ = os.RemoveAll(wafSiteDir)
	_ = os.Remove(wafLoadConf)
	_ = os.Remove(wafLoadConf + ".off")
	if err := reloadNginx(ctx); err != nil {
		return err
	}
	// yeniden yüklemede eski işçiler modülü hâlâ kullanıyor olabilir; dosyalar yeniden başlatmada serbest kalır
	_ = os.Remove(wafModule)
	_ = os.Remove(wafDropIn)
	_ = os.Remove(wafLogrotate)
	_, _ = execx.Run(ctx, 30*time.Second, "/usr/bin/systemctl", "daemon-reload")
	_ = os.RemoveAll(wafPrefix)
	_ = os.RemoveAll(wafCRS)
	_ = os.RemoveAll(wafEtc)
	_ = os.Remove(filepath.Join(wafVarDir, "build.json"))
	_ = os.Remove(filepath.Join(wafVarDir, "disabled.json"))
	return nil
}

// ------------------------------------------------------------------ op'lar

func wafStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ngx := ""
	if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/rpm", "-q", "--qf", "%{VERSION}-%{RELEASE}", "nginx"); err == nil && r.ExitCode == 0 {
		ngx = strings.TrimSpace(r.Stdout)
	}
	building, _ := jobStatus(ctx, "nonepanel-waf-rebuild")
	return map[string]any{"installed": wafInstalled(), "building": building, "build": wafBuild(), "pins": wafPins(), "needs_build": wafNeedsBuild(),
		"disabled": wafDisabledReason(), "settings": loadWafSettings(), "nginx": ngx}, nil
}

func wafSettingsSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p WafSettings
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Mode != "off" && p.Mode != "detect" && p.Mode != "on" {
		return nil, Errf("invalid_params", "geçersiz mod")
	}
	if p.Paranoia < 1 || p.Paranoia > 2 {
		return nil, Errf("invalid_params", "geçersiz hassasiyet düzeyi")
	}
	if p.Threshold != 5 && p.Threshold != 7 && p.Threshold != 10 && p.Threshold != 15 {
		return nil, Errf("invalid_params", "geçersiz eşik")
	}
	if !wafInstalled() {
		return nil, Errf("not_installed", "WAF kurulu değil; Servisler → Bileşenler'den kur")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	old := loadWafSettings()
	if err := writeJSON(filepath.Join(wafVarDir, "settings.json"), p); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := wafApply(ctx); err != nil {
		_ = writeJSON(filepath.Join(wafVarDir, "settings.json"), old)
		_ = wafApply(ctx)
		return nil, Errf("failed", "%v", err)
	}
	return p, nil
}

func wafSites(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	g := loadWafSettings()
	sites := loadWafSites()
	hosts, order := wafHostList()
	out := []map[string]any{}
	for _, h := range order {
		s := sites[h]
		if s.Exclude == nil {
			s.Exclude = []int{}
		}
		out = append(out, map[string]any{"host": h, "username": hosts[h], "mode": s.Mode, "effective": wafEffective(g, s), "exclude": s.Exclude})
	}
	return out, nil
}

// kapatılamayan kurallar: temel ayarlar, CRS başlangıç/karar/raporlama kuralları
func wafRuleLocked(id int) bool {
	return (id >= 200000 && id <= 200099) || (id >= 900000 && id <= 901999) || (id >= 949000 && id <= 949999) ||
		(id >= 959000 && id <= 959999) || (id >= 980000 && id <= 980999)
}

func wafSiteSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Host    string   `json:"host"`
		Mode    *string  `json:"mode"`
		Exclude []string `json:"exclude"`
		Add     string   `json:"add"` // tek kural ekle (olay listesinden)
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if !wafInstalled() {
		return nil, Errf("not_installed", "WAF kurulu değil; Servisler → Bileşenler'den kur")
	}
	host := cleanDomain(p.Host)
	hosts, _ := wafHostList()
	if _, ok := hosts[host]; !ok {
		return nil, Errf("not_found", "site bulunamadı: %s", host)
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	sites := loadWafSites()
	s := sites[host]
	old := s
	if p.Mode != nil {
		if *p.Mode != "" && *p.Mode != "off" && *p.Mode != "detect" && *p.Mode != "on" {
			return nil, Errf("invalid_params", "geçersiz mod")
		}
		s.Mode = *p.Mode
	}
	ids := map[int]bool{}
	list := s.Exclude
	if p.Exclude != nil {
		list = nil
		for _, x := range p.Exclude {
			x = strings.TrimSpace(x)
			if x == "" {
				continue
			}
			if !reWafRuleID.MatchString(x) {
				return nil, Errf("invalid_params", "geçersiz kural numarası: %s", x)
			}
			n, _ := strconv.Atoi(x)
			list = append(list, n)
		}
	}
	if p.Add != "" {
		if !reWafRuleID.MatchString(p.Add) {
			return nil, Errf("invalid_params", "geçersiz kural numarası: %s", p.Add)
		}
		n, _ := strconv.Atoi(p.Add)
		list = append(list, n)
	}
	s.Exclude = []int{}
	for _, n := range list {
		if wafRuleLocked(n) {
			return nil, Errf("invalid_params", "%d numaralı kural kapatılamaz (WAF'ın karar kuralı)", n)
		}
		if !ids[n] {
			ids[n] = true
			s.Exclude = append(s.Exclude, n)
		}
	}
	sort.Ints(s.Exclude)
	if len(s.Exclude) > 200 {
		return nil, Errf("too_large", "bir sitede en fazla 200 kural kapatılabilir")
	}
	if s.Mode == "" && len(s.Exclude) == 0 {
		delete(sites, host)
	} else {
		sites[host] = s
	}
	if err := writeJSON(filepath.Join(wafVarDir, "sites.json"), sites); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := wafApply(ctx); err != nil {
		sites[host] = old
		_ = writeJSON(filepath.Join(wafVarDir, "sites.json"), sites)
		_ = wafApply(ctx)
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"host": host, "mode": s.Mode, "effective": wafEffective(loadWafSettings(), s), "exclude": s.Exclude}, nil
}

type WafEvent struct {
	ID      string           `json:"id"`
	Time    string           `json:"time"`
	IP      string           `json:"ip"`
	Host    string           `json:"host"`
	Method  string           `json:"method"`
	URI     string           `json:"uri"`
	Status  int              `json:"status"`
	Blocked bool             `json:"blocked"` // eşik aşıldı (engellendi ya da izleme modunda engellenirdi)
	Rules   []map[string]any `json:"rules"`
}

func trunc(s string, n int) string {
	if len(s) <= n {
		return s
	}
	return s[:n] + "…"
}

func wafEvents(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Host  string `json:"host"`
		Limit int    `json:"limit"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Limit <= 0 || p.Limit > 500 {
		p.Limit = 200
	}
	host := cleanDomain(p.Host)
	f, err := os.Open(wafLog)
	if err != nil {
		return []WafEvent{}, nil
	}
	defer f.Close()
	// yalnızca son 16 MB
	if fi, err := f.Stat(); err == nil && fi.Size() > 16<<20 {
		_, _ = f.Seek(fi.Size()-16<<20, io.SeekStart)
	}
	hosts, _ := wafHostList()
	var out []WafEvent
	sc := bufio.NewScanner(f)
	sc.Buffer(make([]byte, 256<<10), 4<<20)
	for sc.Scan() {
		var t struct {
			Transaction struct {
				ClientIP  string `json:"client_ip"`
				TimeStamp string `json:"time_stamp"`
				UniqueID  string `json:"unique_id"`
				Request   struct {
					Method  string            `json:"method"`
					URI     string            `json:"uri"`
					Headers map[string]string `json:"headers"`
				} `json:"request"`
				Response struct {
					HTTPCode int `json:"http_code"`
				} `json:"response"`
				Messages []struct {
					Message string `json:"message"`
					Details struct {
						RuleID   string `json:"ruleId"`
						Data     string `json:"data"`
						Severity string `json:"severity"`
					} `json:"details"`
				} `json:"messages"`
			} `json:"transaction"`
		}
		if json.Unmarshal(sc.Bytes(), &t) != nil {
			continue
		}
		tr := t.Transaction
		h := ""
		for k, v := range tr.Request.Headers {
			if strings.EqualFold(k, "host") {
				h = cleanDomain(v)
			}
		}
		if i := strings.LastIndex(h, ":"); i > 0 && !strings.Contains(h, "]") {
			h = h[:i]
		}
		h = strings.TrimPrefix(h, "www.")
		if _, ok := hosts[h]; !ok {
			continue // yalnızca panelin sitelerine ait kayıtlar
		}
		if host != "" && h != host {
			continue
		}
		ev := WafEvent{ID: tr.UniqueID, Time: tr.TimeStamp, IP: tr.ClientIP, Host: h, Method: tr.Request.Method, URI: trunc(tr.Request.URI, 300), Status: tr.Response.HTTPCode, Rules: []map[string]any{}}
		for _, m := range tr.Messages {
			id, _ := strconv.Atoi(m.Details.RuleID)
			if id == 949110 || id == 200002 || id == 200003 || id == 200007 {
				ev.Blocked = true
			}
			if id >= 949000 && id <= 949999 || id >= 980000 && id <= 980999 {
				continue
			}
			ev.Rules = append(ev.Rules, map[string]any{"id": id, "msg": trunc(m.Message, 200), "data": trunc(m.Details.Data, 200)})
		}
		if len(ev.Rules) == 0 {
			continue
		}
		out = append(out, ev)
	}
	// en yeniler önce
	for i, j := 0, len(out)-1; i < j; i, j = i+1, j-1 {
		out[i], out[j] = out[j], out[i]
	}
	if len(out) > p.Limit {
		out = out[:p.Limit]
	}
	if out == nil {
		out = []WafEvent{}
	}
	return out, nil
}
