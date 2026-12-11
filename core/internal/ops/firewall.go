package ops

// Güvenlik duvarı yönetimi (karar #76). firewalld kalır (kurulumun geri kalanı onu kullanıyor);
// NoneCore yalnızca kendi nesnelerini yönetir:
//   - kara liste  → ipset nonepanel-block(6), "drop" bölgesine kaynak olarak bağlı (her şey düşer)
//   - beyaz liste → ipset nonepanel-allow(6), "trusted" bölgesine bağlı (tüm portlar açık)
//   - portlar     → varsayılan bölgede port ya da kaynağa özel rich rule
//   - kaba kuvvet → /etc/nonepanel/nft/guard.nft: SSH portlarına IP başına yeni bağlantı sınırı
// Meta veri (not, eklenme, süre) /etc/nonepanel/firewall.json'da; süreli kara liste kayıtları
// her dakika temizlenir. Kilitlenme koruması: panel ve SSH portu kapatılamaz, yöneticinin o anki IP'si,
// sunucunun kendi adresleri ve beyaz listedeki ağlar kara listeye alınamaz.

import (
	"context"
	"encoding/json"
	"fmt"
	"net"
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
	fwFile    = "/etc/nonepanel/firewall.json"
	guardFile = "/etc/nonepanel/nft/guard.nft"
	fwMu      sync.Mutex
	fwBin     = "/usr/bin/firewall-cmd"
	rePort    = regexp.MustCompile(`^([0-9]{1,5})(?:-([0-9]{1,5}))?$`)
	rePanelLn = regexp.MustCompile(`(?m)^\s*listen\s+(?:\[::\]:)?([0-9]{2,5})\s+ssl`)
	fwMaxList = 5000
)

const (
	ipsBlock4 = "nonepanel-block"
	ipsBlock6 = "nonepanel-block6"
	ipsAllow4 = "nonepanel-allow"
	ipsAllow6 = "nonepanel-allow6"
)

type fwEntry struct {
	Net     string     `json:"net"`
	Note    string     `json:"note,omitempty"`
	Added   time.Time  `json:"added"`
	Expires *time.Time `json:"expires,omitempty"`
	Auto    bool       `json:"auto,omitempty"` // otomatik engelleme (karar #83)
}

type fwPort struct {
	Port   string    `json:"port"`
	Proto  string    `json:"proto"`
	Source string    `json:"source,omitempty"`
	Note   string    `json:"note,omitempty"`
	Added  time.Time `json:"added"`
}

type fwConfig struct {
	Block   []fwEntry `json:"block"`
	Allow   []fwEntry `json:"allow"`
	Ports   []fwPort  `json:"ports"`
	SSHRate int       `json:"ssh_rate"` // yeni SSH bağlantısı / dakika / IP; 0 = kapalı
	Set     bool      `json:"set"`      // dosya bir kez yazıldı mı (varsayılanı ayırt etmek için)
}

func init() {
	register(Op{Name: "fw.status", ReadOnly: true, Run: fwStatus})
	register(Op{Name: "fw.port.add", Run: fwPortAdd})
	register(Op{Name: "fw.port.remove", Run: fwPortRemove})
	register(Op{Name: "fw.block.add", Run: func(ctx context.Context, raw json.RawMessage) (any, *Error) { return fwListAdd(ctx, raw, true) }})
	register(Op{Name: "fw.block.remove", Run: func(ctx context.Context, raw json.RawMessage) (any, *Error) { return fwListRemove(ctx, raw, true) }})
	register(Op{Name: "fw.allow.add", Run: func(ctx context.Context, raw json.RawMessage) (any, *Error) { return fwListAdd(ctx, raw, false) }})
	register(Op{Name: "fw.allow.remove", Run: func(ctx context.Context, raw json.RawMessage) (any, *Error) { return fwListRemove(ctx, raw, false) }})
	register(Op{Name: "fw.guard.set", Run: fwGuardSet})
}

func loadFw() fwConfig {
	c := fwConfig{Block: []fwEntry{}, Allow: []fwEntry{}, Ports: []fwPort{}, SSHRate: 10}
	if b, err := os.ReadFile(fwFile); err == nil {
		_ = json.Unmarshal(b, &c)
	}
	if c.Block == nil {
		c.Block = []fwEntry{}
	}
	if c.Allow == nil {
		c.Allow = []fwEntry{}
	}
	if c.Ports == nil {
		c.Ports = []fwPort{}
	}
	return c
}

func saveFw(c fwConfig) error {
	c.Set = true
	b, _ := json.MarshalIndent(c, "", "  ")
	return writeFileAtomic(fwFile, b, 0o600)
}

// fwRun firewall-cmd'yi hem kalıcı hem çalışan yapılandırmada uygular (reload gerekmez, bağlantılar kopmaz)
func fwRun(ctx context.Context, args ...string) error {
	if err := run(ctx, fwBin, append([]string{"--permanent"}, args...)...); err != nil {
		return err
	}
	return run(ctx, fwBin, args...)
}

func fwActive(ctx context.Context) bool {
	r, err := execx.Run(ctx, 10*time.Second, fwBin, "--state")
	return err == nil && strings.TrimSpace(r.Stdout) == "running"
}

// fwEnsure ipset'leri ve bölge bağlarını kurar (bir kez; sonra hiçbir şey yapmaz)
func fwEnsure(ctx context.Context) error {
	r, err := execx.Run(ctx, 15*time.Second, fwBin, "--permanent", "--get-ipsets")
	if err != nil {
		return err
	}
	have := map[string]bool{}
	for _, n := range strings.Fields(r.Stdout) {
		have[n] = true
	}
	changed := false
	for _, s := range []struct{ name, fam, zone string }{
		{ipsBlock4, "inet", "drop"}, {ipsBlock6, "inet6", "drop"},
		{ipsAllow4, "inet", "trusted"}, {ipsAllow6, "inet6", "trusted"},
	} {
		if !have[s.name] {
			if err := run(ctx, fwBin, "--permanent", "--new-ipset="+s.name, "--type=hash:net",
				"--option=family="+s.fam, "--option=maxelem=65536"); err != nil {
				return err
			}
			changed = true
		}
		r, err := execx.Run(ctx, 15*time.Second, fwBin, "--permanent", "--zone="+s.zone, "--list-sources")
		if err != nil {
			return err
		}
		if !strings.Contains(" "+r.Stdout+" ", " ipset:"+s.name+" ") && !strings.Contains(r.Stdout, "ipset:"+s.name+"\n") {
			if err := run(ctx, fwBin, "--permanent", "--zone="+s.zone, "--add-source=ipset:"+s.name); err != nil {
				return err
			}
			changed = true
		}
	}
	if changed {
		return run(ctx, fwBin, "--reload")
	}
	return nil
}

// ------------------------------------------------------------------ doğrulama

// parseNet tek adres ya da ağ kabul eder, kanonik biçimini döner (1.2.3.4 → 1.2.3.4, 10.0.0.9/8 → 10.0.0.0/8)
func parseNet(s string) (netip.Prefix, error) {
	s = strings.TrimSpace(s)
	var p netip.Prefix
	if strings.Contains(s, "/") {
		x, err := netip.ParsePrefix(s)
		if err != nil {
			return p, errf("geçersiz IP ya da ağ: %s", s)
		}
		p = x.Masked()
	} else {
		a, err := netip.ParseAddr(s)
		if err != nil || a.Zone() != "" {
			return p, errf("geçersiz IP ya da ağ: %s", s)
		}
		p = netip.PrefixFrom(a.Unmap(), a.Unmap().BitLen())
	}
	if p.Addr().Zone() != "" {
		return p, errf("geçersiz IP ya da ağ: %s", s)
	}
	min := 8
	if p.Addr().Is6() {
		min = 32
	}
	if p.Bits() < min {
		return p, errf("%s çok geniş bir ağ (en geniş IPv4 /8, IPv6 /32)", s)
	}
	a := p.Addr()
	if a.IsLoopback() || a.IsUnspecified() || a.IsMulticast() {
		return p, errf("%s bu listeye eklenemez", s)
	}
	return p, nil
}

func netString(p netip.Prefix) string {
	if p.Bits() == p.Addr().BitLen() {
		return p.Addr().String()
	}
	return p.String()
}

func overlaps(a, b netip.Prefix) bool { return a.Overlaps(b) }

// ownAddrs sunucunun kendi adresleri (kara listeye alınamaz)
func ownAddrs() []netip.Addr {
	out := []netip.Addr{}
	addrs, _ := net.InterfaceAddrs()
	for _, a := range addrs {
		if ipn, ok := a.(*net.IPNet); ok {
			if x, ok := netip.AddrFromSlice(ipn.IP); ok {
				out = append(out, x.Unmap())
			}
		}
	}
	return out
}

func panelPort() int {
	b, _ := os.ReadFile("/etc/nginx/conf.d/nonepanel.conf")
	if m := rePanelLn.FindSubmatch(b); m != nil {
		n, _ := strconv.Atoi(string(m[1]))
		return n
	}
	return 4643
}

func parsePort(s string) (lo, hi int, err error) {
	m := rePort.FindStringSubmatch(strings.TrimSpace(s))
	if m == nil {
		return 0, 0, errf("geçersiz port: %s (ör. 8080 ya da 8000-8100)", s)
	}
	lo, _ = strconv.Atoi(m[1])
	hi = lo
	if m[2] != "" {
		hi, _ = strconv.Atoi(m[2])
	}
	if lo < 1 || hi > 65535 || hi < lo {
		return 0, 0, errf("geçersiz port: %s (ör. 8080 ya da 8000-8100)", s)
	}
	if hi-lo > 1000 {
		return 0, 0, errf("port aralığı en fazla 1000 port olabilir")
	}
	return lo, hi, nil
}

// protectedPorts kapatılması kilitlenmeye yol açacak portlar
// userPanelPort müşteri panelinin portu (karar #89); yoksa 0
func userPanelPort() int {
	b, err := os.ReadFile("/etc/nginx/conf.d/nonepanel-user.conf")
	if err != nil {
		return 0
	}
	if m := rePanelLn.FindSubmatch(b); m != nil {
		n, _ := strconv.Atoi(string(m[1]))
		return n
	}
	return 0
}

func protectedPorts(ctx context.Context) map[int]string {
	p := map[int]string{panelPort(): "panel"}
	if u := userPanelPort(); u > 0 {
		p[u] = "user_panel"
	}
	for _, n := range sshPorts(ctx) {
		p[n] = "ssh"
	}
	return p
}

func richRule(pt fwPort) string {
	fam := "ipv4"
	if pf, err := netip.ParsePrefix(pt.Source); err == nil && pf.Addr().Is6() {
		fam = "ipv6"
	} else if a, err := netip.ParseAddr(pt.Source); err == nil && a.Is6() {
		fam = "ipv6"
	}
	return fmt.Sprintf(`rule family="%s" source address="%s" port port="%s" protocol="%s" accept`, fam, pt.Source, pt.Port, pt.Proto)
}

// ------------------------------------------------------------------ durum

func fwStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	c := loadFw()
	out := map[string]any{"active": false, "block": c.Block, "allow": c.Allow, "ssh_rate": c.SSHRate,
		"panel_port": panelPort(), "ssh_ports": sshPorts(ctx), "ports": []any{}, "services": []string{}}
	if !fwActive(ctx) {
		return out, nil
	}
	out["active"] = true
	zone := "public"
	if r, err := execx.Run(ctx, 10*time.Second, fwBin, "--get-default-zone"); err == nil && strings.TrimSpace(r.Stdout) != "" {
		zone = strings.TrimSpace(r.Stdout)
	}
	out["zone"] = zone
	if r, err := execx.Run(ctx, 10*time.Second, fwBin, "--permanent", "--zone="+zone, "--list-services"); err == nil {
		out["services"] = strings.Fields(r.Stdout)
	}
	prot := protectedPorts(ctx)
	meta := map[string]fwPort{}
	for _, pt := range c.Ports {
		meta[pt.Port+"/"+pt.Proto+"|"+pt.Source] = pt
	}
	rows := []map[string]any{}
	if r, err := execx.Run(ctx, 10*time.Second, fwBin, "--permanent", "--zone="+zone, "--list-ports"); err == nil {
		for _, f := range strings.Fields(r.Stdout) {
			port, proto, _ := strings.Cut(f, "/")
			m := meta[f+"|"]
			lo, _, _ := parsePort(port)
			rows = append(rows, map[string]any{"port": port, "proto": proto, "source": "", "note": m.Note,
				"managed": !m.Added.IsZero(), "protected": prot[lo] != "" && proto == "tcp" && !strings.Contains(port, "-"), "role": prot[lo]})
		}
	}
	for _, pt := range c.Ports {
		if pt.Source != "" {
			rows = append(rows, map[string]any{"port": pt.Port, "proto": pt.Proto, "source": pt.Source, "note": pt.Note, "managed": true, "protected": false, "role": ""})
		}
	}
	sort.SliceStable(rows, func(i, j int) bool {
		a, _, _ := parsePort(rows[i]["port"].(string))
		b, _, _ := parsePort(rows[j]["port"].(string))
		return a < b
	})
	out["ports"] = rows
	return out, nil
}

// ------------------------------------------------------------------ portlar

func fwPortAdd(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Port   string `json:"port"`
		Proto  string `json:"proto"`
		Source string `json:"source"`
		Note   string `json:"note"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	lo, hi, err := parsePort(p.Port)
	if err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if p.Proto != "tcp" && p.Proto != "udp" {
		return nil, Errf("invalid_params", "protokol tcp ya da udp olmalı")
	}
	port := strconv.Itoa(lo)
	if hi != lo {
		port = fmt.Sprintf("%d-%d", lo, hi)
	}
	src := ""
	if strings.TrimSpace(p.Source) != "" {
		pf, err := parseNet(p.Source)
		if err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		src = netString(pf)
	}
	note := cleanNote(p.Note)
	ctx, cancel := detached(rctx)
	defer cancel()
	fwMu.Lock()
	defer fwMu.Unlock()
	if !fwActive(ctx) {
		return nil, Errf("failed", "güvenlik duvarı (firewalld) çalışmıyor")
	}
	c := loadFw()
	for _, x := range c.Ports {
		if x.Port == port && x.Proto == p.Proto && x.Source == src {
			return nil, Errf("exists", "bu port kuralı zaten var")
		}
	}
	pt := fwPort{Port: port, Proto: p.Proto, Source: src, Note: note, Added: time.Now().UTC()}
	if src == "" {
		if r, err := execx.Run(ctx, 10*time.Second, fwBin, "--permanent", "--query-port="+port+"/"+p.Proto); err == nil && strings.TrimSpace(r.Stdout) == "yes" {
			return nil, Errf("exists", "bu port zaten açık")
		}
		if err := fwRun(ctx, "--add-port="+port+"/"+p.Proto); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	} else if err := fwRun(ctx, "--add-rich-rule="+richRule(pt)); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	c.Ports = append(c.Ports, pt)
	if err := saveFw(c); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return pt, nil
}

func fwPortRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Port   string `json:"port"`
		Proto  string `json:"proto"`
		Source string `json:"source"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	lo, hi, err := parsePort(p.Port)
	if err != nil || (p.Proto != "tcp" && p.Proto != "udp") {
		return nil, Errf("invalid_params", "geçersiz port: %s (ör. 8080 ya da 8000-8100)", p.Port)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	fwMu.Lock()
	defer fwMu.Unlock()
	if p.Source == "" && p.Proto == "tcp" {
		prot := protectedPorts(ctx)
		for n := lo; n <= hi; n++ {
			if prot[n] == "panel" {
				return nil, Errf("protected", "%d panel portu; kapatılırsa panele erişilemez", n)
			}
			if prot[n] == "user_panel" {
				return nil, Errf("protected", "%d müşteri paneli portu; kapatılırsa müşteriler panele giremez", n)
			}
			if prot[n] == "ssh" {
				return nil, Errf("protected", "%d SSH portu; değiştirmek için SSH ayarlarını kullan", n)
			}
		}
	}
	c := loadFw()
	keep := c.Ports[:0]
	found := false
	for _, x := range c.Ports {
		if x.Port == p.Port && x.Proto == p.Proto && x.Source == p.Source {
			found = true
			continue
		}
		keep = append(keep, x)
	}
	if p.Source != "" {
		if !found {
			return nil, Errf("not_found", "port kuralı bulunamadı")
		}
		if err := fwRun(ctx, "--remove-rich-rule="+richRule(fwPort{Port: p.Port, Proto: p.Proto, Source: p.Source})); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	} else if err := fwRun(ctx, "--remove-port="+p.Port+"/"+p.Proto); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	c.Ports = keep
	if err := saveFw(c); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"removed": true}, nil
}

// ------------------------------------------------------------------ kara / beyaz liste

func cleanNote(s string) string {
	s = strings.Map(func(r rune) rune {
		if r < 32 {
			return ' '
		}
		return r
	}, strings.TrimSpace(s))
	if r := []rune(s); len(r) > 120 {
		s = string(r[:120])
	}
	return s
}

func ipsetFor(p netip.Prefix, block bool) string {
	switch {
	case block && p.Addr().Is4():
		return ipsBlock4
	case block:
		return ipsBlock6
	case p.Addr().Is4():
		return ipsAllow4
	default:
		return ipsAllow6
	}
}

func fwListAdd(rctx context.Context, raw json.RawMessage, block bool) (any, *Error) {
	var p struct {
		Entries  []string `json:"entries"`
		Note     string   `json:"note"`
		Hours    int      `json:"hours"`     // yalnızca kara liste; 0 = kalıcı
		ClientIP string   `json:"client_ip"` // yöneticinin o anki adresi (kendini engellemesin)
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if len(p.Entries) == 0 || len(p.Entries) > 500 {
		return nil, Errf("invalid_params", "1 ile 500 arasında adres gir")
	}
	if p.Hours < 0 || p.Hours > 24*365 || (!block && p.Hours != 0) {
		return nil, Errf("invalid_params", "geçersiz süre")
	}
	var client netip.Addr
	if p.ClientIP != "" {
		client, _ = netip.ParseAddr(p.ClientIP)
		client = client.Unmap()
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	fwMu.Lock()
	defer fwMu.Unlock()
	if !fwActive(ctx) {
		return nil, Errf("failed", "güvenlik duvarı (firewalld) çalışmıyor")
	}
	if err := fwEnsure(ctx); err != nil {
		return nil, Errf("failed", "güvenlik duvarı hazırlanamadı: %v", err)
	}
	c := loadFw()
	mine, other := &c.Allow, c.Block
	if block {
		mine, other = &c.Block, c.Allow
	}
	if len(*mine)+len(p.Entries) > fwMaxList {
		return nil, Errf("limit", "liste en fazla %d kayıt tutabilir", fwMaxList)
	}
	own := ownAddrs()
	seen := map[string]bool{}
	var add []netip.Prefix
	for _, raw := range p.Entries {
		if strings.TrimSpace(raw) == "" {
			continue
		}
		pf, err := parseNet(raw)
		if err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		s := netString(pf)
		if seen[s] {
			continue
		}
		seen[s] = true
		dup := false
		for _, x := range *mine {
			if x.Net == s {
				dup = true
			}
		}
		if dup {
			continue
		}
		for _, x := range other {
			if xp, err := parseNet(x.Net); err == nil && overlaps(xp, pf) {
				if block {
					return nil, Errf("conflict", "%s beyaz listedeki %s ile çakışıyor; önce oradan çıkar", s, x.Net)
				}
				return nil, Errf("conflict", "%s kara listedeki %s ile çakışıyor; önce oradan çıkar", s, x.Net)
			}
		}
		if block {
			if client.IsValid() && pf.Contains(client) {
				return nil, Errf("protected", "%s şu an panele bağlandığın adresi (%s) kapsıyor; kendini engelleyemezsin", s, client)
			}
			for _, a := range own {
				if pf.Contains(a) {
					return nil, Errf("protected", "%s sunucunun kendi adresini (%s) kapsıyor", s, a)
				}
			}
		}
		add = append(add, pf)
	}
	now := time.Now().UTC()
	var exp *time.Time
	if block && p.Hours > 0 {
		t := now.Add(time.Duration(p.Hours) * time.Hour)
		exp = &t
	}
	note := cleanNote(p.Note)
	done := []string{}
	for _, pf := range add {
		s := netString(pf)
		if err := fwRun(ctx, "--ipset="+ipsetFor(pf, block), "--add-entry="+pf.String()); err != nil {
			if !strings.Contains(err.Error(), "ALREADY_ENABLED") {
				_ = saveFwAppend(&c, mine, done, now, exp, note)
				return nil, Errf("failed", "%s eklenemedi: %v", s, err)
			}
		}
		done = append(done, s)
	}
	if err := saveFwAppend(&c, mine, done, now, exp, note); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = applyGuard(ctx, c)
	return map[string]any{"added": done}, nil
}

func saveFwAppend(c *fwConfig, list *[]fwEntry, nets []string, now time.Time, exp *time.Time, note string) error {
	for _, n := range nets {
		*list = append(*list, fwEntry{Net: n, Note: note, Added: now, Expires: exp})
	}
	return saveFw(*c)
}

func fwListRemove(rctx context.Context, raw json.RawMessage, block bool) (any, *Error) {
	var p struct {
		Net string `json:"net"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	pf, err := parseNet(p.Net)
	if err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	fwMu.Lock()
	defer fwMu.Unlock()
	c := loadFw()
	if e := fwRemoveLocked(ctx, &c, pf, block); e != nil {
		return nil, e
	}
	if err := saveFw(c); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = applyGuard(ctx, c)
	return map[string]any{"removed": netString(pf)}, nil
}

func fwRemoveLocked(ctx context.Context, c *fwConfig, pf netip.Prefix, block bool) *Error {
	list := &c.Allow
	if block {
		list = &c.Block
	}
	s := netString(pf)
	keep := []fwEntry{}
	found := false
	for _, x := range *list {
		if x.Net == s {
			found = true
			continue
		}
		keep = append(keep, x)
	}
	if !found {
		return Errf("not_found", "%s listede yok", s)
	}
	if err := fwRun(ctx, "--ipset="+ipsetFor(pf, block), "--remove-entry="+pf.String()); err != nil &&
		!strings.Contains(err.Error(), "NOT_ENABLED") {
		return Errf("failed", "%v", err)
	}
	*list = keep
	return nil
}

// fwExpire süresi dolan kara liste kayıtlarını kaldırır
func fwExpire(ctx context.Context) {
	fwMu.Lock()
	defer fwMu.Unlock()
	c := loadFw()
	changed := false
	for _, x := range append([]fwEntry{}, c.Block...) {
		if x.Expires != nil && time.Now().After(*x.Expires) {
			if pf, err := parseNet(x.Net); err == nil && fwRemoveLocked(ctx, &c, pf, true) == nil {
				changed = true
			}
		}
	}
	if changed {
		_ = saveFw(c)
		_ = applyGuard(ctx, c)
	}
}

// ------------------------------------------------------------------ kaba kuvvet sınırı (nftables)

func fwGuardSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		SSHRate int `json:"ssh_rate"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.SSHRate != 0 && (p.SSHRate < 3 || p.SSHRate > 120) {
		return nil, Errf("invalid_params", "sınır 3–120 arasında olmalı (0 = kapalı)")
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	fwMu.Lock()
	defer fwMu.Unlock()
	c := loadFw()
	c.SSHRate = p.SSHRate
	if err := applyGuard(ctx, c); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := saveFw(c); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"ssh_rate": c.SSHRate}, nil
}

// dbRate "her yerden" MySQL izni varken 3306'ya IP başına dakikada en fazla yeni bağlantı
// (uygulamalar bağlantı havuzu kullanmayabilir; parola denemelerini yavaşlatmaya yeter)
const dbRate = 120

func renderGuard(c fwConfig, ports []int, dbAny bool) string {
	split := func(list []fwEntry) (v4, v6 []string) {
		for _, x := range list {
			if pf, err := parseNet(x.Net); err == nil {
				if pf.Addr().Is4() {
					v4 = append(v4, pf.String())
				} else {
					v6 = append(v6, pf.String())
				}
			}
		}
		return
	}
	a4, a6 := split(c.Allow)
	b4, b6 := split(c.Block)
	set := func(name, typ string, el []string) string {
		if len(el) == 0 {
			return fmt.Sprintf("    set %s { type %s; flags interval; }\n", name, typ)
		}
		return fmt.Sprintf("    set %s { type %s; flags interval; auto-merge; elements = { %s } }\n", name, typ, strings.Join(el, ", "))
	}
	var b strings.Builder
	b.WriteString("# NonePanel tarafından üretildi — /etc/nonepanel/firewall.json'dan; elle düzenlemeyin\n")
	b.WriteString("destroy table inet nonepanel_guard\n")
	b.WriteString("table inet nonepanel_guard {\n")
	b.WriteString(set("allow4", "ipv4_addr", a4))
	b.WriteString(set("allow6", "ipv6_addr", a6))
	b.WriteString(set("block4", "ipv4_addr", b4))
	b.WriteString(set("block6", "ipv6_addr", b6))
	if c.SSHRate > 0 && len(ports) > 0 {
		ps := []string{}
		for _, p := range ports {
			ps = append(ps, strconv.Itoa(p))
		}
		fmt.Fprintf(&b, "    set sshports { type inet_service; elements = { %s } }\n", strings.Join(ps, ", "))
		b.WriteString("    set ssh_rate4 { type ipv4_addr; size 65535; flags dynamic, timeout; timeout 10m; }\n")
		b.WriteString("    set ssh_rate6 { type ipv6_addr; size 65535; flags dynamic, timeout; timeout 10m; }\n")
	}
	if dbAny {
		b.WriteString("    set db_rate4 { type ipv4_addr; size 65535; flags dynamic, timeout; timeout 10m; }\n")
	}
	b.WriteString("    chain input {\n        type filter hook input priority filter - 5; policy accept;\n")
	// kara liste burada da düşer: firewalld açık bağlantıları (established) bölgeye bakmadan kabul eder,
	// bu zincir ondan önce çalıştığı için engellenen adresin açık oturumları da hemen kesilir
	b.WriteString("        iif \"lo\" accept\n        ip saddr @block4 counter drop\n        ip6 saddr @block6 counter drop\n")
	// beyaz liste işaretlenir: ülke engelleme tablosu (geoip.go) işaretli paketlere dokunmaz
	fmt.Fprintf(&b, "        ip saddr @allow4 meta mark set meta mark | %[1]s accept\n        ip6 saddr @allow6 meta mark set meta mark | %[1]s accept\n", geoAllowMark)
	if c.SSHRate > 0 && len(ports) > 0 {
		burst := c.SSHRate
		if burst > 20 {
			burst = 20
		}
		fmt.Fprintf(&b, "        tcp dport @sshports ct state new update @ssh_rate4 { ip saddr limit rate over %d/minute burst %d packets } counter drop\n", c.SSHRate, burst)
		fmt.Fprintf(&b, "        tcp dport @sshports ct state new update @ssh_rate6 { ip6 saddr limit rate over %d/minute burst %d packets } counter drop\n", c.SSHRate, burst)
	}
	if dbAny {
		fmt.Fprintf(&b, "        tcp dport 3306 ct state new update @db_rate4 { ip saddr limit rate over %d/minute burst %d packets } counter drop\n", dbRate, dbRate/2)
	}
	b.WriteString("    }\n}\n")
	return b.String()
}

func applyGuard(ctx context.Context, c fwConfig) error {
	return applyGuardDB(ctx, c, remoteAnywhere(loadRemote()))
}

// applyGuardDB uzaktan erişim kuralları henüz kaydedilmeden (mysql_remote) çağrılabilsin diye dbAny dışarıdan
func applyGuardDB(ctx context.Context, c fwConfig, dbAny bool) error {
	if _, err := os.Stat("/etc/nonepanel/nft"); err != nil {
		return nil
	}
	if err := writeFileAtomic(guardFile, []byte(renderGuard(c, sshPorts(ctx), dbAny)), 0o600); err != nil {
		return err
	}
	return run(ctx, "/usr/sbin/nft", "-f", guardFile)
}

// StartFirewallJanitor açılışta koruma kurallarını yükler, bekleyen SSH değişikliğinin süresini denetler;
// sonra her dakika süresi dolan kara liste kayıtlarını ve SSH onay süresini kontrol eder.
func StartFirewallJanitor(ctx context.Context) {
	go func() {
		c0, cancel := context.WithTimeout(ctx, time.Minute)
		sshCheckPending(c0)
		fwMu.Lock()
		_ = applyGuard(c0, loadFw())
		fwMu.Unlock()
		cancel()
		t := time.NewTicker(30 * time.Second)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
			c, cancel := context.WithTimeout(ctx, time.Minute)
			sshCheckPending(c)
			if fwActive(c) {
				fwExpire(c)
			}
			remoteExpire(c)
			cancel()
		}
	}()
}
