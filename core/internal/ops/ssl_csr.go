package ops

// Ücretli / kurumsal (OV, EV) sertifika için CSR (karar #142). Sertifika başka bir firmadan alınacaksa firma bir
// CSR (sertifika imzalama isteği) ister. Anahtar sunucuda üretilir ve yalnızca root'un okuyabildiği yerde bekler
// (/etc/nonepanel/ssl-csr/<hesap>/<alan>.key); firmadan gelen sertifika yüklenirken anahtar istenmez, bekleyen
// anahtar kullanılır ve kurulunca silinir. Panelin kendi adresi için de aynısı (hesap adı "_panel").

import (
	"context"
	"crypto/rand"
	"crypto/rsa"
	"crypto/tls"
	"crypto/x509"
	"crypto/x509/pkix"
	"encoding/json"
	"encoding/pem"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/validate"
)

const csrDir = "/etc/nonepanel/ssl-csr"

var reCSRField = regexp.MustCompile(`^[\p{L}\p{N} .,&'()/@+-]{0,64}$`)

func csrKeyPath(user, domain string) string {
	return filepath.Join(csrDir, user, strings.ToLower(domain)+".key")
}

type csrParams struct {
	Username string `json:"username"`
	Domain   string `json:"domain"`
	WWW      bool   `json:"www"`
	Country  string `json:"country"` // TR
	State    string `json:"state"`   // İstanbul
	City     string `json:"city"`
	Org      string `json:"org"`
	Unit     string `json:"unit"`
	Email    string `json:"email"`
}

func init() {
	register(Op{Name: "ssl.csr", Run: sslCSR})
	register(Op{Name: "ssl.csr.get", ReadOnly: true, Run: sslCSRGet})
	register(Op{Name: "panel.cert.csr", Run: panelCertCSR})
	register(Op{Name: "panel.cert.upload", Run: panelCertUpload})
}

// makeCSR 2048 bit RSA anahtar ve CSR üretir (sertifika firmalarının hepsi kabul eder)
func makeCSR(p csrParams, names []string) (keyPEM, csrPEM []byte, e *Error) {
	for _, f := range []string{p.State, p.City, p.Org, p.Unit} {
		if !reCSRField.MatchString(f) {
			return nil, nil, Errf("invalid_params", "kurum bilgilerinde geçersiz karakter var")
		}
	}
	c := strings.ToUpper(strings.TrimSpace(p.Country))
	if c != "" && !regexp.MustCompile(`^[A-Z]{2}$`).MatchString(c) {
		return nil, nil, Errf("invalid_params", "ülke iki harfli kod olmalı (ör. TR)")
	}
	if p.Email != "" && !regexp.MustCompile(`^[^@\s]{1,64}@[^@\s]{1,190}$`).MatchString(p.Email) {
		return nil, nil, Errf("invalid_params", "geçersiz e-posta adresi")
	}
	key, err := rsa.GenerateKey(rand.Reader, 2048)
	if err != nil {
		return nil, nil, Errf("internal", "%v", err)
	}
	subj := pkix.Name{CommonName: names[0]}
	if c != "" {
		subj.Country = []string{c}
	}
	if p.State != "" {
		subj.Province = []string{strings.TrimSpace(p.State)}
	}
	if p.City != "" {
		subj.Locality = []string{strings.TrimSpace(p.City)}
	}
	if p.Org != "" {
		subj.Organization = []string{strings.TrimSpace(p.Org)}
	}
	if p.Unit != "" {
		subj.OrganizationalUnit = []string{strings.TrimSpace(p.Unit)}
	}
	tmpl := &x509.CertificateRequest{Subject: subj, DNSNames: names}
	if p.Email != "" {
		tmpl.EmailAddresses = []string{p.Email}
	}
	der, err := x509.CreateCertificateRequest(rand.Reader, tmpl, key)
	if err != nil {
		return nil, nil, Errf("internal", "%v", err)
	}
	kder, _ := x509.MarshalPKCS8PrivateKey(key)
	return pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: kder}), pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE REQUEST", Bytes: der}), nil
}

func saveCSR(user, domain string, key, csr []byte) error {
	dir := filepath.Join(csrDir, user)
	if err := os.MkdirAll(dir, 0o700); err != nil {
		return err
	}
	_ = os.Chmod(csrDir, 0o700)
	if err := writeFileAtomic(csrKeyPath(user, domain), key, 0o600); err != nil {
		return err
	}
	return writeFileAtomic(strings.TrimSuffix(csrKeyPath(user, domain), ".key")+".csr", csr, 0o600)
}

func sslCSR(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p csrParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	d := cleanDomain(p.Domain)
	if _, _, e := sslSlot(&s, d); e != nil {
		return nil, e
	}
	names := []string{d}
	if p.WWW && !strings.HasPrefix(d, "*.") {
		names = append(names, "www."+d)
	}
	key, csr, e := makeCSR(p, names)
	if e != nil {
		return nil, e
	}
	if err := saveCSR(p.Username, d, key, csr); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"domain": d, "names": names, "csr": string(csr), "created": time.Now().UTC()}, nil
}

func sslCSRGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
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
	f := strings.TrimSuffix(csrKeyPath(p.Username, cleanDomain(p.Domain)), ".key") + ".csr"
	b, err := os.ReadFile(f)
	if err != nil {
		return map[string]any{"csr": ""}, nil
	}
	st, _ := os.Stat(f)
	return map[string]any{"csr": string(b), "created": st.ModTime().UTC()}, nil
}

func panelCertCSR(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p csrParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	host, _ := os.Hostname()
	key, csr, e := makeCSR(p, []string{host})
	if e != nil {
		return nil, e
	}
	if err := saveCSR("_panel", host, key, csr); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"names": []string{host}, "csr": string(csr)}, nil
}

// panelCertUpload panelin adresi için başka bir firmadan alınmış sertifikayı kurar (otomatik yenilenmez)
func panelCertUpload(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Cert  string `json:"cert"`
		Key   string `json:"key"`
		Chain string `json:"chain"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	host, _ := os.Hostname()
	if strings.TrimSpace(p.Key) == "" {
		k, err := os.ReadFile(csrKeyPath("_panel", host))
		if err != nil {
			return nil, Errf("invalid_params", "özel anahtar gerekli (ya da önce panelde CSR oluştur)")
		}
		p.Key = string(k)
	}
	chainPEM := []byte(strings.TrimSpace(p.Cert) + "\n")
	if strings.TrimSpace(p.Chain) != "" {
		chainPEM = append(chainPEM, []byte(strings.TrimSpace(p.Chain)+"\n")...)
	}
	pair, err := tlsPair(chainPEM, []byte(strings.TrimSpace(p.Key)+"\n"))
	if err != nil {
		return nil, Errf("invalid_params", "sertifika ve anahtar eşleşmiyor ya da okunamadı: %v", err)
	}
	leaf, err := x509.ParseCertificate(pair.Certificate[0])
	if err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if err := leaf.VerifyHostname(host); err != nil {
		return nil, Errf("invalid_params", "sertifika %s alan adını kapsamıyor (kapsadıkları: %s)", host, strings.Join(leaf.DNSNames, ", "))
	}
	if time.Now().After(leaf.NotAfter) {
		return nil, Errf("invalid_params", "sertifikanın süresi %s tarihinde dolmuş", leaf.NotAfter.Format("2006-01-02"))
	}
	var clean []byte
	for _, d := range pair.Certificate {
		clean = append(clean, pem.EncodeToMemory(&pem.Block{Type: "CERTIFICATE", Bytes: d})...)
	}
	kder, err := x509.MarshalPKCS8PrivateKey(pair.PrivateKey)
	if err != nil {
		return nil, Errf("invalid_params", "anahtar türü desteklenmiyor: %v", err)
	}
	panelCertMu.Lock()
	defer panelCertMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	if err := panelCertInstall(ctx, clean, pem.EncodeToMemory(&pem.Block{Type: "PRIVATE KEY", Bytes: kder})); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	pc := PanelCert{Type: "custom", Names: leaf.DNSNames, Issuer: leaf.Issuer.CommonName, NotAfter: leaf.NotAfter}
	_ = savePanelCert(pc)
	_ = os.Remove(csrKeyPath("_panel", host))
	_ = os.Remove(strings.TrimSuffix(csrKeyPath("_panel", host), ".key") + ".csr")
	warn := []string{}
	if len(pair.Certificate) == 1 && leaf.Issuer.String() != leaf.Subject.String() {
		warn = append(warn, T(rctx, "ara sertifika (zincir) eklenmedi; bazı tarayıcılar ve uygulamalar siteyi güvensiz görebilir"))
	}
	return map[string]any{"cert": pc, "warnings": warn}, nil
}

func tlsPair(chain, key []byte) (tls.Certificate, error) { return tls.X509KeyPair(chain, key) }
