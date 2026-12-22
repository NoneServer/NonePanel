package ops

// IP havuzu (karar #60). Sunucudaki IP adresleri bir havuzda tutulur: paylaşımlı (birçok hesap) ya da özel (tek hesap).
// Özel IP'li hesabın sitesi yalnızca o IP'de yayınlanır (nginx listen <ip>:80) ve hesabın dışarı giden bağlantıları
// o IP'den çıkar (nft snat). Ana IP (varsayılan rotanın kaynağı) havuzdan çıkarılamaz.
// Eklenen IP NetworkManager bağlantısına kalıcı yazılır ve çalışan sisteme `ip addr add` ile eklenir;
// mevcut adreslere dokunulmaz, bağlantı yeniden başlatılmaz (SSH kopmaz).

import (
	"context"
	"encoding/json"
	"errors"
	"fmt"
	"log"
	"net/netip"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

const ipPoolFile = "/etc/nonepanel/ips.json"

var reIface = regexp.MustCompile(`^[a-zA-Z0-9._-]{1,15}$`)

type PoolIP struct {
	Address string `json:"address"`
	Prefix  int    `json:"prefix"`
	Iface   string `json:"iface"`
	Type    string `json:"type"` // shared | dedicated
	Note    string `json:"note,omitempty"`
}

type IPInfo struct {
	PoolIP
	Family   int      `json:"family"`
	Main     bool     `json:"main"`
	Managed  bool     `json:"managed"` // havuzda
	Present  bool     `json:"present"` // sunucuda şu an tanımlı
	Accounts []string `json:"accounts"`
}

type sysAddr struct {
	Address string
	Prefix  int
	Iface   string
	Family  int
}

func init() {
	register(Op{Name: "ip.list", ReadOnly: true, Run: ipList})
	register(Op{Name: "ip.add", Run: ipAdd})
	register(Op{Name: "ip.remove", Run: ipRemove})
	register(Op{Name: "ip.set", Run: ipSet})
	register(Op{Name: "ip.assign", Run: ipAssign})
}

// ------------------------------------------------------------------ yardımcılar

func loadPool() ([]PoolIP, error) {
	b, err := os.ReadFile(ipPoolFile)
	if errors.Is(err, os.ErrNotExist) {
		return []PoolIP{}, nil
	}
	if err != nil {
		return nil, err
	}
	var p struct {
		IPs []PoolIP `json:"ips"`
	}
	if err := json.Unmarshal(b, &p); err != nil {
		return nil, errf("%s bozuk: %w", ipPoolFile, err)
	}
	return p.IPs, nil
}

func savePool(ips []PoolIP) error {
	sort.Slice(ips, func(i, j int) bool {
		a, _ := netip.ParseAddr(ips[i].Address)
		b, _ := netip.ParseAddr(ips[j].Address)
		return a.Less(b)
	})
	b, _ := json.MarshalIndent(map[string]any{"ips": ips}, "", "  ")
	return writeFileAtomic(ipPoolFile, append(b, '\n'), 0o600)
}

func systemAddrs(ctx context.Context) ([]sysAddr, error) {
	r, err := execx.Run(ctx, 10*time.Second, "/usr/sbin/ip", "-j", "addr", "show", "scope", "global")
	if err != nil || r.ExitCode != 0 {
		return nil, errf("ip addr okunamadı: %v %s", err, r.Stderr)
	}
	var links []struct {
		Ifname   string `json:"ifname"`
		AddrInfo []struct {
			Family    string `json:"family"`
			Local     string `json:"local"`
			Prefixlen int    `json:"prefixlen"`
			Temporary bool   `json:"temporary"`
			Dynamic   bool   `json:"dynamic"`
		} `json:"addr_info"`
	}
	if err := json.Unmarshal([]byte(r.Stdout), &links); err != nil {
		return nil, err
	}
	var out []sysAddr
	for _, l := range links {
		if l.Ifname == "lo" {
			continue
		}
		for _, a := range l.AddrInfo {
			if a.Temporary || a.Local == "" { // IPv6 gizlilik adresleri havuza girmez
				continue
			}
			f := 4
			if a.Family == "inet6" {
				f = 6
			}
			out = append(out, sysAddr{a.Local, a.Prefixlen, l.Ifname, f})
		}
	}
	return out, nil
}

// mainIPs varsayılan rotanın kaynak adresleri (v4, v6)
func mainIPs(ctx context.Context) map[string]bool {
	m := map[string]bool{}
	for _, dst := range []string{"1.1.1.1", "2606:4700:4700::1111"} {
		r, err := execx.Run(ctx, 5*time.Second, "/usr/sbin/ip", "-j", "route", "get", dst)
		if err != nil || r.ExitCode != 0 {
			continue
		}
		var rt []struct {
			Prefsrc string `json:"prefsrc"`
		}
		if json.Unmarshal([]byte(r.Stdout), &rt) == nil && len(rt) > 0 && rt[0].Prefsrc != "" {
			m[rt[0].Prefsrc] = true
		}
	}
	return m
}

func nmConnection(ctx context.Context, iface string) (string, error) {
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/nmcli", "-g", "GENERAL.CONNECTION", "device", "show", iface)
	if err != nil || r.ExitCode != 0 || strings.TrimSpace(r.Stdout) == "" {
		return "", errf("%s için NetworkManager bağlantısı bulunamadı", iface)
	}
	return strings.TrimSpace(r.Stdout), nil
}

func ipFamily(a netip.Addr) (string, int) {
	if a.Is4() {
		return "ipv4", 4
	}
	return "ipv6", 6
}

func parseAddr(s string) (netip.Addr, *Error) {
	a, err := netip.ParseAddr(strings.TrimSpace(s))
	if err != nil || a.Zone() != "" {
		return netip.Addr{}, Errf("invalid_params", "geçersiz IP adresi: %q", s)
	}
	a = a.Unmap()
	if a.IsLoopback() || a.IsMulticast() || a.IsUnspecified() || a.IsLinkLocalUnicast() {
		return netip.Addr{}, Errf("invalid_params", "%s havuza eklenemez (loopback, multicast ya da link-local)", a)
	}
	return a, nil
}

func ipAccounts(states []AccountState, addr string) []string {
	var out []string
	for _, s := range states {
		if s.IP == addr {
			out = append(out, s.Username)
		}
	}
	return out
}

// notReserved ağ geçidi, ağ adresi ve yayın adresi eklenemez
func notReserved(ctx context.Context, a netip.Addr, prefix int, iface string) *Error {
	r, err := execx.Run(ctx, 5*time.Second, "/usr/sbin/ip", "-j", "route", "show", "default", "dev", iface)
	if err == nil && r.ExitCode == 0 {
		var rt []struct {
			Gateway string `json:"gateway"`
		}
		if json.Unmarshal([]byte(r.Stdout), &rt) == nil {
			for _, x := range rt {
				if g, err := netip.ParseAddr(x.Gateway); err == nil && g == a {
					return Errf("conflict", "%s ağ geçidinin adresi; eklenemez", a)
				}
			}
		}
	}
	if a.Is4() && prefix <= 30 {
		pfx := netip.PrefixFrom(a, prefix).Masked()
		b := pfx.Addr().As4()
		hostBits := 32 - prefix
		v := uint32(b[0])<<24 | uint32(b[1])<<16 | uint32(b[2])<<8 | uint32(b[3])
		bc := v | (1<<hostBits - 1)
		bcast := netip.AddrFrom4([4]byte{byte(bc >> 24), byte(bc >> 16), byte(bc >> 8), byte(bc)})
		if a == pfx.Addr() || a == bcast {
			return Errf("invalid_params", "%s bu ağın ağ/yayın adresi; eklenemez", a)
		}
	}
	return nil
}

// ipAccountsMain ana IP'de, kendine IP atanmamış (paylaşımlı varsayılan) hesaplar da listelenir
func ipAccountsMain(states []AccountState, addr string, isMain bool) []string {
	out := ipAccounts(states, addr)
	if isMain {
		out = append(out, ipAccounts(states, "")...)
	}
	if out == nil {
		out = []string{}
	}
	sort.Strings(out)
	return out
}

// ------------------------------------------------------------------ ip.list

func ipList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	pool, err := loadPool()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	sys, err := systemAddrs(ctx)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	main := mainIPs(ctx)
	states, _ := allStates()
	seen := map[string]bool{}
	out := []IPInfo{}
	present := map[string]sysAddr{}
	for _, a := range sys {
		present[a.Address] = a
	}
	for _, ip := range pool {
		a, _ := netip.ParseAddr(ip.Address)
		_, f := ipFamily(a)
		_, ok := present[ip.Address]
		out = append(out, IPInfo{PoolIP: ip, Family: f, Main: main[ip.Address], Managed: true, Present: ok, Accounts: ipAccountsMain(states, ip.Address, main[ip.Address])})
		seen[ip.Address] = true
	}
	for _, a := range sys {
		if seen[a.Address] {
			continue
		}
		out = append(out, IPInfo{PoolIP: PoolIP{Address: a.Address, Prefix: a.Prefix, Iface: a.Iface, Type: "shared"}, Family: a.Family, Main: main[a.Address], Present: true, Accounts: ipAccountsMain(states, a.Address, main[a.Address])})
	}
	sort.SliceStable(out, func(i, j int) bool {
		if out[i].Main != out[j].Main {
			return out[i].Main
		}
		if out[i].Family != out[j].Family {
			return out[i].Family < out[j].Family
		}
		a, _ := netip.ParseAddr(out[i].Address)
		b, _ := netip.ParseAddr(out[j].Address)
		return a.Less(b)
	})
	// eklenebilecek arayüzler
	var ifaces []string
	if entries, err := os.ReadDir("/sys/class/net"); err == nil {
		for _, e := range entries {
			n := e.Name()
			if n == "lo" || strings.HasPrefix(n, "virbr") || strings.HasPrefix(n, "docker") || strings.HasPrefix(n, "veth") {
				continue
			}
			if _, err := os.Stat(filepath.Join("/sys/class/net", n, "device")); err == nil || strings.HasPrefix(n, "bond") || strings.HasPrefix(n, "br") {
				ifaces = append(ifaces, n)
			}
		}
	}
	return map[string]any{"ips": out, "interfaces": ifaces}, nil
}

// ------------------------------------------------------------------ ip.add

func ipAdd(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Address string `json:"address"`
		Prefix  int    `json:"prefix"`
		Iface   string `json:"iface"`
		Type    string `json:"type"`
		Note    string `json:"note"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	a, e := parseAddr(p.Address)
	if e != nil {
		return nil, e
	}
	fam, f := ipFamily(a)
	if p.Type == "" {
		p.Type = "shared"
	}
	if p.Type != "shared" && p.Type != "dedicated" {
		return nil, Errf("invalid_params", "type shared ya da dedicated olmalı")
	}
	if len([]rune(p.Note)) > 80 || strings.ContainsAny(p.Note, "\r\n") {
		return nil, Errf("invalid_params", "not en fazla 80 karakter, tek satır")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()

	pool, err := loadPool()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	for _, ip := range pool {
		if ip.Address == a.String() {
			return nil, Errf("conflict", "%s zaten havuzda", a)
		}
	}
	sys, err := systemAddrs(ctx)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	// Sunucuda zaten tanımlı adres: yalnızca havuza alınır (sistem ayarına dokunulmaz)
	for _, s := range sys {
		if s.Address == a.String() {
			pool = append(pool, PoolIP{Address: s.Address, Prefix: s.Prefix, Iface: s.Iface, Type: p.Type, Note: p.Note})
			if err := savePool(pool); err != nil {
				return nil, Errf("internal", "%v", err)
			}
			return map[string]any{"address": s.Address, "adopted": true}, nil
		}
	}

	if !reIface.MatchString(p.Iface) {
		return nil, Errf("invalid_params", "geçersiz arayüz")
	}
	if _, err := os.Stat(filepath.Join("/sys/class/net", p.Iface)); err != nil {
		return nil, Errf("invalid_params", "arayüz yok: %s", p.Iface)
	}
	maxP := 32
	if f == 6 {
		maxP = 128
	}
	if p.Prefix == 0 {
		p.Prefix = maxP
	}
	if p.Prefix < 8 || p.Prefix > maxP {
		return nil, Errf("invalid_params", "önek uzunluğu 8–%d olmalı", maxP)
	}
	if e := notReserved(ctx, a, p.Prefix, p.Iface); e != nil {
		return nil, e
	}
	// IPv4: ağda bu adresi kullanan başka cihaz var mı (çakışma IP'yi iki makinede de bozar)
	if f == 4 {
		// güvenli taraf: denetim yapılamazsa adres eklenmez (yanlışlıkla ağ geçidinin IP'sini almak ağı bozar)
		r, err := execx.Run(ctx, 10*time.Second, "/usr/sbin/arping", "-D", "-q", "-c", "2", "-w", "3", "-I", p.Iface, a.String())
		switch {
		case err != nil:
			return nil, Errf("failed", "çakışma denetimi yapılamadı: %v", err)
		case r.ExitCode == 1:
			return nil, Errf("conflict", "%s ağda başka bir cihaz tarafından kullanılıyor (ARP yanıtı geldi)", a)
		case r.ExitCode != 0:
			return nil, Errf("failed", "çakışma denetimi yapılamadı: %s", firstLine(r.Stderr))
		}
	}
	con, err := nmConnection(ctx, p.Iface)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	cidr := fmt.Sprintf("%s/%d", a, p.Prefix)
	// kalıcı: NM bağlantısına ekle (yeniden başlatmada gelsin)
	if err := run(ctx, "/usr/bin/nmcli", "connection", "modify", con, "+"+fam+".addresses", cidr); err != nil {
		return nil, Errf("failed", "NetworkManager: %v", err)
	}
	undoNM := func() { _ = run(ctx, "/usr/bin/nmcli", "connection", "modify", con, "-"+fam+".addresses", cidr) }
	// anında: çalışan arayüze ekle (bağlantı yeniden başlatılmaz)
	args := []string{"addr", "add", cidr, "dev", p.Iface, "noprefixroute"}
	if f == 6 {
		args = append(args, "nodad")
	}
	if err := run(ctx, "/usr/sbin/ip", args...); err != nil {
		undoNM()
		return nil, Errf("failed", "adres eklenemedi: %v", err)
	}
	pool = append(pool, PoolIP{Address: a.String(), Prefix: p.Prefix, Iface: p.Iface, Type: p.Type, Note: p.Note})
	if err := savePool(pool); err != nil {
		_ = run(ctx, "/usr/sbin/ip", "addr", "del", cidr, "dev", p.Iface)
		undoNM()
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"address": a.String(), "added": true, "connection": con}, nil
}

// ------------------------------------------------------------------ ip.remove

func ipRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Address string `json:"address"`
		Keep    bool   `json:"keep_on_system"` // yalnızca havuzdan çıkar, sunucudan silme
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	a, e := parseAddr(p.Address)
	if e != nil {
		return nil, e
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()

	pool, err := loadPool()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	idx := -1
	for i, ip := range pool {
		if ip.Address == a.String() {
			idx = i
		}
	}
	if idx < 0 {
		return nil, Errf("not_found", "%s havuzda değil", a)
	}
	if mainIPs(ctx)[a.String()] {
		return nil, Errf("conflict", "%s sunucunun ana IP'si; kaldırılamaz", a)
	}
	states, _ := allStates()
	if used := ipAccounts(states, a.String()); len(used) > 0 {
		return nil, Errf("conflict", "%s şu hesaplara atanmış: %s. Önce hesapları başka IP'ye taşı.", a, strings.Join(used, ", "))
	}
	ip := pool[idx]
	warn := []string{}
	if !p.Keep {
		fam, _ := ipFamily(a)
		cidr := fmt.Sprintf("%s/%d", a, ip.Prefix)
		if con, err := nmConnection(ctx, ip.Iface); err == nil {
			if err := run(ctx, "/usr/bin/nmcli", "connection", "modify", con, "-"+fam+".addresses", cidr); err != nil {
				warn = append(warn, "NetworkManager: "+err.Error())
			}
		}
		if err := run(ctx, "/usr/sbin/ip", "addr", "del", cidr, "dev", ip.Iface); err != nil {
			warn = append(warn, "ip addr del: "+err.Error())
		}
	}
	pool = append(pool[:idx], pool[idx+1:]...)
	if err := savePool(pool); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"address": a.String(), "removed": true, "warnings": warn}, nil
}

// ------------------------------------------------------------------ ip.set (tür / not)

func ipSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Address string  `json:"address"`
		Type    string  `json:"type"`
		Note    *string `json:"note"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	a, e := parseAddr(p.Address)
	if e != nil {
		return nil, e
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	pool, err := loadPool()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	idx := -1
	for i, ip := range pool {
		if ip.Address == a.String() {
			idx = i
		}
	}
	if idx < 0 {
		return nil, Errf("not_found", "%s havuzda değil", a)
	}
	if p.Note != nil {
		if len([]rune(*p.Note)) > 80 || strings.ContainsAny(*p.Note, "\r\n") {
			return nil, Errf("invalid_params", "not en fazla 80 karakter, tek satır")
		}
		pool[idx].Note = *p.Note
	}
	changed := []string{}
	if p.Type != "" && p.Type != pool[idx].Type {
		if p.Type != "shared" && p.Type != "dedicated" {
			return nil, Errf("invalid_params", "type shared ya da dedicated olmalı")
		}
		states, _ := allStates()
		used := ipAccounts(states, a.String())
		if p.Type == "dedicated" {
			if mainIPs(ctx)[a.String()] {
				return nil, Errf("conflict", "ana IP özel yapılamaz; diğer tüm siteler bu IP'de yayınlanıyor")
			}
			if len(used) > 1 {
				return nil, Errf("conflict", "%s birden fazla hesaba atanmış (%s); özel IP tek hesaba ait olmalı", a, strings.Join(used, ", "))
			}
		}
		pool[idx].Type = p.Type
		// atanmış hesapların vhost ve çıkış kuralları yeni türe göre üretilir
		for _, u := range used {
			s, e := loadState(u)
			if e != nil {
				continue
			}
			s.DedicatedIP = p.Type == "dedicated"
			if err := applyAccountIP(ctx, s); err != nil {
				return nil, Errf("failed", "%s: %v", u, err)
			}
			changed = append(changed, u)
		}
	}
	if err := savePool(pool); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"address": a.String(), "type": pool[idx].Type, "accounts_updated": changed}, nil
}

// ------------------------------------------------------------------ ip.assign

func ipAssign(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Address  string `json:"address"` // boş = ana (paylaşımlı) IP
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	newIP, dedicated := "", false
	if strings.TrimSpace(p.Address) != "" {
		a, e := parseAddr(p.Address)
		if e != nil {
			return nil, e
		}
		pool, err := loadPool()
		if err != nil {
			return nil, Errf("internal", "%v", err)
		}
		var ip *PoolIP
		for i := range pool {
			if pool[i].Address == a.String() {
				ip = &pool[i]
			}
		}
		if ip == nil {
			return nil, Errf("not_found", "%s havuzda değil; önce IP adresleri sayfasından ekle", a)
		}
		if mainIPs(ctx)[a.String()] {
			a = netip.Addr{} // ana IP = varsayılan
		} else {
			if ip.Type == "dedicated" {
				states, _ := allStates()
				for _, u := range ipAccounts(states, a.String()) {
					if u != s.Username {
						return nil, Errf("conflict", "%s özel IP ve %s hesabına atanmış", a, u)
					}
				}
				dedicated = true
			}
			newIP = a.String()
		}
	}
	old := s
	s.IP, s.DedicatedIP = newIP, dedicated
	if s.IP == old.IP && s.DedicatedIP == old.DedicatedIP {
		return map[string]any{"username": s.Username, "ip": s.IP, "dedicated": s.DedicatedIP, "changed": false}, nil
	}
	// geçiş süresi: DNS kayıtları yeni IP'ye çevrilir ama önbellekler eski adresi bir süre daha gösterir;
	// site o süre boyunca eski adreste de açılır (yalnızca yeni adres özel IP ise fark eder)
	until := time.Now().Add(ipGrace).UTC()
	s.OldIP, s.OldDedicated, s.OldIPUntil = old.IP, old.DedicatedIP, &until
	if s.OldIP == s.IP {
		s.OldIP, s.OldDedicated, s.OldIPUntil = "", false, nil
	}
	if err := applyAccountIP(ctx, s); err != nil {
		_ = applyAccountIP(ctx, old)
		return nil, Errf("failed", "%v", err)
	}
	// hesabın bu sunucudaki DNS bölgelerinde eski IP'yi gösteren A kayıtları yeni IP'ye çevrilir (#118)
	from, to := old.IP, s.IP
	if from == "" {
		from = primaryIP()
	}
	if to == "" {
		to = primaryIP()
	}
	dnsN := dnsRepoint(ctx, s.Username, from, to)
	return map[string]any{"username": s.Username, "ip": s.IP, "dedicated": s.DedicatedIP, "changed": true, "dns_updated": dnsN}, nil
}

const ipGrace = 2 * time.Hour

// StartIPGrace IP değişiminin geçiş süresi bitince eski adresteki dinlemeyi kaldırır.
func StartIPGrace(ctx context.Context) {
	go func() {
		t := time.NewTicker(5 * time.Minute)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
			states, err := allStates()
			if err != nil {
				continue
			}
			for _, st := range states {
				if st.OldIPUntil == nil || time.Now().Before(*st.OldIPUntil) {
					continue
				}
				func() {
					acctMu.Lock()
					defer acctMu.Unlock()
					s, e := loadState(st.Username)
					if e != nil || s.OldIPUntil == nil || time.Now().Before(*s.OldIPUntil) {
						return
					}
					s.OldIP, s.OldDedicated, s.OldIPUntil = "", false, nil
					if err := writeFileAtomic(filepath.Join(vhostDir, s.Username+".conf"), []byte(renderVhost(s)), 0o644); err != nil {
						return
					}
					if err := reloadNginx(ctx); err != nil {
						log.Printf("ip geçiş süresi %s: nginx: %v", s.Username, err)
						return
					}
					_ = saveState(s)
				}()
			}
		}
	}()
}

// applyAccountIP durumu kaydeder, vhost'u yazar, nginx'i yeniler ve çıkış (snat) kurallarını üretir.
// Hata olursa çağıran eski durumla tekrar çağırır.
func applyAccountIP(ctx context.Context, s AccountState) error {
	s.UpdatedAt = time.Now().UTC()
	vh := filepath.Join(vhostDir, s.Username+".conf")
	if err := writeFileAtomic(vh, []byte(renderVhost(s)), 0o644); err != nil {
		return err
	}
	if err := reloadNginx(ctx); err != nil {
		return err
	}
	if err := saveState(s); err != nil {
		return err
	}
	return applyNft(ctx, nil, "")
}
