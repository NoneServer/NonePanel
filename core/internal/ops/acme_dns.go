package ops

// Let's Encrypt DNS-01 doğrulaması ve joker sertifika (karar #107). Doğrulama kaydı (_acme-challenge TXT)
// sunucunun kendi PowerDNS bölgesine yazılır; bölge Cloudflare'a bağlıysa (#76) hemen eşitlenir. Kayıt genel
// çözücülerde görünmeden Let's Encrypt'e gidilmez (başarısız deneme hız sınırını doldurmasın); iş bitince kayıt
// eski hâline döner. Joker sertifika alan adını ve bir alt düzeyini kapsar; kendi sertifikası olmayan alt alan
// adları bu sertifikayı kendiliğinden kullanır (siteCert).

import (
	"context"
	"errors"
	"net"
	"os"
	"slices"
	"sort"
	"strings"
	"time"

	"golang.org/x/crypto/acme"
)

var dnsCheckResolvers = []string{"1.1.1.1:53", "8.8.8.8:53"}

func hasWildcard(names []string) bool {
	return slices.ContainsFunc(names, func(n string) bool { return strings.HasPrefix(n, "*.") })
}

// localZoneFor ad için yerel PowerDNS'teki en uzun eşleşen bölge ("" = yok)
func localZoneFor(ctx context.Context, name string) string {
	if !dnsInstalled() {
		return ""
	}
	var zones []pdnsZone
	if err := pdns(ctx, "GET", "/zones", nil, &zones); err != nil {
		return ""
	}
	name = strings.TrimSuffix(strings.ToLower(name), ".")
	best := ""
	for _, z := range zones {
		zn := strings.TrimSuffix(strings.ToLower(z.Name), ".")
		if (name == zn || strings.HasSuffix(name, "."+zn)) && len(zn) > len(best) {
			best = zn
		}
	}
	return best
}

func publicTXT(ctx context.Context, server, name string) []string {
	r := &net.Resolver{PreferGo: true, Dial: func(ctx context.Context, network, _ string) (net.Conn, error) {
		d := net.Dialer{Timeout: 4 * time.Second}
		return d.DialContext(ctx, "udp", server)
	}}
	c, cancel := context.WithTimeout(ctx, 6*time.Second)
	defer cancel()
	v, _ := r.LookupTXT(c, name)
	return v
}

// checkResolvers Let's Encrypt'te genel çözücüler; başka ACME sunucusunda (test/şirket içi CA) yerel yetkili DNS
func checkResolvers() []string {
	if d := loadACMEConfig().Directory; d == leProd || d == leStaging {
		return dnsCheckResolvers
	}
	return []string{"127.0.0.1:53"}
}

// waitPublic tüm değerler denetim çözücülerinin hepsinde görünene kadar bekler
func waitPublic(ctx context.Context, name string, want []string, max time.Duration) bool {
	deadline := time.Now().Add(max)
	for time.Now().Before(deadline) {
		ok := true
		for _, srv := range checkResolvers() {
			got := publicTXT(ctx, srv, name)
			for _, w := range want {
				if !slices.Contains(got, w) {
					ok = false
				}
			}
		}
		if ok {
			return true
		}
		select {
		case <-ctx.Done():
			return false
		case <-time.After(8 * time.Second):
		}
	}
	return false
}

type dnsChal struct {
	authz string
	ch    *acme.Challenge
	ident string
}

// solveDNS01 siparişin bekleyen tüm yetkilendirmelerini DNS-01 ile doğrular
func solveDNS01(ctx context.Context, cl *acme.Client, authzURLs []string) error {
	var chals []dnsChal
	values := map[string][]string{} // _acme-challenge.<ad> → değerler
	for _, u := range authzURLs {
		z, err := cl.GetAuthorization(ctx, u)
		if err != nil {
			return err
		}
		if z.Status == acme.StatusValid {
			continue
		}
		var ch *acme.Challenge
		for _, c := range z.Challenges {
			if c.Type == "dns-01" {
				ch = c
			}
		}
		if ch == nil {
			return errf("%s için DNS-01 doğrulaması sunulmadı", z.Identifier.Value)
		}
		v, err := cl.DNS01ChallengeRecord(ch.Token)
		if err != nil {
			return err
		}
		name := "_acme-challenge." + strings.TrimPrefix(z.Identifier.Value, "*.")
		values[name] = append(values[name], v)
		chals = append(chals, dnsChal{authz: z.URI, ch: ch, ident: z.Identifier.Value})
	}
	if len(chals) == 0 {
		return nil
	}
	type saved struct {
		zone string
		prev []pdnsRecord
	}
	restore := map[string]saved{}
	defer func() {
		// kayıtlar eski hâline döner (genellikle yoktu: silinir)
		c, cancel := context.WithTimeout(context.WithoutCancel(ctx), 30*time.Second)
		defer cancel()
		zones := map[string]bool{}
		dnsMu.Lock()
		for name, sv := range restore {
			rs := pdnsRRSet{Name: name + ".", Type: "TXT", ChangeType: "DELETE", Records: []pdnsRecord{}}
			if len(sv.prev) > 0 {
				rs = pdnsRRSet{Name: name + ".", Type: "TXT", TTL: 300, ChangeType: "REPLACE", Records: sv.prev}
			}
			_ = pdns(c, "PATCH", "/zones/"+zoneID(sv.zone), map[string]any{"rrsets": []pdnsRRSet{rs}}, nil)
			zones[sv.zone] = true
		}
		dnsMu.Unlock()
		for z := range zones {
			_, _ = cfSync(c, z)
		}
	}()
	names := make([]string, 0, len(values))
	for n := range values {
		names = append(names, n)
	}
	sort.Strings(names)
	for _, name := range names {
		zone := localZoneFor(ctx, name)
		if zone == "" {
			return errf("%s için DNS bölgesi bu sunucuda yok; joker sertifika için alan adının DNS'i bu sunucuda olmalı", strings.TrimPrefix(name, "_acme-challenge."))
		}
		var z pdnsZone
		dnsMu.Lock()
		err := pdns(ctx, "GET", "/zones/"+zoneID(zone), nil, &z)
		if err == nil {
			var prev []pdnsRecord
			for _, r := range z.RRSets {
				if strings.EqualFold(strings.TrimSuffix(r.Name, "."), name) && r.Type == "TXT" {
					prev = r.Records
				}
			}
			recs := []pdnsRecord{}
			for _, v := range values[name] {
				recs = append(recs, pdnsRecord{Content: quoteTXT(v)})
			}
			restore[name] = saved{zone: zone, prev: prev}
			err = pdns(ctx, "PATCH", "/zones/"+zoneID(zone), map[string]any{"rrsets": []pdnsRRSet{{Name: name + ".", Type: "TXT", TTL: 60, ChangeType: "REPLACE", Records: recs}}}, nil)
		}
		dnsMu.Unlock()
		if err != nil {
			return errf("doğrulama kaydı yazılamadı: %v", err)
		}
		if _, ok := loadCF().Zones[zone]; ok {
			if _, err := cfSync(ctx, zone); err != nil {
				return errf("doğrulama kaydı Cloudflare'a eşitlenemedi: %v", err)
			}
		}
	}
	for _, name := range names {
		if !waitPublic(ctx, name, values[name], 150*time.Second) {
			return errf("%s doğrulama kaydı internetten görünmüyor. Alan adının nameserver'ları bu sunucu (ya da bağlı Cloudflare hesabı) olmalı; DNS → Nameserver kontrolüne bak", strings.TrimPrefix(name, "_acme-challenge."))
		}
	}
	for _, c := range chals {
		if _, err := cl.Accept(ctx, c.ch); err != nil {
			return errf("%s: %w", c.ident, err)
		}
	}
	for _, c := range chals {
		if _, err := cl.WaitAuthorization(ctx, c.authz); err != nil {
			var ae *acme.AuthorizationError
			if errors.As(err, &ae) {
				return errf("%s doğrulanamadı: %s", c.ident, acmeProblem(ae))
			}
			return errf("%s doğrulanamadı: %w", c.ident, err)
		}
	}
	return nil
}

// siteCert sitenin kullanacağı sertifika: kendisininki, yoksa aynı hesaptaki üst alan adının joker sertifikası
func siteCert(s AccountState, st site) (on bool, chain, key, via string) {
	if sslActiveFor(s.Username, st.Key, st.SSL) {
		_, chain, key = certPaths(s.Username, st.Key)
		return true, chain, key, ""
	}
	i := strings.IndexByte(st.Host, '.')
	if i < 0 {
		return false, "", "", ""
	}
	parent := st.Host[i+1:]
	for _, p := range s.sites() {
		if p.Host != parent || p.SSL == nil || !slices.Contains(p.SSL.Names, "*."+parent) || !sslActiveFor(s.Username, p.Key, p.SSL) {
			continue
		}
		_, chain, key = certPaths(s.Username, p.Key)
		if _, err := os.Stat(chain); err == nil {
			return true, chain, key, parent
		}
	}
	return false, "", "", ""
}
