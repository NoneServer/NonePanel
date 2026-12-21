package ops

// Otomatik IP engelleme (karar #83) — fail2ban / cPHulk karşılığı, NoneCore içinde.
// Kaynaklar: SSH/SFTP (journal: sshd, sshd-session) ve panel girişi (panel guard.report ile bildirir).
// Bir IP, kaynağın penceresi içinde sınırı aşan sayıda başarısız deneme yaparsa kara listeye süreli
// eklenir (karar #76 altyapısı: ipset + nonepanel_guard, açık bağlantılar da kesilir). Tekrar edenin
// süresi her seferinde iki katına çıkar (üst sınır ayarlı). Beyaz liste, sunucunun kendi adresleri ve
// loopback hiçbir zaman engellenmez.

import (
	"context"
	"encoding/json"
	"fmt"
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
	guardFileCfg    = "/etc/nonepanel/autoban.json"
	guardEventsFile = "/var/lib/nonepanel/autoban-events.json"
	guardStateFile  = "/var/lib/nonepanel/autoban-state.json"
	guardCursor     = "/var/lib/nonepanel/autoban-ssh.cursor"
	guardMu         sync.Mutex
	// OpenSSH 9.x: "Failed password for [invalid user ]X from IP port N ssh2", "Invalid user X from IP port N",
	// "maximum authentication attempts exceeded for X from IP port N ssh2 [preauth]"
	reSSHFail = regexp.MustCompile(`(?:Failed (?:password|keyboard-interactive/pam) for (?:invalid user )?(\S*) from|Invalid user (\S*) from|maximum authentication attempts exceeded for (?:invalid user )?(\S*) from) ([0-9a-fA-F:.]+) port`)
	hits      = map[string][]time.Time{} // kaynak|ip → deneme zamanları (bellekte; yeniden başlatmada sıfırlanır)
	// Dovecot 2.3: "imap-login: Disconnected: … (auth failed, 2 attempts in 4 secs): user=<x>, method=PLAIN, rip=1.2.3.4, …"
	reDoveFail = regexp.MustCompile(`(?:imap|pop3|managesieve|submission)-login: .*\(auth failed, (\d+) attempts? in \d+ secs?\): user=<([^>]*)>.*?\brip=([0-9a-fA-F:.]+)`)
	// Postfix: "warning: unknown[1.2.3.4]: SASL PLAIN authentication failed: …, sasl_username=x"
	rePfSASL = regexp.MustCompile(`warning: [^\[\s]*\[([0-9a-fA-F:.]+)\]: SASL \S+ authentication failed(?:.*sasl_username=(\S+))?`)
	// Pure-FTPd: "(?@1.2.3.4) [WARNING] Authentication failed for user [x]"
	reFtpFail = regexp.MustCompile(`\(\?@([0-9a-fA-F:.]+)\) \[WARNING\] Authentication failed for user \[([^\]]*)\]`)
	// Roundcube (syslog): "IMAP Error: Login failed for x against localhost from 1.2.3.4. …"
	reRcFail       = regexp.MustCompile(`Login failed for (\S+) (?:against \S+ )?from ([0-9a-fA-F:.]+)`)
	guardCursorSvc = "/var/lib/nonepanel/autoban-svc.cursor"
)

type AutobanRule struct {
	Max       int `json:"max"`        // pencere içinde en fazla başarısız deneme
	WindowMin int `json:"window_min"` // dakika
	BanMin    int `json:"ban_min"`    // ilk engel süresi (dakika)
}

type AutobanSettings struct {
	Enabled   bool                   `json:"enabled"`
	Rules     map[string]AutobanRule `json:"rules"`       // ssh, panel
	Escalate  bool                   `json:"escalate"`    // tekrar edende süre ikiye katlanır
	MaxBanMin int                    `json:"max_ban_min"` // üst sınır (dakika)
	Saved     bool                   `json:"saved"`
}

type AutobanEvent struct {
	At      time.Time `json:"at"`
	IP      string    `json:"ip"`
	Source  string    `json:"source"`
	Count   int       `json:"count"`
	BanMin  int       `json:"ban_min"`
	Users   []string  `json:"users,omitempty"`
	Repeat  int       `json:"repeat"`            // bu IP'nin kaçıncı engeli
	Skipped string    `json:"skipped,omitempty"` // engellenmedi: neden
	Country string    `json:"country,omitempty"` // ISO kodu (karar #85)
	Host    string    `json:"host,omitempty"`    // ters DNS adı
}

type autobanState struct {
	Offences map[string]int       `json:"offences"` // ip → engel sayısı
	Last     map[string]time.Time `json:"last"`     // ip → son engel
}

var autobanSources = map[string]string{"ssh": "SSH / SFTP", "panel": "Panel girişi", "mail": "E-posta (IMAP, POP3, SMTP)", "webmail": "Webmail", "ftp": "FTP"}

func init() {
	register(Op{Name: "autoban.status", ReadOnly: true, Run: autobanStatus})
	register(Op{Name: "autoban.settings.set", Run: autobanSettingsSet})
	register(Op{Name: "autoban.report", Run: autobanReport})
}

func loadAutoban() AutobanSettings {
	s := AutobanSettings{}
	if b, err := os.ReadFile(guardFileCfg); err == nil {
		_ = json.Unmarshal(b, &s)
	}
	if !s.Saved {
		s = AutobanSettings{Enabled: true, Escalate: true, MaxBanMin: 7 * 24 * 60, Rules: map[string]AutobanRule{}}
	}
	def := map[string]AutobanRule{"ssh": {Max: 5, WindowMin: 10, BanMin: 60}, "panel": {Max: 10, WindowMin: 15, BanMin: 60},
		// saldırı testi 2. tur (M2): e-posta, webmail ve FTP parola denemeleri de sayılır
		"mail": {Max: 10, WindowMin: 15, BanMin: 60}, "webmail": {Max: 10, WindowMin: 15, BanMin: 60}, "ftp": {Max: 5, WindowMin: 10, BanMin: 60}}
	if s.Rules == nil {
		s.Rules = map[string]AutobanRule{}
	}
	for k, v := range def {
		if _, ok := s.Rules[k]; !ok {
			s.Rules[k] = v
		}
	}
	if s.MaxBanMin == 0 {
		s.MaxBanMin = 7 * 24 * 60
	}
	return s
}

func loadAutobanState() autobanState {
	st := autobanState{Offences: map[string]int{}, Last: map[string]time.Time{}}
	if b, err := os.ReadFile(guardStateFile); err == nil {
		_ = json.Unmarshal(b, &st)
	}
	if st.Offences == nil {
		st.Offences = map[string]int{}
	}
	if st.Last == nil {
		st.Last = map[string]time.Time{}
	}
	// 30 günden eski suçlar unutulur
	for ip, t := range st.Last {
		if time.Since(t) > 30*24*time.Hour {
			delete(st.Last, ip)
			delete(st.Offences, ip)
		}
	}
	return st
}

func loadAutobanEvents() []AutobanEvent {
	ev := []AutobanEvent{}
	if b, err := os.ReadFile(guardEventsFile); err == nil {
		_ = json.Unmarshal(b, &ev)
	}
	return ev
}

func addAutobanEvent(e AutobanEvent) {
	ev := append(loadAutobanEvents(), e)
	if len(ev) > 500 {
		ev = ev[len(ev)-500:]
	}
	b, _ := json.MarshalIndent(ev, "", " ")
	_ = os.MkdirAll("/var/lib/nonepanel", 0o711)
	_ = writeFileAtomic(guardEventsFile, b, 0o600)
}

// exemptIP engellenmemesi gereken adres mi (loopback, sunucunun kendisi, beyaz liste)
func exemptIP(a netip.Addr) string {
	if a.IsLoopback() || a.IsUnspecified() || a.IsLinkLocalUnicast() {
		return "yerel adres"
	}
	for _, o := range ownAddrs() {
		if o == a {
			return "sunucunun kendi adresi"
		}
	}
	if cfEdge(a) {
		return "Cloudflare adresi"
	}
	for _, x := range loadFw().Allow {
		if pf, err := parseNet(x.Net); err == nil && pf.Contains(a) {
			return "beyaz listede"
		}
	}
	return ""
}

// recordFailure bir başarısız denemeyi sayar; sınır aşılırsa engeller. guardMu tutulurken çağrılır.
func recordFailure(ctx context.Context, src, ipStr, user string, at time.Time) {
	s := loadAutoban()
	if !s.Enabled {
		return
	}
	rule, ok := s.Rules[src]
	if !ok || rule.Max <= 0 {
		return
	}
	a, err := netip.ParseAddr(ipStr)
	if err != nil {
		return
	}
	a = a.Unmap()
	key := src + "|" + a.String()
	win := time.Duration(rule.WindowMin) * time.Minute
	list := hits[key][:0]
	for _, t := range hits[key] {
		if at.Sub(t) < win {
			list = append(list, t)
		}
	}
	list = append(list, at)
	hits[key] = list
	if user != "" {
		userNames[key] = appendUniq(userNames[key], user, 5)
	}
	if len(list) < rule.Max {
		return
	}
	delete(hits, key)
	users := userNames[key]
	delete(userNames, key)
	cc, host := geoCountry(a), ""
	if !a.IsLoopback() && !a.IsPrivate() {
		host = rdns(ctx, a)
	}
	if why := exemptIP(a); why != "" {
		addAutobanEvent(AutobanEvent{At: at.UTC(), IP: a.String(), Source: src, Count: len(list), Users: users, Skipped: why, Country: cc, Host: host})
		return
	}
	st := loadAutobanState()
	n := st.Offences[a.String()] + 1
	min := rule.BanMin
	if s.Escalate {
		for i := 1; i < n && min < s.MaxBanMin; i++ {
			min *= 2
		}
	}
	if min > s.MaxBanMin {
		min = s.MaxBanMin
	}
	note := fmt.Sprintf("otomatik: %s, %d başarısız deneme", src, len(list))
	if cc != "" {
		note += " · " + cc
	}
	if host != "" {
		note += " · " + host
	}
	note = cleanNote(note)
	if err := fwAutoBlock(ctx, a, min, note); err != nil {
		addAutobanEvent(AutobanEvent{At: at.UTC(), IP: a.String(), Source: src, Count: len(list), Users: users, Skipped: err.Error(), Country: cc, Host: host})
		return
	}
	st.Offences[a.String()] = n
	st.Last[a.String()] = time.Now().UTC()
	b, _ := json.MarshalIndent(st, "", " ")
	_ = writeFileAtomic(guardStateFile, b, 0o600)
	addAutobanEvent(AutobanEvent{At: at.UTC(), IP: a.String(), Source: src, Count: len(list), BanMin: min, Users: users, Repeat: n, Country: cc, Host: host})
}

var userNames = map[string][]string{} // kaynak|ip → denenen kullanıcı adları (en çok 5)

func appendUniq(l []string, v string, max int) []string {
	for _, x := range l {
		if x == v {
			return l
		}
	}
	if len(l) >= max {
		return l
	}
	return append(l, v)
}

// fwAutoBlock IP'yi kara listeye süreli ekler (zaten listedeyse süresini uzatır)
func fwAutoBlock(ctx context.Context, a netip.Addr, minutes int, note string) error {
	fwMu.Lock()
	defer fwMu.Unlock()
	if !fwActive(ctx) {
		return errf("güvenlik duvarı (firewalld) çalışmıyor")
	}
	if err := fwEnsure(ctx); err != nil {
		return err
	}
	c := loadFw()
	pf := netip.PrefixFrom(a, a.BitLen())
	s := netString(pf)
	exp := time.Now().UTC().Add(time.Duration(minutes) * time.Minute)
	for i, x := range c.Block {
		xp, err := parseNet(x.Net)
		if err != nil || !xp.Contains(a) {
			continue
		}
		// zaten engelli: kalıcıysa dokunma, süreliyse uzat
		if x.Expires != nil && x.Expires.Before(exp) && x.Net == s {
			c.Block[i].Expires = &exp
			return saveFw(c)
		}
		return nil
	}
	if err := fwRun(ctx, "--ipset="+ipsetFor(pf, true), "--add-entry="+pf.String()); err != nil && !strings.Contains(err.Error(), "ALREADY_ENABLED") {
		return err
	}
	c.Block = append(c.Block, fwEntry{Net: s, Note: note, Added: time.Now().UTC(), Expires: &exp, Auto: true})
	if err := saveFw(c); err != nil {
		return err
	}
	return applyGuard(ctx, c)
}

// journalSince birimlerin yeni kayıtlarını imleç dosyasıyla kaldığı yerden okur (ilk çalışmada son 2 dakika)
func journalSince(ctx context.Context, cursor string, ids ...string) string {
	base := []string{"-o", "short-unix", "--no-pager", "-q"}
	for _, id := range ids {
		base = append(base, "-t", id)
	}
	if _, err := os.Stat(cursor); err != nil {
		// ilk çalışma: yalnızca son 2 dakika; imleç (--since ile --cursor-file birlikte kullanılamaz) elle yazılır
		r, err := execx.Run(ctx, 20*time.Second, "/usr/bin/journalctl", append(base, "--since=-2min", "--show-cursor")...)
		if err != nil {
			return ""
		}
		out := r.Stdout
		cur := ""
		for _, l := range strings.Split(out, "\n") {
			if c, ok := strings.CutPrefix(strings.TrimSpace(l), "-- cursor: "); ok {
				cur = c
			}
		}
		if cur == "" { // son 2 dakikada kayıt yok: son kaydın imleci (sayılmaz)
			r2, err := execx.Run(ctx, 20*time.Second, "/usr/bin/journalctl", append(base, "-n", "1", "--show-cursor")...)
			if err != nil {
				return ""
			}
			for _, l := range strings.Split(r2.Stdout, "\n") {
				if c, ok := strings.CutPrefix(strings.TrimSpace(l), "-- cursor: "); ok {
					cur = c
				}
			}
			out = ""
		}
		if cur != "" {
			_ = writeFileAtomic(cursor, []byte(cur), 0o600)
		}
		return out
	}
	r, err := execx.Run(ctx, 20*time.Second, "/usr/bin/journalctl", append(base, "--cursor-file="+cursor)...)
	if err != nil {
		return ""
	}
	return r.Stdout
}

func lineTime(line string) time.Time {
	if f := strings.Fields(line); len(f) > 0 {
		var sec, frac int64
		if _, err := fmt.Sscanf(f[0], "%d.%d", &sec, &frac); err == nil && sec > 0 {
			return time.Unix(sec, 0)
		}
	}
	return time.Now()
}

// scanSSH journal'daki yeni sshd kayıtlarını okur
func scanSSH(ctx context.Context) {
	for _, line := range strings.Split(journalSince(ctx, guardCursor, "sshd", "sshd-session"), "\n") {
		if m := reSSHFail.FindStringSubmatch(line); m != nil {
			recordFailure(ctx, "ssh", m[4], m[1]+m[2]+m[3], lineTime(line))
		}
	}
}

// svcFailure bir e-posta / webmail / FTP kayıt satırından kaynak, IP, kullanıcı ve deneme sayısı çıkarır
func svcFailure(line string) (src, ip, user string, n int) {
	if m := reDoveFail.FindStringSubmatch(line); m != nil {
		k, err := strconv.Atoi(m[1])
		if err != nil || k < 1 {
			k = 1
		}
		return "mail", m[3], m[2], k
	}
	if m := rePfSASL.FindStringSubmatch(line); m != nil {
		return "mail", m[1], strings.TrimSuffix(m[2], ","), 1
	}
	if m := reFtpFail.FindStringSubmatch(line); m != nil {
		return "ftp", m[1], m[2], 1
	}
	if m := reRcFail.FindStringSubmatch(line); m != nil {
		return "webmail", strings.TrimSuffix(m[2], "."), m[1], 1
	}
	return "", "", "", 0
}

// scanServices e-posta (Dovecot, Postfix), webmail (Roundcube) ve FTP (Pure-FTPd) başarısız girişleri
func scanServices(ctx context.Context) {
	out := journalSince(ctx, guardCursorSvc, "dovecot", "postfix/smtpd", "postfix/submission/smtpd", "postfix/smtps/smtpd", "pure-ftpd", "roundcube")
	for _, line := range strings.Split(out, "\n") {
		src, ip, user, n := svcFailure(line)
		if src == "" {
			continue
		}
		// webmail kendi IMAP bağlantısını yerelden açar; o denemeler Roundcube kaydından sayılır
		if a, err := netip.ParseAddr(ip); err != nil || a.Unmap().IsLoopback() {
			continue
		}
		if n > 20 {
			n = 20
		}
		at := lineTime(line)
		for i := 0; i < n; i++ {
			recordFailure(ctx, src, ip, user, at)
		}
	}
}

// StartAutoban SSH, e-posta, webmail ve FTP kayıtlarını 15 saniyede bir tarar
func StartAutoban(ctx context.Context) {
	go func() {
		t := time.NewTicker(15 * time.Second)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
			if !loadAutoban().Enabled {
				continue
			}
			c, cancel := context.WithTimeout(ctx, 40*time.Second)
			guardMu.Lock()
			scanSSH(c)
			scanServices(c)
			guardMu.Unlock()
			cancel()
		}
	}()
}

// ------------------------------------------------------------------ işlemler

func autobanReport(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Source string `json:"source"` // panel
		IP     string `json:"ip"`
		User   string `json:"user"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Source != "panel" {
		return nil, Errf("invalid_params", "desteklenmeyen kaynak")
	}
	if _, err := netip.ParseAddr(p.IP); err != nil {
		return nil, Errf("invalid_params", "geçersiz IP: %s", p.IP)
	}
	user := p.User
	if len(user) > 80 {
		user = user[:80]
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	guardMu.Lock()
	defer guardMu.Unlock()
	recordFailure(ctx, p.Source, p.IP, cleanNote(user), time.Now())
	return map[string]any{"recorded": true}, nil
}

func autobanStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Since string `json:"since"` // RFC3339; boşsa tüm olaylar
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ev := loadAutobanEvents()
	if p.Since != "" {
		if t, err := time.Parse(time.RFC3339, p.Since); err == nil {
			f := ev[:0]
			for _, e := range ev {
				if e.At.After(t) {
					f = append(f, e)
				}
			}
			ev = f
		}
	}
	sort.SliceStable(ev, func(i, j int) bool { return ev[i].At.After(ev[j].At) })
	if len(ev) > 200 {
		ev = ev[:200]
	}
	active := 0
	for _, b := range loadFw().Block {
		if b.Auto && b.Expires != nil && time.Now().Before(*b.Expires) {
			active++
		}
	}
	guardMu.Lock()
	watching := len(hits)
	guardMu.Unlock()
	return map[string]any{"settings": loadAutoban(), "sources": autobanSources, "events": ev, "active": active, "watching": watching}, nil
}

func autobanSettingsSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p AutobanSettings
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	for k, r := range p.Rules {
		if _, ok := autobanSources[k]; !ok {
			return nil, Errf("invalid_params", "desteklenmeyen kaynak")
		}
		if r.Max < 2 || r.Max > 100 || r.WindowMin < 1 || r.WindowMin > 1440 || r.BanMin < 5 || r.BanMin > 525600 {
			return nil, Errf("invalid_params", "deneme sayısı 2–100, pencere 1–1440 dakika, engel süresi 5 dakika–1 yıl olmalı")
		}
	}
	if p.MaxBanMin < 5 || p.MaxBanMin > 525600 {
		return nil, Errf("invalid_params", "deneme sayısı 2–100, pencere 1–1440 dakika, engel süresi 5 dakika–1 yıl olmalı")
	}
	p.Saved = true
	guardMu.Lock()
	defer guardMu.Unlock()
	b, _ := json.MarshalIndent(p, "", "  ")
	if err := writeFileAtomic(guardFileCfg, b, 0o600); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return loadAutoban(), nil
}
