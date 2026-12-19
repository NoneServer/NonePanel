package ops

// Ziyaretçi istatistikleri (karar #128). NoneCore hesapların nginx erişim günlüklerini (/var/log/nginx/vhosts/
// <hesap>.access.log, "np" biçimi: combined + $host) birkaç dakikada bir kaldığı yerden okur ve site başına günlük
// özetler üretir: istek, sayfa görüntüleme, tekil ziyaretçi (IP), bant genişliği, saatlik dağılım, durum kodları,
// sayfalar, 404'ler, yönlendirenler, ülkeler, tarayıcı, işletim sistemi, botlar. Özetler
// /var/lib/nonepanel/stats/<hesap>/<YYYY-MM>.json'da durur (13 ay); ham günlük logrotate ile 14 gün tutulur.
// Ziyaretçi IP'leri özetlerde saklanmaz: yalnızca günlük tekil sayım için 32 bitlik tuzlu özetleri durur.

import (
	"bufio"
	"context"
	"crypto/rand"
	"crypto/sha256"
	"encoding/binary"
	"encoding/json"
	"io"
	"net/netip"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"
)

const (
	statsDir      = "/var/lib/nonepanel/stats"
	statsLogDir   = "/var/log/nginx/vhosts"
	statsKeep     = 300 // bir listede tutulan en çok kayıt
	statsMaxIPs   = 200000
	statsMonths   = 13
	statsInterval = 5 * time.Minute
)

// StatDay bir sitenin bir günlük özeti
type StatDay struct {
	Hits     int64            `json:"hits"`
	Pages    int64            `json:"pages"`
	Bytes    int64            `json:"bytes"`
	Bots     int64            `json:"bot_hits"`
	Hours    [24]int64        `json:"hours"`
	Status   map[string]int64 `json:"status"`
	Paths    map[string]int64 `json:"paths"`
	NotFound map[string]int64 `json:"not_found"`
	Refs     map[string]int64 `json:"referrers"`
	Country  map[string]int64 `json:"countries"`
	Browser  map[string]int64 `json:"browsers"`
	OS       map[string]int64 `json:"os"`
	BotNames map[string]int64 `json:"bots"`
	IPs      []uint32         `json:"ips"` // tuzlu özet (yalnızca tekil sayım için)
	ipset    map[uint32]struct{}
}

type statMonth map[string]map[string]*StatDay // gün → site → özet

var (
	statsMu   sync.Mutex
	statsSalt []byte
	// combined + " $host": IP - kullanıcı [zaman] "istek" durum bayt "ref" "ua" ["xff"] host
	reStatLine = regexp.MustCompile(`^(\S+) \S+ \S+ \[([^\]]+)\] "([^"]*)" (\d{3}) (\d+|-) "([^"]*)" "([^"]*)"(?: "[^"]*")? (\S+)`)
	reStatBot  = regexp.MustCompile(`(?i)(bot|crawl|spider|slurp|curl|wget|python|go-http|java/|okhttp|httpclient|headless|scrapy|axios|libwww|feedfetcher|monitor|uptime|preview|facebookexternalhit|whatsapp|telegram)`)
	reStatName = regexp.MustCompile(`(?i)([a-z0-9._-]*(?:bot|crawler|spider|slurp))`)
	reStatic   = regexp.MustCompile(`(?i)\.(css|js|mjs|map|jpe?g|png|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot|mp4|webm|mp3|pdf|zip|txt|xml|json)$`)
)

func statsSaltBytes() []byte {
	if statsSalt != nil {
		return statsSalt
	}
	p := filepath.Join(statsDir, ".salt")
	if b, err := os.ReadFile(p); err == nil && len(b) == 32 {
		statsSalt = b
		return b
	}
	b := make([]byte, 32)
	_, _ = rand.Read(b)
	_ = os.MkdirAll(statsDir, 0o700)
	_ = os.WriteFile(p, b, 0o600)
	statsSalt = b
	return b
}

func newStatDay() *StatDay {
	return &StatDay{Status: map[string]int64{}, Paths: map[string]int64{}, NotFound: map[string]int64{}, Refs: map[string]int64{},
		Country: map[string]int64{}, Browser: map[string]int64{}, OS: map[string]int64{}, BotNames: map[string]int64{}, ipset: map[uint32]struct{}{}}
}

func (d *StatDay) fix() {
	for _, m := range []*map[string]int64{&d.Status, &d.Paths, &d.NotFound, &d.Refs, &d.Country, &d.Browser, &d.OS, &d.BotNames} {
		if *m == nil {
			*m = map[string]int64{}
		}
	}
	if d.ipset == nil {
		d.ipset = make(map[uint32]struct{}, len(d.IPs))
		for _, x := range d.IPs {
			d.ipset[x] = struct{}{}
		}
	}
}

func bump(m map[string]int64, k string, n int64) {
	if k == "" {
		return
	}
	m[k] += n
	if len(m) > statsKeep*3 {
		prune(m, statsKeep)
	}
}

// prune en büyük n kaydı tutar, kalanları "(diğer)" altında toplar
func prune(m map[string]int64, n int) {
	type kv struct {
		k string
		v int64
	}
	l := make([]kv, 0, len(m))
	for k, v := range m {
		l = append(l, kv{k, v})
	}
	sort.Slice(l, func(i, j int) bool { return l[i].v > l[j].v })
	var rest int64
	for i, x := range l {
		if i >= n {
			rest += x.v
			delete(m, x.k)
		}
	}
	if rest > 0 {
		m["(diğer)"] += rest
	}
}

func uaBrowser(ua string) string {
	switch {
	case strings.Contains(ua, "Edg/"):
		return "Edge"
	case strings.Contains(ua, "OPR/") || strings.Contains(ua, "Opera"):
		return "Opera"
	case strings.Contains(ua, "SamsungBrowser"):
		return "Samsung Internet"
	case strings.Contains(ua, "YaBrowser"):
		return "Yandex"
	case strings.Contains(ua, "Firefox/"):
		return "Firefox"
	case strings.Contains(ua, "Chrome/") || strings.Contains(ua, "CriOS/"):
		return "Chrome"
	case strings.Contains(ua, "Safari/"):
		return "Safari"
	case ua == "" || ua == "-":
		return "(bilinmiyor)"
	}
	return "(diğer)"
}

func uaOS(ua string) string {
	switch {
	case strings.Contains(ua, "Windows"):
		return "Windows"
	case strings.Contains(ua, "Android"):
		return "Android"
	case strings.Contains(ua, "iPhone") || strings.Contains(ua, "iPad") || strings.Contains(ua, "iOS"):
		return "iOS"
	case strings.Contains(ua, "Mac OS X") || strings.Contains(ua, "Macintosh"):
		return "macOS"
	case strings.Contains(ua, "CrOS"):
		return "ChromeOS"
	case strings.Contains(ua, "Linux"):
		return "Linux"
	case ua == "" || ua == "-":
		return "(bilinmiyor)"
	}
	return "(diğer)"
}

// statAdd bir günlük satırını özetlere işler; dönüş: satır tanındı mı
func statAdd(mon map[string]statMonth, line string) bool {
	m := reStatLine.FindStringSubmatch(line)
	if m == nil {
		return false
	}
	t, err := time.Parse("02/Jan/2006:15:04:05 -0700", m[2])
	if err != nil {
		return false
	}
	t = t.Local()
	host := strings.ToLower(strings.TrimPrefix(m[8], "www."))
	if host == "" || host == "-" || strings.ContainsAny(host, "/\\") || len(host) > 253 {
		return false
	}
	key := t.Format("2006-01")
	if mon[key] == nil {
		mon[key] = statMonth{}
	}
	day := t.Format("2006-01-02")
	if mon[key][day] == nil {
		mon[key][day] = map[string]*StatDay{}
	}
	d := mon[key][day][host]
	if d == nil {
		d = newStatDay()
		mon[key][day][host] = d
	}
	status, _ := strconv.Atoi(m[4])
	bytes, _ := strconv.ParseInt(m[5], 10, 64)
	ua := m[7]
	d.Hits++
	d.Bytes += bytes
	d.Hours[t.Hour()]++
	bump(d.Status, strconv.Itoa(status/100)+"xx", 1)
	path := ""
	if f := strings.Fields(m[3]); len(f) >= 2 {
		path = f[1]
		if i := strings.IndexAny(path, "?#"); i >= 0 {
			path = path[:i]
		}
		if len(path) > 200 {
			path = path[:200]
		}
	}
	if reStatBot.MatchString(ua) {
		d.Bots++
		name := "(diğer)"
		if n := reStatName.FindString(ua); n != "" {
			name = n
		}
		bump(d.BotNames, name, 1)
		return true
	}
	if status == 404 {
		bump(d.NotFound, path, 1)
	}
	if status >= 400 || reStatic.MatchString(path) {
		return true
	}
	// sayfa görüntüleme: bot olmayan, başarılı, statik olmayan istek
	d.Pages++
	bump(d.Paths, path, 1)
	ip := m[1]
	h := sha256.Sum256(append(statsSaltBytes(), ip...))
	k := binary.BigEndian.Uint32(h[:4])
	if _, ok := d.ipset[k]; !ok && len(d.ipset) < statsMaxIPs {
		d.ipset[k] = struct{}{}
		if a, err := netip.ParseAddr(ip); err == nil {
			cc := geoCountry(a.Unmap())
			if cc == "" {
				cc = "??"
			}
			bump(d.Country, cc, 1)
		}
		bump(d.Browser, uaBrowser(ua), 1)
		bump(d.OS, uaOS(ua), 1)
	}
	if r := m[6]; r != "" && r != "-" {
		if u, err := url.Parse(r); err == nil && u.Host != "" {
			rh := strings.ToLower(strings.TrimPrefix(u.Hostname(), "www."))
			if rh != host && !strings.HasSuffix(rh, "."+host) {
				bump(d.Refs, rh, 1)
			}
		}
	}
	return true
}

func statPath(user, month string) string { return filepath.Join(statsDir, user, month+".json") }

func statLoad(user, month string) statMonth {
	var m statMonth
	if b, err := os.ReadFile(statPath(user, month)); err == nil {
		_ = json.Unmarshal(b, &m)
	}
	if m == nil {
		m = statMonth{}
	}
	for _, hosts := range m {
		for _, d := range hosts {
			d.fix()
		}
	}
	return m
}

func statSave(user, month string, m statMonth) {
	for _, hosts := range m {
		for _, d := range hosts {
			d.IPs = d.IPs[:0]
			for k := range d.ipset {
				d.IPs = append(d.IPs, k)
			}
			for _, x := range []map[string]int64{d.Paths, d.NotFound, d.Refs, d.BotNames} {
				if len(x) > statsKeep {
					prune(x, statsKeep)
				}
			}
		}
	}
	b, err := json.Marshal(m)
	if err != nil {
		return
	}
	_ = os.MkdirAll(filepath.Dir(statPath(user, month)), 0o700)
	_ = writeFileAtomic(statPath(user, month), b, 0o600)
}

type statCursor struct {
	Inode  uint64 `json:"inode"`
	Offset int64  `json:"offset"`
}

func fileInode(p string) (uint64, int64, bool) {
	fi, err := os.Stat(p)
	if err != nil {
		return 0, 0, false
	}
	st, ok := fi.Sys().(*syscall.Stat_t)
	if !ok {
		return 0, 0, false
	}
	return st.Ino, fi.Size(), true
}

// statReadFrom dosyayı ofsetten okur; yalnızca tam satırları işler, yeni ofseti döndürür
func statReadFrom(p string, off int64, fn func(string)) int64 {
	f, err := os.Open(p)
	if err != nil {
		return off
	}
	defer f.Close()
	if _, err := f.Seek(off, io.SeekStart); err != nil {
		return off
	}
	r := bufio.NewReaderSize(f, 256<<10)
	for {
		line, err := r.ReadString('\n')
		if err != nil { // yarım satır: bir sonraki turda
			return off
		}
		off += int64(len(line))
		fn(strings.TrimRight(line, "\r\n"))
	}
}

// statsCollect tüm hesapların günlüklerindeki yeni satırları işler
func statsCollect() {
	statsMu.Lock()
	defer statsMu.Unlock()
	states, err := allStates()
	if err != nil {
		return
	}
	var cursors map[string]statCursor
	cp := filepath.Join(statsDir, "cursors.json")
	readJSON(cp, &cursors)
	if cursors == nil {
		cursors = map[string]statCursor{}
	}
	for _, s := range states {
		logf := filepath.Join(statsLogDir, s.Username+".access.log")
		ino, size, ok := fileInode(logf)
		if !ok {
			continue
		}
		cur, seen := cursors[s.Username]
		mon := map[string]statMonth{}
		loaded := map[string]bool{}
		add := func(line string) {
			if m := reStatLine.FindStringSubmatch(line); m != nil {
				if t, err := time.Parse("02/Jan/2006:15:04:05 -0700", m[2]); err == nil {
					k := t.Local().Format("2006-01")
					if !loaded[k] {
						loaded[k] = true
						mon[k] = statLoad(s.Username, k)
					}
				}
			}
			statAdd(mon, line)
		}
		switch {
		case !seen:
			// ilk kez: geçmişi saymadan dosyanın sonundan başla
			cur = statCursor{Inode: ino, Offset: size}
		case cur.Inode != ino:
			// günlük döndürülmüş: eski dosyanın (.1, delaycompress) kalanını bitir, yenisine baştan başla
			if oi, _, ok := fileInode(logf + ".1"); ok && oi == cur.Inode {
				statReadFrom(logf+".1", cur.Offset, add)
			}
			cur = statCursor{Inode: ino, Offset: statReadFrom(logf, 0, add)}
		case size < cur.Offset: // kırpılmış
			cur.Offset = statReadFrom(logf, 0, add)
		default:
			cur.Offset = statReadFrom(logf, cur.Offset, add)
		}
		cursors[s.Username] = cur
		for k, m := range mon {
			statSave(s.Username, k, m)
		}
	}
	_ = os.MkdirAll(statsDir, 0o700)
	_ = writeJSON(cp, cursors)
	statsPrune(states)
}

// statsPrune 13 aydan eski özetleri ve silinmiş hesapların klasörlerini kaldırır
func statsPrune(states []AccountState) {
	live := map[string]bool{}
	for _, s := range states {
		live[s.Username] = true
	}
	limit := time.Now().AddDate(0, -statsMonths, 0).Format("2006-01")
	ents, _ := os.ReadDir(statsDir)
	for _, e := range ents {
		if !e.IsDir() {
			continue
		}
		if !live[e.Name()] {
			_ = os.RemoveAll(filepath.Join(statsDir, e.Name()))
			continue
		}
		fs, _ := os.ReadDir(filepath.Join(statsDir, e.Name()))
		for _, f := range fs {
			if m := strings.TrimSuffix(f.Name(), ".json"); len(m) == 7 && m < limit {
				_ = os.Remove(filepath.Join(statsDir, e.Name(), f.Name()))
			}
		}
	}
}

// StartStats istatistik toplayıcısı
func StartStats(ctx context.Context) {
	ensureStatsConfig()
	go func() {
		for {
			select {
			case <-ctx.Done():
				return
			case <-time.After(statsInterval):
			}
			statsCollect()
		}
	}()
}

// ensureStatsConfig nginx "np" günlük biçimi ve vhost günlüklerinin döndürülmesi (eski kurulumlarda da)
func ensureStatsConfig() {
	const lf = "/etc/nginx/conf.d/01-nonepanel-log.conf"
	want := "# NonePanel (karar #128): site günlükleri — combined + site adı (ziyaretçi istatistikleri)\n" +
		"log_format np '$remote_addr - $remote_user [$time_local] \"$request\" $status $body_bytes_sent \"$http_referer\" \"$http_user_agent\" $host';\n"
	if b, _ := os.ReadFile(lf); string(b) != want {
		_ = writeFileAtomic(lf, []byte(want), 0o644)
	}
	const lr = "/etc/logrotate.d/nonepanel-vhosts"
	rot := `# NonePanel: site erişim ve hata günlükleri (karar #128)
/var/log/nginx/vhosts/*.log {
    daily
    rotate 14
    missingok
    notifempty
    compress
    delaycompress
    create 0600 nginx root
    sharedscripts
    postrotate
        /bin/kill -USR1 ` + "`cat /run/nginx.pid 2>/dev/null`" + ` 2>/dev/null || true
    endscript
}
`
	if b, _ := os.ReadFile(lr); string(b) != rot {
		_ = writeFileAtomic(lr, []byte(rot), 0o644)
	}
}

func init() {
	register(Op{Name: "stats.site", ReadOnly: true, Run: statsSite})
}

type statRow struct {
	Key   string `json:"key"`
	Count int64  `json:"count"`
}

func topRows(m map[string]int64, n int) []statRow {
	out := make([]statRow, 0, len(m))
	for k, v := range m {
		out = append(out, statRow{k, v})
	}
	sort.Slice(out, func(i, j int) bool {
		if out[i].Count != out[j].Count {
			return out[i].Count > out[j].Count
		}
		return out[i].Key < out[j].Key
	})
	if len(out) > n {
		out = out[:n]
	}
	return out
}

// statsSite bir hesabın sitesi (ya da tüm siteleri) için tarih aralığı özeti
func statsSite(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Host     string `json:"host"`
		Days     int    `json:"days"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	hosts := map[string]bool{}
	for _, st := range s.sites() {
		hosts[strings.TrimPrefix(st.Host, "www.")] = true
	}
	host := strings.ToLower(strings.TrimPrefix(p.Host, "www."))
	if host != "" && !hosts[host] {
		return nil, Errf("not_found", "%s bu hesapta yok", p.Host)
	}
	if p.Days < 1 || p.Days > 400 {
		return nil, Errf("invalid_params", "gün sayısı 1 ile 400 arasında olmalı")
	}
	statsCollect() // en güncel satırlar da girsin
	statsMu.Lock()
	defer statsMu.Unlock()
	end := time.Now()
	start := end.AddDate(0, 0, -(p.Days - 1))
	tot := newStatDay()
	type dayRow struct {
		Day      string `json:"day"`
		Hits     int64  `json:"hits"`
		Pages    int64  `json:"pages"`
		Visitors int    `json:"visitors"`
		Bytes    int64  `json:"bytes"`
	}
	days := []dayRow{}
	months := map[string]statMonth{}
	visitorsSum := 0
	for d := start; !d.After(end); d = d.AddDate(0, 0, 1) {
		k := d.Format("2006-01")
		if months[k] == nil {
			months[k] = statLoad(p.Username, k)
		}
		row := dayRow{Day: d.Format("2006-01-02")}
		uniq := map[uint32]struct{}{}
		for h, a := range months[k][row.Day] {
			if host != "" && h != host || (host == "" && !hosts[h]) {
				continue
			}
			row.Hits += a.Hits
			row.Pages += a.Pages
			row.Bytes += a.Bytes
			for x := range a.ipset {
				uniq[x] = struct{}{}
			}
			tot.Hits += a.Hits
			tot.Pages += a.Pages
			tot.Bytes += a.Bytes
			tot.Bots += a.Bots
			for i := range a.Hours {
				tot.Hours[i] += a.Hours[i]
			}
			for dst, src := range map[*map[string]int64]map[string]int64{&tot.Status: a.Status, &tot.Paths: a.Paths, &tot.NotFound: a.NotFound,
				&tot.Refs: a.Refs, &tot.Country: a.Country, &tot.Browser: a.Browser, &tot.OS: a.OS, &tot.BotNames: a.BotNames} {
				for kk, v := range src {
					(*dst)[kk] += v
				}
			}
		}
		row.Visitors = len(uniq)
		visitorsSum += row.Visitors
		days = append(days, row)
	}
	sites := make([]string, 0, len(hosts))
	for h := range hosts {
		sites = append(sites, h)
	}
	sort.Strings(sites)
	return map[string]any{
		"sites": sites, "host": host, "days": days,
		"totals": map[string]any{"hits": tot.Hits, "pages": tot.Pages, "bytes": tot.Bytes, "bot_hits": tot.Bots, "visitors": visitorsSum},
		"hours":  tot.Hours, "status": topRows(tot.Status, 10), "paths": topRows(tot.Paths, 50), "not_found": topRows(tot.NotFound, 30),
		"referrers": topRows(tot.Refs, 30), "countries": topRows(tot.Country, 30), "browsers": topRows(tot.Browser, 15), "os": topRows(tot.OS, 15),
		"bots": topRows(tot.BotNames, 20), "updated": time.Now().UTC().Format(time.RFC3339),
	}, nil
}
