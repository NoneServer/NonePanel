package ops

// Panelin kendi adresi için Let's Encrypt sertifikası (karar #119).
// Panel (4643) ve müşteri paneli (4644) /etc/nonepanel/panel/web.crt + web.key ile çalışır. Kurulum bunları
// NonePanel'in kendi web CA'sıyla üretir (tarayıcı uyarır). Burada sunucu adı (hostname) için Let's Encrypt
// sertifikası alınıp aynı dosyalara yazılır; kurulumun ürettiği sertifika web-self.* olarak saklanır ve
// "kurulum sertifikasına dön" ile geri konur. FTP (Pure-FTPd) aynı sertifikayı kullanır, birlikte yenilenir.
// Doğrulama HTTP-01: sunucu adı A kaydıyla bu sunucuyu göstermeli, 80 portu açık olmalı (varsayılan sunucu
// /.well-known/acme-challenge/ yolunu sunar).

import (
	"context"
	"encoding/json"
	"errors"
	"log"
	"os"
	"path/filepath"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

const (
	panelCertDir   = "/etc/nonepanel/panel"
	panelCertState = "/etc/nonepanel/acme/panel-cert.json"
)

var panelCertMu sync.Mutex

type PanelCert struct {
	Type        string    `json:"type"` // "self" (kurulumun ürettiği) | "acme"
	Names       []string  `json:"names,omitempty"`
	Issuer      string    `json:"issuer,omitempty"`
	NotAfter    time.Time `json:"not_after,omitempty"`
	LastError   string    `json:"last_error,omitempty"`
	LastAttempt time.Time `json:"last_attempt,omitempty"`
}

func init() {
	register(Op{Name: "panel.cert.status", ReadOnly: true, Run: panelCertStatus})
	register(Op{Name: "panel.cert.issue", Run: panelCertIssue})
	register(Op{Name: "panel.cert.reset", Run: panelCertReset})
}

func loadPanelCert() PanelCert {
	pc := PanelCert{Type: "self"}
	if b, err := os.ReadFile(panelCertState); err == nil {
		_ = json.Unmarshal(b, &pc)
	}
	return pc
}

func savePanelCert(pc PanelCert) error {
	b, _ := json.MarshalIndent(pc, "", "  ")
	return writeFileAtomic(panelCertState, append(b, '\n'), 0o600)
}

func panelCertStatus(ctx context.Context, _ json.RawMessage) (any, *Error) {
	pc := loadPanelCert()
	host, _ := os.Hostname()
	out := map[string]any{"cert": pc, "hostname": host}
	if c, err := os.ReadFile(filepath.Join(panelCertDir, "web.crt")); err == nil {
		if leaf, err := parseLeaf(c); err == nil {
			out["current"] = map[string]any{"names": leaf.DNSNames, "issuer": leaf.Issuer.CommonName, "not_after": leaf.NotAfter}
		}
	}
	local := map[string]bool{}
	if sys, err := systemAddrs(ctx); err == nil {
		for _, a := range sys {
			local[a.Address] = true
		}
	}
	ok, got := pointsHere(ctx, host, local)
	out["dns_ok"], out["dns"] = ok, got
	// özel ACME sunucusunda (kurum içi CA, test) bu ön denetim yapılmaz
	cfg := loadACMEConfig()
	out["dns_required"] = cfg.Directory == leProd || cfg.Directory == leStaging
	return out, nil
}

// panelCertInstall zinciri ve anahtarı panel dosyalarına yazar, nginx'i yeniler; başarısızsa eskisine döner.
func panelCertInstall(ctx context.Context, chain, key []byte) error {
	crt, kp := filepath.Join(panelCertDir, "web.crt"), filepath.Join(panelCertDir, "web.key")
	oldC, err := os.ReadFile(crt)
	if err != nil {
		return err
	}
	oldK, err := os.ReadFile(kp)
	if err != nil {
		return err
	}
	// kurulumun sertifikası bir kez saklanır ("kurulum sertifikasına dön" için)
	if _, err := os.Stat(filepath.Join(panelCertDir, "web-self.crt")); errors.Is(err, os.ErrNotExist) && loadPanelCert().Type == "self" {
		_ = writeFileAtomic(filepath.Join(panelCertDir, "web-self.crt"), oldC, 0o644)
		_ = writeFileAtomic(filepath.Join(panelCertDir, "web-self.key"), oldK, 0o640)
	}
	if err := writeFileAtomic(kp, key, 0o640); err != nil {
		return err
	}
	if err := writeFileAtomic(crt, chain, 0o644); err != nil {
		_ = writeFileAtomic(kp, oldK, 0o640)
		return err
	}
	_ = run(ctx, "/usr/sbin/restorecon", "-R", panelCertDir)
	if err := reloadNginx(ctx); err != nil {
		_ = writeFileAtomic(kp, oldK, 0o640)
		_ = writeFileAtomic(crt, oldC, 0o644)
		_ = reloadNginx(ctx)
		return err
	}
	panelCertFTP(ctx)
	return nil
}

// panelCertFTP FTP kuruluysa sertifikasını yeniler (açık bağlantılar kesilmez; yeni bağlantılar yeni sertifikayı görür)
func panelCertFTP(ctx context.Context) {
	if !ftpInstalled() {
		return
	}
	if err := ftpWriteCert(); err != nil {
		log.Printf("panel sertifikası: FTP sertifikası yazılamadı: %v", err)
		return
	}
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "try-restart", "pure-ftpd.service")
}

func panelCertObtain(ctx context.Context) (PanelCert, error) {
	pc := loadPanelCert()
	host, _ := os.Hostname()
	host = strings.ToLower(strings.TrimSuffix(host, "."))
	if strings.Count(host, ".") < 2 {
		return pc, errf("sunucu adı (%s) tam bir ad değil; önce Sunucu adı sayfasından sunucu1.ornek.com gibi bir ad ver", host)
	}
	cfg := loadACMEConfig()
	if cfg.Email == "" {
		return pc, errf("önce SSL ayarlarından ACME e-posta adresini gir (süre uyarıları bu adrese gelir)")
	}
	if cfg.Directory == leProd || cfg.Directory == leStaging {
		local := map[string]bool{}
		if sys, err := systemAddrs(ctx); err == nil {
			for _, a := range sys {
				local[a.Address] = true
			}
		}
		if ok, got := pointsHere(ctx, host, local); !ok {
			if len(got) == 0 {
				return pc, errf("%s için DNS kaydı bulunamadı. Sunucu adının A kaydı bu sunucunun IP'sini göstermeli.", host)
			}
			return pc, errf("%s şu adresleri gösteriyor: %s — bu sunucu değil. DNS kaydını düzelt.", host, strings.Join(got, ", "))
		}
	}
	chain, key, err := acmeObtain(ctx, []string{host})
	pc.LastAttempt = time.Now().UTC()
	if err != nil {
		pc.LastError = err.Error()
		_ = savePanelCert(pc)
		return pc, err
	}
	leaf, err := parseLeaf(chain)
	if err != nil {
		return pc, err
	}
	if err := panelCertInstall(ctx, chain, key); err != nil {
		pc.LastError = err.Error()
		_ = savePanelCert(pc)
		return pc, err
	}
	pc = PanelCert{Type: "acme", Names: leaf.DNSNames, Issuer: leaf.Issuer.CommonName, NotAfter: leaf.NotAfter, LastAttempt: pc.LastAttempt}
	return pc, savePanelCert(pc)
}

func panelCertIssue(rctx context.Context, _ json.RawMessage) (any, *Error) {
	panelCertMu.Lock()
	defer panelCertMu.Unlock()
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 6*time.Minute)
	defer cancel()
	pc, err := panelCertObtain(ctx)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	syncPanelDomains(ctx) // müşteri paneline sitenin adıyla gelenler artık bu ada yönlenir (#150)
	return map[string]any{"cert": pc}, nil
}

func panelCertReset(rctx context.Context, _ json.RawMessage) (any, *Error) {
	panelCertMu.Lock()
	defer panelCertMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	c, err1 := os.ReadFile(filepath.Join(panelCertDir, "web-self.crt"))
	k, err2 := os.ReadFile(filepath.Join(panelCertDir, "web-self.key"))
	if err1 != nil || err2 != nil {
		return nil, Errf("not_found", "kurulum sertifikasının yedeği yok")
	}
	if err := panelCertInstall(ctx, c, k); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = os.Remove(panelCertState)
	syncPanelDomains(ctx)
	return map[string]any{"cert": PanelCert{Type: "self"}}, nil
}

// panelCertRenewDue SSL yenileyicisinden çağrılır: Let's Encrypt sertifikasının bitmesine renewBefore kala yeniler
func panelCertRenewDue(ctx context.Context) {
	syncPanelDomains(ctx) // güncellemeyle gelen sunucularda dosya ilk turda oluşur; site sertifikaları bitince düşer (#150)
	pc := loadPanelCert()
	if pc.Type != "acme" || time.Until(pc.NotAfter) > renewBefore {
		return
	}
	if pc.LastError != "" && time.Since(pc.LastAttempt) < 6*time.Hour {
		return
	}
	panelCertMu.Lock()
	defer panelCertMu.Unlock()
	cctx, cancel := context.WithTimeout(ctx, 6*time.Minute)
	defer cancel()
	if pc, err := panelCertObtain(cctx); err != nil {
		log.Printf("panel sertifikası yenilenemedi: %v", err)
	} else {
		log.Printf("panel sertifikası yenilendi (%s'e kadar)", pc.NotAfter.Format("2006-01-02"))
	}
}
