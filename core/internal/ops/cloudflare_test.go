package ops

import (
	"context"
	"encoding/json"
	"fmt"
	"net/http"
	"net/http/httptest"
	"os"
	"strings"
	"sync"
	"testing"
)

func TestPlanSync(t *testing.T) {
	zone := "ornek.com"
	local := []pdnsRRSet{
		{Name: "ornek.com.", Type: "SOA", TTL: 3600, Records: []pdnsRecord{{Content: "ns1. h. 1 2 3 4 5"}}},
		{Name: "ornek.com.", Type: "NS", TTL: 3600, Records: []pdnsRecord{{Content: "ns1.ornek.com."}}},
		{Name: "ornek.com.", Type: "A", TTL: 3600, Records: []pdnsRecord{{Content: "203.0.113.5"}}},
		{Name: "www.ornek.com.", Type: "CNAME", TTL: 3600, Records: []pdnsRecord{{Content: "ornek.com."}}},
		{Name: "ornek.com.", Type: "MX", TTL: 3600, Records: []pdnsRecord{{Content: "10 mail.ornek.com."}}},
		{Name: "ornek.com.", Type: "TXT", TTL: 3600, Records: []pdnsRecord{{Content: `"v=spf1 a mx ~all"`}}},
		{Name: "_sip._tcp.ornek.com.", Type: "SRV", TTL: 3600, Records: []pdnsRecord{{Content: "10 5 5060 sip.ornek.com."}}},
		{Name: "ornek.com.", Type: "CAA", TTL: 3600, Records: []pdnsRecord{{Content: `0 issue "letsencrypt.org"`}}},
	}
	tr, fa := true, false
	np, other := cfManaged, "elle"
	p10 := 10
	remote := []cfRecord{
		{ID: "1", Type: "A", Name: "ornek.com", Content: "198.51.100.9", TTL: 1, Proxied: &tr},                       // yanlış IP → silinir, doğrusu eklenir
		{ID: "2", Type: "CNAME", Name: "www.ornek.com", Content: "ornek.com", TTL: 3600, Proxied: &fa},               // aynı, yorum yok → benimsenir (güncelle)
		{ID: "3", Type: "MX", Name: "ornek.com", Content: "mail.ornek.com", Priority: &p10, TTL: 3600, Comment: &np}, // aynı → dokunma
		{ID: "4", Type: "TXT", Name: "ornek.com", Content: `"v=spf1 a mx ~all"`, TTL: 3600, Comment: &np},            // tırnaklı döner → aynı
		{ID: "5", Type: "A", Name: "elle.ornek.com", Content: "192.0.2.1", TTL: 300, Comment: &other},                // elle eklenmiş → dokunma
		{ID: "6", Type: "A", Name: "eski.ornek.com", Content: "192.0.2.2", TTL: 300, Comment: &np},                   // bizimdi, yerelde yok → sil
		{ID: "7", Type: "CAA", Name: "ornek.com", TTL: 3600, Comment: &np, Data: map[string]any{"flags": float64(0), "tag": "issue", "value": "letsencrypt.org"}},
	}
	plan := planSync(zone, local, remote, map[string]bool{"www|CNAME": true})
	ids := func(l []cfRecord) map[string]bool {
		m := map[string]bool{}
		for _, r := range l {
			m[r.ID+r.Type+r.Name] = true
		}
		return m
	}
	del := ids(plan.Delete)
	if len(plan.Delete) != 2 || !del["1Aornek.com"] || !del["6Aeski.ornek.com"] {
		t.Fatalf("silinecekler yanlış: %+v", plan.Delete)
	}
	if len(plan.Update) != 1 || plan.Update[0].ID != "2" || plan.Update[0].Proxied == nil || !*plan.Update[0].Proxied || plan.Update[0].TTL != 1 {
		t.Fatalf("güncellenecekler yanlış: %+v", plan.Update)
	}
	types := map[string]bool{}
	for _, c := range plan.Create {
		types[c.Type+" "+c.Name] = true
		if c.Comment == nil || *c.Comment != cfManaged {
			t.Fatalf("yorum yok: %+v", c)
		}
	}
	if len(plan.Create) != 2 || !types["A ornek.com"] || !types["SRV _sip._tcp.ornek.com"] {
		t.Fatalf("eklenecekler yanlış: %+v", plan.Create)
	}
	for _, c := range plan.Create {
		if c.Type == "SRV" && (c.Data["port"] != 5060 || c.Data["target"] != "sip.ornek.com") {
			t.Fatalf("SRV verisi yanlış: %+v", c.Data)
		}
	}
	// ikinci tur: plan uygulanmış gibi → değişiklik yok
	var applied []cfRecord
	for _, r := range remote {
		if !del[r.ID+r.Type+r.Name] {
			applied = append(applied, r)
		}
	}
	u := plan.Update[0]
	for i := range applied {
		if applied[i].ID == u.ID {
			applied[i] = u
		}
	}
	for i, c := range plan.Create {
		c.ID = string(rune('a' + i))
		applied = append(applied, c)
	}
	p2 := planSync(zone, local, applied, map[string]bool{"www|CNAME": true})
	if len(p2.Create)+len(p2.Update)+len(p2.Delete) != 0 {
		t.Fatalf("ikinci turda değişiklik olmamalı: %+v", p2)
	}
}

func TestCFZoneFromPath(t *testing.T) {
	for in, want := range map[string]string{"/zones/ornek.com.": "ornek.com", "/zones/ornek.com./metadata/X": "ornek.com", "/zones": "", "/servers": ""} {
		if got := cfZoneFromPath(in); got != want {
			t.Errorf("%s → %q, beklenen %q", in, got, want)
		}
	}
}

// TestCFSyncFlow sahte PowerDNS + sahte Cloudflare API ile uçtan uca eşitleme
func TestCFSyncFlow(t *testing.T) {
	dir := t.TempDir()
	oldCF, oldKey, oldPDNS, oldAPI := cfFile, pdnsKeyFile, pdnsBase, cfAPI
	defer func() { cfFile, pdnsKeyFile, pdnsBase, cfAPI = oldCF, oldKey, oldPDNS, oldAPI }()
	cfFile, pdnsKeyFile = dir+"/cf.json", dir+"/key"
	_ = os.WriteFile(pdnsKeyFile, []byte("k"), 0o600)

	zone := pdnsZone{Name: "ornek.com.", RRSets: []pdnsRRSet{
		{Name: "ornek.com.", Type: "NS", TTL: 3600, Records: []pdnsRecord{{Content: "ns1.ornek.com."}}},
		{Name: "ornek.com.", Type: "A", TTL: 3600, Records: []pdnsRecord{{Content: "203.0.113.5"}}},
		{Name: "www.ornek.com.", Type: "CNAME", TTL: 3600, Records: []pdnsRecord{{Content: "ornek.com."}}},
	}}
	pd := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		_ = json.NewEncoder(w).Encode(zone)
	}))
	defer pd.Close()
	pdnsBase = pd.URL

	var mu sync.Mutex
	recs := map[string]cfRecord{"x1": {ID: "x1", Type: "A", Name: "elle.ornek.com", Content: "192.0.2.1", TTL: 300}}
	next := 0
	cfs := httptest.NewServer(http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
		mu.Lock()
		defer mu.Unlock()
		if r.Header.Get("Authorization") != "Bearer tok" {
			w.WriteHeader(403)
			_, _ = w.Write([]byte(`{"success":false,"errors":[{"code":9109,"message":"Invalid access token"}]}`))
			return
		}
		ok := func(res any) {
			b, _ := json.Marshal(map[string]any{"success": true, "result": res, "result_info": map[string]int{"total_pages": 1}})
			_, _ = w.Write(b)
		}
		base := "/zones/Z1/dns_records"
		switch {
		case r.Method == "GET" && r.URL.Path == base:
			l := []cfRecord{}
			for _, x := range recs {
				l = append(l, x)
			}
			ok(l)
		case r.Method == "POST" && r.URL.Path == base:
			var x cfRecord
			_ = json.NewDecoder(r.Body).Decode(&x)
			next++
			x.ID = fmt.Sprintf("n%d", next)
			recs[x.ID] = x
			ok(x)
		case (r.Method == "PUT" || r.Method == "DELETE") && strings.HasPrefix(r.URL.Path, base+"/"):
			id := strings.TrimPrefix(r.URL.Path, base+"/")
			if r.Method == "DELETE" {
				delete(recs, id)
				ok(map[string]string{"id": id})
				return
			}
			var x cfRecord
			_ = json.NewDecoder(r.Body).Decode(&x)
			x.ID = id
			recs[id] = x
			ok(x)
		default:
			w.WriteHeader(404)
			_, _ = w.Write([]byte(`{"success":false,"errors":[{"code":7003,"message":"no route"}]}`))
		}
	}))
	defer cfs.Close()
	cfAPI = cfs.URL

	c := CFConfig{Tokens: []CFToken{{ID: "t1", Label: "t", Token: "tok"}}, Zones: map[string]*CFZone{"ornek.com": {TokenID: "t1", ZoneID: "Z1", Proxied: []string{"www|CNAME"}}}}
	if err := saveCF(c); err != nil {
		t.Fatal(err)
	}
	ctx := context.Background()
	n, err := cfSync(ctx, "ornek.com")
	if err != nil || n != 2 {
		t.Fatalf("ilk eşitleme: n=%d err=%v", n, err)
	}
	if _, ok := recs["x1"]; !ok {
		t.Fatal("elle eklenen kayıt silinmemeli")
	}
	n, err = cfSync(ctx, "ornek.com")
	if err != nil || n != 0 {
		t.Fatalf("ikinci eşitlemede değişiklik olmamalı: n=%d err=%v", n, err)
	}
	// yerelde www silindi → bizim kaydımız Cloudflare'den de silinir
	zone.RRSets = zone.RRSets[:2]
	n, err = cfSync(ctx, "ornek.com")
	if err != nil || n != 1 || len(recs) != 2 {
		t.Fatalf("silme eşitlemesi: n=%d err=%v kayıtlar=%v", n, err, recs)
	}
	if lz := loadCF().Zones["ornek.com"]; lz.LastSync == nil || lz.LastError != nil {
		t.Fatalf("durum kaydı yanlış: %+v", lz)
	}
}
