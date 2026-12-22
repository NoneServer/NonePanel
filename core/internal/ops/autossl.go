package ops

// Otomatik SSL (AutoSSL): sertifikası olmayan alan adlarına, alan adı bu sunucuyu gösterdiği anda
// ACME (varsayılan Let's Encrypt) sertifikası alınır. Hesap / alan adı eklenince ve IP değişince kısa süre sonra, ayrıca
// saatte bir denenir. Alan adı henüz bu sunucuyu göstermiyorsa Let's Encrypt'e hiç gidilmez (hız
// sınırı harcanmaz); Let's Encrypt reddederse aynı alan adı 6 saat beklenir. SSL ayarlarından kapatılabilir.

import (
	"context"
	"encoding/json"
	"log"
	"net"
	"slices"
	"sync"
	"time"
)

type autoSSLNote struct {
	At    time.Time `json:"at"`
	State string    `json:"state"` // dns (bu sunucuyu göstermiyor) | failed (Let's Encrypt reddetti)
	Error string    `json:"error,omitempty"`
}

var (
	autoSSLMu    sync.Mutex
	autoSSLNotes = map[string]autoSSLNote{} // "hesap/alan adı" → son deneme
	autoSSLKick  = make(chan string, 64)
)

// AutoSSLSoon hesabın (boş = tüm hesapların) eksik sertifikalarını kısa bir gecikmeyle dener.
// Çağıran işlem acctMu'yu tutuyor olabilir; deneme ayrı goroutine'de, işlem bittikten sonra yapılır.
func AutoSSLSoon(username string, delay time.Duration) {
	go func() {
		time.Sleep(delay)
		select {
		case autoSSLKick <- username:
		default: // kuyruk dolu: saatlik tur zaten yakalar
		}
	}()
}

// StartAutoSSL NoneCore açılışında çağrılır.
func StartAutoSSL(ctx context.Context) {
	go func() {
		t := time.NewTimer(3 * time.Minute)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case u := <-autoSSLKick:
				autoSSLRun(ctx, u, true)
			case <-t.C:
				autoSSLRun(ctx, "", false)
				t.Reset(time.Hour)
			}
		}
	}()
}

func autoSSLRun(ctx context.Context, only string, kicked bool) {
	cfg := loadACMEConfig()
	if !cfg.autoSSL() || cfg.Email == "" {
		return
	}
	// Let's Encrypt alan adını internetten doğrular: kontrol de herkese açık çözücüyle yapılır (sunucunun
	// kendi DNS'indeki ama henüz devredilmemiş bölgeler boşa deneme ve hız sınırı harcamasın). Özel ACME
	// sunucusunda (kurum içi CA) sistemin çözücüsü kullanılır.
	res := net.DefaultResolver
	if cfg.Directory == leProd || cfg.Directory == leStaging {
		res = publicResolver()
	}
	states, err := allStates()
	if err != nil {
		return
	}
	local := map[string]bool{}
	if sys, err := systemAddrs(ctx); err == nil {
		for _, a := range sys {
			local[a.Address] = true
		}
	}
	for _, st := range states {
		if (only != "" && st.Username != only) || st.Status == "suspended" {
			continue
		}
		for _, si := range st.sites() {
			if on, _, _, _ := siteCert(st, si); on || si.SSL != nil || slices.Contains(st.NoAutoSSL, si.Host) {
				continue // sertifikası var ya da elle kaldırılmış (kullanıcının kararı)
			}
			id := st.Username + "/" + si.Host
			autoSSLMu.Lock()
			n, seen := autoSSLNotes[id]
			autoSSLMu.Unlock()
			if seen && n.State == "failed" && time.Since(n.At) < 6*time.Hour {
				continue
			}
			if seen && n.State == "dns" && !kicked && time.Since(n.At) < 50*time.Minute {
				continue
			}
			if ok, _ := pointsHereVia(ctx, res, si.Host, local); !ok {
				autoSSLNote2(id, autoSSLNote{At: time.Now(), State: "dns"})
				continue
			}
			names := []string{si.Host}
			if si.WWW {
				if ok, _ := pointsHereVia(ctx, res, "www."+si.Host, local); ok {
					names = append(names, "www."+si.Host)
				}
			}
			autoSSLIssue(ctx, st.Username, si.Key, si.Host, names, id)
		}
	}
}

func autoSSLIssue(ctx context.Context, username, key, host string, names []string, id string) {
	acctMu.Lock()
	defer acctMu.Unlock()
	cctx, cancel := context.WithTimeout(ctx, 8*time.Minute)
	defer cancel()
	s, e := loadState(username)
	if e != nil {
		return
	}
	slot, k, e := sslSlot(&s, key)
	if e != nil || *slot != nil || k != key {
		return // bu arada alan adı silinmiş ya da sertifika eklenmiş
	}
	if err := issueACME(cctx, &s, key, names); err != nil {
		log.Printf("otomatik ssl %s %s: %v", username, host, err)
		autoSSLNote2(id, autoSSLNote{At: time.Now(), State: "failed", Error: err.Error()})
		return
	}
	autoSSLMu.Lock()
	delete(autoSSLNotes, id)
	autoSSLMu.Unlock()
	log.Printf("otomatik ssl alındı: %s %s", username, host)
}

func autoSSLNote2(id string, n autoSSLNote) {
	autoSSLMu.Lock()
	autoSSLNotes[id] = n
	autoSSLMu.Unlock()
}

// autoSSLStatus ssl.status için: alan adının son otomatik denemesi
func autoSSLStatus(username, host string) *autoSSLNote {
	autoSSLMu.Lock()
	defer autoSSLMu.Unlock()
	if n, ok := autoSSLNotes[username+"/"+host]; ok {
		return &n
	}
	return nil
}

// AfterSuccess başarılı bir işlemden sonra çağrılır: yeni alan adı, IP değişimi ya da açılan hesap
// otomatik SSL'i tetikler (alan adı zaten bu sunucuyu gösteriyorsa sertifika bir dakika içinde gelir).
func AfterSuccess(op string, params json.RawMessage) {
	switch op {
	case "account.create", "domain.add", "ip.assign", "account.unsuspend", "dns.rrset.set", "dns.zone.create", "dns.zone.reset":
	default:
		return
	}
	var p struct {
		Username string `json:"username"`
	}
	_ = json.Unmarshal(params, &p)
	AutoSSLSoon(p.Username, 20*time.Second)
}
