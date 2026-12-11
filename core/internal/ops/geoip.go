package ops

// GeoIP ve ülke engelleme (karar #85).
// Veri: DB-IP "IP to Country Lite" (CC BY 4.0, aylık), /var/lib/nonepanel/geoip altında; NoneCore
// ayda bir kendisi indirir, biçimi doğrulamadan eskisinin yerine koymaz.
// Kullanım: otomatik engelleme olaylarına ülke, panelde IP → ülke, ve ülke engelleme:
//   - mod: off | deny (seçilen ülkeler engellenir) | allow (yalnızca seçilen ülkeler girebilir)
//   - kapsam: admin (SSH, panel, MySQL portları — siteler herkese açık kalır) | all (tüm portlar)
// Kurallar ayrı bir nft tablosunda (nonepanel_geo); beyaz liste, loopback, özel ağlar ve açık
// bağlantılar her zaman geçer. Beyaz liste bilgisi guard tablosundan paket işaretiyle (geoAllowMark) gelir.
// Kilitlenme koruması: yöneticinin o anki adresi yeni kurallarla engellenecekse kayıt reddedilir.

import (
	"bufio"
	"compress/gzip"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"net"
	"net/http"
	"net/netip"
	"os"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

var (
	geoDir      = "/var/lib/nonepanel/geoip"
	geoDB       = "/var/lib/nonepanel/geoip/dbip-country-lite.csv.gz"
	geoMetaFile = "/var/lib/nonepanel/geoip/meta.json"
	geoCfgFile  = "/etc/nonepanel/geo.json"
	geoNftFile  = "/etc/nonepanel/nft/geo.nft"
	geoURL      = "https://download.db-ip.com/free/dbip-country-lite-%s.csv.gz"
	geoMu       sync.Mutex // ayarlar, indirme ve nft
	geoIdxMu    sync.Mutex
	geoIdx      *geoIndex
	geoIdxUsed  time.Time
	geoLastTry  time.Time
	geoLastErr  string
	reCC        = regexp.MustCompile(`^[A-Z]{2}$`)
)

// geoAllowMark beyaz listedeki paketlere guard tablosunda konan işaret (geo tablosu bunlara dokunmaz)
const geoAllowMark = "0x10000000"

type GeoSettings struct {
	AutoUpdate bool     `json:"auto_update"`
	Mode       string   `json:"mode"`  // off | deny | allow
	Scope      string   `json:"scope"` // admin | all
	Countries  []string `json:"countries"`
	Saved      bool     `json:"saved"`
}

type GeoMeta struct {
	Month      string         `json:"month"`
	Downloaded time.Time      `json:"downloaded"`
	Rows       int            `json:"rows"`
	Countries  map[string]int `json:"countries"` // ülke → aralık sayısı
}

type geoR4 struct {
	lo, hi uint32
	cc     [2]byte
}
type geoR6 struct {
	lo, hi [16]byte
	cc     [2]byte
}
type geoIndex struct {
	v4    []geoR4
	v6    []geoR6
	mtime time.Time
}

func init() {
	register(Op{Name: "geo.status", ReadOnly: true, Run: geoStatus})
	register(Op{Name: "geo.settings.set", Run: geoSettingsSet})
	register(Op{Name: "geo.update", Run: geoUpdateOp})
	register(Op{Name: "geo.lookup", ReadOnly: true, Run: geoLookupOp})
}

func loadGeo() GeoSettings {
	s := GeoSettings{}
	if b, err := os.ReadFile(geoCfgFile); err == nil {
		_ = json.Unmarshal(b, &s)
	}
	if !s.Saved {
		s = GeoSettings{AutoUpdate: true, Mode: "off", Scope: "admin"}
	}
	if s.Countries == nil {
		s.Countries = []string{}
	}
	return s
}

func loadGeoMeta() *GeoMeta {
	b, err := os.ReadFile(geoMetaFile)
	if err != nil {
		return nil
	}
	m := &GeoMeta{}
	if json.Unmarshal(b, m) != nil {
		return nil
	}
	return m
}

// ------------------------------------------------------------------ veritabanı

// geoParse CSV'yi okur; her satır için fn çağrılır (lo, hi, ülke)
func geoParse(path string, fn func(lo, hi netip.Addr, cc string)) (int, error) {
	f, err := os.Open(path)
	if err != nil {
		return 0, err
	}
	defer f.Close()
	gz, err := gzip.NewReader(f)
	if err != nil {
		return 0, err
	}
	sc := bufio.NewScanner(gz)
	n := 0
	for sc.Scan() {
		p := strings.Split(sc.Text(), ",")
		if len(p) != 3 {
			return n, fmt.Errorf("beklenmeyen satır: %.60q", sc.Text())
		}
		lo, e1 := netip.ParseAddr(strings.Trim(p[0], `"`))
		hi, e2 := netip.ParseAddr(strings.Trim(p[1], `"`))
		cc := strings.Trim(p[2], `"`)
		if e1 != nil || e2 != nil || lo.Is4() != hi.Is4() || len(cc) != 2 {
			return n, fmt.Errorf("beklenmeyen satır: %.60q", sc.Text())
		}
		fn(lo, hi, cc)
		n++
	}
	return n, sc.Err()
}

func geoLoadIndex() (*geoIndex, error) {
	st, err := os.Stat(geoDB)
	if err != nil {
		return nil, err
	}
	if geoIdx != nil && geoIdx.mtime.Equal(st.ModTime()) {
		return geoIdx, nil
	}
	ix := &geoIndex{mtime: st.ModTime()}
	_, err = geoParse(geoDB, func(lo, hi netip.Addr, cc string) {
		if cc == "ZZ" {
			return
		}
		c := [2]byte{cc[0], cc[1]}
		if lo.Is4() {
			a, b := lo.As4(), hi.As4()
			ix.v4 = append(ix.v4, geoR4{be32(a), be32(b), c})
		} else {
			ix.v6 = append(ix.v6, geoR6{lo.As16(), hi.As16(), c})
		}
	})
	if err != nil {
		return nil, err
	}
	sort.Slice(ix.v4, func(i, j int) bool { return ix.v4[i].lo < ix.v4[j].lo })
	sort.Slice(ix.v6, func(i, j int) bool { return lessB(ix.v6[i].lo, ix.v6[j].lo) })
	geoIdx = ix
	return ix, nil
}

func be32(a [4]byte) uint32 {
	return uint32(a[0])<<24 | uint32(a[1])<<16 | uint32(a[2])<<8 | uint32(a[3])
}
func lessB(a, b [16]byte) bool {
	for i := range a {
		if a[i] != b[i] {
			return a[i] < b[i]
		}
	}
	return false
}

// geoCountry IP'nin ülke kodu ("" = bilinmiyor / özel ağ / veritabanı yok)
func geoCountry(a netip.Addr) string {
	geoIdxMu.Lock()
	defer geoIdxMu.Unlock()
	ix, err := geoLoadIndex()
	if err != nil {
		return ""
	}
	geoIdxUsed = time.Now()
	a = a.Unmap()
	if a.Is4() {
		v := be32(a.As4())
		i := sort.Search(len(ix.v4), func(i int) bool { return ix.v4[i].lo > v }) - 1
		if i >= 0 && v <= ix.v4[i].hi {
			return string(ix.v4[i].cc[:])
		}
		return ""
	}
	v := a.As16()
	i := sort.Search(len(ix.v6), func(i int) bool { return lessB(v, ix.v6[i].lo) }) - 1
	if i >= 0 && !lessB(ix.v6[i].hi, v) {
		return string(ix.v6[i].cc[:])
	}
	return ""
}

// geoDownload güncel (yoksa önceki ay) veritabanını indirir, doğrular, yerine koyar. geoMu tutulurken.
func geoDownload(ctx context.Context) (*GeoMeta, error) {
	geoLastTry = time.Now()
	if err := os.MkdirAll(geoDir, 0o750); err != nil {
		return nil, err
	}
	cl := &http.Client{Timeout: 3 * time.Minute}
	var lastErr error
	now := time.Now().UTC()
	for _, m := range []string{now.Format("2006-01"), now.AddDate(0, 0, -now.Day()).Format("2006-01")} {
		old := loadGeoMeta()
		if old != nil && old.Month == m {
			return old, nil // elimizdeki zaten en yenisi
		}
		req, _ := http.NewRequestWithContext(ctx, "GET", fmt.Sprintf(geoURL, m), nil)
		req.Header.Set("User-Agent", "NonePanel")
		resp, err := cl.Do(req)
		if err != nil {
			lastErr = err
			continue
		}
		if resp.StatusCode != 200 {
			resp.Body.Close()
			lastErr = fmt.Errorf("%s: HTTP %d", m, resp.StatusCode)
			continue
		}
		tmp := geoDB + ".new"
		f, err := os.OpenFile(tmp, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o640)
		if err != nil {
			resp.Body.Close()
			return nil, err
		}
		_, err = io.Copy(f, io.LimitReader(resp.Body, 64<<20))
		resp.Body.Close()
		f.Close()
		if err != nil {
			os.Remove(tmp)
			lastErr = err
			continue
		}
		meta := &GeoMeta{Month: m, Downloaded: time.Now().UTC(), Countries: map[string]int{}}
		v4, v6 := 0, 0
		n, err := geoParse(tmp, func(lo, hi netip.Addr, cc string) {
			if lo.Is4() {
				v4++
			} else {
				v6++
			}
			if cc != "ZZ" {
				meta.Countries[cc]++
			}
		})
		if err == nil && (n < 100000 || v4 < 50000 || v6 < 50000 || len(meta.Countries) < 200) {
			err = fmt.Errorf("veritabanı eksik görünüyor (%d satır)", n)
		}
		if err != nil {
			os.Remove(tmp)
			lastErr = err
			continue
		}
		meta.Rows = n
		if err := os.Rename(tmp, geoDB); err != nil {
			return nil, err
		}
		b, _ := json.MarshalIndent(meta, "", " ")
		if err := writeFileAtomic(geoMetaFile, b, 0o640); err != nil {
			return nil, err
		}
		geoLastErr = ""
		return meta, nil
	}
	if lastErr == nil {
		lastErr = errf("indirilemedi")
	}
	geoLastErr = lastErr.Error()
	return nil, lastErr
}

// ------------------------------------------------------------------ nftables

func geoAdminPorts(ctx context.Context) []int {
	ps := map[int]bool{panelPort(): true, 3306: true}
	for _, p := range sshPorts(ctx) {
		ps[p] = true
	}
	out := []int{}
	for p := range ps {
		if p > 0 {
			out = append(out, p)
		}
	}
	sort.Ints(out)
	return out
}

type geoRange struct{ lo, hi netip.Addr }

// geoRanges seçilen ülkelerin birleştirilmiş aralıkları
func geoRanges(countries []string) (v4, v6 []geoRange, err error) {
	want := map[string]bool{}
	for _, c := range countries {
		want[c] = true
	}
	_, err = geoParse(geoDB, func(lo, hi netip.Addr, cc string) {
		if !want[cc] {
			return
		}
		if lo.Is4() {
			v4 = append(v4, geoRange{lo, hi})
		} else {
			v6 = append(v6, geoRange{lo, hi})
		}
	})
	return mergeRanges(v4), mergeRanges(v6), err
}

func mergeRanges(r []geoRange) []geoRange {
	sort.Slice(r, func(i, j int) bool { return r[i].lo.Less(r[j].lo) })
	out := []geoRange{}
	for _, x := range r {
		if n := len(out); n > 0 {
			last := &out[n-1]
			nx := last.hi.Next() // en son adreste geçersiz döner: her şey örtüşür
			if !nx.IsValid() || x.lo.Compare(nx) <= 0 {
				if last.hi.Less(x.hi) {
					last.hi = x.hi
				}
				continue
			}
		}
		out = append(out, x)
	}
	return out
}

func renderGeo(s GeoSettings, v4, v6 []geoRange, ports []int, cf4, cf6 []string) string {
	var b strings.Builder
	b.WriteString("# NonePanel tarafından üretildi — /etc/nonepanel/geo.json'dan; elle düzenlemeyin\n")
	b.WriteString("destroy table inet nonepanel_geo\n")
	if s.Mode == "off" || len(s.Countries) == 0 {
		return b.String()
	}
	b.WriteString("table inet nonepanel_geo {\n")
	b.WriteString("    set geo4 { type ipv4_addr; flags interval; }\n    set geo6 { type ipv6_addr; flags interval; }\n")
	dport := ""
	if s.Scope == "admin" {
		ps := []string{}
		for _, p := range ports {
			ps = append(ps, strconv.Itoa(p))
		}
		fmt.Fprintf(&b, "    set ports { type inet_service; elements = { %s } }\n", strings.Join(ps, ", "))
		dport = " meta l4proto { tcp, udp } th dport @ports"
	}
	b.WriteString("    chain input {\n        type filter hook input priority filter - 4; policy accept;\n")
	b.WriteString("        iif \"lo\" accept\n")
	fmt.Fprintf(&b, "        meta mark & %s == %s accept\n", geoAllowMark, geoAllowMark)
	b.WriteString("        ct state established,related accept\n")
	b.WriteString("        ip saddr { 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, 100.64.0.0/10, 169.254.0.0/16, 127.0.0.0/8 } accept\n")
	b.WriteString("        ip6 saddr { fc00::/7, fe80::/10, ::1 } accept\n")
	// Cloudflare arkasındaki siteler: uç sunucular hangi ülkeden gelirse gelsin 80/443'e ulaşabilmeli (karar #88)
	if len(cf4) > 0 {
		fmt.Fprintf(&b, "        ip saddr { %s } tcp dport { 80, 443 } accept\n", strings.Join(cf4, ", "))
	}
	if len(cf6) > 0 {
		fmt.Fprintf(&b, "        ip6 saddr { %s } tcp dport { 80, 443 } accept\n", strings.Join(cf6, ", "))
	}
	op := ""
	if s.Mode == "allow" {
		op = "!= "
	}
	fmt.Fprintf(&b, "        ip saddr %s@geo4%s counter drop\n", op, dport)
	fmt.Fprintf(&b, "        ip6 saddr %s@geo6%s counter drop\n", op, dport)
	b.WriteString("    }\n}\n")
	el := func(set string, r []geoRange) {
		for i := 0; i < len(r); i += 4000 {
			j := min(i+4000, len(r))
			parts := make([]string, 0, j-i)
			for _, x := range r[i:j] {
				if x.lo == x.hi {
					parts = append(parts, x.lo.String())
				} else {
					parts = append(parts, x.lo.String()+"-"+x.hi.String())
				}
			}
			fmt.Fprintf(&b, "add element inet nonepanel_geo %s { %s }\n", set, strings.Join(parts, ", "))
		}
	}
	el("geo4", v4)
	el("geo6", v6)
	return b.String()
}

// applyGeo kuralları yükler. geoMu tutulurken.
func applyGeo(ctx context.Context, s GeoSettings) error {
	if _, err := os.Stat("/etc/nonepanel/nft"); err != nil {
		return nil
	}
	var v4, v6 []geoRange
	if s.Mode != "off" && len(s.Countries) > 0 {
		var err error
		if v4, v6, err = geoRanges(s.Countries); err != nil {
			return fmt.Errorf("ülke veritabanı okunamadı: %v", err)
		}
	}
	var cf4, cf6 []string
	if loadCF().RealIP {
		cf4, cf6 = cfRanges()
	}
	if err := writeFileAtomic(geoNftFile, []byte(renderGeo(s, v4, v6, geoAdminPorts(ctx), cf4, cf6)), 0o600); err != nil {
		return err
	}
	return run(ctx, "/usr/sbin/nft", "-f", geoNftFile)
}

// geoWouldBlock verilen adres bu ayarlarla (yönetim portlarında) engellenir mi
func geoWouldBlock(s GeoSettings, a netip.Addr) (bool, string) {
	if s.Mode == "off" || len(s.Countries) == 0 || !a.IsValid() {
		return false, ""
	}
	a = a.Unmap()
	if a.IsLoopback() || a.IsPrivate() || a.IsLinkLocalUnicast() || netip.MustParsePrefix("100.64.0.0/10").Contains(a) {
		return false, ""
	}
	for _, x := range loadFw().Allow {
		if pf, err := parseNet(x.Net); err == nil && pf.Contains(a) {
			return false, ""
		}
	}
	cc := geoCountry(a)
	in := false
	for _, c := range s.Countries {
		if c == cc {
			in = true
		}
	}
	if s.Mode == "deny" {
		return in, cc
	}
	return !in, cc
}

// StartGeo açılışta kuralları yükler; saatte bir veritabanı güncelliğini denetler, boştaki dizini bırakır
func StartGeo(ctx context.Context) {
	go func() {
		c0, cancel := context.WithTimeout(ctx, 2*time.Minute)
		geoMu.Lock()
		_ = applyGeo(c0, loadGeo())
		geoMu.Unlock()
		cancel()
		tick := func() {
			geoIdxMu.Lock()
			if geoIdx != nil && time.Since(geoIdxUsed) > 10*time.Minute {
				geoIdx = nil
			}
			geoIdxMu.Unlock()
			s := loadGeo()
			if !s.AutoUpdate || time.Since(geoLastTry) < 6*time.Hour {
				return
			}
			m := loadGeoMeta()
			if m != nil && m.Month == time.Now().UTC().Format("2006-01") {
				return
			}
			c, cancel := context.WithTimeout(ctx, 5*time.Minute)
			defer cancel()
			geoMu.Lock()
			defer geoMu.Unlock()
			nm, err := geoDownload(c)
			if err == nil && (m == nil || nm.Month != m.Month) {
				_ = applyGeo(c, loadGeo())
			}
		}
		time.Sleep(30 * time.Second)
		tick()
		t := time.NewTicker(time.Hour)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-t.C:
				tick()
			}
		}
	}()
}

// rdns ters DNS adı (en çok 2 sn; yoksa "")
func rdns(ctx context.Context, a netip.Addr) string {
	c, cancel := context.WithTimeout(ctx, 2*time.Second)
	defer cancel()
	names, err := net.DefaultResolver.LookupAddr(c, a.String())
	if err != nil || len(names) == 0 {
		return ""
	}
	return strings.TrimSuffix(names[0], ".")
}

// ------------------------------------------------------------------ işlemler

func geoCounters(ctx context.Context) int64 {
	r, err := execx.Run(ctx, 20*time.Second, "/usr/sbin/nft", "list", "chain", "inet", "nonepanel_geo", "input")
	if err != nil {
		return 0
	}
	var n int64
	for _, m := range regexp.MustCompile(`counter packets (\d+)`).FindAllStringSubmatch(r.Stdout, -1) {
		v, _ := strconv.ParseInt(m[1], 10, 64)
		n += v
	}
	return n
}

func geoStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		IP string `json:"ip"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s := loadGeo()
	out := map[string]any{"settings": s, "meta": loadGeoMeta(), "last_error": geoLastErr, "ports": geoAdminPorts(ctx), "dropped": geoCounters(ctx)}
	if a, err := netip.ParseAddr(p.IP); err == nil {
		out["client_country"] = geoCountry(a)
		blk, _ := geoWouldBlock(s, a)
		out["client_blocked"] = blk
	}
	return out, nil
}

func geoSettingsSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		GeoSettings
		ClientIP string `json:"client_ip"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s := p.GeoSettings
	if s.Mode != "off" && s.Mode != "deny" && s.Mode != "allow" {
		return nil, Errf("invalid_params", "geçersiz mod")
	}
	if s.Scope != "admin" && s.Scope != "all" {
		return nil, Errf("invalid_params", "geçersiz kapsam")
	}
	seen := map[string]bool{}
	cs := []string{}
	for _, c := range s.Countries {
		c = strings.ToUpper(strings.TrimSpace(c))
		if !reCC.MatchString(c) || c == "ZZ" {
			return nil, Errf("invalid_params", "geçersiz ülke kodu: %s", c)
		}
		if !seen[c] {
			seen[c] = true
			cs = append(cs, c)
		}
	}
	sort.Strings(cs)
	s.Countries = cs
	if s.Mode != "off" && len(cs) == 0 {
		return nil, Errf("invalid_params", "en az bir ülke seçin")
	}
	s.Saved = true
	ctx, cancel := detached(rctx)
	defer cancel()
	geoMu.Lock()
	defer geoMu.Unlock()
	if s.Mode != "off" {
		if _, err := os.Stat(geoDB); err != nil {
			if _, err := geoDownload(ctx); err != nil {
				return nil, Errf("failed", "ülke veritabanı indirilemedi: %v", err)
			}
		}
		meta := loadGeoMeta()
		for _, c := range cs {
			if meta != nil && meta.Countries[c] == 0 {
				return nil, Errf("invalid_params", "veritabanında olmayan ülke: %s", c)
			}
		}
		if a, err := netip.ParseAddr(p.ClientIP); err == nil {
			if blk, cc := geoWouldBlock(s, a); blk {
				if cc == "" {
					cc = "?"
				}
				return nil, Errf("lockout", "şu an bağlı olduğunuz adres (%s, %s) bu ayarla engellenir; önce beyaz listeye ekleyin", a.Unmap(), cc)
			}
		}
	}
	if err := applyGeo(ctx, s); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	b, _ := json.MarshalIndent(s, "", "  ")
	if err := writeFileAtomic(geoCfgFile, b, 0o600); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return s, nil
}

func geoUpdateOp(rctx context.Context, raw json.RawMessage) (any, *Error) {
	ctx, cancel := detached(rctx)
	defer cancel()
	geoMu.Lock()
	defer geoMu.Unlock()
	old := loadGeoMeta()
	m, err := geoDownload(ctx)
	if err != nil {
		return nil, Errf("failed", "ülke veritabanı indirilemedi: %v", err)
	}
	if old == nil || old.Month != m.Month {
		if err := applyGeo(ctx, loadGeo()); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	}
	return m, nil
}

func geoLookupOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		IPs []string `json:"ips"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if len(p.IPs) > 1000 {
		return nil, Errf("invalid_params", "en fazla 1000 adres")
	}
	out := map[string]string{}
	for _, s := range p.IPs {
		pf, err := parseNet(s)
		if err != nil {
			continue
		}
		out[s] = geoCountry(pf.Addr())
	}
	return out, nil
}
