package ops

// SSL (karar #62). Gömülü ACME istemcisi (golang.org/x/crypto/acme), HTTP-01 doğrulaması.
// Doğrulama dosyaları her vhost'un 80 bloğunda /.well-known/acme-challenge/ altından, NonePanel'in kendi
// klasöründen (/var/lib/nonepanel/acme-challenge) verilir: müşteri public_html'ine yazılmaz, askıdaki ya da
// HTTPS'e yönlendiren sitede de çalışır. Sertifikalar /etc/nonepanel/ssl/<hesap>/ altında root 0600.
// Yenileme NoneCore içinde: 12 saatte bir, bitişine 30 gün kalan otomatik sertifikalar yenilenir.

import (
	"cmp"
	"context"
	"crypto"
	"crypto/ecdsa"
	"crypto/elliptic"
	"crypto/rand"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/json"
	"encoding/pem"
	"errors"
	"log"
	"net"
	"net/http"
	"net/netip"
	"os"
	"path/filepath"
	"slices"
	"strings"
	"time"

	"golang.org/x/crypto/acme"

	"noneserver.com/nonecore/internal/validate"
)

const (
	acmeDir      = "/etc/nonepanel/acme"
	challengeDir = "/var/lib/nonepanel/acme-challenge"
	leProd       = "https://acme-v02.api.letsencrypt.org/directory"
	leStaging    = "https://acme-staging-v02.api.letsencrypt.org/directory"
	renewBefore  = 30 * 24 * time.Hour
)

var sslDir = "/etc/nonepanel/ssl" // testlerde değiştirilir

type SSLState struct {
	Type        string    `json:"type"` // acme | custom
	Names       []string  `json:"names"`
	Issuer      string    `json:"issuer"`
	NotBefore   time.Time `json:"not_before"`
	NotAfter    time.Time `json:"not_after"`
	ForceHTTPS  bool      `json:"force_https"`
	AutoRenew   bool      `json:"auto_renew"`
	LastError   string    `json:"last_error,omitempty"`
	LastAttempt time.Time `json:"last_attempt,omitempty"`
}

type acmeConfig struct {
	Directory string `json:"directory"`
	Email     string `json:"email"`
	CABundle  string `json:"ca_bundle,omitempty"` // yalnızca özel (test) ACME sunucusu için
	AutoSSL   *bool  `json:"auto_ssl,omitempty"`  // sertifikası olmayan alan adlarına otomatik (boş = açık)
}

func (c acmeConfig) autoSSL() bool { return c.AutoSSL == nil || *c.AutoSSL }

func init() {
	register(Op{Name: "ssl.config", ReadOnly: true, Run: sslConfigGet})
	register(Op{Name: "ssl.config.set", Run: sslConfigSet})
	register(Op{Name: "ssl.status", ReadOnly: true, Run: sslStatus})
	register(Op{Name: "ssl.issue", Run: sslIssue})
	register(Op{Name: "ssl.install", Run: sslInstall})
	register(Op{Name: "ssl.set", Run: sslSet})
	register(Op{Name: "ssl.remove", Run: sslRemove})
}

// certPaths sertifika dosyaları: birincil alan adı /etc/nonepanel/ssl/<hesap>/,
// diğer alan adları /etc/nonepanel/ssl/<hesap>/d/<alan adı>/
func certPaths(u, domain string) (dir, chain, key string) {
	dir = filepath.Join(sslDir, u)
	if domain != "" {
		dir = filepath.Join(dir, "d", domain)
	}
	return dir, filepath.Join(dir, "fullchain.pem"), filepath.Join(dir, "privkey.pem")
}

// sslActiveFor vhost 443 bloğu üretilsin mi (durum + dosyalar yerinde)
func sslActiveFor(u, domain string, st *SSLState) bool {
	if st == nil {
		return false
	}
	_, c, k := certPaths(u, domain)
	_, e1 := os.Stat(c)
	_, e2 := os.Stat(k)
	return e1 == nil && e2 == nil
}

func sslActive(s AccountState) bool { return sslActiveFor(s.Username, "", s.SSL) }

// ------------------------------------------------------------------ yapılandırma

func loadACMEConfig() acmeConfig {
	c := acmeConfig{Directory: leProd}
	if b, err := os.ReadFile(filepath.Join(acmeDir, "config.json")); err == nil {
		_ = json.Unmarshal(b, &c)
	}
	return c
}

func sslConfigGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	c := loadACMEConfig()
	env := "custom"
	switch c.Directory {
	case leProd:
		env = "production"
	case leStaging:
		env = "staging"
	}
	_, err := os.Stat(filepath.Join(acmeDir, "account.key"))
	return map[string]any{"directory": c.Directory, "environment": env, "email": c.Email, "ca_bundle": c.CABundle, "registered": err == nil, "auto_ssl": c.autoSSL()}, nil
}

func sslConfigSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Environment string `json:"environment"` // production | staging | custom
		Directory   string `json:"directory"`
		Email       string `json:"email"`
		CABundle    string `json:"ca_bundle"`
		AutoSSL     *bool  `json:"auto_ssl"` // boş = değiştirme
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	c := acmeConfig{Email: strings.TrimSpace(p.Email), AutoSSL: p.AutoSSL}
	if c.Email != "" && (len(c.Email) > 190 || !strings.Contains(c.Email, "@") || strings.ContainsAny(c.Email, " \r\n<>,;")) {
		return nil, Errf("invalid_params", "geçersiz e-posta adresi")
	}
	switch p.Environment {
	case "production", "":
		c.Directory = leProd
	case "staging":
		c.Directory = leStaging
	case "custom":
		if !strings.HasPrefix(p.Directory, "https://") || len(p.Directory) > 300 {
			return nil, Errf("invalid_params", "ACME dizin adresi https:// ile başlamalı")
		}
		c.Directory = p.Directory
		if p.CABundle != "" {
			if !filepath.IsAbs(p.CABundle) || !strings.HasPrefix(filepath.Clean(p.CABundle), "/etc/nonepanel/acme/") {
				return nil, Errf("invalid_params", "CA dosyası /etc/nonepanel/acme/ altında olmalı")
			}
			c.CABundle = filepath.Clean(p.CABundle)
		}
	default:
		return nil, Errf("invalid_params", "environment production, staging ya da custom olmalı")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	old := loadACMEConfig()
	if c.AutoSSL == nil {
		c.AutoSSL = old.AutoSSL
	}
	if err := os.MkdirAll(acmeDir, 0o700); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	b, _ := json.MarshalIndent(c, "", "  ")
	if err := writeFileAtomic(filepath.Join(acmeDir, "config.json"), append(b, '\n'), 0o600); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	// başka ACME sunucusuna geçilince hesap anahtarı yeniden kaydolsun
	if old.Directory != c.Directory || old.Email != c.Email {
		_ = os.Remove(filepath.Join(acmeDir, "registered"))
	}
	if c.autoSSL() && (!old.autoSSL() || old.Email == "") {
		AutoSSLSoon("", time.Second)
	}
	return map[string]any{"directory": c.Directory, "email": c.Email, "auto_ssl": c.autoSSL()}, nil
}

// ------------------------------------------------------------------ durum

type SSLInfo struct {
	Kind     string       `json:"kind"` // primary | addon | sub
	Username string       `json:"username"`
	Domain   string       `json:"domain"`
	Status   string       `json:"status"` // hesap durumu
	SSL      *SSLState    `json:"ssl"`
	DaysLeft int          `json:"days_left"`
	Active   bool         `json:"active"`
	Via      string       `json:"via,omitempty"`     // üst alan adının joker sertifikası (#107)
	Auto     *autoSSLNote `json:"auto,omitempty"`    // son otomatik SSL denemesi (sertifikasızsa)
	NoAuto   bool         `json:"no_auto,omitempty"` // sertifikası elle kaldırıldı: otomatik SSL almaz
}

func sslStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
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
	out := []SSLInfo{}
	for _, s := range states {
		if p.Username != "" && s.Username != p.Username {
			continue
		}
		for _, d := range domainInfos(s) {
			i := SSLInfo{Username: s.Username, Domain: d.Name, Kind: d.Kind, Status: s.Status, SSL: d.SSL, Active: d.SSLOn, Via: d.SSLVia}
			if !d.SSLOn {
				i.Auto, i.NoAuto = autoSSLStatus(s.Username, d.Name), slices.Contains(s.NoAutoSSL, d.Name)
			}
			if d.SSL != nil && !d.SSL.NotAfter.IsZero() {
				i.DaysLeft = int(time.Until(d.SSL.NotAfter).Hours() / 24)
			}
			out = append(out, i)
		}
	}
	return map[string]any{"accounts": out}, nil
}

// ------------------------------------------------------------------ ACME

func acmeHTTPClient(c acmeConfig) (*http.Client, error) {
	tr := http.DefaultTransport.(*http.Transport).Clone()
	if c.CABundle != "" && c.Directory != leProd && c.Directory != leStaging {
		pem, err := os.ReadFile(c.CABundle)
		if err != nil {
			return nil, err
		}
		pool := x509.NewCertPool()
		if !pool.AppendCertsFromPEM(pem) {
			return nil, errf("CA dosyasında sertifika yok: %s", c.CABundle)
		}
		tr.TLSClientConfig = &tls.Config{RootCAs: pool, MinVersion: tls.VersionTLS12}
	}
	return &http.Client{Transport: tr, Timeout: 60 * time.Second}, nil
}

func acmeAccountKey() (crypto.Signer, error) {
	path := filepath.Join(acmeDir, "account.key")
	if b, err := os.ReadFile(path); err == nil {
		blk, _ := pem.Decode(b)
		if blk == nil {
			return nil, errf("ACME hesap anahtarı bozuk")
		}
		return x509.ParseECPrivateKey(blk.Bytes)
	}
	k, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		return nil, err
	}
	der, _ := x509.MarshalECPrivateKey(k)
	if err := os.MkdirAll(acmeDir, 0o700); err != nil {
		return nil, err
	}
	if err := writeFileAtomic(path, pem.EncodeToMemory(&pem.Block{Type: "EC PRIVATE KEY", Bytes: der}), 0o600); err != nil {
		return nil, err
	}
	return k, nil
}

func acmeClient(ctx context.Context) (*acme.Client, error) {
	c := loadACMEConfig()
	if c.Email == "" {
		return nil, errf("önce SSL ayarlarından ACME e-posta adresini gir (süre uyarıları bu adrese gelir)")
	}
	hc, err := acmeHTTPClient(c)
	if err != nil {
		return nil, err
	}
	key, err := acmeAccountKey()
	if err != nil {
		return nil, err
	}
	cl := &acme.Client{Key: key, DirectoryURL: c.Directory, HTTPClient: hc, UserAgent: "NonePanel/" + Version}
	// kayıt, ACME sunucusuna özeldir: sağlayıcı değişince (test ortamı → Let's Encrypt) yeniden kaydolunur
	if b, err := os.ReadFile(filepath.Join(acmeDir, "registered")); err != nil || strings.TrimSpace(string(b)) != c.Directory {
		_, err := cl.Register(ctx, &acme.Account{Contact: []string{"mailto:" + c.Email}}, acme.AcceptTOS)
		if err != nil && !errors.Is(err, acme.ErrAccountAlreadyExists) {
			return nil, errf("ACME hesabı açılamadı: %w", err)
		}
		_ = os.WriteFile(filepath.Join(acmeDir, "registered"), []byte(c.Directory+"\n"), 0o600)
	}
	return cl, nil
}

// pointsHere alan adının A/AAAA kayıtlarından biri bu sunucuda mı
// pointsHere ad herkese açık DNS'te bu sunucunun bir adresini gösteriyor mu. /etc/hosts'a bakılmaz
// (kurulum sunucu adını oraya yazar); herkese açık DNS'e hiç ulaşılamazsa sistem çözücüsüne düşülür.
func pointsHere(ctx context.Context, name string, local map[string]bool) (bool, []string) {
	ctx, cancel := context.WithTimeout(ctx, 12*time.Second)
	defer cancel()
	ips, err := publicLookupIP(ctx, name)
	if err != nil {
		return pointsHereVia(ctx, net.DefaultResolver, name, local)
	}
	got := []string{}
	ok := false
	for _, a := range ips {
		got = append(got, a.Unmap().String())
		if local[a.Unmap().String()] {
			ok = true
		}
	}
	return ok, got
}

func pointsHereVia(ctx context.Context, r *net.Resolver, name string, local map[string]bool) (bool, []string) {
	ctx, cancel := context.WithTimeout(ctx, 8*time.Second)
	defer cancel()
	addrs, err := r.LookupIPAddr(ctx, name)
	if err != nil {
		return false, nil
	}
	var got []string
	ok := false
	for _, a := range addrs {
		ip, _ := netip.AddrFromSlice(a.IP)
		got = append(got, ip.Unmap().String())
		if local[ip.Unmap().String()] {
			ok = true
		}
	}
	return ok, got
}

func writeChallenge(token, body string) error {
	if err := os.MkdirAll(challengeDir, 0o755); err != nil {
		return err
	}
	_ = os.Chmod(challengeDir, 0o755)
	p := filepath.Join(challengeDir, token)
	if err := os.WriteFile(p, []byte(body), 0o644); err != nil {
		return err
	}
	return os.Chmod(p, 0o644) // NoneCore UMask=0077
}

// issueACME sertifika alır ve dosyalara yazar. acctMu tutulurken çağrılır.
func issueACME(ctx context.Context, s *AccountState, domain string, names []string) error {
	chain, keyPEM, err := acmeObtain(ctx, names)
	if err != nil {
		return err
	}
	return installCert(ctx, s, domain, "acme", chain, keyPEM)
}

// acmeObtain ACME ile sertifika alır; zincir ve anahtarı PEM olarak döner (dosyaya yazmaz).
// Hesap sertifikaları ve panelin kendi sertifikası (#119) bunu kullanır.
func acmeObtain(ctx context.Context, names []string) ([]byte, []byte, error) {
	cl, err := acmeClient(ctx)
	if err != nil {
		return nil, nil, err
	}
	order, err := cl.AuthorizeOrder(ctx, acme.DomainIDs(names...))
	if err != nil {
		return nil, nil, errf("sipariş oluşturulamadı: %w", err)
	}
	// joker ad varsa tüm yetkilendirmeler DNS-01 ile (#107); kalan döngü yalnızca geçerli olanları atlar
	if hasWildcard(names) {
		if err := solveDNS01(ctx, cl, order.AuthzURLs); err != nil {
			return nil, nil, err
		}
	}
	for _, u := range order.AuthzURLs {
		z, err := cl.GetAuthorization(ctx, u)
		if err != nil {
			return nil, nil, err
		}
		if z.Status == acme.StatusValid {
			continue
		}
		var ch *acme.Challenge
		for _, c := range z.Challenges {
			if c.Type == "http-01" {
				ch = c
			}
		}
		if ch == nil {
			return nil, nil, errf("%s için HTTP-01 doğrulaması sunulmadı", z.Identifier.Value)
		}
		body, err := cl.HTTP01ChallengeResponse(ch.Token)
		if err != nil {
			return nil, nil, err
		}
		if err := writeChallenge(ch.Token, body); err != nil {
			return nil, nil, err
		}
		_, err = cl.Accept(ctx, ch)
		if err == nil {
			_, err = cl.WaitAuthorization(ctx, z.URI)
		}
		_ = os.Remove(filepath.Join(challengeDir, ch.Token))
		if err != nil {
			var ae *acme.AuthorizationError
			if errors.As(err, &ae) {
				return nil, nil, errf("%s doğrulanamadı: %s", z.Identifier.Value, acmeProblem(ae))
			}
			return nil, nil, errf("%s doğrulanamadı: %w", z.Identifier.Value, err)
		}
	}
	ready, err := cl.WaitOrder(ctx, order.URI)
	if err != nil {
		return nil, nil, errf("sipariş tamamlanmadı: %w", err)
	}
	finalize := ready.FinalizeURL
	if finalize == "" {
		finalize = order.FinalizeURL
	}
	key, err := ecdsa.GenerateKey(elliptic.P256(), rand.Reader)
	if err != nil {
		return nil, nil, err
	}
	csr, err := x509.CreateCertificateRequest(rand.Reader, &x509.CertificateRequest{Subject: pkix.Name{CommonName: names[0]}, DNSNames: names}, key)
	if err != nil {
		return nil, nil, err
	}
	ders, _, err := cl.CreateOrderCert(ctx, finalize, csr, true)
	if err != nil {
		// Bazı ACME sunucuları finalize yanıtında Location başlığı göndermez; istemci kütüphanesi
		// siparişi izleyemez. Sipariş adresinden durum okunup sertifika doğrudan indirilir.
		o, werr := cl.WaitOrder(ctx, order.URI)
		if werr != nil || o.CertURL == "" {
			return nil, nil, errf("sertifika alınamadı: %w", err)
		}
		if ders, err = cl.FetchCert(ctx, o.CertURL, true); err != nil {
			return nil, nil, errf("sertifika indirilemedi: %w", err)
		}
	}
	var chain []byte
	for _, d := range ders {
		chain = append(chain, pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: d})...)
	}
	kder, _ := x509.MarshalECPrivateKey(key)
	return chain, pem.EncodeToMemory(&pem.Block{Type: "EC PRIVATE KEY", Bytes: kder}), nil
}

func acmeProblem(ae *acme.AuthorizationError) string {
	var parts []string
	for _, e := range ae.Errors {
		var ae2 *acme.Error
		if errors.As(e, &ae2) {
			parts = append(parts, ae2.Detail)
		} else {
			parts = append(parts, e.Error())
		}
	}
	if len(parts) == 0 {
		return "bilinmeyen hata"
	}
	return strings.Join(parts, "; ")
}

// installCert dosyaları yazar, vhost'u üretir, nginx testini geçemezse eski sertifikaya döner.
func installCert(ctx context.Context, s *AccountState, domain, typ string, chainPEM, keyPEM []byte) error {
	leaf, err := parseLeaf(chainPEM)
	if err != nil {
		return err
	}
	slot, key, e := sslSlot(s, domain)
	if e != nil {
		return e
	}
	dir, chainPath, keyPath := certPaths(s.Username, key)
	if err := os.MkdirAll(dir, 0o700); err != nil {
		return err
	}
	oldChain, _ := os.ReadFile(chainPath)
	oldKey, _ := os.ReadFile(keyPath)
	oldSSL := *slot
	restore := func() {
		if oldChain != nil {
			_ = writeFileAtomic(chainPath, oldChain, 0o600)
			_ = writeFileAtomic(keyPath, oldKey, 0o600)
		} else {
			_ = os.RemoveAll(dir)
		}
		*slot = oldSSL
		_ = writeFileAtomic(filepath.Join(vhostDir, s.Username+".conf"), []byte(renderVhost(*s)), 0o644)
		_ = reloadNginx(ctx)
	}
	if err := writeFileAtomic(keyPath, keyPEM, 0o600); err != nil {
		return err
	}
	if err := writeFileAtomic(chainPath, chainPEM, 0o600); err != nil {
		restore()
		return err
	}
	_ = run(ctx, "/usr/sbin/restorecon", "-R", filepath.Join(sslDir, s.Username))
	ns := SSLState{Type: typ, Names: leaf.DNSNames, Issuer: leaf.Issuer.CommonName, NotBefore: leaf.NotBefore, NotAfter: leaf.NotAfter,
		ForceHTTPS: true, AutoRenew: typ == "acme", LastAttempt: time.Now().UTC()}
	if oldSSL != nil {
		ns.ForceHTTPS = oldSSL.ForceHTTPS
		if typ == "acme" && oldSSL.Type == "acme" {
			ns.AutoRenew = oldSSL.AutoRenew
		}
	}
	if len(ns.Names) == 0 {
		ns.Names = []string{leaf.Subject.CommonName}
	}
	*slot = &ns
	host := s.Domain
	if key != "" {
		host = key
	}
	s.NoAutoSSL = slices.DeleteFunc(s.NoAutoSSL, func(h string) bool { return h == host })
	if err := writeFileAtomic(filepath.Join(vhostDir, s.Username+".conf"), []byte(renderVhost(*s)), 0o644); err != nil {
		restore()
		return err
	}
	if err := reloadNginx(ctx); err != nil {
		restore()
		return err
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(*s); err != nil {
		return err
	}
	ftpSyncSNI()
	return nil
}

func parseLeaf(chainPEM []byte) (*x509.Certificate, error) {
	blk, _ := pem.Decode(chainPEM)
	if blk == nil || blk.Type != "CERTIFICATE" {
		return nil, errf("PEM sertifika bulunamadı")
	}
	return x509.ParseCertificate(blk.Bytes)
}

// ------------------------------------------------------------------ ssl.issue

func sslIssue(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username   string `json:"username"`
		Domain     string `json:"domain"` // boş = birincil alan adı
		IncludeWWW *bool  `json:"include_www"`
		Wildcard   bool   `json:"wildcard"` // alan.com + *.alan.com, DNS-01 (#107)
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 8*time.Minute)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	slot, key, e := sslSlot(&s, cleanDomain(p.Domain))
	if e != nil {
		return nil, e
	}
	host := s.Domain
	if key != "" {
		host = key
	}
	hasWWW := true
	for _, d := range s.Domains {
		if d.Name == key {
			hasWWW = d.WWW
		}
	}
	names := []string{host}
	if hasWWW && (p.IncludeWWW == nil || *p.IncludeWWW) {
		names = append(names, "www."+host)
	}
	warn := []string{}
	cfg := loadACMEConfig()
	if cfg.Email == "" {
		return nil, Errf("invalid_params", "önce SSL ayarlarından ACME e-posta adresini gir (süre uyarıları bu adrese gelir)")
	}
	if p.Wildcard {
		// DNS-01: alan adının bu sunucuyu göstermesi gerekmez, ama DNS bölgesi burada olmalı
		if localZoneFor(ctx, host) == "" {
			return nil, Errf("dns", "joker sertifika için %s alan adının DNS bölgesi bu sunucuda olmalı (DNS → Bölgeler) ve nameserver'ları bu sunucuyu (ya da bağlı Cloudflare hesabını) göstermeli", host)
		}
		names = []string{host, "*." + host}
	} else if cfg.Directory == leProd || cfg.Directory == leStaging {
		// Let's Encrypt'e gitmeden önce: alan adı bu sunucuyu gösteriyor mu (boşa başarısız deneme = hız sınırı)
		local := map[string]bool{}
		if sys, err := systemAddrs(ctx); err == nil {
			for _, a := range sys {
				local[a.Address] = true
			}
		}
		var keep []string
		for _, n := range names {
			ok, got := pointsHere(ctx, n, local)
			switch {
			case ok:
				keep = append(keep, n)
			case n == host:
				if len(got) == 0 {
					return nil, Errf("dns", "%s için DNS kaydı bulunamadı. Alan adının A kaydı bu sunucunun IP'sini göstermeli.", n)
				}
				return nil, Errf("dns", "%s şu adresleri gösteriyor: %s — bu sunucu değil. DNS kaydını düzelt (değişiklik yayılması birkaç saat sürebilir).", n, strings.Join(got, ", "))
			default:
				warn = append(warn, T(ctx, "%s bu sunucuyu göstermediği için sertifikaya eklenmedi", n))
			}
		}
		names = keep
	}
	err := issueACME(ctx, &s, key, names)
	if err != nil {
		if *slot != nil {
			(*slot).LastError, (*slot).LastAttempt = err.Error(), time.Now().UTC()
			_ = saveState(s)
		}
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"username": s.Username, "domain": host, "ssl": *slot, "warnings": warn}, nil
}

// ------------------------------------------------------------------ ssl.install (özel sertifika)

func sslInstall(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Domain   string `json:"domain"`
		Cert     string `json:"cert"`
		Key      string `json:"key"`
		Chain    string `json:"chain"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if len(p.Cert) > 64<<10 || len(p.Key) > 16<<10 || len(p.Chain) > 64<<10 {
		return nil, Errf("invalid_params", "sertifika dosyaları çok büyük")
	}
	chainPEM := []byte(strings.TrimSpace(p.Cert) + "\n")
	if strings.TrimSpace(p.Chain) != "" {
		chainPEM = append(chainPEM, []byte(strings.TrimSpace(p.Chain)+"\n")...)
	}
	if strings.TrimSpace(p.Key) == "" { // CSR panelde üretildiyse anahtar sunucuda bekler (karar #142)
		if k, err := os.ReadFile(csrKeyPath(p.Username, cleanDomain(p.Domain))); err == nil {
			p.Key = string(k)
		} else {
			return nil, Errf("invalid_params", "özel anahtar gerekli (ya da önce panelde CSR oluştur)")
		}
	}
	keyPEM := []byte(strings.TrimSpace(p.Key) + "\n")
	pair, err := tls.X509KeyPair(chainPEM, keyPEM)
	if err != nil {
		return nil, Errf("invalid_params", "sertifika ve anahtar eşleşmiyor ya da okunamadı: %v", err)
	}
	leaf, err := x509.ParseCertificate(pair.Certificate[0])
	if err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	// yalnızca sertifika ve anahtar bloklarını yeniden yaz (PEM dışı metin, parola korumalı anahtar vb. elenir)
	var clean []byte
	for _, d := range pair.Certificate {
		clean = append(clean, pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: d})...)
	}
	kder, err := x509.MarshalPKCS8PrivateKey(pair.PrivateKey)
	if err != nil {
		return nil, Errf("invalid_params", "anahtar türü desteklenmiyor: %v", err)
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	slot, key, e := sslSlot(&s, cleanDomain(p.Domain))
	if e != nil {
		return nil, e
	}
	host := s.Domain
	if key != "" {
		host = key
	}
	if err := leaf.VerifyHostname(host); err != nil {
		return nil, Errf("invalid_params", "sertifika %s alan adını kapsamıyor (kapsadıkları: %s)", host, strings.Join(leaf.DNSNames, ", "))
	}
	if time.Now().After(leaf.NotAfter) {
		return nil, Errf("invalid_params", "sertifikanın süresi %s tarihinde dolmuş", leaf.NotAfter.Format("2006-01-02"))
	}
	warn := []string{}
	if len(pair.Certificate) == 1 && leaf.Issuer.String() != leaf.Subject.String() {
		warn = append(warn, T(ctx, "ara sertifika (zincir) eklenmedi; bazı tarayıcılar ve uygulamalar siteyi güvensiz görebilir"))
	}
	if leaf.VerifyHostname("www."+host) != nil {
		warn = append(warn, T(ctx, "sertifika www.%s adını kapsamıyor", host))
	}
	if err := installCert(ctx, &s, key, "custom", clean, pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: kder})); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = os.Remove(csrKeyPath(s.Username, cleanDomain(p.Domain)))
	_ = os.Remove(strings.TrimSuffix(csrKeyPath(s.Username, cleanDomain(p.Domain)), ".key") + ".csr")
	return map[string]any{"username": s.Username, "domain": host, "ssl": *slot, "warnings": warn}, nil
}

// ------------------------------------------------------------------ ssl.set / ssl.remove

func sslSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username   string `json:"username"`
		Domain     string `json:"domain"`
		ForceHTTPS *bool  `json:"force_https"`
		AutoRenew  *bool  `json:"auto_renew"`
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
	slot, _, e := sslSlot(&s, cleanDomain(p.Domain))
	if e != nil {
		return nil, e
	}
	cur := *slot
	if cur == nil {
		return nil, Errf("not_found", "%s için sertifika yok", cmp.Or(cleanDomain(p.Domain), s.Domain))
	}
	old := *cur
	if p.ForceHTTPS != nil {
		cur.ForceHTTPS = *p.ForceHTTPS
	}
	if p.AutoRenew != nil {
		if cur.Type != "acme" && *p.AutoRenew {
			return nil, Errf("invalid_params", "otomatik yenileme yalnızca Let's Encrypt sertifikalarında var")
		}
		cur.AutoRenew = *p.AutoRenew
	}
	vh := filepath.Join(vhostDir, s.Username+".conf")
	if err := writeFileAtomic(vh, []byte(renderVhost(s)), 0o644); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	if err := reloadNginx(ctx); err != nil {
		*cur = old
		_ = writeFileAtomic(vh, []byte(renderVhost(s)), 0o644)
		return nil, Errf("failed", "%v", err)
	}
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"username": s.Username, "ssl": cur}, nil
}

func sslRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Domain   string `json:"domain"`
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
	slot, key, e := sslSlot(&s, cleanDomain(p.Domain))
	if e != nil {
		return nil, e
	}
	*slot = nil
	host := s.Domain
	if key != "" {
		host = key
	}
	if !slices.Contains(s.NoAutoSSL, host) {
		s.NoAutoSSL = append(s.NoAutoSSL, host) // kullanıcının kararı: otomatik SSL yeniden almasın
	}
	if err := writeFileAtomic(filepath.Join(vhostDir, s.Username+".conf"), []byte(renderVhost(s)), 0o644); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	if err := reloadNginx(ctx); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	dir, chain, keyf := certPaths(s.Username, key)
	if key == "" {
		// birincil: diğer alan adlarının klasörü (d/) kalsın
		_ = os.Remove(chain)
		_ = os.Remove(keyf)
	} else {
		_ = os.RemoveAll(dir)
	}
	ftpSyncSNI()
	return map[string]any{"username": s.Username, "removed": true}, nil
}

// ------------------------------------------------------------------ otomatik yenileme

// StartRenewer NoneCore açılışında çağrılır: 2 dk sonra ilk tur, sonra 12 saatte bir.
func StartRenewer(ctx context.Context) {
	go func() {
		t := time.NewTimer(2 * time.Minute)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
			renewDue(ctx)
			t.Reset(12 * time.Hour)
		}
	}()
}

func renewDue(ctx context.Context) {
	panelCertRenewDue(ctx) // panelin kendi sertifikası (#119)
	mailCertRenewDue(ctx)  // mail.<alan adı> sertifikaları (#124)
	states, err := allStates()
	if err != nil {
		return
	}
	for _, st := range states {
		for _, d := range domainInfos(st) {
			c := d.SSL
			if c == nil || c.Type != "acme" || !c.AutoRenew || time.Until(c.NotAfter) > renewBefore {
				continue
			}
			// başarısız denemeden sonra 6 saat bekle (Let's Encrypt hız sınırları)
			if c.LastError != "" && time.Since(c.LastAttempt) < 6*time.Hour {
				continue
			}
			domain := d.Name
			if d.Kind == "primary" {
				domain = ""
			}
			func() {
				acctMu.Lock()
				defer acctMu.Unlock()
				cctx, cancel := context.WithTimeout(ctx, 8*time.Minute)
				defer cancel()
				s, e := loadState(st.Username)
				if e != nil {
					return
				}
				slot, key, e := sslSlot(&s, domain)
				if e != nil || *slot == nil {
					return
				}
				names := slices.Clone((*slot).Names)
				if err := issueACME(cctx, &s, key, names); err != nil {
					log.Printf("ssl yenileme %s %s: %v", s.Username, d.Name, err)
					(*slot).LastError, (*slot).LastAttempt = err.Error(), time.Now().UTC()
					_ = saveState(s)
					return
				}
				log.Printf("ssl yenilendi: %s %s (%s'e kadar)", s.Username, d.Name, (*slot).NotAfter.Format("2006-01-02"))
			}()
		}
	}
}
