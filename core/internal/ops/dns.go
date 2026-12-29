package ops

// DNS yönetimi (karar #32, #81): PowerDNS Authoritative, yönetim API'si yalnızca 127.0.0.1:8081.
// NoneCore bölgeleri ve kayıt kümelerini (rrset) API ile yönetir; kayıtlar doğrulanmadan gönderilmez.
// Ayarlar (nameserver'lar, varsayılan TTL, yeni bölge şablonu) /etc/nonepanel/dns.json.
// Hesap ya da ek alan adı açılınca bölge şablondan kendiliğinden kurulur (auto_zone); kaldırılınca bölge
// metni /var/lib/nonepanel/dns-deleted/ altına yedeklenip silinir.

import (
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/netip"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"slices"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/validate"
)

var (
	pdnsKeyFile   = "/etc/nonepanel/pdns-api.key"
	pdnsBase      = "http://127.0.0.1:8081/api/v1/servers/localhost"
	dnsFile       = "/etc/nonepanel/dns.json"
	dnsDeletedDir = "/var/lib/nonepanel/dns-deleted"
	dnsMu         sync.Mutex
	reDNSLabel    = regexp.MustCompile(`^(\*|_?[a-z0-9]([a-z0-9_-]{0,61}[a-z0-9])?)$`)
	dnsTypes      = map[string]bool{"A": true, "AAAA": true, "CNAME": true, "MX": true, "TXT": true, "SRV": true, "CAA": true, "NS": true, "PTR": true}
)

type NameServer struct {
	Name string `json:"name"`         // ns1.ornek.com
	IP   string `json:"ip,omitempty"` // glue / bilgi amaçlı
}

type TplRecord struct {
	Name    string `json:"name"` // @, www, mail …
	Type    string `json:"type"`
	Content string `json:"content"` // {ip} {ip6} {domain} yer tutucuları
	TTL     int    `json:"ttl,omitempty"`
}

type DNSSettings struct {
	Nameservers []NameServer   `json:"nameservers"`
	Hostmaster  string         `json:"hostmaster"` // e-posta; boşsa hostmaster@<bölge>
	DefaultTTL  int            `json:"default_ttl"`
	AutoZone    bool           `json:"auto_zone"`
	Template    []TplRecord    `json:"template"`
	Secondaries []SecondaryDNS `json:"secondaries"` // dns.secondary.set ile yönetilir
	Saved       bool           `json:"saved"`
}

func init() {
	register(Op{Name: "dns.status", ReadOnly: true, Run: dnsStatus})
	register(Op{Name: "dns.settings.set", Run: dnsSettingsSet})
	register(Op{Name: "dns.zone.list", ReadOnly: true, Run: dnsZoneList})
	register(Op{Name: "dns.zone.get", ReadOnly: true, Run: dnsZoneGet})
	register(Op{Name: "dns.zone.create", Run: dnsZoneCreate})
	register(Op{Name: "dns.zone.delete", Run: dnsZoneDelete})
	register(Op{Name: "dns.zone.reset", Run: dnsZoneReset})
	register(Op{Name: "dns.rrset.set", Run: dnsRRSetSet})
	register(Op{Name: "dns.check", ReadOnly: true, Run: dnsCheck})
}

func defaultTemplate() []TplRecord {
	return []TplRecord{
		{Name: "@", Type: "A", Content: "{ip}"},
		{Name: "www", Type: "CNAME", Content: "{domain}."},
		{Name: "mail", Type: "A", Content: "{ip}"},
		{Name: "@", Type: "MX", Content: "10 mail.{domain}."},
		{Name: "@", Type: "TXT", Content: "v=spf1 a mx ~all"},
		{Name: "_dmarc", Type: "TXT", Content: "v=DMARC1; p=none"},
	}
}

func loadDNS() DNSSettings {
	s := DNSSettings{DefaultTTL: 3600, AutoZone: true}
	if b, err := os.ReadFile(dnsFile); err == nil {
		_ = json.Unmarshal(b, &s)
	}
	if !s.Saved {
		s.AutoZone = true
		s.Template = defaultTemplate()
		h, _ := os.Hostname()
		parent := h
		if i := strings.Index(h, "."); i > 0 && strings.Count(h, ".") >= 2 {
			parent = h[i+1:]
		}
		ip := primaryIP()
		s.Nameservers = []NameServer{{Name: "ns1." + parent, IP: ip}, {Name: "ns2." + parent, IP: ip}}
	}
	if s.DefaultTTL == 0 {
		s.DefaultTTL = 3600
	}
	if s.Template == nil {
		s.Template = []TplRecord{}
	}
	if s.Secondaries == nil {
		s.Secondaries = []SecondaryDNS{}
	}
	return s
}

func saveDNS(s DNSSettings) error {
	s.Saved = true
	b, _ := json.MarshalIndent(s, "", "  ")
	return writeFileAtomic(dnsFile, b, 0o600)
}

// ------------------------------------------------------------------ PowerDNS API

func dnsInstalled() bool {
	_, err := os.Stat(pdnsKeyFile)
	return err == nil
}

type pdnsErr struct {
	Status int
	Msg    string
}

func (e *pdnsErr) Error() string { return e.Msg }

func pdns(ctx context.Context, method, path string, body, out any) error {
	key, err := os.ReadFile(pdnsKeyFile)
	if err != nil {
		return errf("DNS sunucusu kurulu değil")
	}
	var rd io.Reader
	if body != nil {
		b, _ := json.Marshal(body)
		rd = bytes.NewReader(b)
	}
	req, err := http.NewRequestWithContext(ctx, method, pdnsBase+path, rd)
	if err != nil {
		return err
	}
	req.Header.Set("X-API-Key", strings.TrimSpace(string(key)))
	req.Header.Set("Content-Type", "application/json")
	c := &http.Client{Timeout: 20 * time.Second}
	res, err := c.Do(req)
	if err != nil {
		return errf("DNS sunucusuna bağlanılamadı: %v", err)
	}
	defer res.Body.Close()
	raw, _ := io.ReadAll(io.LimitReader(res.Body, 8<<20))
	if res.StatusCode >= 300 {
		var e struct {
			Error string `json:"error"`
		}
		_ = json.Unmarshal(raw, &e)
		if e.Error == "" {
			e.Error = strings.TrimSpace(string(raw))
		}
		return &pdnsErr{Status: res.StatusCode, Msg: e.Error}
	}
	if method != "GET" {
		if z := cfZoneFromPath(path); z != "" {
			cfSyncSoon(z) // Cloudflare'e bağlıysa değişikliği it (karar #88)
		}
	}
	if out != nil && len(raw) > 0 {
		if s, ok := out.(*string); ok {
			*s = string(raw)
			return nil
		}
		return json.Unmarshal(raw, out)
	}
	return nil
}

func zoneID(zone string) string { return url.PathEscape(zone + ".") }

type pdnsRecord struct {
	Content  string `json:"content"`
	Disabled bool   `json:"disabled"`
}

type pdnsRRSet struct {
	Name       string       `json:"name"`
	Type       string       `json:"type"`
	TTL        int          `json:"ttl,omitempty"`
	ChangeType string       `json:"changetype,omitempty"`
	Records    []pdnsRecord `json:"records"`
}

type pdnsZone struct {
	Name   string      `json:"name"`
	Kind   string      `json:"kind"`
	Serial int64       `json:"serial"`
	DNSSEC bool        `json:"dnssec"`
	RRSets []pdnsRRSet `json:"rrsets"`
}

// ------------------------------------------------------------------ doğrulama

// cleanZone bölge adını doğrular: küçük harf, sonda nokta yok
func cleanZone(z string) (string, *Error) {
	z = strings.TrimSuffix(strings.ToLower(strings.TrimSpace(z)), ".")
	if err := validate.Domain(z); err != nil {
		return "", Errf("invalid_params", "%v", err)
	}
	return z, nil
}

// fqdnIn kayıt adını bölge içinde tam ada çevirir: "@" → zone., "www" → www.zone., "a.zone" → a.zone.
func fqdnIn(name, zone string) (string, error) {
	n := strings.TrimSuffix(strings.ToLower(strings.TrimSpace(name)), ".")
	if n == "" || n == "@" {
		return zone + ".", nil
	}
	if n == zone || strings.HasSuffix(n, "."+zone) {
		n = strings.TrimSuffix(strings.TrimSuffix(n, zone), ".")
		if n == "" {
			return zone + ".", nil
		}
	}
	if len(n) > 200 {
		return "", errf("kayıt adı çok uzun")
	}
	for i, l := range strings.Split(n, ".") {
		if !reDNSLabel.MatchString(l) || (l == "*" && i != 0) {
			return "", errf("geçersiz kayıt adı: %s", name)
		}
	}
	return n + "." + zone + ".", nil
}

// hostTarget CNAME/MX/NS/SRV hedefini tam ada çevirir. "@" bölge, noktasız tek etiket bölge içi ad sayılır.
func hostTarget(h, zone string) (string, error) {
	h = strings.ToLower(strings.TrimSpace(h))
	if h == "@" {
		return zone + ".", nil
	}
	if h == "." {
		return ".", nil // MX "null MX" / SRV "hizmet yok"
	}
	abs := strings.HasSuffix(h, ".")
	h = strings.TrimSuffix(h, ".")
	if !abs && !strings.Contains(h, ".") {
		h += "." + zone
	}
	if err := validate.Domain(h); err != nil {
		// _ ile başlayan ya da alt çizgili adlar (DKIM vb.) için gevşek denetim
		for _, l := range strings.Split(h, ".") {
			if !reDNSLabel.MatchString(l) {
				return "", errf("geçersiz alan adı: %s", h)
			}
		}
	}
	return h + ".", nil
}

func quoteTXT(s string) string {
	s = strings.TrimSpace(s)
	if strings.HasPrefix(s, `"`) && strings.HasSuffix(s, `"`) && len(s) > 1 {
		return s // zaten tırnaklı (birden çok parça olabilir)
	}
	esc := strings.NewReplacer(`\`, `\\`, `"`, `\"`).Replace(s)
	var parts []string
	for len(esc) > 255 {
		cut := 255
		for cut > 0 && esc[cut-1] == '\\' { // kaçış dizisini bölme
			cut--
		}
		parts = append(parts, `"`+esc[:cut]+`"`)
		esc = esc[cut:]
	}
	parts = append(parts, `"`+esc+`"`)
	return strings.Join(parts, " ")
}

func unquoteTXT(s string) string {
	var b strings.Builder
	in, esc := false, false
	for _, r := range s {
		switch {
		case esc:
			b.WriteRune(r)
			esc = false
		case r == '\\':
			esc = true
		case r == '"':
			in = !in
		case in:
			b.WriteRune(r)
		}
	}
	if b.Len() == 0 && !strings.Contains(s, `"`) {
		return s
	}
	return b.String()
}

// normalizeContent kayıt içeriğini türüne göre doğrular ve PowerDNS biçimine çevirir
func normalizeContent(typ, c, zone string) (string, error) {
	c = strings.TrimSpace(c)
	if c == "" {
		return "", errf("%s kaydının değeri boş", typ)
	}
	if len(c) > 4000 {
		return "", errf("kayıt değeri çok uzun")
	}
	if strings.ContainsAny(c, "\n\r") {
		return "", errf("kayıt değeri tek satır olmalı")
	}
	f := strings.Fields(c)
	num := func(s string, max int) (int, bool) {
		n, err := strconv.Atoi(s)
		return n, err == nil && n >= 0 && n <= max
	}
	switch typ {
	case "A":
		a, err := netip.ParseAddr(c)
		if err != nil || !a.Is4() {
			return "", errf("geçerli bir IPv4 adresi gir (ör. 203.0.113.10)")
		}
		return a.String(), nil
	case "AAAA":
		a, err := netip.ParseAddr(c)
		if err != nil || !a.Is6() || a.Is4In6() {
			return "", errf("geçerli bir IPv6 adresi gir (ör. 2001:db8::1)")
		}
		return a.String(), nil
	case "CNAME", "NS", "PTR":
		if len(f) != 1 {
			return "", errf("%s kaydının değeri tek bir alan adı olmalı", typ)
		}
		return hostTarget(f[0], zone)
	case "MX":
		if len(f) != 2 {
			return "", errf("MX kaydı \"öncelik sunucu\" biçiminde olmalı (ör. 10 mail.ornek.com)")
		}
		p, ok := num(f[0], 65535)
		if !ok {
			return "", errf("MX önceliği 0–65535 arasında olmalı")
		}
		h, err := hostTarget(f[1], zone)
		if err != nil {
			return "", err
		}
		return fmt.Sprintf("%d %s", p, h), nil
	case "SRV":
		if len(f) != 4 {
			return "", errf("SRV kaydı \"öncelik ağırlık port hedef\" biçiminde olmalı (ör. 10 5 5060 sip.ornek.com)")
		}
		pr, ok1 := num(f[0], 65535)
		w, ok2 := num(f[1], 65535)
		pt, ok3 := num(f[2], 65535)
		if !ok1 || !ok2 || !ok3 {
			return "", errf("SRV öncelik, ağırlık ve port 0–65535 arasında olmalı")
		}
		h, err := hostTarget(f[3], zone)
		if err != nil {
			return "", err
		}
		return fmt.Sprintf("%d %d %d %s", pr, w, pt, h), nil
	case "TXT":
		return quoteTXT(c), nil
	case "CAA":
		if len(f) < 3 {
			return "", errf("CAA kaydı \"bayrak etiket değer\" biçiminde olmalı (ör. 0 issue letsencrypt.org)")
		}
		fl, ok := num(f[0], 255)
		tag := strings.ToLower(f[1])
		if !ok || (tag != "issue" && tag != "issuewild" && tag != "iodef") {
			return "", errf("CAA bayrağı 0–255, etiket issue, issuewild ya da iodef olmalı")
		}
		val := strings.Trim(strings.Join(f[2:], " "), `"`)
		if strings.ContainsAny(val, `"\`) {
			return "", errf("CAA değerinde tırnak ya da ters bölü olamaz")
		}
		return fmt.Sprintf(`%d %s "%s"`, fl, tag, val), nil
	}
	return "", errf("desteklenmeyen kayıt türü: %s", typ)
}

func displayContent(typ, c string) string {
	if typ == "TXT" {
		return unquoteTXT(c)
	}
	return c
}

// ------------------------------------------------------------------ işlemler

func dnsStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	out := map[string]any{"installed": dnsInstalled(), "running": false, "settings": loadDNS(), "server_ip": primaryIP()}
	if dnsInstalled() {
		var info map[string]any
		if err := pdns(ctx, "GET", "", nil, &info); err == nil {
			out["running"] = true
			out["version"] = info["version"]
		}
	}
	return out, nil
}

func dnsSettingsSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p DNSSettings
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if len(p.Nameservers) < 1 || len(p.Nameservers) > 6 {
		return nil, Errf("invalid_params", "1 ile 6 arasında nameserver gir")
	}
	seen := map[string]bool{}
	for i, ns := range p.Nameservers {
		n := strings.TrimSuffix(strings.ToLower(strings.TrimSpace(ns.Name)), ".")
		if err := validate.Domain(n); err != nil || strings.Count(n, ".") < 2 {
			return nil, Errf("invalid_params", "nameserver adı tam alan adı olmalı (ör. ns1.ornek.com): %s", ns.Name)
		}
		if seen[n] {
			return nil, Errf("invalid_params", "aynı nameserver iki kez yazılmış: %s", n)
		}
		seen[n] = true
		p.Nameservers[i].Name = n
		if ip := strings.TrimSpace(ns.IP); ip != "" {
			a, err := netip.ParseAddr(ip)
			if err != nil {
				return nil, Errf("invalid_params", "geçersiz IP: %s", ip)
			}
			p.Nameservers[i].IP = a.String()
		}
	}
	p.Hostmaster = strings.TrimSpace(p.Hostmaster)
	if p.Hostmaster != "" && !regexp.MustCompile(`^[a-z0-9._%+-]+@[a-z0-9.-]+\.[a-z]{2,}$`).MatchString(strings.ToLower(p.Hostmaster)) {
		return nil, Errf("invalid_params", "geçerli bir e-posta adresi gir")
	}
	if p.DefaultTTL < 60 || p.DefaultTTL > 604800 {
		return nil, Errf("invalid_params", "TTL 60–604800 saniye arasında olmalı")
	}
	if len(p.Template) > 50 {
		return nil, Errf("invalid_params", "şablonda en fazla 50 kayıt olabilir")
	}
	for i, t := range p.Template {
		t.Type = strings.ToUpper(strings.TrimSpace(t.Type))
		if !dnsTypes[t.Type] || t.Type == "NS" {
			return nil, Errf("invalid_params", "şablonda desteklenmeyen kayıt türü: %s", t.Type)
		}
		if _, err := fqdnIn(t.Name, "ornek.com"); err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		sample := strings.NewReplacer("{ip}", "203.0.113.10", "{ip6}", "2001:db8::10", "{domain}", "ornek.com").Replace(t.Content)
		if _, err := normalizeContent(t.Type, sample, "ornek.com"); err != nil {
			return nil, Errf("invalid_params", "şablon %s %s: %v", t.Name, t.Type, err)
		}
		if t.TTL != 0 && (t.TTL < 60 || t.TTL > 604800) {
			return nil, Errf("invalid_params", "TTL 60–604800 saniye arasında olmalı")
		}
		p.Template[i].Type = t.Type
	}
	dnsMu.Lock()
	defer dnsMu.Unlock()
	p.Secondaries = loadDNS().Secondaries // ikincil sunucular bu işlemle değişmez
	if err := saveDNS(p); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return loadDNS(), nil
}

type zoneRow struct {
	Name    string `json:"name"`
	Account string `json:"account"`
	Serial  int64  `json:"serial"`
	DNSSEC  bool   `json:"dnssec"`
}

func dnsZoneList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	var zs []pdnsZone
	if err := pdns(ctx, "GET", "/zones", nil, &zs); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	states, _ := allStates()
	out := []zoneRow{}
	for _, z := range zs {
		n := strings.TrimSuffix(z.Name, ".")
		out = append(out, zoneRow{Name: n, Account: domainOwner(states, n), Serial: z.Serial, DNSSEC: z.DNSSEC})
	}
	sort.Slice(out, func(i, j int) bool { return out[i].Name < out[j].Name })
	return map[string]any{"zones": out}, nil
}

type rrsetOut struct {
	Name     string   `json:"name"`     // bölgeye göre: @, www
	FQDN     string   `json:"fqdn"`     // www.ornek.com
	Type     string   `json:"type"`     // A, MX …
	TTL      int      `json:"ttl"`      // saniye
	Records  []string `json:"records"`  // gösterim biçiminde (TXT tırnaksız)
	Raw      []string `json:"raw"`      // PowerDNS biçiminde
	Editable bool     `json:"editable"` // SOA ve apex NS panelden değil, ayarlardan
}

func relName(fqdn, zone string) string {
	n := strings.TrimSuffix(fqdn, ".")
	if n == zone {
		return "@"
	}
	return strings.TrimSuffix(n, "."+zone)
}

func dnsZoneGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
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
	var z pdnsZone
	if err := pdns(ctx, "GET", "/zones/"+zoneID(zone), nil, &z); err != nil {
		if pe, ok := err.(*pdnsErr); ok && pe.Status == 404 {
			return nil, Errf("not_found", "%s için DNS bölgesi yok", zone)
		}
		return nil, Errf("failed", "%v", err)
	}
	out := []rrsetOut{}
	for _, r := range z.RRSets {
		o := rrsetOut{Name: relName(r.Name, zone), FQDN: strings.TrimSuffix(r.Name, "."), Type: r.Type, TTL: r.TTL, Records: []string{}, Raw: []string{}}
		for _, rec := range r.Records {
			o.Raw = append(o.Raw, rec.Content)
			o.Records = append(o.Records, displayContent(r.Type, rec.Content))
		}
		o.Editable = r.Type != "SOA" && !(r.Type == "NS" && o.Name == "@")
		out = append(out, o)
	}
	order := map[string]int{"SOA": 0, "NS": 1, "A": 2, "AAAA": 3, "CNAME": 4, "MX": 5, "TXT": 6, "SRV": 7, "CAA": 8}
	sort.SliceStable(out, func(i, j int) bool {
		if out[i].Type != out[j].Type {
			return order[out[i].Type] < order[out[j].Type]
		}
		if out[i].Name == "@" || out[j].Name == "@" {
			return out[i].Name == "@" && out[j].Name != "@"
		}
		return out[i].Name < out[j].Name
	})
	states, _ := allStates()
	var cfo any
	if cz := loadCF().Zones[zone]; cz != nil {
		cfo = map[string]any{"status": cz.Status, "proxied": cz.Proxied, "ns": cz.NS}
	}
	return map[string]any{"zone": zone, "serial": z.Serial, "dnssec": z.DNSSEC, "kind": z.Kind, "reverse": isReverseZone(zone), "account": domainOwner(states, zone), "rrsets": out, "cloudflare": cfo}, nil
}

// zoneRRSets şablondan bölgenin ilk kayıt kümelerini üretir (SOA + NS + şablon)
func zoneRRSets(zone, ip string, s DNSSettings) ([]pdnsRRSet, error) {
	hm := s.Hostmaster
	if hm == "" {
		hm = "hostmaster@" + zone
	}
	local, dom, _ := strings.Cut(hm, "@")
	rname := strings.ReplaceAll(local, ".", `\.`) + "." + dom + "."
	if len(s.Nameservers) == 0 {
		return nil, errf("nameserver ayarlanmamış")
	}
	serial := time.Now().UTC().Format("20060102") + "01"
	sets := []pdnsRRSet{{Name: zone + ".", Type: "SOA", TTL: s.DefaultTTL, Records: []pdnsRecord{{Content: fmt.Sprintf("%s. %s %s 10800 3600 604800 3600", s.Nameservers[0].Name, rname, serial)}}}}
	ns := pdnsRRSet{Name: zone + ".", Type: "NS", TTL: s.DefaultTTL}
	for _, n := range s.Nameservers {
		ns.Records = append(ns.Records, pdnsRecord{Content: n.Name + "."})
	}
	sets = append(sets, ns)
	idx := map[string]int{}
	ip6 := ""
	tpl := s.Template
	if isReverseZone(zone) {
		tpl = nil // ters bölgeye yalnızca SOA + NS; PTR kayıtları ayrıca
	}
	for _, t := range tpl {
		if strings.Contains(t.Content, "{ip6}") && ip6 == "" {
			continue // sunucunun IPv6 adresi yoksa AAAA şablon satırı atlanır
		}
		name, err := fqdnIn(t.Name, zone)
		if err != nil {
			return nil, err
		}
		c := strings.NewReplacer("{ip}", ip, "{ip6}", ip6, "{domain}", zone).Replace(t.Content)
		nc, err := normalizeContent(t.Type, c, zone)
		if err != nil {
			return nil, err
		}
		ttl := t.TTL
		if ttl == 0 {
			ttl = s.DefaultTTL
		}
		k := name + "|" + t.Type
		if i, ok := idx[k]; ok {
			sets[i].Records = append(sets[i].Records, pdnsRecord{Content: nc})
			continue
		}
		idx[k] = len(sets)
		sets = append(sets, pdnsRRSet{Name: name, Type: t.Type, TTL: ttl, Records: []pdnsRecord{{Content: nc}}})
	}
	// nameserver'lar bu bölgenin altındaysa (ns1.<bölge>) adres kayıtları da bölgede olmalı; şablonda yoksa eklenir
	for _, n := range s.Nameservers {
		if n.IP == "" || isReverseZone(zone) || !strings.HasSuffix(strings.ToLower(n.Name), "."+zone) {
			continue
		}
		typ := "A"
		if strings.Contains(n.IP, ":") {
			typ = "AAAA"
		}
		name := strings.ToLower(n.Name) + "."
		k := name + "|" + typ
		if i, ok := idx[k]; ok {
			if !slices.ContainsFunc(sets[i].Records, func(r pdnsRecord) bool { return r.Content == n.IP }) {
				sets[i].Records = append(sets[i].Records, pdnsRecord{Content: n.IP})
			}
			continue
		}
		idx[k] = len(sets)
		sets = append(sets, pdnsRRSet{Name: name, Type: typ, TTL: s.DefaultTTL, Records: []pdnsRecord{{Content: n.IP}}})
	}
	// sunucunun adı bu bölgenin altındaysa (ör. srv.<bölge>) A kaydı da eklenir; yoksa sunucu adı çözülmez
	if h, _ := os.Hostname(); h != "" && !isReverseZone(zone) {
		h = strings.ToLower(strings.TrimSuffix(h, "."))
		if ip4 := primaryIP(); strings.HasSuffix(h, "."+zone) && ip4 != "" && !strings.Contains(ip4, ":") {
			name := h + "."
			if _, ok := idx[name+"|A"]; !ok {
				if _, cn := idx[name+"|CNAME"]; !cn {
					idx[name+"|A"] = len(sets)
					sets = append(sets, pdnsRRSet{Name: name, Type: "A", TTL: s.DefaultTTL, Records: []pdnsRecord{{Content: ip4}}})
				}
			}
		}
	}
	return sets, nil
}

func createZone(ctx context.Context, zone, ip string) error {
	s := loadDNS()
	sets, err := zoneRRSets(zone, ip, s)
	if err != nil {
		return err
	}
	body := map[string]any{"name": zone + ".", "kind": "Native", "soa_edit_api": "DEFAULT", "api_rectify": true, "nameservers": []string{}, "rrsets": sets}
	if err := pdns(ctx, "POST", "/zones", body, nil); err != nil {
		if pe, ok := err.(*pdnsErr); ok && pe.Status == 409 {
			return errf("%s için DNS bölgesi zaten var", zone)
		}
		return err
	}
	if len(s.Secondaries) > 0 {
		_ = applySecondaries(ctx, zone, s.Secondaries)
	}
	return nil
}

// zoneIP bölgenin şablonda kullanılacak IP'si: alan adının hesabının (özel) IP'si ya da sunucunun ana IP'si
func zoneIP(zone string) string {
	states, _ := allStates()
	if u := domainOwner(states, zone); u != "" {
		for _, s := range states {
			if s.Username == u && s.IP != "" {
				return s.IP
			}
		}
	}
	return primaryIP()
}

func dnsZoneCreate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone string `json:"zone"`
		IP   string `json:"ip"` // boş = hesabın ya da sunucunun IP'si
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	zone, e := cleanZone(p.Zone)
	if e != nil {
		return nil, e
	}
	ip := zoneIP(zone)
	if strings.TrimSpace(p.IP) != "" {
		a, err := netip.ParseAddr(strings.TrimSpace(p.IP))
		if err != nil || !a.Is4() {
			return nil, Errf("invalid_params", "geçerli bir IPv4 adresi gir (ör. 203.0.113.10)")
		}
		ip = a.String()
	}
	if ip == "" {
		return nil, Errf("failed", "sunucunun IP adresi bulunamadı")
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	dnsMu.Lock()
	defer dnsMu.Unlock()
	if err := createZone(ctx, zone, ip); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"zone": zone, "ip": ip}, nil
}

// exportZone bölge metnini dns-deleted altına yedekler
func exportZone(ctx context.Context, zone string) (string, error) {
	var txt string
	if err := pdns(ctx, "GET", "/zones/"+zoneID(zone)+"/export", nil, &txt); err != nil {
		return "", err
	}
	if err := os.MkdirAll(dnsDeletedDir, 0o700); err != nil {
		return "", err
	}
	f := filepath.Join(dnsDeletedDir, zone+"-"+time.Now().UTC().Format("20060102-150405")+".zone")
	return f, os.WriteFile(f, []byte(txt), 0o600)
}

func deleteZone(ctx context.Context, zone string) (string, error) {
	f, err := exportZone(ctx, zone)
	if err != nil {
		if pe, ok := err.(*pdnsErr); ok && pe.Status == 404 {
			return "", nil
		}
		return "", err
	}
	if err := pdns(ctx, "DELETE", "/zones/"+zoneID(zone), nil, nil); err != nil {
		return f, err
	}
	return f, nil
}

func dnsZoneDelete(rctx context.Context, raw json.RawMessage) (any, *Error) {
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
	ctx, cancel := detached(rctx)
	defer cancel()
	dnsMu.Lock()
	defer dnsMu.Unlock()
	f, err := deleteZone(ctx, zone)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if f == "" {
		return nil, Errf("not_found", "%s için DNS bölgesi yok", zone)
	}
	return map[string]any{"zone": zone, "backup": f}, nil
}

// dnsZoneReset bölgeyi şablondan yeniden kurar (önce yedeklenir)
func dnsZoneReset(rctx context.Context, raw json.RawMessage) (any, *Error) {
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
	ctx, cancel := detached(rctx)
	defer cancel()
	dnsMu.Lock()
	defer dnsMu.Unlock()
	f, err := deleteZone(ctx, zone)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := createZone(ctx, zone, zoneIP(zone)); err != nil {
		return nil, Errf("failed", "bölge silindi ama yeniden kurulamadı (yedek: %s): %v", f, err)
	}
	return map[string]any{"zone": zone, "backup": f}, nil
}

func dnsRRSetSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone    string   `json:"zone"`
		Name    string   `json:"name"`
		Type    string   `json:"type"`
		TTL     int      `json:"ttl"`
		Records []string `json:"records"` // boş = kayıt kümesini sil
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	zone, e := cleanZone(p.Zone)
	if e != nil {
		return nil, e
	}
	typ := strings.ToUpper(strings.TrimSpace(p.Type))
	if !dnsTypes[typ] {
		return nil, Errf("invalid_params", "desteklenmeyen kayıt türü: %s", p.Type)
	}
	name, err := fqdnIn(p.Name, zone)
	if err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	apex := name == zone+"."
	if typ == "NS" && apex {
		return nil, Errf("invalid_params", "bölgenin kendi NS kayıtları DNS → Nameserver ayarlarından yönetilir")
	}
	if typ == "CNAME" && apex {
		return nil, Errf("invalid_params", "alan adının kendisine (@) CNAME eklenemez; A kaydı kullan")
	}
	if p.TTL == 0 {
		p.TTL = loadDNS().DefaultTTL
	}
	if p.TTL < 60 || p.TTL > 604800 {
		return nil, Errf("invalid_params", "TTL 60–604800 saniye arasında olmalı")
	}
	if len(p.Records) > 100 {
		return nil, Errf("invalid_params", "bir kayıt kümesinde en fazla 100 değer olabilir")
	}
	recs := []pdnsRecord{}
	seen := map[string]bool{}
	for _, c := range p.Records {
		if strings.TrimSpace(c) == "" {
			continue
		}
		nc, err := normalizeContent(typ, c, zone)
		if err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		if !seen[nc] {
			seen[nc] = true
			recs = append(recs, pdnsRecord{Content: nc})
		}
	}
	if typ == "CNAME" && len(recs) > 1 {
		return nil, Errf("invalid_params", "bir ad için tek CNAME olabilir")
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	dnsMu.Lock()
	defer dnsMu.Unlock()
	if len(recs) > 0 {
		// CNAME aynı adda başka kayıtla birlikte olamaz (DNS kuralı); PowerDNS de reddeder ama açık mesaj verelim
		var z pdnsZone
		if err := pdns(ctx, "GET", "/zones/"+zoneID(zone), nil, &z); err != nil {
			if pe, ok := err.(*pdnsErr); ok && pe.Status == 404 {
				return nil, Errf("not_found", "%s için DNS bölgesi yok", zone)
			}
			return nil, Errf("failed", "%v", err)
		}
		for _, r := range z.RRSets {
			if r.Name != name || r.Type == typ {
				continue
			}
			if typ == "CNAME" {
				return nil, Errf("conflict", "%s adında başka kayıtlar (%s) var; CNAME tek başına olmalı", relName(name, zone), r.Type)
			}
			if r.Type == "CNAME" {
				return nil, Errf("conflict", "%s adında CNAME var; aynı ada başka kayıt eklenemez", relName(name, zone))
			}
		}
	}
	rs := pdnsRRSet{Name: name, Type: typ, TTL: p.TTL, ChangeType: "REPLACE", Records: recs}
	if len(recs) == 0 {
		rs = pdnsRRSet{Name: name, Type: typ, ChangeType: "DELETE", Records: []pdnsRecord{}}
	}
	if err := pdns(ctx, "PATCH", "/zones/"+zoneID(zone), map[string]any{"rrsets": []pdnsRRSet{rs}}, nil); err != nil {
		if pe, ok := err.(*pdnsErr); ok && pe.Status == 404 {
			return nil, Errf("not_found", "%s için DNS bölgesi yok", zone)
		}
		return nil, Errf("failed", "DNS sunucusu kaydı reddetti: %v", err)
	}
	return map[string]any{"zone": zone, "name": relName(name, zone), "type": typ, "count": len(recs)}, nil
}

// dnsCheck alan adının internette hangi nameserver'ları ve IP'yi gösterdiğini genel bir çözücüyle denetler
func dnsCheck(ctx context.Context, raw json.RawMessage) (any, *Error) {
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
	r := &net.Resolver{PreferGo: true, Dial: func(ctx context.Context, network, _ string) (net.Conn, error) {
		d := net.Dialer{Timeout: 4 * time.Second}
		return d.DialContext(ctx, "udp", "1.1.1.1:53")
	}}
	c, cancel := context.WithTimeout(ctx, 10*time.Second)
	defer cancel()
	pub := []string{}
	if ns, err := r.LookupNS(c, zone); err == nil {
		for _, n := range ns {
			pub = append(pub, strings.TrimSuffix(strings.ToLower(n.Host), "."))
		}
	}
	sort.Strings(pub)
	ours := []string{}
	for _, n := range loadDNS().Nameservers {
		ours = append(ours, n.Name)
	}
	match := len(pub) > 0
	for _, n := range pub {
		found := false
		for _, o := range ours {
			if o == n {
				found = true
			}
		}
		match = match && found
	}
	addrs := []string{}
	if ips, err := r.LookupHost(c, zone); err == nil {
		addrs = ips
	}
	return map[string]any{"zone": zone, "public_ns": pub, "our_ns": ours, "delegated": match, "public_ips": addrs, "server_ip": zoneIP(zone)}, nil
}

// ------------------------------------------------------------------ hesap / alan adı kancaları

// dnsAutoCreate hesap ya da ek alan adı açılınca bölgeyi kurar (ayar açıksa, bölge yoksa). Hata hesabı durdurmaz.
func dnsAutoCreate(ctx context.Context, zone, ip string) {
	if !dnsInstalled() || !loadDNS().AutoZone {
		return
	}
	if ip == "" {
		ip = primaryIP()
	}
	dnsMu.Lock()
	defer dnsMu.Unlock()
	_ = createZone(ctx, zone, ip)
}

// dnsAutoDelete hesap/alan adı silinince bölgeyi yedekleyip kaldırır
func dnsAutoDelete(ctx context.Context, zone string) {
	if !dnsInstalled() {
		return
	}
	dnsMu.Lock()
	defer dnsMu.Unlock()
	_, _ = deleteZone(ctx, zone)
}

// dnsSubRecord alt alan adı için üst bölgeye A kaydı ekler / kaldırır (üst bölge bu sunucudaysa)
func dnsSubRecord(ctx context.Context, sub, ip string, add bool) {
	if !dnsInstalled() {
		return
	}
	var zs []pdnsZone
	if pdns(ctx, "GET", "/zones", nil, &zs) != nil {
		return
	}
	best := ""
	for _, z := range zs {
		n := strings.TrimSuffix(z.Name, ".")
		if strings.HasSuffix(sub, "."+n) && len(n) > len(best) {
			best = n
		}
	}
	if best == "" {
		return
	}
	if ip == "" {
		ip = primaryIP()
	}
	rs := pdnsRRSet{Name: sub + ".", Type: "A", TTL: loadDNS().DefaultTTL, ChangeType: "REPLACE", Records: []pdnsRecord{{Content: ip}}}
	if !add {
		rs = pdnsRRSet{Name: sub + ".", Type: "A", ChangeType: "DELETE", Records: []pdnsRecord{}}
	}
	dnsMu.Lock()
	defer dnsMu.Unlock()
	_ = pdns(ctx, "PATCH", "/zones/"+zoneID(best), map[string]any{"rrsets": []pdnsRRSet{rs}}, nil)
}

// dnsRepoint hesabın bu sunucudaki bölgelerinde içeriği from olan A kayıtlarını to yapar; değişen kayıt kümesi sayısını döner.
// Başka adresleri gösteren kayıtlara dokunmaz. Hata hesabı durdurmaz.
func dnsRepoint(ctx context.Context, username, from, to string) int {
	if !dnsInstalled() || from == "" || to == "" || from == to || strings.Contains(from, ":") != strings.Contains(to, ":") {
		return 0
	}
	typ := "A"
	if strings.Contains(to, ":") {
		typ = "AAAA"
	}
	states, _ := allStates()
	// yalnızca hesabın site adları (ve www'leri) taşınır: aynı bölgedeki sunucu adı (ör. none.alanadi.com),
	// mail., ns1. gibi sunucunun ana IP'sinde kalması gereken kayıtlara dokunulmaz (canlı test bulgusu:
	// panel adı ve mail kaydı özel IP'ye taşınınca SPF ve sunucu adı bozuluyordu)
	sites := map[string]bool{}
	for _, st := range states {
		if st.Username != username {
			continue
		}
		for _, x := range st.sites() {
			sites[x.Host+"."], sites["www."+x.Host+"."] = true, true
		}
	}
	if h, err := os.Hostname(); err == nil {
		delete(sites, strings.TrimSuffix(strings.ToLower(h), ".")+".")
	}
	var zs []pdnsZone
	if pdns(ctx, "GET", "/zones", nil, &zs) != nil {
		return 0
	}
	dnsMu.Lock()
	defer dnsMu.Unlock()
	n := 0
	for _, zl := range zs {
		zone := strings.TrimSuffix(zl.Name, ".")
		if domainOwner(states, zone) != username {
			continue
		}
		var z pdnsZone
		if pdns(ctx, "GET", "/zones/"+zoneID(zone), nil, &z) != nil {
			continue
		}
		var ch []pdnsRRSet
		for _, r := range z.RRSets {
			if r.Type != typ || !sites[strings.ToLower(r.Name)] {
				continue
			}
			hit := false
			recs := make([]pdnsRecord, 0, len(r.Records))
			for _, rec := range r.Records {
				if rec.Content == from {
					rec.Content, hit = to, true
				}
				recs = append(recs, rec)
			}
			if hit {
				ch = append(ch, pdnsRRSet{Name: r.Name, Type: r.Type, TTL: r.TTL, ChangeType: "REPLACE", Records: recs})
			}
		}
		if len(ch) > 0 && pdns(ctx, "PATCH", "/zones/"+zoneID(zone), map[string]any{"rrsets": ch}, nil) == nil {
			n += len(ch) // pdns() Cloudflare eşitlemesini kendisi tetikler
		}
	}
	return n
}
