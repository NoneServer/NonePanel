package ops

// DNS 2. tur (karar #82): DNSSEC, ikincil DNS (bölge aktarımı), ters DNS (PTR) denetimi ve ters bölgeler.

import (
	"context"
	"encoding/json"
	"fmt"
	"net"
	"net/netip"
	"os"
	"sort"
	"strings"
	"time"
)

type SecondaryDNS struct {
	IP   string `json:"ip"`
	Note string `json:"note,omitempty"`
}

func init() {
	register(Op{Name: "dns.dnssec.set", Run: dnsDNSSECSet})
	register(Op{Name: "dns.dnssec.get", ReadOnly: true, Run: dnsDNSSECGet})
	register(Op{Name: "dns.secondary.set", Run: dnsSecondarySet})
	register(Op{Name: "dns.ptr.status", ReadOnly: true, Run: dnsPTRStatus})
	register(Op{Name: "dns.ptr.set", Run: dnsPTRSet})
}

// ------------------------------------------------------------------ DNSSEC

type cryptoKey struct {
	ID        int      `json:"id"`
	KeyType   string   `json:"keytype"`
	Active    bool     `json:"active"`
	Algorithm string   `json:"algorithm"`
	Bits      int      `json:"bits"`
	DNSKey    string   `json:"dnskey"`
	DS        []string `json:"ds"`
}

func dnsDNSSECGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone string `json:"zone"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	zone, e := cleanZone(p.Zone)
	if e != nil {
		return nil, e
	}
	var keys []cryptoKey
	if err := pdns(ctx, "GET", "/zones/"+zoneID(zone)+"/cryptokeys", nil, &keys); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	ds := []string{}
	dnskey := []string{}
	alg := ""
	for _, k := range keys {
		if !k.Active {
			continue
		}
		alg = k.Algorithm
		dnskey = append(dnskey, k.DNSKey)
		for _, d := range k.DS {
			// SHA-256 özetli DS (tür 2) çoğu kayıt firmasının istediği; hepsi de döner
			ds = append(ds, d)
		}
	}
	return map[string]any{"zone": zone, "enabled": len(dnskey) > 0, "algorithm": alg, "ds": ds, "dnskey": dnskey}, nil
}

func dnsDNSSECSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone    string `json:"zone"`
		Enabled bool   `json:"enabled"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	zone, e := cleanZone(p.Zone)
	if e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	dnsMu.Lock()
	defer dnsMu.Unlock()
	body := map[string]any{"dnssec": p.Enabled, "api_rectify": true}
	if err := pdns(ctx, "PUT", "/zones/"+zoneID(zone), body, nil); err != nil {
		if pe, ok := err.(*pdnsErr); ok && pe.Status == 404 {
			return nil, Errf("not_found", "%s için DNS bölgesi yok", zone)
		}
		return nil, Errf("failed", "%v", err)
	}
	_ = pdns(ctx, "PUT", "/zones/"+zoneID(zone)+"/rectify", nil, nil)
	q, _ := json.Marshal(map[string]string{"zone": zone})
	return dnsDNSSECGet(ctx, q)
}

// ------------------------------------------------------------------ ikincil DNS

// applySecondaries bölgenin türünü ve aktarım izinlerini ayarlar: ikincil sunucu varsa Primary + ALLOW-AXFR-FROM + ALSO-NOTIFY
func applySecondaries(ctx context.Context, zone string, secs []SecondaryDNS) error {
	ips := []string{}
	for _, s := range secs {
		ips = append(ips, s.IP)
	}
	kind := "Native"
	if len(ips) > 0 {
		kind = "Master"
	}
	if err := pdns(ctx, "PUT", "/zones/"+zoneID(zone), map[string]any{"kind": kind, "api_rectify": true}, nil); err != nil {
		return err
	}
	for _, m := range []string{"ALLOW-AXFR-FROM", "ALSO-NOTIFY"} {
		if len(ips) == 0 {
			if err := pdns(ctx, "DELETE", "/zones/"+zoneID(zone)+"/metadata/"+m, nil, nil); err != nil {
				if pe, ok := err.(*pdnsErr); !ok || pe.Status != 404 {
					return err
				}
			}
			continue
		}
		vals := ips
		if m == "ALLOW-AXFR-FROM" {
			vals = []string{}
			for _, ip := range ips {
				if a, err := netip.ParseAddr(ip); err == nil {
					vals = append(vals, netip.PrefixFrom(a, a.BitLen()).String())
				}
			}
		}
		if err := pdns(ctx, "PUT", "/zones/"+zoneID(zone)+"/metadata/"+m, map[string]any{"metadata": vals}, nil); err != nil {
			return err
		}
	}
	if len(ips) > 0 {
		_ = pdns(ctx, "PUT", "/zones/"+zoneID(zone)+"/notify", nil, nil)
	}
	return nil
}

func dnsSecondarySet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Servers []SecondaryDNS `json:"servers"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if len(p.Servers) > 6 {
		return nil, Errf("invalid_params", "en fazla 6 ikincil sunucu eklenebilir")
	}
	own := ownAddrs()
	seen := map[string]bool{}
	for i, s := range p.Servers {
		a, err := netip.ParseAddr(strings.TrimSpace(s.IP))
		if err != nil || a.IsLoopback() || a.IsUnspecified() || a.IsMulticast() {
			return nil, Errf("invalid_params", "geçersiz IP: %s", s.IP)
		}
		a = a.Unmap()
		for _, o := range own {
			if o == a {
				return nil, Errf("invalid_params", "%s bu sunucunun kendi adresi", a)
			}
		}
		if seen[a.String()] {
			return nil, Errf("invalid_params", "aynı IP iki kez yazılmış: %s", a)
		}
		seen[a.String()] = true
		p.Servers[i].IP = a.String()
		p.Servers[i].Note = cleanNote(s.Note)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	dnsMu.Lock()
	defer dnsMu.Unlock()
	s := loadDNS()
	s.Secondaries = p.Servers
	if err := saveDNS(s); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	var zs []pdnsZone
	if err := pdns(ctx, "GET", "/zones", nil, &zs); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	failed := []string{}
	for _, z := range zs {
		if err := applySecondaries(ctx, strings.TrimSuffix(z.Name, "."), p.Servers); err != nil {
			failed = append(failed, strings.TrimSuffix(z.Name, ".")+": "+err.Error())
		}
	}
	return map[string]any{"servers": p.Servers, "zones": len(zs), "failed": failed}, nil
}

// ------------------------------------------------------------------ ters DNS (PTR)

// reverseName IP'nin PTR adı ve /24 (IPv4) ya da /64 (IPv6) ters bölgesi
func reverseName(a netip.Addr) (name, zone string) {
	if a.Is4() {
		b := a.As4()
		return fmt.Sprintf("%d.%d.%d.%d.in-addr.arpa", b[3], b[2], b[1], b[0]), fmt.Sprintf("%d.%d.%d.in-addr.arpa", b[2], b[1], b[0])
	}
	b := a.As16()
	nib := make([]string, 0, 32)
	for i := 15; i >= 0; i-- {
		nib = append(nib, fmt.Sprintf("%x", b[i]&0xf), fmt.Sprintf("%x", b[i]>>4))
	}
	return strings.Join(nib, ".") + ".ip6.arpa", strings.Join(nib[16:], ".") + ".ip6.arpa"
}

func isReverseZone(z string) bool {
	return strings.HasSuffix(z, ".in-addr.arpa") || strings.HasSuffix(z, ".ip6.arpa")
}

func publicResolver() *net.Resolver {
	return &net.Resolver{PreferGo: true, Dial: func(ctx context.Context, network, _ string) (net.Conn, error) {
		d := net.Dialer{Timeout: 4 * time.Second}
		return d.DialContext(ctx, "udp", "1.1.1.1:53")
	}}
}

type ptrRow struct {
	IP         string   `json:"ip"`
	Family     int      `json:"family"`
	Public     bool     `json:"public"`
	PTR        []string `json:"ptr"`         // internette görünen
	Forward    bool     `json:"forward_ok"`  // PTR adı bu IP'ye çözülüyor (FCrDNS)
	MatchHost  bool     `json:"match_host"`  // PTR = sunucu adı
	LocalZone  string   `json:"local_zone"`  // ters bölge bu sunucudaysa
	LocalPTR   string   `json:"local_ptr"`   // o bölgedeki PTR
	ReverseFor string   `json:"reverse_for"` // PTR kaydının adı
	Main       bool     `json:"main"`        // varsayılan rotanın kaynağı: e-posta bu IP'den çıkar
}

func dnsPTRStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	host, _ := os.Hostname()
	host = strings.ToLower(host)
	addrs, err := systemAddrs(ctx)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	local := map[string]bool{}
	if dnsInstalled() {
		var zs []pdnsZone
		if pdns(ctx, "GET", "/zones", nil, &zs) == nil {
			for _, z := range zs {
				local[strings.TrimSuffix(z.Name, ".")] = true
			}
		}
	}
	r := publicResolver()
	mains := mainIPs(ctx)
	rows := []ptrRow{}
	for _, sa := range addrs {
		a, err := netip.ParseAddr(sa.Address)
		if err != nil {
			continue
		}
		name, zone := reverseName(a)
		row := ptrRow{IP: a.String(), Family: sa.Family, Public: !a.IsPrivate() && !a.IsLinkLocalUnicast(), PTR: []string{}, ReverseFor: name, Main: mains[a.String()]}
		c, cancel := context.WithTimeout(ctx, 6*time.Second)
		if names, err := r.LookupAddr(c, a.String()); err == nil {
			for _, n := range names {
				n = strings.TrimSuffix(strings.ToLower(n), ".")
				row.PTR = append(row.PTR, n)
				if n == host {
					row.MatchHost = true
				}
				if ips, err := r.LookupIPAddr(c, n); err == nil {
					for _, ip := range ips {
						if x, ok := netip.AddrFromSlice(ip.IP); ok && x.Unmap() == a {
							row.Forward = true
						}
					}
				}
			}
		}
		cancel()
		if local[zone] {
			row.LocalZone = zone
			var z pdnsZone
			if pdns(ctx, "GET", "/zones/"+zoneID(zone), nil, &z) == nil {
				for _, rs := range z.RRSets {
					if rs.Type == "PTR" && strings.TrimSuffix(rs.Name, ".") == name && len(rs.Records) > 0 {
						row.LocalPTR = strings.TrimSuffix(rs.Records[0].Content, ".")
					}
				}
			}
		}
		rows = append(rows, row)
	}
	sort.SliceStable(rows, func(i, j int) bool { return rows[i].Family < rows[j].Family })
	return map[string]any{"hostname": host, "ips": rows}, nil
}

// dnsPTRSet IP için ters bölgeyi (yoksa) kurar ve PTR kaydını yazar. Yalnızca sağlayıcı ters alanı
// bu sunucuya devretmişse internette etkili olur; çoğu sağlayıcıda PTR kendi panelinden ayarlanır.
func dnsPTRSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		IP   string `json:"ip"`
		Host string `json:"host"` // boş = PTR'yi sil
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	a, err := netip.ParseAddr(strings.TrimSpace(p.IP))
	if err != nil {
		return nil, Errf("invalid_params", "geçersiz IP: %s", p.IP)
	}
	a = a.Unmap()
	mine := false
	for _, o := range ownAddrs() {
		if o == a {
			mine = true
		}
	}
	if !mine {
		return nil, Errf("invalid_params", "%s bu sunucunun adresi değil", a)
	}
	name, zone := reverseName(a)
	ctx, cancel := detached(rctx)
	defer cancel()
	dnsMu.Lock()
	defer dnsMu.Unlock()
	if err := pdns(ctx, "GET", "/zones/"+zoneID(zone), nil, nil); err != nil {
		if pe, ok := err.(*pdnsErr); ok && pe.Status == 404 {
			if strings.TrimSpace(p.Host) == "" {
				return map[string]any{"ip": a.String(), "zone": zone, "ptr": ""}, nil
			}
			if err := createZone(ctx, zone, ""); err != nil {
				return nil, Errf("failed", "%v", err)
			}
		} else {
			return nil, Errf("failed", "%v", err)
		}
	}
	rs := pdnsRRSet{Name: name + ".", Type: "PTR", ChangeType: "DELETE", Records: []pdnsRecord{}}
	host := ""
	if strings.TrimSpace(p.Host) != "" {
		h, err := hostTarget(strings.TrimSuffix(strings.TrimSpace(p.Host), ".")+".", zone)
		if err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		host = h
		rs = pdnsRRSet{Name: name + ".", Type: "PTR", TTL: loadDNS().DefaultTTL, ChangeType: "REPLACE", Records: []pdnsRecord{{Content: h}}}
	}
	if err := pdns(ctx, "PATCH", "/zones/"+zoneID(zone), map[string]any{"rrsets": []pdnsRRSet{rs}}, nil); err != nil {
		return nil, Errf("failed", "DNS sunucusu kaydı reddetti: %v", err)
	}
	return map[string]any{"ip": a.String(), "zone": zone, "ptr": strings.TrimSuffix(host, ".")}, nil
}
