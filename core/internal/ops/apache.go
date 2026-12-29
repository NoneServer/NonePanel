package ops

// Apache uyumluluk modu (karar #109, tasarım #38): .htaccess gereken siteler alan adı bazında
// nginx → Apache arkasına alınır. nginx önde kalır: TLS, WAF, IP engeli, klasör koruması, hotlink, yönlendirmeler.
//
// Yalıtım: her hesabın KENDİ Apache süreci vardır (nonepanel-httpd@<hesap>), hesabın kullanıcısıyla, hesabın
// kaynak dilimi içinde ve FPM ile aynı systemd kafesinde (yalnızca kendi home'unu görür) çalışır; 127.0.0.1'de
// hesaba ayrılmış bir portta dinler. Böylece .htaccess ne yazarsa yazsın başka hesabın dosyasına ya da PHP
// soketine erişemez (ortak "apache" kullanıcısında RewriteRule [P]/[H=] ile bu sınır aşılabiliyordu).
// Ek önlemler: PHP_VALUE / PHP_ADMIN_VALUE fcgi sınırında silinir (havuzun yönetici ayarları değiştirilemez);
// .htaccess'te FileInfo kategorisi yerine izinli yönerge listesi (AddHandler/SetHandler yok: bilinmeyen
// işleyici PHP kaynağını düz metin gösterebilirdi); hesaplar loopback'te bu portlara bağlanamaz (nft).

import (
	"context"
	"encoding/json"
	"fmt"
	"os"
	"path"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"

	"net"
	"strconv"
	"syscall"

	"noneserver.com/nonecore/internal/fm"
	"noneserver.com/nonecore/internal/validate"
)

const (
	apachePortMin  = 18200
	apachePortMax  = 18599
	apacheBin      = "/usr/sbin/httpd"
	apacheDir      = "/etc/httpd/nonepanel"
	apacheModules  = "/etc/httpd/nonepanel/modules.conf" // bileşenin "kurulu" işareti
	apacheAcctDir  = "/etc/httpd/nonepanel/accounts"
	apacheUnitFile = "/etc/systemd/system/nonepanel-httpd@.service"
)

func apacheUnit(u string) string { return "nonepanel-httpd@" + u + ".service" }
func apacheConf(u string) string { return filepath.Join(apacheAcctDir, u+".conf") }
func apacheLog(u string) string  { return filepath.Join(homeRoot, u, "logs", "apache-error.log") }

func init() {
	register(Op{Name: "domain.apache.get", ReadOnly: true, Run: apacheGet})
	register(Op{Name: "domain.apache.set", Run: apacheSet})
	register(Op{Name: "domain.apache.scan", ReadOnly: true, Run: apacheScan})
	register(Op{Name: "domain.apache.fix", Run: apacheFix})
	register(Op{Name: "domain.apache.template", Run: apacheTemplate})
}

func apacheInstalled() bool {
	_, err := os.Stat(apacheModules)
	if err != nil {
		return false
	}
	_, err = os.Stat(apacheBin)
	return err == nil
}

func (s AccountState) apacheOn(host string) bool {
	for _, h := range s.Apache {
		if h == host {
			return true
		}
	}
	return false
}

// apachePortFor site Apache arkasındaysa hesabın Apache portu, değilse 0 (nginx doğrudan sunar)
func (s AccountState) apachePortFor(host string) int {
	if s.ApachePort > 0 && s.apacheOn(host) {
		return s.ApachePort
	}
	return 0
}

// usesApache hesabın en az bir sitesi Apache arkasında mı (FPM soketi ve home ACL'i buna göre)
func (s AccountState) usesApache() bool {
	for _, st := range s.sites() {
		if s.apacheOn(st.Host) {
			return true
		}
	}
	return false
}

// ------------------------------------------------------------------ nginx tarafı

// apacheProxy nginx'ten Apache'ye geçiş; istemcinin gönderdiği X-Forwarded-*/X-Real-IP üzerine yazılır
func apacheProxy(port int, indent string) string {
	l := `proxy_pass http://127.0.0.1:` + strconv.Itoa(port) + `;
proxy_http_version 1.1;
proxy_set_header Connection "";
proxy_set_header Host $host;
proxy_set_header X-Real-IP $remote_addr;
proxy_set_header X-Forwarded-For $remote_addr;
proxy_set_header X-Forwarded-Proto $scheme;
proxy_set_header Proxy "";
proxy_redirect http://$host/ $scheme://$host/;
proxy_read_timeout 300;
`
	var b strings.Builder
	for _, line := range strings.Split(strings.TrimRight(l, "\n"), "\n") {
		b.WriteString(indent + line + "\n")
	}
	return b.String()
}

// apacheBody Apache arkasındaki sitenin nginx gövdesi: önce nginx kuralları, sonra her şey Apache'ye
// (statik dosyalar dahil — .htaccess'teki erişim kuralları onlara da uygulanabilsin)
func apacheBody(root string, port int, r SiteRules, extra string) string {
	upload := 64
	if r.UploadMB > 0 {
		upload = r.UploadMB
	}
	var b strings.Builder
	fmt.Fprintf(&b, "    root %s;\n    client_max_body_size %dm;\n", root, upload)
	b.WriteString("    # Apache uyumluluk modu (karar #109)\n")
	b.WriteString(r.headRules())
	b.WriteString("\n    location ~ /\\.(?!well-known/) { deny all; }\n")
	b.WriteString(extra)
	b.WriteString(r.locationRulesMode(port))
	b.WriteString("    location / {\n")
	b.WriteString(apacheProxy(port, "        "))
	b.WriteString("    }\n")
	return b.String()
}

// ------------------------------------------------------------------ Apache tarafı

// .htaccess'te izin verilen FileInfo yönergeleri. Kategori olarak FileInfo verilmez: AddHandler/SetHandler
// (bilinmeyen işleyici PHP dosyasını düz metin sunar), ProxyFCGISetEnvIf (PHP_VALUE silmeyi geri alır) dışarıda.
var apacheOverrideList = []string{
	"RewriteEngine", "RewriteBase", "RewriteCond", "RewriteRule", "RewriteOptions",
	"Redirect", "RedirectMatch", "RedirectPermanent", "RedirectTemp",
	"ErrorDocument", "AddDefaultCharset", "FileETag", "ForceType", "ServerSignature", "LimitRequestBody",
	"AddType", "AddCharset", "AddEncoding", "AddLanguage", "DefaultLanguage", "RemoveType", "RemoveHandler", "RemoveEncoding",
	"SetEnv", "UnsetEnv", "SetEnvIf", "SetEnvIfNoCase", "SetEnvIfExpr", "BrowserMatch", "BrowserMatchNoCase",
	"Header", "RequestHeader",
	"ExpiresActive", "ExpiresByType", "ExpiresDefault",
	"AddOutputFilterByType", "LanguagePriority", "ForceLanguagePriority",
}

// ortak modül listesi ve güvenlik ayarları; her hesabın yapılandırması bunu içerir
const apacheModulesConf = `# NonePanel — Apache uyumluluk modu ortak ayarları (karar #109). NoneCore üretir; elle değiştirmeyin.
LoadModule mpm_event_module modules/mod_mpm_event.so
LoadModule systemd_module modules/mod_systemd.so
LoadModule unixd_module modules/mod_unixd.so
LoadModule log_config_module modules/mod_log_config.so
LoadModule authz_core_module modules/mod_authz_core.so
LoadModule authz_host_module modules/mod_authz_host.so
LoadModule authz_user_module modules/mod_authz_user.so
LoadModule authz_groupfile_module modules/mod_authz_groupfile.so
LoadModule authn_core_module modules/mod_authn_core.so
LoadModule authn_file_module modules/mod_authn_file.so
LoadModule auth_basic_module modules/mod_auth_basic.so
LoadModule access_compat_module modules/mod_access_compat.so
LoadModule alias_module modules/mod_alias.so
LoadModule dir_module modules/mod_dir.so
LoadModule autoindex_module modules/mod_autoindex.so
LoadModule env_module modules/mod_env.so
LoadModule setenvif_module modules/mod_setenvif.so
LoadModule mime_module modules/mod_mime.so
LoadModule negotiation_module modules/mod_negotiation.so
LoadModule rewrite_module modules/mod_rewrite.so
LoadModule headers_module modules/mod_headers.so
LoadModule expires_module modules/mod_expires.so
LoadModule filter_module modules/mod_filter.so
LoadModule deflate_module modules/mod_deflate.so
LoadModule version_module modules/mod_version.so
LoadModule remoteip_module modules/mod_remoteip.so
LoadModule proxy_module modules/mod_proxy.so
LoadModule proxy_fcgi_module modules/mod_proxy_fcgi.so

ServerName localhost
ServerTokens Prod
ServerSignature Off
TraceEnable Off
HostnameLookups Off
UseCanonicalName Off
Timeout 300
KeepAlive On
KeepAliveTimeout 5
StartServers 1
ServerLimit 2
ThreadLimit 10
ThreadsPerChild 10
MaxRequestWorkers 20
MinSpareThreads 5
MaxSpareThreads 15
LogLevel warn
TypesConfig /etc/mime.types
DirectoryIndex index.php index.html index.htm
AccessFileName .htaccess
EnableSendfile On

# gerçek istemci adresi ve şema nginx'ten (nginx bu başlıkları her istekte üzerine yazar)
RemoteIPHeader X-Real-IP
RemoteIPInternalProxy 127.0.0.1
SetEnvIf X-Forwarded-Proto "^https$" HTTPS=on
RequestHeader unset Proxy early

<Directory />
    Options None
    AllowOverride None
    Require all denied
</Directory>
<FilesMatch "^\.(ht|user\.ini)">
    Require all denied
</FilesMatch>
<Proxy "*">
    Require all denied
</Proxy>
# fcgi sınırı: .htaccess (SetEnv, RewriteRule [E=]) PHP-FPM havuzunun ayarlarını değiştiremez
ProxyFCGISetEnvIf "true" !PHP_VALUE
ProxyFCGISetEnvIf "true" !PHP_ADMIN_VALUE
`

const apacheUnitText = `# NonePanel: hesaba ait Apache (Apache uyumluluk modu, karar #109). Hesabın kullanıcısıyla, hesabın diliminde
# ve PHP-FPM ile aynı kafeste çalışır: yalnızca kendi home'unu görür, yetkisi yoktur.
[Unit]
Description=NonePanel Apache account %i
After=network.target nonepanel-nft.service nonepanel-fpm@%i.service
PartOf=nonepanel-accounts.target

[Service]
Type=notify
User=%i
Group=%i
ExecStart=/usr/sbin/httpd -DFOREGROUND -f /etc/httpd/nonepanel/accounts/%i.conf
ExecReload=/bin/kill -USR1 $MAINPID
KillMode=mixed
Slice=nonepanel-u-%i.slice
OOMScoreAdjust=300
RuntimeDirectory=nonepanel-httpd/%i
RuntimeDirectoryMode=0700
PrivateTmp=yes
PrivateDevices=yes
ProtectSystem=strict
ProtectHome=tmpfs
BindPaths=/home/%i
ReadWritePaths=/home/%i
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
`

func renderApacheConf(s AccountState) string {
	var b strings.Builder
	fmt.Fprintf(&b, "# NonePanel tarafından üretildi — elle yapılan değişiklikler üzerine yazılır\n# hesap: %s\n", s.Username)
	fmt.Fprintf(&b, "ServerRoot \"/etc/httpd\"\nInclude %s\nListen 127.0.0.1:%d\n", apacheModules, s.ApachePort)
	fmt.Fprintf(&b, "PidFile /run/nonepanel-httpd/%[1]s/httpd.pid\nDefaultRuntimeDir /run/nonepanel-httpd/%[1]s\nErrorLog \"%[2]s\"\n", s.Username, apacheLog(s.Username))
	// tanımsız ad: hiçbir şey sunulmaz (ilk sanal sunucu varsayılandır)
	fmt.Fprintf(&b, "\n<VirtualHost 127.0.0.1:%d>\n    ServerName nonepanel-apache.invalid\n    <Location />\n        Require all denied\n    </Location>\n</VirtualHost>\n", s.ApachePort)
	for _, st := range s.sites() {
		if !s.apacheOn(st.Host) {
			continue
		}
		fmt.Fprintf(&b, "\n<VirtualHost 127.0.0.1:%d>\n    ServerName %s\n", s.ApachePort, st.Host)
		if st.WWW {
			fmt.Fprintf(&b, "    ServerAlias www.%s\n", st.Host)
		}
		fmt.Fprintf(&b, "    DocumentRoot \"%s\"\n", st.Root)
		fmt.Fprintf(&b, "    <Directory \"%s\">\n", st.Root)
		b.WriteString("        Options SymLinksIfOwnerMatch\n")
		b.WriteString("        AllowOverride AuthConfig Indexes Limit Options=Indexes,MultiViews,SymLinksIfOwnerMatch,FollowSymLinks\n")
		b.WriteString("        AllowOverrideList " + strings.Join(apacheOverrideList, " ") + "\n")
		b.WriteString("        Require all granted\n    </Directory>\n")
		fmt.Fprintf(&b, "    <FilesMatch \"\\.php$\">\n        <If \"-f %%{REQUEST_FILENAME}\">\n            SetHandler \"proxy:unix:/run/nonepanel-fpm/%[1]s/php.sock|fcgi://np-%[1]s\"\n        </If>\n    </FilesMatch>\n", s.Username)
		b.WriteString("</VirtualHost>\n")
	}
	return b.String()
}

// apacheTest yapılandırmayı hesabın kullanıcısıyla dener (süreç de o kullanıcıyla okuyacak)
func apacheTest(ctx context.Context, s AccountState, conf string) error {
	// çalışma dizini systemd'nin (RuntimeDirectory) oluşturduğuyla aynı: test birim başlamadan da geçebilsin
	_ = os.Mkdir("/run/nonepanel-httpd", 0o755)
	_ = os.Chmod("/run/nonepanel-httpd", 0o755) // hesaplar kendi alt dizinlerine geçebilsin (içi 0700)
	rd := filepath.Join("/run/nonepanel-httpd", s.Username)
	if err := os.MkdirAll(rd, 0o700); err != nil {
		return err
	}
	_ = os.Chown(rd, s.UID, s.GID)
	if err := run(ctx, "/usr/bin/setpriv", "--reuid="+strconv.Itoa(s.UID), "--regid="+strconv.Itoa(s.GID), "--clear-groups",
		"--inh-caps=-all", "--bounding-set=-all", "--no-new-privs", "--", apacheBin, "-t", "-f", conf); err != nil {
		return errf("Apache yapılandırma testi başarısız: %w", err)
	}
	return nil
}

// apachePortFree hesaba Apache portu ayırır (kayıtlardaki ve dinlenen portlar hariç)
func apachePortFree(self string) (int, error) {
	used := map[int]bool{}
	if states, err := allStates(); err == nil {
		for _, x := range states {
			if x.Username != self && x.ApachePort > 0 {
				used[x.ApachePort] = true
			}
		}
	}
	for p := apachePortMin; p <= apachePortMax; p++ {
		if used[p] {
			continue
		}
		if l, err := net.Listen("tcp", "127.0.0.1:"+strconv.Itoa(p)); err == nil {
			l.Close()
			return p, nil
		}
	}
	return 0, errf("Apache için boş port kalmadı (%d-%d)", apachePortMin, apachePortMax)
}

// writeApache hesabın Apache'sini kayıtla eşler (nginx'ten ÖNCE: nginx'in yönlendireceği site hazır olsun).
// Hiç Apache sitesi yoksa ya da hesap askıdaysa süreç durur. Başarısızsa eski yapılandırma geri konur.
func writeApache(ctx context.Context, s AccountState) error {
	conf, unit := apacheConf(s.Username), apacheUnit(s.Username)
	want := s.usesApache() && s.Status != "suspended"
	if !apacheInstalled() {
		if want {
			return errf("Apache bileşeni kurulu değil")
		}
		return nil
	}
	old, oerr := os.ReadFile(conf)
	if !want {
		if oerr == nil {
			_ = systemctl(ctx, "disable", "--now", unit)
			_ = os.Remove(conf)
		}
		return nil
	}
	if s.ApachePort == 0 {
		return errf("Apache portu ayrılmamış")
	}
	text := renderApacheConf(s)
	running := showProps(ctx, unit, "ActiveState")["ActiveState"] == "active"
	if oerr == nil && string(old) == text && running {
		return nil
	}
	if err := os.MkdirAll(apacheAcctDir, 0o755); err != nil {
		return err
	}
	if err := writeFileAtomic(conf, []byte(text), 0o640); err != nil {
		return err
	}
	_ = os.Chown(conf, 0, s.GID) // hesabın Apache'si okur, diğer hesaplar okuyamaz
	_ = os.Chmod(conf, 0o640)
	restore := func() {
		if oerr == nil {
			_ = writeFileAtomic(conf, old, 0o640)
			_ = os.Chown(conf, 0, s.GID)
		} else {
			_ = os.Remove(conf)
			_ = systemctl(ctx, "disable", "--now", unit)
		}
	}
	if err := apacheTest(ctx, s, conf); err != nil {
		restore()
		return err
	}
	action := "reload"
	if !running {
		action = "restart"
		_ = systemctl(ctx, "enable", unit)
	}
	if err := systemctl(ctx, action, unit); err != nil {
		restore()
		if oerr == nil {
			_ = systemctl(ctx, "restart", unit)
		}
		return errf("Apache başlatılamadı: %w", err)
	}
	return nil
}

// apacheSyncAll açılışta ve bileşen kurulunca: tüm hesapların Apache'si kayıtlarla eşlenir
func apacheSyncAll(ctx context.Context) {
	if !apacheInstalled() {
		return
	}
	states, err := allStates()
	if err != nil {
		return
	}
	want := map[string]bool{}
	for _, s := range states {
		want[s.Username+".conf"] = true
		if err := writeApache(ctx, s); err != nil {
			fmt.Fprintf(os.Stderr, "apache %s: %v\n", s.Username, err)
		}
	}
	if ents, err := os.ReadDir(apacheAcctDir); err == nil {
		for _, e := range ents {
			if !want[e.Name()] {
				u := strings.TrimSuffix(e.Name(), ".conf")
				_ = systemctl(ctx, "disable", "--now", apacheUnit(u))
				_ = os.Remove(filepath.Join(apacheAcctDir, e.Name()))
			}
		}
	}
}

// apacheRemoveAccount hesap silinirken
func apacheRemoveAccount(ctx context.Context, u string) {
	if _, err := os.Stat(apacheConf(u)); err == nil {
		_ = systemctl(ctx, "disable", "--now", apacheUnit(u))
		_ = os.Remove(apacheConf(u))
	}
}

// ------------------------------------------------------------------ bileşen

func apacheSetup(ctx context.Context) error {
	if err := os.MkdirAll(apacheAcctDir, 0o755); err != nil {
		return err
	}
	// hesap portları SELinux'ta web portu (httpd_t dinleyebilsin, nginx bağlanabilsin)
	rng := fmt.Sprintf("%d-%d", apachePortMin, apachePortMax)
	if err := run(ctx, "/usr/sbin/semanage", "port", "-a", "-t", "http_port_t", "-p", "tcp", rng); err != nil {
		if err2 := run(ctx, "/usr/sbin/semanage", "port", "-m", "-t", "http_port_t", "-p", "tcp", rng); err2 != nil {
			return err
		}
	}
	if err := writeFileAtomic(apacheUnitFile, []byte(apacheUnitText), 0o644); err != nil {
		return err
	}
	if err := systemctl(ctx, "daemon-reload"); err != nil {
		return err
	}
	// dağıtımın ortak Apache servisi kullanılmaz (80 portunu nginx tutar): maskelenir, hiçbir yoldan başlatılamaz
	_ = systemctl(ctx, "disable", "--now", "httpd.service")
	_ = systemctl(ctx, "mask", "httpd.service")
	_ = systemctl(ctx, "reset-failed", "httpd.service")
	// modules.conf bileşenin "kurulu" işaretidir: en son yazılır
	if err := writeFileAtomic(apacheModules, []byte(apacheModulesConf), 0o644); err != nil {
		return err
	}
	apacheSyncAll(ctx)
	return nil
}

func apacheTeardown(ctx context.Context) error {
	if in := apacheInUse(); len(in) > 0 {
		return errf("Apache arkasında %d site var (%s); önce Alan adları → Apache modu'ndan nginx'e döndür", len(in), strings.Join(in, ", "))
	}
	_ = os.RemoveAll(apacheDir)
	_ = os.Remove(apacheUnitFile)
	_ = systemctl(ctx, "unmask", "httpd.service")
	_ = systemctl(ctx, "daemon-reload")
	_ = run(ctx, "/usr/sbin/semanage", "port", "-d", "-t", "http_port_t", "-p", "tcp", fmt.Sprintf("%d-%d", apachePortMin, apachePortMax))
	return nil
}

// apacheInUse bileşen kaldırılmadan önce (panel uyarısı ve kaldırma reddi için)
func apacheInUse() []string {
	states, err := allStates()
	if err != nil {
		return nil
	}
	var out []string
	for _, s := range states {
		for _, st := range s.sites() {
			if s.apacheOn(st.Host) {
				out = append(out, st.Host)
			}
		}
	}
	return out
}

// ------------------------------------------------------------------ işlemler

type apacheParams struct {
	Username string `json:"username"`
	Host     string `json:"host"`
}

func apacheLoad(raw json.RawMessage, p any, base *apacheParams) (AccountState, site, *Error) {
	if e := decodeParams(raw, p); e != nil {
		return AccountState{}, site{}, e
	}
	if err := validate.Username(base.Username); err != nil {
		return AccountState{}, site{}, Errf("invalid_params", "%v", err)
	}
	base.Host = cleanDomain(base.Host)
	s, e := loadState(base.Username)
	if e != nil {
		return s, site{}, e
	}
	for _, st := range s.sites() {
		if st.Host == base.Host {
			return s, st, nil
		}
	}
	return s, site{}, Errf("not_found", "%s bu hesapta yok", base.Host)
}

// apacheLogTail hesabın Apache hata günlüğünün sonu. Dosya hesabın klasöründe: bağlantı izlenmez,
// yalnızca sahibi hesap olan düz dosya okunur (root'un başka bir dosyayı okuyup göstermesi engellenir).
func apacheLogTail(s AccountState, n int) []string {
	out := []string{}
	f, err := os.OpenFile(apacheLog(s.Username), os.O_RDONLY|syscall.O_NOFOLLOW|syscall.O_NONBLOCK, 0)
	if err != nil {
		return out
	}
	defer f.Close()
	var st syscall.Stat_t
	if syscall.Fstat(int(f.Fd()), &st) != nil || st.Mode&syscall.S_IFMT != syscall.S_IFREG || int(st.Uid) != s.UID {
		return out
	}
	const max = 64 << 10
	off := st.Size - max
	if off < 0 {
		off = 0
	}
	b := make([]byte, st.Size-off)
	k, _ := f.ReadAt(b, off)
	lines := strings.Split(strings.TrimRight(string(b[:k]), "\n"), "\n")
	if len(lines) > n {
		lines = lines[len(lines)-n:]
	}
	for _, l := range lines {
		if strings.TrimSpace(l) != "" {
			if len(l) > 400 {
				l = l[:400]
			}
			out = append(out, l)
		}
	}
	return out
}

func apacheGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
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
	sites := []map[string]any{}
	for _, st := range s.sites() {
		sites = append(sites, map[string]any{"host": st.Host, "on": s.apacheOn(st.Host), "root": relRoot(s, st)})
	}
	tpl := []map[string]any{}
	for _, t := range apacheTemplates {
		tpl = append(tpl, map[string]any{"key": t.Key, "title": t.Title, "note": T(ctx, t.Note)})
	}
	return map[string]any{"installed": apacheInstalled(), "sites": sites, "log": apacheLogTail(s, 30), "templates": tpl}, nil
}

func relRoot(s AccountState, st site) string {
	return strings.TrimPrefix(st.Root, filepath.Join(homeRoot, s.Username)+"/")
}

func apacheSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		apacheParams
		On bool `json:"on"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, st, e := apacheLoad(raw, &p, &p.apacheParams)
	if e != nil {
		return nil, e
	}
	if p.On && s.appFor(st.Host) != nil {
		return nil, Errf("conflict", "%s bir Python uygulamasına bağlı; önce uygulamanın alan adını kaldır", st.Host)
	}
	if p.On && !apacheInstalled() {
		return nil, Errf("not_installed", "Apache bileşeni kurulu değil (Servisler → Bileşenler)")
	}
	if p.On == s.apacheOn(st.Host) {
		return map[string]any{"host": st.Host, "on": p.On}, nil
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	old := s
	var list []string
	for _, h := range s.Apache {
		if h != st.Host && s.hasHost(h) {
			list = append(list, h)
		}
	}
	if p.On {
		list = append(list, st.Host)
	}
	sort.Strings(list)
	s.Apache = list
	if s.usesApache() && s.ApachePort == 0 {
		port, err := apachePortFree(s.Username)
		if err != nil {
			return nil, Errf("failed", "%v", err)
		}
		s.ApachePort = port
	}
	if !s.usesApache() {
		s.ApachePort = 0
	}
	// writeVhostReload önce hesabın Apache'sini, sonra nginx'i yazar; kapatırken nginx'in Apache'ye
	// yönlendirmesi kalkmadan Apache durmasın diye önce nginx, sonra Apache
	var err error
	if p.On {
		err = writeVhostReload(ctx, s)
	} else {
		err = writeVhostOnly(ctx, s)
		if err == nil {
			err = writeApache(ctx, s)
		}
	}
	if err != nil {
		_ = writeVhostReload(ctx, old)
		return nil, Errf("failed", "web sunucusu bu ayarı kabul etmedi, eski hale dönüldü: %v", err)
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"host": st.Host, "on": p.On}, nil
}

// ------------------------------------------------------------------ .htaccess denetimi

// HtIssue Apache uyumluluk modunda sorun çıkaracak satır
type HtIssue struct {
	File  string `json:"file"`
	Line  int    `json:"line"`
	Text  string `json:"text"`
	Kind  string `json:"kind"` // php_setting | php_handler | unsupported
	Fixed string `json:"fixed,omitempty"`
}

var (
	reHtPHP       = regexp.MustCompile(`(?i)^\s*(php_value|php_flag|php_admin_value|php_admin_flag)\s+(\S+)\s*(.*?)\s*$`)
	reHtHandler   = regexp.MustCompile(`(?i)^\s*(AddHandler|SetHandler|Action|AddType)\b.*(x-httpd-|php)`)
	reHtSuPHP     = regexp.MustCompile(`(?i)^\s*suPHP_\w+`)
	reHtIfModOpen = regexp.MustCompile(`(?i)^\s*<IfModule\s+(!?)\s*([^>\s]+)\s*>`)
	reHtIfModEnd  = regexp.MustCompile(`(?i)^\s*</IfModule\s*>`)
	reHtDirective = regexp.MustCompile(`^\s*([A-Za-z][A-Za-z0-9_]*)\b`)
	reHtIniKey    = regexp.MustCompile(`^[A-Za-z0-9_.]+$`)
)

// Bu modda .htaccess'te çalışmayacak (500 hatası) yönergeler: elle bakılması gerekenler
var htUnsupported = map[string]bool{
	"addhandler": true, "sethandler": true, "action": true, "script": true,
	"proxypass": true, "proxypassreverse": true, "proxyfcgisetenvif": true, "passenv": true,
	"secruleengine": true, "secfilterengine": true, "secfilterscanpost": true, "secrequestbodyaccess": true,
	"addoutputfilter": true, "setoutputfilter": true, "setinputfilter": true, "addinputfilter": true,
	"rewritemap": true,
}

// absentModule bu sunucuda olmayan modülün <IfModule> bloğu: içi Apache tarafından yok sayılır
func absentModule(name string) bool {
	n := strings.ToLower(name)
	return strings.Contains(n, "php") || strings.Contains(n, "suphp") || strings.Contains(n, "security") ||
		strings.Contains(n, "litespeed") || strings.Contains(n, "lsapi") || strings.Contains(n, "pagespeed") ||
		strings.Contains(n, "fcgid") || strings.Contains(n, "cgi")
}

// analyzeHtaccess içeriği satır satır inceler; düzeltilmiş metni ve .user.ini'ye taşınacak ayarları döndürür
func analyzeHtaccess(file, content string) (issues []HtIssue, fixed string, ini []string) {
	lines := strings.Split(content, "\n")
	var stack []bool // her <IfModule> için: içi yok sayılıyor mu
	ignored := func() bool {
		for _, x := range stack {
			if x {
				return true
			}
		}
		return false
	}
	out := make([]string, 0, len(lines))
	for i, l := range lines {
		trim := strings.TrimSpace(l)
		if m := reHtIfModOpen.FindStringSubmatch(l); m != nil {
			stack = append(stack, m[1] == "" && absentModule(m[2]))
			out = append(out, l)
			continue
		}
		if reHtIfModEnd.MatchString(l) {
			if len(stack) > 0 {
				stack = stack[:len(stack)-1]
			}
			out = append(out, l)
			continue
		}
		if trim == "" || strings.HasPrefix(trim, "#") || ignored() {
			out = append(out, l)
			continue
		}
		show := strings.TrimRight(l, "\r")
		if len(show) > 200 {
			show = show[:200]
		}
		comment := "# NonePanel (Apache uyumluluk): " + strings.TrimLeft(strings.TrimRight(l, "\r"), " \t")
		switch {
		case reHtPHP.MatchString(l):
			m := reHtPHP.FindStringSubmatch(strings.TrimRight(l, "\r"))
			issues = append(issues, HtIssue{File: file, Line: i + 1, Text: show, Kind: "php_setting", Fixed: comment})
			out = append(out, comment)
			if strings.HasPrefix(strings.ToLower(m[1]), "php_admin") {
				continue // yönetici ayarı: kullanıcı .user.ini ile değiştiremez
			}
			v := strings.Trim(m[3], `"'`)
			if strings.EqualFold(m[1], "php_flag") {
				switch strings.ToLower(v) {
				case "on", "1", "true", "yes":
					v = "On"
				default:
					v = "Off"
				}
			} else if v != "" && strings.ContainsAny(v, " ;=\"") {
				v = `"` + strings.ReplaceAll(v, `"`, "") + `"`
			}
			if reHtIniKey.MatchString(m[2]) {
				ini = append(ini, m[2]+" = "+v)
			}
		case reHtSuPHP.MatchString(l), reHtHandler.MatchString(l) && !strings.HasPrefix(strings.ToLower(trim), "addtype"):
			issues = append(issues, HtIssue{File: file, Line: i + 1, Text: show, Kind: "php_handler", Fixed: comment})
			out = append(out, comment)
		default:
			if m := reHtDirective.FindStringSubmatch(l); m != nil && htUnsupported[strings.ToLower(m[1])] {
				issues = append(issues, HtIssue{File: file, Line: i + 1, Text: show, Kind: "unsupported"})
			}
			out = append(out, l)
		}
	}
	return issues, strings.Join(out, "\n"), ini
}

// mergeUserIni var olan .user.ini'ye yeni ayarları ekler (aynı anahtar zaten varsa dokunmaz)
func mergeUserIni(cur string, add []string) (string, bool) {
	have := map[string]bool{}
	for _, l := range strings.Split(cur, "\n") {
		if k, _, ok := strings.Cut(l, "="); ok {
			have[strings.ToLower(strings.TrimSpace(k))] = true
		}
	}
	var b strings.Builder
	b.WriteString(cur)
	changed := false
	for _, a := range add {
		k, _, _ := strings.Cut(a, "=")
		k = strings.ToLower(strings.TrimSpace(k))
		if have[k] {
			continue
		}
		have[k] = true
		if !changed {
			if cur != "" && !strings.HasSuffix(cur, "\n") {
				b.WriteString("\n")
			}
			b.WriteString("; NonePanel: .htaccess'teki php_value/php_flag satırlarından taşındı\n")
			changed = true
		}
		b.WriteString(a + "\n")
	}
	return b.String(), changed
}

type htFound struct {
	Files []fm.HtFile `json:"files"`
	More  bool        `json:"more"`
}

func apacheFind(ctx context.Context, s AccountState, st site) (htFound, *Error) {
	var f htFound
	res, e := runFM(ctx, s, fm.Request{Op: "htfind", Path: relRoot(s, st)}, nil, nil, 60*time.Second)
	if e != nil {
		return f, e
	}
	if err := json.Unmarshal(res, &f); err != nil {
		return f, Errf("failed", "tarama yanıtı okunamadı")
	}
	return f, nil
}

func apacheScan(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p apacheParams
	s, st, e := apacheLoad(raw, &p, &p)
	if e != nil {
		return nil, e
	}
	f, e := apacheFind(ctx, s, st)
	if e != nil {
		return nil, e
	}
	issues := []HtIssue{}
	skipped := []string{}
	for _, h := range f.Files {
		if h.Skipped != "" {
			skipped = append(skipped, h.Path)
			continue
		}
		is, _, _ := analyzeHtaccess(h.Path, h.Content)
		issues = append(issues, is...)
	}
	return map[string]any{"files": len(f.Files), "issues": issues, "skipped": skipped, "more": f.More}, nil
}

func fmWrite(ctx context.Context, s AccountState, rel, content string, mtime int64, isNew bool) *Error {
	c := content
	_, e := runFM(ctx, s, fm.Request{Op: "write", Path: rel, Content: &c, MTime: mtime, New: isNew}, nil, nil, 30*time.Second)
	return e
}

func apacheFix(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p apacheParams
	s, st, e := apacheLoad(raw, &p, &p)
	if e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	f, e := apacheFind(ctx, s, st)
	if e != nil {
		return nil, e
	}
	stamp := time.Now().Format("20060102-150405")
	changed, inis := []string{}, []string{}
	for _, h := range f.Files {
		if h.Skipped != "" {
			continue
		}
		_, fixed, ini := analyzeHtaccess(h.Path, h.Content)
		if fixed == h.Content {
			continue
		}
		// önce yedek (yeni dosya), sonra değişiklik — dosya arada değiştiyse yazılmaz
		if e := fmWrite(ctx, s, h.Path+".np-yedek-"+stamp, h.Content, 0, true); e != nil {
			return nil, e
		}
		if e := fmWrite(ctx, s, h.Path, fixed, h.MTime, false); e != nil {
			return nil, e
		}
		changed = append(changed, h.Path)
		if len(ini) > 0 {
			ip := path.Join(path.Dir(h.Path), ".user.ini")
			cur, mt := "", int64(0)
			isNew := true
			if res, e := runFM(ctx, s, fm.Request{Op: "read", Path: ip}, nil, nil, 15*time.Second); e == nil {
				var r struct {
					Content string `json:"content"`
					MTime   int64  `json:"mtime"`
				}
				if json.Unmarshal(res, &r) == nil {
					cur, mt, isNew = r.Content, r.MTime, false
				}
			}
			if merged, ok := mergeUserIni(cur, ini); ok {
				if e := fmWrite(ctx, s, ip, merged, mt, isNew); e != nil {
					return nil, e
				}
				inis = append(inis, ip)
			}
		}
	}
	return map[string]any{"changed": changed, "user_ini": inis, "backup_suffix": ".np-yedek-" + stamp}, nil
}

// ------------------------------------------------------------------ hazır kurallar

type apacheTpl struct {
	Key, Title, Note, Body string
}

var apacheTemplates = []apacheTpl{
	{Key: "wordpress", Title: "WordPress", Note: "Kalıcı bağlantılar (permalink) için.", Body: `# BEGIN WordPress
<IfModule mod_rewrite.c>
RewriteEngine On
RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
RewriteBase /
RewriteRule ^index\.php$ - [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteRule . /index.php [L]
</IfModule>
# END WordPress
`},
	{Key: "laravel", Title: "Laravel", Note: "Alan adının kök klasörü projenin public klasörü olmalı.", Body: `<IfModule mod_rewrite.c>
    <IfModule mod_negotiation.c>
        Options -MultiViews -Indexes
    </IfModule>
    RewriteEngine On
    RewriteCond %{HTTP:Authorization} .
    RewriteRule .* - [E=HTTP_AUTHORIZATION:%{HTTP:Authorization}]
    RewriteCond %{HTTP:x-xsrf-token} .
    RewriteRule .* - [E=HTTP_X_XSRF_TOKEN:%{HTTP:X-XSRF-Token}]
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_URI} (.+)/$
    RewriteRule ^ %1 [L,R=301]
    RewriteCond %{REQUEST_FILENAME} !-d
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ index.php [L]
</IfModule>
`},
	{Key: "symfony", Title: "Symfony", Note: "Alan adının kök klasörü projenin public klasörü olmalı.", Body: `DirectoryIndex index.php
<IfModule mod_negotiation.c>
    Options -MultiViews
</IfModule>
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteCond %{REQUEST_URI}::$0 ^(/.+)/(.*)::\2$
    RewriteRule .* - [E=BASE:%1]
    RewriteCond %{HTTP:Authorization} .+
    RewriteRule ^ - [E=HTTP_AUTHORIZATION:%0]
    RewriteCond %{ENV:REDIRECT_STATUS} =""
    RewriteRule ^index\.php(?:/(.*)|$) %{ENV:BASE}/$1 [R=301,L]
    RewriteCond %{REQUEST_FILENAME} !-f
    RewriteRule ^ %{ENV:BASE}/index.php [L]
</IfModule>
`},
	{Key: "opencart", Title: "OpenCart", Note: "SEO uyumlu adresler; yönetim panelinde SEO URL'yi de aç.", Body: `Options +SymLinksIfOwnerMatch
<FilesMatch "(?i)((\.tpl|\.twig|\.ini|\.log|(?<!robots)\.txt))">
    Require all denied
</FilesMatch>
RewriteEngine On
RewriteBase /
RewriteRule ^sitemap\.xml$ index.php?route=extension/feed/google_sitemap [L]
RewriteRule ^googlebase\.xml$ index.php?route=extension/feed/google_base [L]
RewriteRule ^system/storage/(.*) index.php?route=error/not_found [L]
RewriteCond %{REQUEST_FILENAME} !-f
RewriteCond %{REQUEST_FILENAME} !-d
RewriteCond %{REQUEST_URI} !.*\.(ico|gif|jpg|jpeg|png|webp|js|css)
RewriteRule ^([^?]*) index.php?_route_=$1 [L,QSA]
`},
	{Key: "prestashop", Title: "PrestaShop", Note: "Temel kurallar; PrestaShop'un yönetim panelinde \"Kolay URL\" kaydedilince kendi dosyasını üretir.", Body: `<IfModule mod_rewrite.c>
RewriteEngine On
RewriteCond %{HTTP:Authorization} ^(.*)
RewriteRule . - [E=HTTP_AUTHORIZATION:%1]
RewriteCond %{REQUEST_FILENAME} -s [OR]
RewriteCond %{REQUEST_FILENAME} -l [OR]
RewriteCond %{REQUEST_FILENAME} -d
RewriteRule ^.*$ - [NC,L]
RewriteRule ^.*$ index.php [NC,L]
</IfModule>
`},
}

func apacheTemplate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		apacheParams
		Name      string `json:"name"`
		Overwrite bool   `json:"overwrite"`
	}
	s, st, e := apacheLoad(raw, &p, &p.apacheParams)
	if e != nil {
		return nil, e
	}
	var tpl *apacheTpl
	for i := range apacheTemplates {
		if apacheTemplates[i].Key == p.Name {
			tpl = &apacheTemplates[i]
		}
	}
	if tpl == nil {
		return nil, Errf("invalid_params", "bilinmeyen şablon: %s", p.Name)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	rel := path.Join(relRoot(s, st), ".htaccess")
	backup := ""
	if res, e := runFM(ctx, s, fm.Request{Op: "read", Path: rel}, nil, nil, 15*time.Second); e == nil {
		if !p.Overwrite {
			return nil, Errf("exists", "sitede zaten bir .htaccess var")
		}
		var r struct {
			Content string `json:"content"`
			MTime   int64  `json:"mtime"`
		}
		if json.Unmarshal(res, &r) == nil {
			backup = rel + ".np-yedek-" + time.Now().Format("20060102-150405")
			if e := fmWrite(ctx, s, backup, r.Content, 0, true); e != nil {
				return nil, e
			}
			if e := fmWrite(ctx, s, rel, tpl.Body, r.MTime, false); e != nil {
				return nil, e
			}
			return map[string]any{"path": rel, "backup": backup}, nil
		}
	}
	if e := fmWrite(ctx, s, rel, tpl.Body, 0, true); e != nil {
		return nil, e
	}
	return map[string]any{"path": rel, "backup": backup}, nil
}
