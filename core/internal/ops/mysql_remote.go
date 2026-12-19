package ops

// MySQL uzaktan erişim (karar #72): bir veritabanı kullanıcısına belirli IP/ağlardan bağlanma izni.
// Her izin için kullanıcının aynı parola özeti ve aynı yetkilerle <kullanıcı>@<kaynak> kopyası açılır,
// güvenlik duvarında yalnızca o kaynağa 3306 açılır. İlk izinle MariaDB tüm adreslerde dinlemeye başlar,
// son izin kaldırılınca yeniden yalnızca 127.0.0.1'de dinler. Yalnızca IPv4.

import (
	"context"
	"encoding/json"
	"fmt"
	"net/netip"
	"os"
	"regexp"
	"slices"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

var (
	mysqlRemoteFile = "/etc/nonepanel/mysql-remote.json"
	mysqlNetConf    = "/etc/my.cnf.d/nonepanel.cnf"
	remoteMu        sync.Mutex
	reRichRule      = regexp.MustCompile(`^rule family="ipv4" source address="([0-9./]+)" port port="3306" protocol="tcp" accept$`)
)

type RemoteRule struct {
	Account   string    `json:"account"`
	User      string    `json:"user"`
	Source    string    `json:"source"` // 203.0.113.7 ya da 203.0.113.0/24
	Host      string    `json:"host"`   // MariaDB host: 203.0.113.7 ya da 203.0.113.0/255.255.255.0
	Note      string    `json:"note,omitempty"`
	CreatedAt time.Time `json:"created_at"`
	// Anywhere: her yerden (host '%', 3306 tüm internete açık, IP başına bağlantı sınırı). Yalnızca root panel (karar #78)
	Anywhere bool       `json:"anywhere,omitempty"`
	Expires  *time.Time `json:"expires,omitempty"`
}

const anywhereSource = "0.0.0.0/0"

// remoteAnywhere herhangi bir "her yerden" izni var mı
func remoteAnywhere(rules []RemoteRule) bool {
	for _, r := range rules {
		if r.Anywhere {
			return true
		}
	}
	return false
}

func init() {
	register(Op{Name: "mysql.remote.list", ReadOnly: true, Run: mysqlRemoteList})
	register(Op{Name: "mysql.remote.add", Run: mysqlRemoteAdd})
	register(Op{Name: "mysql.remote.remove", Run: mysqlRemoteRemove})
}

func loadRemote() []RemoteRule {
	out := []RemoteRule{}
	if b, err := os.ReadFile(mysqlRemoteFile); err == nil {
		_ = json.Unmarshal(b, &out)
	}
	return out
}

func saveRemote(r []RemoteRule) error {
	b, _ := json.MarshalIndent(r, "", "  ")
	return writeFileAtomic(mysqlRemoteFile, b, 0o600)
}

// remoteSource kaynağı doğrular: tek IPv4 ya da /8–/32 ağ
func remoteSource(in string) (source, host string, err error) {
	in = strings.TrimSpace(in)
	if a, e := netip.ParseAddr(in); e == nil {
		in = a.String() + "/32"
	}
	pf, e := netip.ParsePrefix(in)
	if e != nil {
		return "", "", errf("geçersiz IP ya da ağ: %q", in)
	}
	pf = pf.Masked()
	a := pf.Addr()
	if !a.Is4() {
		return "", "", errf("uzaktan erişim şimdilik yalnızca IPv4 adresleriyle verilebilir")
	}
	if pf.Bits() < 8 {
		return "", "", errf("ağ çok geniş (en geniş /8); tüm internete açmak güvenli değil")
	}
	if a.IsLoopback() || a.IsUnspecified() || a.IsMulticast() {
		return "", "", errf("%s uzaktan erişim için kullanılamaz", in)
	}
	if pf.Bits() == 32 {
		return a.String(), a.String(), nil
	}
	m := uint32(0xffffffff) << (32 - pf.Bits())
	mask := fmt.Sprintf("%d.%d.%d.%d", m>>24, m>>16&255, m>>8&255, m&255)
	return pf.String(), a.String() + "/" + mask, nil
}

// copyUserTo kullanıcının localhost kaydını (parola özeti, bağlantı sınırı, veritabanı yetkileri) yeni host'a kopyalar
func copyUserTo(ctx context.Context, user, host string) error {
	out, err := sql(ctx, "SELECT plugin, authentication_string FROM mysql.user WHERE User="+sqlStr(user)+" AND Host='localhost'")
	if err != nil {
		return err
	}
	f := strings.Split(strings.TrimSpace(out), "\t")
	if strings.TrimSpace(out) == "" || len(f) < 2 {
		return errf("kullanıcı yok: %s", user)
	}
	plugin, hash := f[0], f[1]
	if !regexp.MustCompile(`^[a-z_0-9]+$`).MatchString(plugin) {
		return errf("desteklenmeyen kimlik doğrulama: %s", plugin)
	}
	var q strings.Builder
	fmt.Fprintf(&q, "CREATE USER %s@%s IDENTIFIED VIA %s USING %s WITH MAX_USER_CONNECTIONS %d;\n", sqlStr(user), sqlStr(host), plugin, sqlStr(hash), dbMaxUserConn)
	cols := []string{}
	for _, d := range dbPrivs {
		cols = append(cols, d.Col)
	}
	gout, err := sql(ctx, "SELECT Db, "+strings.Join(cols, ", ")+" FROM mysql.db WHERE User="+sqlStr(user)+" AND Host='localhost'")
	if err != nil {
		return err
	}
	for _, line := range strings.Split(strings.TrimSpace(gout), "\n") {
		g := strings.Split(line, "\t")
		if len(g) != len(cols)+1 {
			continue
		}
		have := []string{}
		for i, d := range dbPrivs {
			if g[i+1] == "Y" {
				have = append(have, d.SQL)
			}
		}
		if len(have) > 0 {
			fmt.Fprintf(&q, "GRANT %s ON %s.* TO %s@%s;\n", strings.Join(have, ", "), sqlIdent(strings.ReplaceAll(g[0], `\_`, "_")), sqlStr(user), sqlStr(host))
		}
	}
	if _, err := sql(ctx, q.String()); err != nil {
		_, _ = sql(ctx, "DROP USER IF EXISTS "+sqlStr(user)+"@"+sqlStr(host))
		if strings.Contains(err.Error(), "CREATE USER failed") {
			return errf("%s@%s zaten var", user, host)
		}
		return err
	}
	return nil
}

// applyRemoteNet güvenlik duvarını ve MariaDB'nin dinlediği adresi kurallara göre ayarlar
func applyRemoteNet(ctx context.Context, rules []RemoteRule) error {
	want := map[string]bool{}
	for _, r := range rules {
		if !r.Anywhere {
			want[r.Source] = true
		}
	}
	have := map[string]bool{}
	if r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/firewall-cmd", "--permanent", "--list-rich-rules"); err == nil {
		for _, l := range strings.Split(r.Stdout, "\n") {
			if m := reRichRule.FindStringSubmatch(strings.TrimSpace(l)); m != nil {
				have[m[1]] = true
			}
		}
	} else {
		return errf("güvenlik duvarı okunamadı: %v", err)
	}
	rule := func(src string) string {
		return fmt.Sprintf(`rule family="ipv4" source address="%s" port port="3306" protocol="tcp" accept`, src)
	}
	fw := func(args ...string) error {
		for _, perm := range []bool{true, false} {
			a := args
			if perm {
				a = append([]string{"--permanent"}, args...)
			}
			if err := run(ctx, "/usr/bin/firewall-cmd", a...); err != nil {
				return err
			}
		}
		return nil
	}
	for src := range want {
		if !have[src] {
			if err := fw("--add-rich-rule=" + rule(src)); err != nil {
				return errf("güvenlik duvarı kuralı eklenemedi: %v", err)
			}
		}
	}
	for src := range have {
		if !want[src] {
			if err := fw("--remove-rich-rule=" + rule(src)); err != nil {
				return errf("güvenlik duvarı kuralı kaldırılamadı: %v", err)
			}
		}
	}
	// "her yerden" izni: 3306 bölgede herkese açık (+ guard'da IP başına sınır)
	anyw := remoteAnywhere(rules)
	open := false
	if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/firewall-cmd", "--permanent", "--query-port=3306/tcp"); err == nil {
		open = strings.TrimSpace(r.Stdout) == "yes"
	}
	if anyw && !open {
		if err := fw("--add-port=3306/tcp"); err != nil {
			return errf("güvenlik duvarı kuralı eklenemedi: %v", err)
		}
	} else if !anyw && open {
		if err := fw("--remove-port=3306/tcp"); err != nil {
			return errf("güvenlik duvarı kuralı kaldırılamadı: %v", err)
		}
	}
	fwMu.Lock()
	_ = applyGuardDB(ctx, loadFw(), anyw)
	fwMu.Unlock()
	// MariaDB dinleme adresi
	bind := "127.0.0.1"
	if len(rules) > 0 {
		bind = "0.0.0.0"
	}
	b, err := os.ReadFile(mysqlNetConf)
	if err != nil {
		return err
	}
	lines := strings.Split(string(b), "\n")
	changed := false
	found := false
	for i, l := range lines {
		if strings.HasPrefix(strings.TrimSpace(l), "bind-address") {
			found = true
			if strings.TrimSpace(l) != "bind-address="+bind {
				lines[i] = "bind-address=" + bind
				changed = true
			}
		}
	}
	if !found {
		return errf("%s içinde bind-address yok", mysqlNetConf)
	}
	if !changed {
		return nil
	}
	if err := writeFileAtomic(mysqlNetConf, []byte(strings.Join(lines, "\n")), 0o644); err != nil {
		return err
	}
	if err := systemctl(ctx, "restart", "mariadb"); err != nil {
		_ = writeFileAtomic(mysqlNetConf, b, 0o644)
		_ = systemctl(ctx, "restart", "mariadb")
		return errf("MariaDB yeni dinleme adresiyle başlamadı, eski hale dönüldü: %v", err)
	}
	return nil
}

func mysqlRemoteList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	rules := loadRemote()
	if p.Username != "" {
		rules = slices.DeleteFunc(rules, func(r RemoteRule) bool { return r.Account != p.Username })
	}
	listening := ""
	if b, err := os.ReadFile(mysqlNetConf); err == nil {
		for _, l := range strings.Split(string(b), "\n") {
			if k, v, ok := strings.Cut(strings.TrimSpace(l), "="); ok && strings.TrimSpace(k) == "bind-address" {
				listening = strings.TrimSpace(v)
			}
		}
	}
	// kural sunucuda gerçekten var mı (MariaDB kullanıcısı)
	exists := map[string]bool{}
	if out, err := sql(ctx, "SELECT CONCAT(User,'@',Host) FROM mysql.user"); err == nil {
		for _, l := range strings.Fields(out) {
			exists[l] = true
		}
	}
	type item struct {
		RemoteRule
		Present bool `json:"present"`
	}
	out := []item{}
	for _, r := range rules {
		out = append(out, item{r, exists[r.User+"@"+r.Host]})
	}
	return map[string]any{"rules": out, "listening": listening}, nil
}

func mysqlRemoteAdd(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		User     string `json:"user"`
		Source   string `json:"source"`
		Note     string `json:"note"`
		Anywhere bool   `json:"anywhere"`
		Hours    int    `json:"hours"` // 0 = süresiz
		// müşteri paneli (karar #132): Max hesabın en fazla belirli IP/ağ izni (paket özelliği remote_db_ips), Customer en geniş /16
		Max      int  `json:"max"`
		Customer bool `json:"customer"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	user, e := fullName(p.Username, p.User)
	if e != nil {
		return nil, e
	}
	if e := ownAccount(p.Username); e != nil {
		return nil, e
	}
	if p.Hours < 0 || p.Hours > 24*365 {
		return nil, Errf("invalid_params", "geçersiz süre")
	}
	var src, host string
	if p.Anywhere {
		if strings.TrimSpace(p.Source) != "" {
			return nil, Errf("invalid_params", "her yerden izninde kaynak yazılmaz")
		}
		src, host = anywhereSource, "%"
	} else {
		var err error
		if src, host, err = remoteSource(p.Source); err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
	}
	if p.Customer {
		if p.Anywhere {
			return nil, Errf("forbidden", "her yerden izni yalnızca sunucu yöneticisi verebilir")
		}
		if pf, err := netip.ParsePrefix(src); err == nil && pf.Bits() < 16 {
			return nil, Errf("invalid_params", "ağ en fazla /16 olabilir (en çok 65.536 adres)")
		}
	}
	if len(p.Note) > 80 || strings.ContainsAny(p.Note, "\n\r") {
		return nil, Errf("invalid_params", "not en fazla 80 karakter, tek satır")
	}
	remoteMu.Lock()
	defer remoteMu.Unlock()
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 3*time.Minute)
	defer cancel()
	rules := loadRemote()
	for _, r := range rules {
		if r.User == user && r.Source == src {
			return nil, Errf("conflict", "%s için %s zaten izinli", user, src)
		}
	}
	if p.Max > 0 && !p.Anywhere {
		used := 0
		for _, r := range rules {
			if r.Account == p.Username && !r.Anywhere {
				used++
			}
		}
		if used >= p.Max {
			return nil, Errf("limit", "paketin en fazla %d uzaktan erişim izni veriyor; yenisini eklemek için birini kaldır", p.Max)
		}
	}
	if len(rules) >= 500 {
		return nil, Errf("limit", "en fazla 500 uzaktan erişim izni olabilir")
	}
	if err := copyUserTo(ctx, user, host); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	nrule := RemoteRule{Account: p.Username, User: user, Source: src, Host: host, Note: strings.TrimSpace(p.Note), CreatedAt: time.Now().UTC(), Anywhere: p.Anywhere}
	if p.Hours > 0 {
		t := nrule.CreatedAt.Add(time.Duration(p.Hours) * time.Hour)
		nrule.Expires = &t
	}
	nr := append(slices.Clone(rules), nrule)
	if err := applyRemoteNet(ctx, nr); err != nil {
		_, _ = sql(ctx, "DROP USER IF EXISTS "+sqlStr(user)+"@"+sqlStr(host))
		_ = applyRemoteNet(ctx, rules)
		return nil, Errf("failed", "%v", err)
	}
	if err := saveRemote(nr); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"user": user, "source": src, "host": host}, nil
}

func mysqlRemoteRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		User     string `json:"user"`
		Source   string `json:"source"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	user, e := fullName(p.Username, p.User)
	if e != nil {
		return nil, e
	}
	remoteMu.Lock()
	defer remoteMu.Unlock()
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 3*time.Minute)
	defer cancel()
	rules := loadRemote()
	i := slices.IndexFunc(rules, func(r RemoteRule) bool { return r.User == user && r.Source == strings.TrimSpace(p.Source) })
	if i < 0 {
		return nil, Errf("not_found", "uzaktan erişim izni bulunamadı")
	}
	r := rules[i]
	nr := slices.Delete(slices.Clone(rules), i, i+1)
	if _, err := sql(ctx, "DROP USER IF EXISTS "+sqlStr(r.User)+"@"+sqlStr(r.Host)); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	killRemoteSessions(ctx, r, nr)
	if err := saveRemote(nr); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	if err := applyRemoteNet(ctx, nr); err != nil {
		return nil, Errf("failed", "izin kaldırıldı ama ağ ayarı güncellenemedi: %v", err)
	}
	return map[string]any{"user": user, "source": r.Source, "removed": true}, nil
}

// forgetRemote kullanıcı ya da hesap silinince kurallarını kaldırır (MariaDB kullanıcısı ayrıca silinir)
func forgetRemote(ctx context.Context, match func(RemoteRule) bool) {
	remoteMu.Lock()
	defer remoteMu.Unlock()
	rules := loadRemote()
	nr := slices.DeleteFunc(slices.Clone(rules), match)
	if len(nr) == len(rules) {
		return
	}
	_ = saveRemote(nr)
	_ = applyRemoteNet(ctx, nr)
}

// userHosts kullanıcının tüm host kayıtları (localhost, 127.0.0.1 ve uzaktan erişim kopyaları)
func userHosts(ctx context.Context, user string) []string {
	out, err := sql(ctx, "SELECT Host FROM mysql.user WHERE User="+sqlStr(user))
	if err != nil || strings.TrimSpace(out) == "" {
		return slices.Clone(dbHosts)
	}
	hs := strings.Fields(out)
	sort.Strings(hs)
	return hs
}

// killRemoteSessions izni kaldırılan kaynaktan açık bağlantıları kapatır (DROP USER açık oturumu kesmez)
// (aynı kullanıcının başka bir izniyle hâlâ izinli adreslerden gelenler hariç)
func killRemoteSessions(ctx context.Context, r RemoteRule, remaining []RemoteRule) {
	toPrefix := func(src string) (netip.Prefix, bool) {
		if pf, err := netip.ParsePrefix(src); err == nil {
			return pf, true
		}
		if a, err := netip.ParseAddr(src); err == nil {
			return netip.PrefixFrom(a, 32), true
		}
		return netip.Prefix{}, false
	}
	pf, ok := toPrefix(r.Source)
	if !ok {
		return
	}
	var keep []netip.Prefix
	for _, o := range remaining {
		if o.User == r.User {
			if kp, ok := toPrefix(o.Source); ok {
				keep = append(keep, kp)
			}
		}
	}
	out, err := sql(ctx, "SELECT ID, HOST FROM information_schema.PROCESSLIST WHERE USER="+sqlStr(r.User))
	if err != nil {
		return
	}
	for _, l := range strings.Split(strings.TrimSpace(out), "\n") {
		id, host, ok := strings.Cut(l, "\t")
		if !ok {
			continue
		}
		if i := strings.LastIndex(host, ":"); i > 0 {
			host = host[:i]
		}
		a, err := netip.ParseAddr(strings.Trim(host, "[]"))
		if err != nil {
			continue
		}
		a = a.Unmap()
		if a.IsLoopback() || !pf.Contains(a) || slices.ContainsFunc(keep, func(k netip.Prefix) bool { return k.Contains(a) }) {
			continue
		}
		if n, err := strconv.Atoi(id); err == nil {
			_, _ = sql(ctx, fmt.Sprintf("KILL CONNECTION %d", n))
		}
	}
}

// remoteExpire süresi dolan uzaktan erişim izinlerini kaldırır (güvenlik duvarı temizleyicisinden)
func remoteExpire(ctx context.Context) {
	remoteMu.Lock()
	defer remoteMu.Unlock()
	rules := loadRemote()
	var nr []RemoteRule
	var gone []RemoteRule
	for _, r := range rules {
		if r.Expires != nil && time.Now().After(*r.Expires) {
			gone = append(gone, r)
			continue
		}
		nr = append(nr, r)
	}
	if len(gone) == 0 {
		return
	}
	for _, r := range gone {
		_, _ = sql(ctx, "DROP USER IF EXISTS "+sqlStr(r.User)+"@"+sqlStr(r.Host))
		killRemoteSessions(ctx, r, nr)
	}
	if nr == nil {
		nr = []RemoteRule{}
	}
	_ = saveRemote(nr)
	_ = applyRemoteNet(ctx, nr)
}
