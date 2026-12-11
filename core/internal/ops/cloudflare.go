package ops

// Cloudflare entegrasyonu (karar #88, #40'ın uygulaması).
// Kaynak doğruluk NonePanel DNS'tir (PowerDNS): panelde, şablonlarda, hesap/alt alan adı açılışında
// yapılan her değişiklik bağlı bölgede Cloudflare'e itilir (tek yönlü eşitleme; değişiklikten birkaç
// saniye sonra, ayrıca 15 dakikada bir). Cloudflare'de elle açılmış ve yerelde aynı ad+türde karşılığı
// olmayan kayıtlara dokunulmaz; NonePanel'in eklediği kayıtlar "nonepanel" yorumuyla işaretlenir.
// Turuncu bulut (proxy) kayıt bazında; SSL modu, her zaman HTTPS, geliştirme modu, önbellek temizleme.
// Gerçek ziyaretçi IP'si: nginx set_real_ip_from (Cloudflare aralıkları, haftalık güncellenir) +
// CF-Connecting-IP; ülke engelleme Cloudflare uçlarını 80/443'te engellemez.

import (
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/netip"
	"net/url"
	"os"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"
)

var (
	cfFile      = "/etc/nonepanel/cloudflare.json"
	cfIPsFile   = "/etc/nonepanel/cloudflare-ips.json"
	cfNginxConf = "/etc/nginx/conf.d/00-nonepanel-cloudflare.conf"
	cfAPI       = "https://api.cloudflare.com/client/v4"
	cfMu        sync.Mutex // yapılandırma dosyası
	cfSyncMu    sync.Mutex // eşitlemeler sırayla
	cfPending   = map[string]*time.Timer{}
	cfPendMu    sync.Mutex
	cfHTTP      = &http.Client{Timeout: 30 * time.Second}
	reCFToken   = regexp.MustCompile(`^[A-Za-z0-9_-]{30,80}$`)
	cfTypes     = map[string]bool{"A": true, "AAAA": true, "CNAME": true, "MX": true, "TXT": true, "SRV": true, "CAA": true, "NS": true}
	cfManaged   = "nonepanel"
	// Cloudflare aralıkları (https://www.cloudflare.com/ips/) — çevrimdışı yedek; çalışırken güncellenir
	cfDefault4 = []string{"173.245.48.0/20", "103.21.244.0/22", "103.22.200.0/22", "103.31.4.0/22", "141.101.64.0/18", "108.162.192.0/18", "190.93.240.0/20", "188.114.96.0/20", "197.234.240.0/22", "198.41.128.0/17", "162.158.0.0/15", "104.16.0.0/13", "104.24.0.0/14", "172.64.0.0/13", "131.0.72.0/22"}
	cfDefault6 = []string{"2400:cb00::/32", "2606:4700::/32", "2803:f800::/32", "2405:b500::/32", "2405:8100::/32", "2a06:98c0::/29", "2c0f:f248::/32"}
)

type CFToken struct {
	ID    string    `json:"id"`
	Label string    `json:"label"`
	Token string    `json:"token"`
	Owner string    `json:"owner"`
	Added time.Time `json:"added"`
}

type CFZone struct {
	TokenID   string     `json:"token_id"`
	ZoneID    string     `json:"zone_id"`
	Status    string     `json:"status"`
	NS        []string   `json:"ns"`
	Proxied   []string   `json:"proxied"` // "ad|tür" (ad göreli: @, www)
	Linked    time.Time  `json:"linked"`
	LastSync  *time.Time `json:"last_sync,omitempty"`
	LastError *Msg       `json:"last_error,omitempty"`
	Changes   int        `json:"changes"`
}

type CFConfig struct {
	Tokens []CFToken          `json:"tokens"`
	Zones  map[string]*CFZone `json:"zones"`
	RealIP bool               `json:"real_ip"`
}

func init() {
	register(Op{Name: "cf.status", ReadOnly: true, Run: cfStatus})
	register(Op{Name: "cf.token.add", Run: cfTokenAdd})
	register(Op{Name: "cf.token.remove", Run: cfTokenRemove})
	register(Op{Name: "cf.zones", ReadOnly: true, Run: cfZonesOp})
	register(Op{Name: "cf.link", Run: cfLink})
	register(Op{Name: "cf.unlink", Run: cfUnlink})
	register(Op{Name: "cf.sync", Run: cfSyncOp})
	register(Op{Name: "cf.proxy.set", Run: cfProxySet})
	register(Op{Name: "cf.settings.get", ReadOnly: true, Run: cfSettingsGet})
	register(Op{Name: "cf.settings.set", Run: cfSettingsSet})
	register(Op{Name: "cf.purge", Run: cfPurge})
	register(Op{Name: "cf.realip.set", Run: cfRealIPSet})
}

func loadCF() CFConfig {
	c := CFConfig{}
	if b, err := os.ReadFile(cfFile); err == nil {
		_ = json.Unmarshal(b, &c)
	}
	if c.Zones == nil {
		c.Zones = map[string]*CFZone{}
	}
	if c.Tokens == nil {
		c.Tokens = []CFToken{}
	}
	return c
}

func saveCF(c CFConfig) error {
	b, _ := json.MarshalIndent(c, "", "  ")
	return writeFileAtomic(cfFile, b, 0o600)
}

func (c CFConfig) token(id string) *CFToken {
	for i := range c.Tokens {
		if c.Tokens[i].ID == id {
			return &c.Tokens[i]
		}
	}
	return nil
}

// ------------------------------------------------------------------ API

type cfResp struct {
	Success bool            `json:"success"`
	Errors  []cfAPIErr      `json:"errors"`
	Result  json.RawMessage `json:"result"`
	Info    struct {
		TotalPages int `json:"total_pages"`
	} `json:"result_info"`
}

type cfAPIErr struct {
	Code    int    `json:"code"`
	Message string `json:"message"`
}

func cf(ctx context.Context, token, method, path string, body, out any) (*cfResp, error) {
	var rd io.Reader
	if body != nil {
		b, _ := json.Marshal(body)
		rd = strings.NewReader(string(b))
	}
	req, err := http.NewRequestWithContext(ctx, method, cfAPI+path, rd)
	if err != nil {
		return nil, err
	}
	req.Header.Set("Authorization", "Bearer "+token)
	req.Header.Set("Content-Type", "application/json")
	res, err := cfHTTP.Do(req)
	if err != nil {
		return nil, errf("Cloudflare'e bağlanılamadı: %v", err)
	}
	defer res.Body.Close()
	raw, _ := io.ReadAll(io.LimitReader(res.Body, 16<<20))
	r := &cfResp{}
	if err := json.Unmarshal(raw, r); err != nil {
		return nil, errf("Cloudflare beklenmeyen yanıt verdi (HTTP %d)", res.StatusCode)
	}
	if !r.Success {
		msgs := []string{}
		for _, e := range r.Errors {
			msgs = append(msgs, fmt.Sprintf("%d %s", e.Code, e.Message))
		}
		if len(msgs) == 0 {
			msgs = append(msgs, fmt.Sprintf("HTTP %d", res.StatusCode))
		}
		return r, errf("Cloudflare: %s", strings.Join(msgs, "; "))
	}
	if out != nil {
		if err := json.Unmarshal(r.Result, out); err != nil {
			return r, err
		}
	}
	return r, nil
}

type cfZoneInfo struct {
	ID          string   `json:"id"`
	Name        string   `json:"name"`
	Status      string   `json:"status"`
	NameServers []string `json:"name_servers"`
}

func cfListZones(ctx context.Context, token string) ([]cfZoneInfo, error) {
	out := []cfZoneInfo{}
	for page := 1; page <= 50; page++ {
		var z []cfZoneInfo
		r, err := cf(ctx, token, "GET", "/zones?per_page=50&page="+strconv.Itoa(page), nil, &z)
		if err != nil {
			return nil, err
		}
		out = append(out, z...)
		if page >= r.Info.TotalPages {
			break
		}
	}
	return out, nil
}

type cfRecord struct {
	ID       string         `json:"id,omitempty"`
	Type     string         `json:"type"`
	Name     string         `json:"name"`
	Content  string         `json:"content,omitempty"`
	TTL      int            `json:"ttl"`
	Proxied  *bool          `json:"proxied,omitempty"`
	Priority *int           `json:"priority,omitempty"`
	Data     map[string]any `json:"data,omitempty"`
	Comment  *string        `json:"comment,omitempty"`
}

func cfListRecords(ctx context.Context, token, zoneID string) ([]cfRecord, error) {
	out := []cfRecord{}
	for page := 1; page <= 100; page++ {
		var l []cfRecord
		r, err := cf(ctx, token, "GET", "/zones/"+url.PathEscape(zoneID)+"/dns_records?per_page=500&page="+strconv.Itoa(page), nil, &l)
		if err != nil {
			return nil, err
		}
		out = append(out, l...)
		if page >= r.Info.TotalPages {
			break
		}
	}
	return out, nil
}

// ------------------------------------------------------------------ biçim dönüşümü

// desired bir yerel kaydın Cloudflare karşılığı ve karşılaştırma anahtarı
type desired struct {
	rec   cfRecord
	canon string
}

func fq(s string) string { return strings.ToLower(strings.TrimSuffix(s, ".")) }

// localToCF PowerDNS içeriğini Cloudflare kaydına çevirir
func localToCF(name, typ, content string, ttl int, proxied bool) (desired, bool) {
	r := cfRecord{Type: typ, Name: name, TTL: ttl}
	if ttl < 60 {
		r.TTL = 60
	}
	f := strings.Fields(content)
	switch typ {
	case "A", "AAAA":
		r.Content = content
		p := proxied
		r.Proxied = &p
		if p {
			r.TTL = 1
		}
		return desired{r, content}, true
	case "CNAME":
		r.Content = fq(content)
		p := proxied
		r.Proxied = &p
		if p {
			r.TTL = 1
		}
		return desired{r, r.Content}, true
	case "NS":
		r.Content = fq(content)
		return desired{r, r.Content}, true
	case "TXT":
		r.Content = unquoteTXT(content)
		return desired{r, r.Content}, true
	case "MX":
		if len(f) != 2 {
			return desired{}, false
		}
		pr, _ := strconv.Atoi(f[0])
		r.Priority, r.Content = &pr, fq(f[1])
		return desired{r, f[0] + " " + r.Content}, true
	case "SRV":
		if len(f) != 4 {
			return desired{}, false
		}
		pr, _ := strconv.Atoi(f[0])
		w, _ := strconv.Atoi(f[1])
		port, _ := strconv.Atoi(f[2])
		r.Data = map[string]any{"priority": pr, "weight": w, "port": port, "target": fq(f[3])}
		return desired{r, fmt.Sprintf("%d %d %d %s", pr, w, port, fq(f[3]))}, true
	case "CAA":
		if len(f) < 3 {
			return desired{}, false
		}
		fl, _ := strconv.Atoi(f[0])
		val := unquoteTXT(strings.Join(f[2:], " "))
		r.Data = map[string]any{"flags": fl, "tag": f[1], "value": val}
		return desired{r, fmt.Sprintf("%d %s %s", fl, f[1], val)}, true
	}
	return desired{}, false
}

// cfCanon Cloudflare kaydının karşılaştırma anahtarı
func cfCanon(r cfRecord) string {
	num := func(k string) int {
		switch v := r.Data[k].(type) {
		case float64:
			return int(v)
		case int:
			return v
		}
		return 0
	}
	str := func(k string) string { s, _ := r.Data[k].(string); return s }
	switch r.Type {
	case "CNAME", "NS":
		return fq(r.Content)
	case "TXT":
		if strings.HasPrefix(r.Content, `"`) {
			return unquoteTXT(r.Content)
		}
		return r.Content
	case "MX":
		p := 0
		if r.Priority != nil {
			p = *r.Priority
		}
		return strconv.Itoa(p) + " " + fq(r.Content)
	case "SRV":
		if r.Data != nil {
			return fmt.Sprintf("%d %d %d %s", num("priority"), num("weight"), num("port"), fq(str("target")))
		}
	case "CAA":
		if r.Data != nil {
			return fmt.Sprintf("%d %s %s", num("flags"), str("tag"), str("value"))
		}
	}
	return r.Content
}

type cfPlan struct {
	Create []cfRecord
	Update []cfRecord // ID dolu
	Delete []cfRecord
}

// planSync yerel kümeleri Cloudflare kayıtlarıyla karşılaştırır.
// Yerelde ad+türü olan kayıtlar yönetilir; olmayanlardan yalnızca "nonepanel" yorumlu olanlar silinir.
func planSync(zone string, local []pdnsRRSet, remote []cfRecord, proxied map[string]bool) cfPlan {
	key := func(name, typ string) string { return fq(name) + "|" + typ }
	want := map[string][]desired{}
	for _, rs := range local {
		if !cfTypes[rs.Type] || (rs.Type == "NS" && fq(rs.Name) == zone) {
			continue
		}
		name := fq(rs.Name)
		rel := relName(rs.Name, zone)
		for _, rec := range rs.Records {
			if rec.Disabled {
				continue
			}
			if d, ok := localToCF(name, rs.Type, rec.Content, rs.TTL, proxied[rel+"|"+rs.Type]); ok {
				want[key(name, rs.Type)] = append(want[key(name, rs.Type)], d)
			}
		}
	}
	have := map[string][]cfRecord{}
	for _, r := range remote {
		have[key(r.Name, r.Type)] = append(have[key(r.Name, r.Type)], r)
	}
	plan := cfPlan{}
	c := cfManaged
	for k, ws := range want {
		used := map[string]bool{}
		for _, w := range ws {
			var match *cfRecord
			for i := range have[k] {
				h := have[k][i]
				if !used[h.ID] && cfCanon(h) == w.canon {
					match = &have[k][i]
					break
				}
			}
			nr := w.rec
			nr.Comment = &c
			if match == nil {
				plan.Create = append(plan.Create, nr)
				continue
			}
			used[match.ID] = true
			mp := match.Proxied != nil && *match.Proxied
			wp := w.rec.Proxied != nil && *w.rec.Proxied
			mc := match.Comment != nil && *match.Comment == cfManaged
			if mp != wp || (!wp && match.TTL != nr.TTL) || !mc {
				nr.ID = match.ID
				plan.Update = append(plan.Update, nr)
			}
		}
		for _, h := range have[k] {
			if !used[h.ID] {
				plan.Delete = append(plan.Delete, h)
			}
		}
	}
	for k, hs := range have {
		if _, ok := want[k]; ok {
			continue
		}
		for _, h := range hs {
			if h.Comment != nil && *h.Comment == cfManaged && h.Type != "SOA" {
				plan.Delete = append(plan.Delete, h)
			}
		}
	}
	sort.Slice(plan.Create, func(i, j int) bool {
		return plan.Create[i].Name+plan.Create[i].Type < plan.Create[j].Name+plan.Create[j].Type
	})
	return plan
}

// cfSync bir bölgeyi Cloudflare'e eşitler; değişiklik sayısını döndürür
func cfSync(ctx context.Context, zone string) (int, error) {
	cfSyncMu.Lock()
	defer cfSyncMu.Unlock()
	n, err := cfSyncLocked(ctx, zone)
	now := time.Now().UTC()
	cfMu.Lock()
	c := loadCF()
	if zz := c.Zones[zone]; zz != nil {
		zz.LastSync, zz.LastError, zz.Changes = &now, msgFromErr(err), n
		_ = saveCF(c)
	}
	cfMu.Unlock()
	return n, err
}

func cfSyncLocked(ctx context.Context, zone string) (int, error) {
	c := loadCF()
	z := c.Zones[zone]
	if z == nil {
		return 0, nil
	}
	tok := c.token(z.TokenID)
	if tok == nil {
		return 0, errf("bu bölgenin Cloudflare anahtarı silinmiş")
	}
	var lz pdnsZone
	if err := pdns(ctx, "GET", "/zones/"+zoneID(zone), nil, &lz); err != nil {
		return 0, errf("yerel DNS bölgesi okunamadı: %v", err)
	}
	remote, err := cfListRecords(ctx, tok.Token, z.ZoneID)
	if err != nil {
		return 0, err
	}
	prox := map[string]bool{}
	for _, p := range z.Proxied {
		prox[p] = true
	}
	plan := planSync(zone, lz.RRSets, remote, prox)
	n := 0
	base := "/zones/" + url.PathEscape(z.ZoneID) + "/dns_records"
	var firstErr error
	note := func(err error) {
		if err != nil && firstErr == nil {
			firstErr = err
		}
	}
	for _, r := range plan.Delete { // önce silme: A ile CNAME aynı adda olamaz
		_, err := cf(ctx, tok.Token, "DELETE", base+"/"+url.PathEscape(r.ID), nil, nil)
		note(err)
		if err == nil {
			n++
		}
	}
	for _, r := range plan.Update {
		id := r.ID
		r.ID = ""
		_, err := cf(ctx, tok.Token, "PUT", base+"/"+url.PathEscape(id), r, nil)
		note(err)
		if err == nil {
			n++
		}
	}
	for _, r := range plan.Create {
		_, err := cf(ctx, tok.Token, "POST", base, r, nil)
		note(err)
		if err == nil {
			n++
		}
	}
	return n, firstErr
}

// cfSyncSoon yerel bir değişiklikten sonra bölgeyi birkaç saniye içinde eşitler (art arda değişiklikler birleşir)
func cfSyncSoon(zone string) {
	if _, ok := loadCF().Zones[zone]; !ok {
		return
	}
	cfPendMu.Lock()
	defer cfPendMu.Unlock()
	if t := cfPending[zone]; t != nil {
		t.Stop()
	}
	cfPending[zone] = time.AfterFunc(3*time.Second, func() {
		cfPendMu.Lock()
		delete(cfPending, zone)
		cfPendMu.Unlock()
		ctx, cancel := context.WithTimeout(context.Background(), 5*time.Minute)
		defer cancel()
		_, _ = cfSync(ctx, zone)
	})
}

// cfZoneFromPath PowerDNS API yolundan bölge adı (/zones/<id>…)
func cfZoneFromPath(path string) string {
	rest, ok := strings.CutPrefix(path, "/zones/")
	if !ok {
		return ""
	}
	id, _, _ := strings.Cut(rest, "/")
	id, _, _ = strings.Cut(id, "?")
	z, err := url.PathUnescape(id)
	if err != nil {
		return ""
	}
	return strings.TrimSuffix(z, ".")
}

// ------------------------------------------------------------------ gerçek ziyaretçi IP'si

func cfRanges() (v4, v6 []string) {
	var r struct {
		V4 []string `json:"ipv4_cidrs"`
		V6 []string `json:"ipv6_cidrs"`
	}
	if b, err := os.ReadFile(cfIPsFile); err == nil && json.Unmarshal(b, &r) == nil && len(r.V4) > 5 {
		return r.V4, r.V6
	}
	return cfDefault4, cfDefault6
}

func cfRefreshRanges(ctx context.Context) error {
	req, _ := http.NewRequestWithContext(ctx, "GET", cfAPI+"/ips", nil)
	res, err := cfHTTP.Do(req)
	if err != nil {
		return err
	}
	defer res.Body.Close()
	var r struct {
		Success bool `json:"success"`
		Result  struct {
			V4 []string `json:"ipv4_cidrs"`
			V6 []string `json:"ipv6_cidrs"`
		} `json:"result"`
	}
	if err := json.NewDecoder(io.LimitReader(res.Body, 1<<20)).Decode(&r); err != nil || !r.Success || len(r.Result.V4) < 5 {
		return errf("Cloudflare IP listesi alınamadı")
	}
	for _, p := range append(append([]string{}, r.Result.V4...), r.Result.V6...) {
		if _, err := netip.ParsePrefix(p); err != nil {
			return errf("Cloudflare IP listesi alınamadı")
		}
	}
	b, _ := json.Marshal(map[string]any{"ipv4_cidrs": r.Result.V4, "ipv6_cidrs": r.Result.V6, "updated": time.Now().UTC()})
	return writeFileAtomic(cfIPsFile, b, 0o644)
}

func applyRealIP(ctx context.Context, on bool) error {
	if !on {
		if _, err := os.Stat(cfNginxConf); err != nil {
			return nil
		}
		if err := os.Remove(cfNginxConf); err != nil {
			return err
		}
		return reloadNginx(ctx)
	}
	v4, v6 := cfRanges()
	var b strings.Builder
	b.WriteString("# NonePanel tarafından üretildi — Cloudflare arkasındaki sitelerde gerçek ziyaretçi IP'si (karar #88)\n")
	for _, p := range append(append([]string{}, v4...), v6...) {
		fmt.Fprintf(&b, "set_real_ip_from %s;\n", p)
	}
	b.WriteString("real_ip_header CF-Connecting-IP;\n")
	old, _ := os.ReadFile(cfNginxConf)
	if string(old) == b.String() {
		return nil
	}
	if err := writeFileAtomic(cfNginxConf, []byte(b.String()), 0o644); err != nil {
		return err
	}
	if err := reloadNginx(ctx); err != nil {
		if len(old) > 0 {
			_ = writeFileAtomic(cfNginxConf, old, 0o644)
		} else {
			_ = os.Remove(cfNginxConf)
		}
		return err
	}
	return nil
}

// cfEdge adres Cloudflare'in uç sunucularından mı (gerçek IP açıkken)
func cfEdge(a netip.Addr) bool {
	if !loadCF().RealIP {
		return false
	}
	v4, v6 := cfRanges()
	for _, p := range append(v4, v6...) {
		if pf, err := netip.ParsePrefix(p); err == nil && pf.Contains(a.Unmap()) {
			return true
		}
	}
	return false
}

// StartCloudflare 15 dakikada bir bağlı bölgeleri eşitler; haftada bir IP aralıklarını günceller
func StartCloudflare(ctx context.Context) {
	go func() {
		time.Sleep(time.Minute)
		lastIPs := time.Time{}
		t := time.NewTicker(15 * time.Minute)
		defer t.Stop()
		for {
			c := loadCF()
			if c.RealIP && time.Since(lastIPs) > 7*24*time.Hour {
				cctx, cancel := context.WithTimeout(ctx, time.Minute)
				if cfRefreshRanges(cctx) == nil {
					lastIPs = time.Now()
					_ = applyRealIP(cctx, true)
					geoMu.Lock()
					_ = applyGeo(cctx, loadGeo())
					geoMu.Unlock()
				}
				cancel()
			}
			for zone := range c.Zones {
				cctx, cancel := context.WithTimeout(ctx, 5*time.Minute)
				_, _ = cfSync(cctx, zone)
				cancel()
			}
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
		}
	}()
}

// ------------------------------------------------------------------ işlemler

func maskToken(t string) string {
	if len(t) < 8 {
		return "…"
	}
	return "…" + t[len(t)-4:]
}

func cfStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	c := loadCF()
	toks := []map[string]any{}
	for _, t := range c.Tokens {
		used := 0
		for _, z := range c.Zones {
			if z.TokenID == t.ID {
				used++
			}
		}
		toks = append(toks, map[string]any{"id": t.ID, "label": t.Label, "hint": maskToken(t.Token), "owner": t.Owner, "added": t.Added, "zones": used})
	}
	zones := []map[string]any{}
	names := []string{}
	for n := range c.Zones {
		names = append(names, n)
	}
	sort.Strings(names)
	for _, n := range names {
		z := c.Zones[n]
		e := ""
		if z.LastError != nil {
			e = z.LastError.Text(ctx)
		}
		tl := ""
		if t := c.token(z.TokenID); t != nil {
			tl = t.Label
		}
		zones = append(zones, map[string]any{"zone": n, "token_id": z.TokenID, "token": tl, "zone_id": z.ZoneID, "status": z.Status, "ns": z.NS,
			"proxied": z.Proxied, "last_sync": z.LastSync, "last_error": e, "changes": z.Changes})
	}
	v4, v6 := cfRanges()
	return map[string]any{"tokens": toks, "zones": zones, "real_ip": c.RealIP, "ranges": len(v4) + len(v6)}, nil
}

func cfTokenAdd(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Label string `json:"label"`
		Token string `json:"token"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	p.Token, p.Label = strings.TrimSpace(p.Token), strings.TrimSpace(p.Label)
	if !reCFToken.MatchString(p.Token) {
		return nil, Errf("invalid_params", "geçersiz API anahtarı (Cloudflare → Profil → API Tokens'tan oluşturulan anahtar)")
	}
	if r := []rune(p.Label); len(r) < 1 || len(r) > 60 {
		return nil, Errf("invalid_params", "ad 1–60 karakter olmalı")
	}
	ctx, cancel := context.WithTimeout(rctx, time.Minute)
	defer cancel()
	zones, err := cfListZones(ctx, p.Token)
	if err != nil {
		return nil, Errf("failed", "anahtar doğrulanamadı: %v", err)
	}
	cfMu.Lock()
	defer cfMu.Unlock()
	c := loadCF()
	for _, t := range c.Tokens {
		if t.Token == p.Token {
			return nil, Errf("exists", "bu anahtar zaten ekli: %s", t.Label)
		}
	}
	t := CFToken{ID: randHex(6), Label: p.Label, Token: p.Token, Added: time.Now().UTC()}
	c.Tokens = append(c.Tokens, t)
	if err := saveCF(c); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"id": t.ID, "zones": len(zones)}, nil
}

func cfTokenRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID string `json:"id"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	cfMu.Lock()
	defer cfMu.Unlock()
	c := loadCF()
	for n, z := range c.Zones {
		if z.TokenID == p.ID {
			return nil, Errf("busy", "bu anahtar %s bölgesinde kullanılıyor; önce bağlantıyı kes", n)
		}
	}
	out := c.Tokens[:0]
	found := false
	for _, t := range c.Tokens {
		if t.ID == p.ID {
			found = true
			continue
		}
		out = append(out, t)
	}
	if !found {
		return nil, Errf("not_found", "anahtar bulunamadı")
	}
	c.Tokens = out
	if err := saveCF(c); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"removed": p.ID}, nil
}

// cfZonesOp anahtarın gördüğü Cloudflare bölgeleri + yerel bölgelerle eşleşme
func cfZonesOp(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		TokenID string `json:"token_id"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	c := loadCF()
	t := c.token(p.TokenID)
	if t == nil {
		return nil, Errf("not_found", "anahtar bulunamadı")
	}
	ctx, cancel := context.WithTimeout(rctx, time.Minute)
	defer cancel()
	zones, err := cfListZones(ctx, t.Token)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	remote := map[string]cfZoneInfo{}
	for _, z := range zones {
		remote[z.Name] = z
	}
	var lz []struct {
		Name string `json:"name"`
	}
	_ = pdns(ctx, "GET", "/zones", nil, &lz)
	out := []map[string]any{}
	seen := map[string]bool{}
	for _, l := range lz {
		n := strings.TrimSuffix(l.Name, ".")
		if isReverseZone(n) {
			continue
		}
		seen[n] = true
		r, ok := remote[n]
		_, linked := c.Zones[n]
		out = append(out, map[string]any{"zone": n, "local": true, "in_cloudflare": ok, "status": r.Status, "linked": linked})
	}
	for n, r := range remote {
		if !seen[n] {
			out = append(out, map[string]any{"zone": n, "local": false, "in_cloudflare": true, "status": r.Status, "linked": false})
		}
	}
	sort.Slice(out, func(i, j int) bool { return out[i]["zone"].(string) < out[j]["zone"].(string) })
	return map[string]any{"zones": out}, nil
}

func cfLink(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone    string `json:"zone"`
		TokenID string `json:"token_id"`
		Create  bool   `json:"create"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	zone, e := cleanZone(p.Zone)
	if e != nil {
		return nil, e
	}
	c := loadCF()
	t := c.token(p.TokenID)
	if t == nil {
		return nil, Errf("not_found", "anahtar bulunamadı")
	}
	if _, ok := c.Zones[zone]; ok {
		return nil, Errf("exists", "%s zaten Cloudflare'e bağlı", zone)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	if err := pdns(ctx, "GET", "/zones/"+zoneID(zone), nil, nil); err != nil {
		return nil, Errf("not_found", "%s için DNS bölgesi yok", zone)
	}
	var found []cfZoneInfo
	if _, err := cf(ctx, t.Token, "GET", "/zones?name="+url.QueryEscape(zone), nil, &found); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	var zi cfZoneInfo
	if len(found) > 0 {
		zi = found[0]
	} else if p.Create {
		var accts []struct {
			ID string `json:"id"`
		}
		if _, err := cf(ctx, t.Token, "GET", "/accounts?per_page=5", nil, &accts); err != nil || len(accts) == 0 {
			return nil, Errf("failed", "Cloudflare hesabı bulunamadı; anahtara hesap okuma ve bölge oluşturma izni ver ya da bölgeyi Cloudflare panelinden ekle")
		}
		if _, err := cf(ctx, t.Token, "POST", "/zones", map[string]any{"name": zone, "account": map[string]string{"id": accts[0].ID}, "type": "full"}, &zi); err != nil {
			return nil, Errf("failed", "Cloudflare'de bölge oluşturulamadı: %v", err)
		}
	} else {
		return nil, Errf("not_found", "%s bu Cloudflare hesabında yok", zone)
	}
	cfMu.Lock()
	c = loadCF()
	c.Zones[zone] = &CFZone{TokenID: t.ID, ZoneID: zi.ID, Status: zi.Status, NS: zi.NameServers, Proxied: []string{}, Linked: time.Now().UTC()}
	err := saveCF(c)
	cfMu.Unlock()
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	n, serr := cfSync(ctx, zone)
	out := map[string]any{"zone": zone, "status": zi.Status, "ns": zi.NameServers, "changes": n}
	if serr != nil {
		out["sync_error"] = msgFromErr(serr).Text(rctx)
	}
	return out, nil
}

func cfUnlink(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone string `json:"zone"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	cfMu.Lock()
	defer cfMu.Unlock()
	c := loadCF()
	if _, ok := c.Zones[p.Zone]; !ok {
		return nil, Errf("not_found", "%s Cloudflare'e bağlı değil", p.Zone)
	}
	delete(c.Zones, p.Zone)
	if err := saveCF(c); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"zone": p.Zone}, nil
}

func cfSyncOp(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone string `json:"zone"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	c := loadCF()
	z := c.Zones[p.Zone]
	if z == nil {
		return nil, Errf("not_found", "%s Cloudflare'e bağlı değil", p.Zone)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	// durum ve nameserver'ları da tazele
	if t := c.token(z.TokenID); t != nil {
		var zi cfZoneInfo
		if _, err := cf(ctx, t.Token, "GET", "/zones/"+url.PathEscape(z.ZoneID), nil, &zi); err == nil {
			cfMu.Lock()
			c = loadCF()
			if zz := c.Zones[p.Zone]; zz != nil {
				zz.Status, zz.NS = zi.Status, zi.NameServers
				_ = saveCF(c)
			}
			cfMu.Unlock()
		}
	}
	n, err := cfSync(ctx, p.Zone)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"changes": n}, nil
}

func cfProxySet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone    string `json:"zone"`
		Name    string `json:"name"` // göreli: @, www
		Type    string `json:"type"`
		Proxied bool   `json:"proxied"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Type != "A" && p.Type != "AAAA" && p.Type != "CNAME" {
		return nil, Errf("invalid_params", "Cloudflare proxy yalnızca A, AAAA ve CNAME kayıtlarında açılabilir")
	}
	if p.Name != "@" && !reDNSLabel.MatchString(strings.Split(p.Name, ".")[0]) {
		return nil, Errf("invalid_params", "geçersiz ad")
	}
	cfMu.Lock()
	c := loadCF()
	z := c.Zones[p.Zone]
	if z == nil {
		cfMu.Unlock()
		return nil, Errf("not_found", "%s Cloudflare'e bağlı değil", p.Zone)
	}
	k := p.Name + "|" + p.Type
	l := []string{}
	for _, x := range z.Proxied {
		if x != k {
			l = append(l, x)
		}
	}
	if p.Proxied {
		l = append(l, k)
	}
	sort.Strings(l)
	z.Proxied = l
	err := saveCF(c)
	cfMu.Unlock()
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	if _, err := cfSync(ctx, p.Zone); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"proxied": l}, nil
}

var cfSettingKeys = map[string][]string{
	"ssl":                      {"off", "flexible", "full", "strict"},
	"always_use_https":         {"on", "off"},
	"development_mode":         {"on", "off"},
	"min_tls_version":          {"1.0", "1.1", "1.2", "1.3"},
	"automatic_https_rewrites": {"on", "off"},
}

func cfZoneToken(zone string) (*CFZone, *CFToken, *Error) {
	c := loadCF()
	z := c.Zones[zone]
	if z == nil {
		return nil, nil, Errf("not_found", "%s Cloudflare'e bağlı değil", zone)
	}
	t := c.token(z.TokenID)
	if t == nil {
		return nil, nil, Errf("not_found", "bu bölgenin Cloudflare anahtarı silinmiş")
	}
	return z, t, nil
}

func cfSettingsGet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone string `json:"zone"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	z, t, e := cfZoneToken(p.Zone)
	if e != nil {
		return nil, e
	}
	ctx, cancel := context.WithTimeout(rctx, time.Minute)
	defer cancel()
	out := map[string]any{}
	for k := range cfSettingKeys {
		var s struct {
			Value any `json:"value"`
		}
		if _, err := cf(ctx, t.Token, "GET", "/zones/"+url.PathEscape(z.ZoneID)+"/settings/"+k, nil, &s); err == nil {
			out[k] = s.Value
		}
	}
	return map[string]any{"settings": out}, nil
}

func cfSettingsSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone  string `json:"zone"`
		Key   string `json:"key"`
		Value string `json:"value"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	allowed, ok := cfSettingKeys[p.Key]
	if !ok {
		return nil, Errf("invalid_params", "desteklenmeyen ayar: %s", p.Key)
	}
	valid := false
	for _, v := range allowed {
		valid = valid || v == p.Value
	}
	if !valid {
		return nil, Errf("invalid_params", "geçersiz değer: %s", p.Value)
	}
	z, t, e := cfZoneToken(p.Zone)
	if e != nil {
		return nil, e
	}
	ctx, cancel := context.WithTimeout(rctx, time.Minute)
	defer cancel()
	if _, err := cf(ctx, t.Token, "PATCH", "/zones/"+url.PathEscape(z.ZoneID)+"/settings/"+p.Key, map[string]string{"value": p.Value}, nil); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{p.Key: p.Value}, nil
}

func cfPurge(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zone string `json:"zone"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	z, t, e := cfZoneToken(p.Zone)
	if e != nil {
		return nil, e
	}
	ctx, cancel := context.WithTimeout(rctx, time.Minute)
	defer cancel()
	if _, err := cf(ctx, t.Token, "POST", "/zones/"+url.PathEscape(z.ZoneID)+"/purge_cache", map[string]bool{"purge_everything": true}, nil); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"purged": p.Zone}, nil
}

func cfRealIPSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Enabled bool `json:"enabled"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	if p.Enabled {
		_ = cfRefreshRanges(ctx) // olmazsa yerleşik liste
	}
	if err := applyRealIP(ctx, p.Enabled); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	cfMu.Lock()
	c := loadCF()
	c.RealIP = p.Enabled
	err := saveCF(c)
	cfMu.Unlock()
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	geoMu.Lock()
	_ = applyGeo(ctx, loadGeo())
	geoMu.Unlock()
	return map[string]any{"real_ip": p.Enabled}, nil
}
