package ops

// Ek alan adları, alt alan adları ve yönlendirmeler (karar #70).
//
// Birincil alan adı /home/<hesap>/public_html'de kalır. Ek alan adı ve alt alan
// adı aynı Linux kullanıcısıyla, aynı PHP-FPM havuzuyla /home/<hesap>/<ad>/public_html
// klasöründen yayınlanır. Her alan adının kendi sertifikası olabilir.

import (
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"slices"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/validate"
)

// SiteDomain hesabın birincil alan adı dışındaki bir alan adı.
type SiteDomain struct {
	Name      string    `json:"name"`
	Kind      string    `json:"kind"`              // addon | sub
	WWW       bool      `json:"www"`               // www.<ad> da yayınlansın
	DocRoot   string    `json:"docroot,omitempty"` // ana dizine göre özel klasör; boş = <ad>/public_html
	SSL       *SSLState `json:"ssl,omitempty"`
	CreatedAt time.Time `json:"created_at"`
}

// Redirect bir alan adındaki adresi başka bir adrese yönlendirir.
type Redirect struct {
	ID       string `json:"id"`
	Host     string `json:"host"` // hesabın alan adlarından biri
	Path     string `json:"path"` // "/" = tüm site
	To       string `json:"to"`
	Code     int    `json:"code"`      // 301 | 302
	KeepPath bool   `json:"keep_path"` // tüm site yönlendirmesinde istenen yolu hedefe ekle
}

func init() {
	register(Op{Name: "domain.list", ReadOnly: true, Run: domainList})
	register(Op{Name: "domain.add", Run: domainAdd})
	register(Op{Name: "domain.remove", Run: domainRemove})
	register(Op{Name: "domain.set", Run: domainSet})
	register(Op{Name: "redirect.add", Run: redirectAdd})
	register(Op{Name: "redirect.remove", Run: redirectRemove})
}

// site vhost dosyasındaki bir server bloğu
type site struct {
	Host string
	WWW  bool
	Root string
	Key  string // sertifika klasörü: "" = birincil
	SSL  *SSLState
}

func (s AccountState) sites() []site {
	home := filepath.Join(homeRoot, s.Username)
	out := []site{{Host: s.Domain, WWW: true, Root: filepath.Join(home, "public_html"), SSL: s.SSL}}
	for _, d := range s.Domains {
		out = append(out, site{Host: d.Name, WWW: d.WWW, Root: filepath.Join(home, d.relRoot()), Key: d.Name, SSL: d.SSL})
	}
	return out
}

// relRoot alan adının klasörü (ana dizine göre)
func (d SiteDomain) relRoot() string {
	if d.DocRoot != "" {
		return d.DocRoot
	}
	return d.Name + "/public_html"
}

var reDocSeg = regexp.MustCompile(`^[A-Za-z0-9_][A-Za-z0-9._-]{0,99}$`)

// cleanDocRoot özel klasörü doğrular. İzin verilenler: public_html ve altı (cPanel tarzı,
// ör. public_html/blog) ya da noktalı bir adla başlayan klasör (ör. eski-site.com/web).
// Bunlar hesabın SELinux kuralının kapsamındadır; gizli klasörler, tmp, logs ve .. reddedilir.
func cleanDocRoot(in string) (string, error) {
	p := strings.Trim(strings.TrimSpace(in), "/")
	if strings.HasPrefix(strings.TrimSpace(in), "/home/") {
		return "", errf("klasör ana dizine göre yazılmalı (ör. public_html/blog), /home/... ile değil")
	}
	if p == "" || len(p) > 200 {
		return "", errf("klasör boş olamaz")
	}
	segs := strings.Split(p, "/")
	for _, sg := range segs {
		if !reDocSeg.MatchString(sg) {
			return "", errf("klasör adı geçersiz: %q (harf, rakam, . _ - kullanılabilir; nokta ile başlayamaz)", sg)
		}
	}
	if segs[0] != "public_html" && !strings.Contains(segs[0], ".") {
		return "", errf("klasör public_html içinde ya da alan adı biçiminde bir klasörde olmalı (ör. public_html/blog, eski-site.com/web)")
	}
	return strings.Join(segs, "/"), nil
}

// ensureDocRoot klasörü ana dizin altında, symlink izlemeden oluşturur; ana dizinin kendisine dokunmaz.
// Yeni oluşturduysa true döner.
func ensureDocRoot(home, rel string, uid, gid int) (bool, error) {
	cur := home
	created := false
	for _, sg := range strings.Split(rel, "/") {
		cur = filepath.Join(cur, sg)
		fi, err := os.Lstat(cur)
		switch {
		case err == nil:
			if fi.Mode()&os.ModeSymlink != 0 || !fi.IsDir() {
				return false, errf("%s klasör değil ya da bağlantı (symlink); kaldırıp yeniden dene", cur)
			}
		case os.IsNotExist(err):
			if err := os.Mkdir(cur, 0o755); err != nil {
				return false, err
			}
			_ = os.Chmod(cur, 0o755) // umask'tan bağımsız: nginx klasörden geçebilmeli
			if err := os.Chown(cur, uid, gid); err != nil {
				return false, err
			}
			created = true
		default:
			return false, err
		}
	}
	return created, nil
}

// sslSlot alan adının sertifika alanını döndürür ("" ya da birincil ad = birincil).
func sslSlot(s *AccountState, domain string) (**SSLState, string, *Error) {
	if domain == "" || domain == s.Domain {
		return &s.SSL, "", nil
	}
	for i := range s.Domains {
		if s.Domains[i].Name == domain {
			return &s.Domains[i].SSL, domain, nil
		}
	}
	return nil, "", Errf("not_found", "%s bu hesapta yok", domain)
}

func (s AccountState) hasHost(h string) bool {
	if h == s.Domain {
		return true
	}
	for _, d := range s.Domains {
		if d.Name == h {
			return true
		}
	}
	return false
}

// domainOwner adı (ya da www.adı) kullanan hesabı bulur; yoksa "".
func domainOwner(states []AccountState, name string) string {
	bare := strings.TrimPrefix(name, "www.")
	for _, s := range states {
		for _, st := range s.sites() {
			if st.Host == name || st.Host == bare || (st.WWW && "www."+st.Host == name) {
				return s.Username
			}
		}
	}
	return ""
}

// domainClaimConflict başka hesabın alan adının altındaki / üstündeki bir adı ya da sunucunun kendi adını
// almayı engeller (saldırı testi 2. tur, I1): ör. alpha hesabı "mail.beta.test" ya da "shop.beta.test" ekleyip
// beta'nın alt alan adlarını, webmail adresini ya da sunucu adını ele geçiremez. Boş dönüş = sorun yok.
func domainClaimConflict(states []AccountState, name, username string) *Error {
	name = strings.ToLower(strings.TrimSuffix(name, "."))
	if h, err := os.Hostname(); err == nil {
		if h = strings.ToLower(h); name == h || strings.HasSuffix(name, "."+h) {
			return Errf("conflict", "%s sunucunun kendi adı; alan adı olarak eklenemez", name)
		}
	}
	for _, s := range states {
		if s.Username == username {
			continue
		}
		for _, st := range s.sites() {
			if name == st.Host || strings.HasSuffix(name, "."+st.Host) {
				return Errf("conflict", "%s, %s hesabındaki %s alan adının altında; başka hesabın alan adı kullanılamaz", name, s.Username, st.Host)
			}
			if strings.HasSuffix(st.Host, "."+name) {
				return Errf("conflict", "%s hesabında %s alan adının altındaki %s var; bu alan adı başka bir hesaba eklenemez", s.Username, name, st.Host)
			}
		}
	}
	return nil
}

// ------------------------------------------------------------------ vhost

func renderRedirects(s AccountState, host string) (whole *Redirect, paths string) {
	var b strings.Builder
	for i, r := range s.Redirects {
		if r.Host != host {
			continue
		}
		if r.Path == "/" {
			whole = &s.Redirects[i]
			continue
		}
		fmt.Fprintf(&b, "    location = %s { return %d %s; }\n", r.Path, r.Code, r.To)
	}
	return whole, b.String()
}

func renderSiteBlocks(b *strings.Builder, s AccountState, st site) {
	names := st.Host
	if st.WWW {
		names += " www." + st.Host
	}
	head := func(port string) string {
		// WAF (#103): site dosyası yoksa glob boş kalır (nginx hata vermez)
		return fmt.Sprintf("server {\n%s    server_name %s;\n    access_log /var/log/nginx/vhosts/%s.access.log np;\n    error_log /var/log/nginx/vhosts/%s.error.log warn;\n    include %s/%s.con[f];\n",
			vhostListen(s, port), names, s.Username, s.Username, wafSiteDir, st.Host)
	}
	whole, paths := renderRedirects(s, st.Host)
	rules := s.Rules[st.Host]
	// hesabın PHP yükleme sınırı (#138) web sunucusunun istek gövdesi sınırından büyükse nginx de ona göre açılır
	if up := max(iniMB(s.PHPIni["upload_max_filesize"]), iniMB(s.PHPIni["post_max_size"])); up > 0 && up > max(rules.UploadMB, 64) {
		rules.UploadMB = min(up, 2048)
	}
	body := siteBodyRules(st.Root, s.Username, rules, accessRules(s, st.Host, s.Rules[st.Host])+webappRules(s, st.Host))
	if a := s.appFor(st.Host); a != nil && a.Port > 0 {
		body = appBody(s, *a, s.Rules[st.Host], accessRules(s, st.Host, s.Rules[st.Host])) // Python uygulaması (#110)
	} else if port := s.apachePortFor(st.Host); port > 0 {
		body = apacheBody(st.Root, port, rules, accessRules(s, st.Host, s.Rules[st.Host]))
	}
	body += sitePagesRules(s.Rules[st.Host].ErrorPages) // nginx'in ürettiği 403/404/50x için NonePanel sayfaları (#117)
	switch {
	case s.Status == "suspended":
		body, paths = suspendedBody, ""
	case whole != nil:
		target := whole.To
		if whole.KeepPath {
			target = strings.TrimSuffix(target, "/") + "$request_uri"
		}
		// kurallar yönlendirilen sitede de geçerli (IP engeli, başlıklar, özel konumlar) ve nginx -t ile hep denetlenir
		rl := s.Rules[st.Host]
		body = rl.headRules() + rl.locationRules() + fmt.Sprintf("    location / { return %d %s; }\n", whole.Code, target)
	}
	// kendi sertifikası ya da üst alan adının joker sertifikası (#107)
	tlsOn, chain, key, _ := siteCert(s, st)
	force := st.SSL != nil && st.SSL.ForceHTTPS
	b.WriteString(head("80"))
	b.WriteString(acmeLocation)
	if tlsOn && force {
		b.WriteString("    location / { return 301 https://$host$request_uri; }\n}\n")
	} else {
		b.WriteString(paths + body + "}\n")
	}
	if !tlsOn {
		return
	}
	b.WriteString("\n" + head("443"))
	fmt.Fprintf(b, `    http2 on;
    ssl_certificate %s;
    ssl_certificate_key %s;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_session_cache shared:np_ssl:10m;
    ssl_session_timeout 1d;
`, chain, key)
	if force {
		b.WriteString("    add_header Strict-Transport-Security \"max-age=15552000\" always;\n")
	}
	b.WriteString(paths + body + "}\n")
}

func renderVhost(s AccountState) string {
	var b strings.Builder
	fmt.Fprintf(&b, "# NonePanel tarafından üretildi — elle yapılan değişiklikler üzerine yazılır\n# hesap: %s\n", s.Username)
	for i, st := range s.sites() {
		if i > 0 {
			b.WriteString("\n")
		}
		renderSiteBlocks(&b, s, st)
	}
	return b.String()
}

// writeVhostReload vhost'u yazar ve nginx'i yeniden yükler; başarısızsa eskisini geri koyar.
func writeVhostReload(ctx context.Context, s AccountState) error {
	// Apache arkasındaki siteler (#109): nginx onlara yönlendirmeden önce hazır olmalı
	if err := writeApache(ctx, s); err != nil {
		return err
	}
	return writeVhostOnly(ctx, s)
}

// writeVhostOnly yalnızca nginx vhost'unu yazar ve yeniden yükler; başarısızsa eskisini geri koyar.
func writeVhostOnly(ctx context.Context, s AccountState) error {
	vh := filepath.Join(vhostDir, s.Username+".conf")
	old, _ := os.ReadFile(vh)
	if err := writeFileAtomic(vh, []byte(renderVhost(s)), 0o644); err != nil {
		return err
	}
	if wafInstalled() {
		_ = wafWrite() // yeni/kaldırılan sitelerin WAF dosyaları
	}
	if err := writeAccessFiles(s); err != nil { // klasör koruması parola dosyaları (#106)
		return err
	}
	oldPD, _ := os.ReadFile(panelDomainsConf)
	writePanelDomains(&s) // müşteri paneline sitenin adıyla gelenler (#150)
	if err := reloadNginx(ctx); err != nil {
		if oldPD != nil {
			_ = writeFileAtomic(panelDomainsConf, oldPD, 0o644)
		}
		if old != nil {
			_ = writeFileAtomic(vh, old, 0o644)
			_ = reloadNginx(ctx)
		}
		return err
	}
	return nil
}

// ------------------------------------------------------------------ doğrulama

var (
	reRedirPath = regexp.MustCompile(`^/[A-Za-z0-9._~\-/%]{0,199}$`)
	reBadTarget = regexp.MustCompile(`[\s;{}"'$\\<>` + "`" + `]`)
)

func cleanDomain(d string) string {
	return strings.TrimSuffix(strings.ToLower(strings.TrimSpace(d)), ".")
}

func validTarget(to string) error {
	if to == "" || len(to) > 500 || reBadTarget.MatchString(to) {
		return errf("hedef adres geçersiz (boşluk, tırnak, ; { } $ içeremez)")
	}
	if strings.HasPrefix(to, "/") {
		return nil
	}
	u, err := url.Parse(to)
	if err != nil || (u.Scheme != "http" && u.Scheme != "https") || u.Host == "" {
		return errf("hedef http:// ya da https:// ile başlayan tam bir adres ya da / ile başlayan bir yol olmalı")
	}
	return nil
}

// ------------------------------------------------------------------ op'lar

type DomainInfo struct {
	Name     string    `json:"name"`
	Kind     string    `json:"kind"` // primary | addon | sub
	WWW      bool      `json:"www"`
	DocRoot  string    `json:"docroot"`
	RelRoot  string    `json:"docroot_rel"`
	Custom   bool      `json:"docroot_custom"`
	SSL      *SSLState `json:"ssl"`
	SSLOn    bool      `json:"ssl_active"`
	Exists   bool      `json:"docroot_exists"`
	Redirect bool      `json:"redirected"` // tüm site yönlendiriliyor
	SSLVia   string    `json:"ssl_via"`    // joker sertifikasını kullandığı üst alan adı (#107)
}

func domainInfos(s AccountState) []DomainInfo {
	out := []DomainInfo{}
	for i, st := range s.sites() {
		kind, rel, custom := "primary", "public_html", false
		if i > 0 {
			kind, rel, custom = s.Domains[i-1].Kind, s.Domains[i-1].relRoot(), s.Domains[i-1].DocRoot != ""
		}
		_, err := os.Stat(st.Root)
		whole, _ := renderRedirects(s, st.Host)
		on, _, _, via := siteCert(s, st)
		out = append(out, DomainInfo{Name: st.Host, Kind: kind, WWW: st.WWW, DocRoot: st.Root, RelRoot: rel, Custom: custom, SSL: st.SSL,
			SSLOn: on, SSLVia: via, Exists: err == nil, Redirect: whole != nil})
	}
	return out
}

func domainList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	states, err := allStates()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	type acc struct {
		Username  string               `json:"username"`
		Status    string               `json:"status"`
		Domains   []DomainInfo         `json:"domains"`
		Redirects []Redirect           `json:"redirects"`
		Rules     map[string]SiteRules `json:"rules"`
	}
	out := []acc{}
	for _, s := range states {
		if p.Username != "" && s.Username != p.Username {
			continue
		}
		r := s.Redirects
		if r == nil {
			r = []Redirect{}
		}
		rl := s.Rules
		if rl == nil {
			rl = map[string]SiteRules{}
		}
		out = append(out, acc{Username: s.Username, Status: s.Status, Domains: domainInfos(s), Redirects: r, Rules: rl})
	}
	return map[string]any{"accounts": out}, nil
}

func domainAdd(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Kind     string `json:"kind"`
		WWW      *bool  `json:"www"`
		DocRoot  string `json:"docroot"` // isteğe bağlı, ana dizine göre
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	p.Name = cleanDomain(p.Name)
	if p.Kind != "addon" && p.Kind != "sub" {
		return nil, Errf("invalid_params", "kind addon ya da sub olmalı")
	}
	if p.Kind == "addon" {
		p.Name = strings.TrimPrefix(p.Name, "www.")
	}
	if err := validate.Domain(p.Name); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	if p.Kind == "sub" {
		parentOK := false
		for _, st := range s.sites() {
			if strings.HasSuffix(p.Name, "."+st.Host) && !strings.Contains(strings.TrimSuffix(p.Name, "."+st.Host), ".") {
				parentOK = true
			}
		}
		if !parentOK {
			return nil, Errf("invalid_params", "alt alan adı hesabın alan adlarından birinin altında olmalı (ör. blog.%s)", s.Domain)
		}
		if strings.HasPrefix(p.Name, "www.") {
			return nil, Errf("invalid_params", "www alt alan adı olarak eklenemez; alan adıyla birlikte yayınlanır")
		}
	}
	if len(s.Domains) >= 500 {
		return nil, Errf("limit", "bir hesapta en fazla 500 alan adı olabilir")
	}
	states, err := allStates()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	if owner := domainOwner(states, p.Name); owner != "" {
		return nil, Errf("conflict", "%s alan adı %s hesabında kullanılıyor", p.Name, owner)
	}
	if e := domainClaimConflict(states, p.Name, p.Username); e != nil {
		return nil, e
	}
	www := p.Kind == "addon"
	if p.WWW != nil {
		www = *p.WWW
	}
	if www {
		if owner := domainOwner(states, "www."+p.Name); owner != "" {
			return nil, Errf("conflict", "%s alan adı %s hesabında kullanılıyor", "www."+p.Name, owner)
		}
	}

	nd := SiteDomain{Name: p.Name, Kind: p.Kind, WWW: www, CreatedAt: time.Now().UTC()}
	if strings.TrimSpace(p.DocRoot) != "" {
		rel, err := cleanDocRoot(p.DocRoot)
		if err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		if rel != nd.relRoot() {
			nd.DocRoot = rel
		}
	}
	// klasör: varsayılan /home/<hesap>/<ad>/public_html — hesabın kendisine ait
	home := filepath.Join(homeRoot, s.Username)
	created, err := ensureDocRoot(home, nd.relRoot(), s.UID, s.GID)
	if err != nil {
		return nil, Errf("failed", "klasör oluşturulamadı: %v", err)
	}
	dir := filepath.Join(home, nd.relRoot())
	pub := dir
	if created {
		idx := filepath.Join(pub, "index.html")
		if err := writeFileAtomic(idx, []byte(welcomeFor(nd.Name)), 0o644); err == nil {
			_ = os.Chown(idx, s.UID, s.GID)
		}
	}
	if err := ensureFcontext(ctx, s.Username); err != nil {
		return nil, Errf("failed", "SELinux kuralı: %v", err)
	}
	_ = run(ctx, "/usr/sbin/restorecon", "-RF", dir)

	s.Domains = append(s.Domains, nd)
	if err := writeVhostReload(ctx, s); err != nil {
		if created && nd.DocRoot == "" {
			_ = os.RemoveAll(filepath.Join(home, p.Name))
		}
		return nil, Errf("failed", "nginx: %v", err)
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	if nd.Kind == "addon" {
		dnsAutoCreate(ctx, nd.Name, s.IP)
	} else {
		dnsSubRecord(ctx, nd.Name, s.IP, true)
	}
	return map[string]any{"username": s.Username, "domain": domainInfos(s)[len(s.Domains)], "existing_dir": !created}, nil
}

func domainRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username    string `json:"username"`
		Name        string `json:"name"`
		Confirm     string `json:"confirm"`
		DeleteFiles bool   `json:"delete_files"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	p.Name = cleanDomain(p.Name)
	if p.Confirm != p.Name {
		return nil, Errf("invalid_params", "silme için confirm alanı alan adıyla aynı olmalı")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	if p.Name == s.Domain {
		return nil, Errf("invalid_params", "birincil alan adı kaldırılamaz; hesabı silmek gerekir")
	}
	i := slices.IndexFunc(s.Domains, func(d SiteDomain) bool { return d.Name == p.Name })
	if i < 0 {
		return nil, Errf("not_found", "%s bu hesapta yok", p.Name)
	}
	for _, d := range s.Domains {
		if d.Kind == "sub" && strings.HasSuffix(d.Name, "."+p.Name) {
			return nil, Errf("conflict", "önce %s alt alan adını kaldır", d.Name)
		}
	}
	old := s
	removed := s.Domains[i]
	s.Domains = slices.Delete(slices.Clone(s.Domains), i, i+1)
	s.Redirects = slices.DeleteFunc(slices.Clone(s.Redirects), func(r Redirect) bool { return r.Host == p.Name })
	if _, ok := s.Rules[p.Name]; ok {
		rl := map[string]SiteRules{}
		for k, v := range s.Rules {
			if k != p.Name {
				rl[k] = v
			}
		}
		s.Rules = rl
	}
	if _, ok := s.Access[p.Name]; ok {
		ac := map[string]SiteAccess{}
		for k, v := range s.Access {
			if k != p.Name {
				ac[k] = v
			}
		}
		s.Access = ac
	}
	for i := range s.Apps { // alan adı silinince uygulama yayından kalkar, kendisi durmaz (#110)
		if s.Apps[i].Host == p.Name {
			s.Apps = slices.Clone(s.Apps)
			s.Apps[i].Host = ""
		}
	}
	if slices.Contains(s.Apache, p.Name) {
		s.Apache = slices.DeleteFunc(slices.Clone(s.Apache), func(h string) bool { return h == p.Name })
		if !s.usesApache() {
			s.ApachePort = 0 // son Apache sitesi: hesabın Apache'si durur (#109)
		}
	}
	if err := writeVhostReload(ctx, s); err != nil {
		return nil, Errf("failed", "nginx: %v", err)
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		_ = writeVhostReload(ctx, old)
		return nil, Errf("internal", "%v", err)
	}
	certDir, _, _ := certPaths(s.Username, p.Name)
	_ = os.RemoveAll(certDir)
	if removed.Kind == "addon" {
		dnsAutoDelete(ctx, removed.Name)
	} else {
		dnsSubRecord(ctx, removed.Name, "", false)
	}
	res := map[string]any{"username": s.Username, "removed": p.Name}
	if p.DeleteFiles {
		rm := removed.relRoot()
		if removed.DocRoot == "" {
			rm = removed.Name // varsayılan: <ad>/ klasörünün tamamı
		}
		if reason := docRootInUse(s, rm); reason != "" {
			res["warning"] = T(ctx, "klasör kaldırılmadı: %s", T(ctx, reason))
		} else {
			dir := filepath.Join(homeRoot, s.Username, rm)
			if fi, err := os.Lstat(dir); err == nil && fi.IsDir() && fi.Mode()&os.ModeSymlink == 0 {
				if _, err := moveDirToQuarantine(dir, s.Username+"-"+p.Name); err != nil {
					res["warning"] = T(ctx, "klasör karantinaya taşınamadı: %v", err)
				} else {
					res["quarantined"] = true
				}
			}
		}
	}
	MailAccountGone(context.Background(), p.Username, p.Name) // alan adının e-posta kayıtları (#124)
	mailExternalForget(p.Username, p.Name)                    // e-postası dışarıdaysa kaydı (#157)
	return res, nil
}

func redirectAdd(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Host     string `json:"host"`
		Path     string `json:"path"`
		To       string `json:"to"`
		Code     int    `json:"code"`
		KeepPath bool   `json:"keep_path"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	p.Host = cleanDomain(p.Host)
	if p.Path == "" {
		p.Path = "/"
	}
	if !reRedirPath.MatchString(p.Path) || strings.Contains(p.Path, "//") || strings.Contains(p.Path, "..") {
		return nil, Errf("invalid_params", "yol / ile başlamalı; harf, rakam ve . _ ~ - / %% içerebilir")
	}
	if p.Code != 301 && p.Code != 302 {
		return nil, Errf("invalid_params", "kod 301 ya da 302 olmalı")
	}
	if err := validTarget(p.To); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if p.Path != "/" {
		p.KeepPath = false
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	if !s.hasHost(p.Host) {
		return nil, Errf("not_found", "%s bu hesapta yok", p.Host)
	}
	if strings.HasPrefix(p.To, "/") && p.Path == "/" {
		return nil, Errf("invalid_params", "tüm site yönlendirmesinde hedef tam bir adres olmalı (döngü olur)")
	}
	if u, err := url.Parse(p.To); err == nil && p.Path == "/" && strings.EqualFold(u.Hostname(), p.Host) {
		return nil, Errf("invalid_params", "site kendisine yönlendirilemez")
	}
	for _, r := range s.Redirects {
		if r.Host == p.Host && r.Path == p.Path {
			return nil, Errf("conflict", "%s%s için zaten bir yönlendirme var", p.Host, p.Path)
		}
	}
	if len(s.Redirects) >= 1000 {
		return nil, Errf("limit", "bir hesapta en fazla 1000 yönlendirme olabilir")
	}
	idb := make([]byte, 6)
	_, _ = rand.Read(idb)
	r := Redirect{ID: hex.EncodeToString(idb), Host: p.Host, Path: p.Path, To: p.To, Code: p.Code, KeepPath: p.KeepPath}
	s.Redirects = append(s.Redirects, r)
	if err := writeVhostReload(ctx, s); err != nil {
		return nil, Errf("failed", "nginx: %v", err)
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"username": s.Username, "redirect": r}, nil
}

func redirectRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		ID       string `json:"id"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	i := slices.IndexFunc(s.Redirects, func(r Redirect) bool { return r.ID == p.ID })
	if i < 0 {
		return nil, Errf("not_found", "yönlendirme bulunamadı")
	}
	s.Redirects = slices.Delete(slices.Clone(s.Redirects), i, i+1)
	if err := writeVhostReload(ctx, s); err != nil {
		return nil, Errf("failed", "nginx: %v", err)
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"username": s.Username, "removed": p.ID}, nil
}

// docRootInUse klasör karantinaya taşınırsa başka bir site etkilenir mi (kalan alan adlarına göre).
func docRootInUse(s AccountState, rel string) string {
	if rel == "public_html" || rel == "" {
		return "birincil sitenin klasörü"
	}
	for _, d := range s.Domains {
		r := d.relRoot()
		if r == rel || strings.HasPrefix(r, rel+"/") || strings.HasPrefix(rel, r+"/") {
			return "başka bir alan adı bu klasörü kullanıyor"
		}
	}
	return "" // public_html altındaki bir klasörse yalnızca o klasör taşınır
}

func domainSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		DocRoot  string `json:"docroot"` // boş = varsayılan (<ad>/public_html)
		WWW      *bool  `json:"www"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	p.Name = cleanDomain(p.Name)
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	i := slices.IndexFunc(s.Domains, func(d SiteDomain) bool { return d.Name == p.Name })
	if i < 0 {
		return nil, Errf("not_found", "%s bu hesapta yok", p.Name)
	}
	old := s
	s.Domains = slices.Clone(s.Domains)
	d := &s.Domains[i]
	d.DocRoot = ""
	if strings.TrimSpace(p.DocRoot) != "" {
		rel, err := cleanDocRoot(p.DocRoot)
		if err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		if rel != d.Name+"/public_html" {
			d.DocRoot = rel
		}
	}
	if p.WWW != nil && *p.WWW != d.WWW {
		if *p.WWW {
			states, err := allStates()
			if err != nil {
				return nil, Errf("internal", "%v", err)
			}
			if owner := domainOwner(states, "www."+d.Name); owner != "" && owner != s.Username {
				return nil, Errf("conflict", "%s alan adı %s hesabında kullanılıyor", "www."+d.Name, owner)
			}
		}
		d.WWW = *p.WWW
	}
	home := filepath.Join(homeRoot, s.Username)
	if _, err := ensureDocRoot(home, d.relRoot(), s.UID, s.GID); err != nil {
		return nil, Errf("failed", "klasör oluşturulamadı: %v", err)
	}
	_ = run(ctx, "/usr/sbin/restorecon", "-RF", filepath.Join(home, d.relRoot()))
	if err := writeVhostReload(ctx, s); err != nil {
		return nil, Errf("failed", "nginx: %v", err)
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		_ = writeVhostReload(ctx, old)
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"username": s.Username, "domain": domainInfos(s)[i+1]}, nil
}
