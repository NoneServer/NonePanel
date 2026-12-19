package ops

// Eski sunucudan taşıma (karar #122). İki kaynak:
//   - ssh:     eski sunucuya (CWP) geçici bir anahtarla root olarak bağlanılır. Root parolası panele hiç yazılmaz:
//              panel bir anahtar çifti üretir, yönetici açık anahtarı eski sunucunun authorized_keys'ine
//              "restrict,from=<bu sunucu>" ile ekler; taşıma bitince satır eski sunucudan, anahtar buradan silinir.
//   - archive: sunucuya yüklenmiş bir yedek dosyası (tar/tar.gz) ya da klasör. CWP, cPanel ve düz home/<kullanıcı>
//              arşivleri tanınır: public_html içeren klasör ana dizin, .sql/.sql.gz dosyaları veritabanı, <alan>.db
//              dosyaları DNS bölgesi, cron/<kullanıcı> zamanlanmış görevler.
// Hesap ve alan adlarını panel açar (müşteri kaydı da gerekir); veriyi (dosyalar, veritabanları, DNS kayıtları,
// zamanlanmış görevler) "nonecore migrate-run" sırayla, arka planda taşır.

import (
	"archive/tar"
	"bufio"
	"compress/bzip2"
	"compress/gzip"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"io/fs"
	"net"
	"os"
	"path"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

const migDir = "/var/lib/nonepanel/migrate"

var (
	reMigID    = regexp.MustCompile(`^m[0-9a-f]{12}$`)
	reMigHost  = regexp.MustCompile(`^[A-Za-z0-9]([A-Za-z0-9.-]{0,251}[A-Za-z0-9])?$`)
	reMigUser  = regexp.MustCompile(`^[a-z_][a-z0-9_.-]{0,31}$`)
	reMigDB    = regexp.MustCompile(`^[A-Za-z0-9_$-]{1,64}$`)
	reMigDBUsr = regexp.MustCompile(`^[A-Za-z0-9_.-]{1,80}$`)
	reMigHash  = regexp.MustCompile(`'(\*[0-9A-Fa-f]{40})'`)
	migMu      sync.Mutex
)

// MigMsg çevrilebilir ileti: biçim ve argümanlar ayrı saklanır, migrate.status isteyenin dilinde çevirir
type MigMsg struct {
	F string   `json:"f"`
	A []string `json:"a,omitempty"`
}

func mmsg(f string, a ...any) MigMsg {
	m := MigMsg{F: f}
	for _, x := range a {
		m.A = append(m.A, fmt.Sprint(x))
	}
	return m
}

// MigSrc taşınacak bir parçanın yeri: ssh'de uzak yol, klasörde dosya yolu, arşivde arşiv + üye
type MigSrc struct {
	File   string `json:"file,omitempty"`   // yerel dosya ya da klasör (archive kipi)
	Member string `json:"member,omitempty"` // arşiv içindeki yol ("" = File'ın kendisi)
	Remote string `json:"remote,omitempty"` // ssh kipi: uzak yol ya da ad
}

type MigDomain struct {
	Name    string `json:"name"`
	Kind    string `json:"kind"`              // main | addon | sub
	DocRoot string `json:"docroot,omitempty"` // ana dizine göre (ör. public_html/blog)
}

type MigDB struct {
	Name   string   `json:"name"`
	SizeMB float64  `json:"size_mb,omitempty"`
	Users  []string `json:"users,omitempty"` // kullanıcı@host
	Src    MigSrc   `json:"src"`
}

type MigAccount struct {
	Username string            `json:"username"`
	Domain   string            `json:"domain"`
	Email    string            `json:"email,omitempty"`
	Domains  []MigDomain       `json:"domains"`
	DBs      []MigDB           `json:"dbs"`
	DiskMB   int               `json:"disk_mb,omitempty"`
	Cron     int               `json:"cron"`
	Mail     []string          `json:"mail,omitempty"`
	MailBox  []MigMailBox      `json:"mail_boxes,omitempty"` // ssh: CWP postfix veritabanından (parola özeti, kota, klasör)
	MailAl   []MigMailAlias    `json:"mail_aliases,omitempty"`
	Home     MigSrc            `json:"home"`
	Strip    int               `json:"strip,omitempty"` // arşiv üyesinin önekindeki bileşen sayısı
	Dot      bool              `json:"dot,omitempty"`   // arşivdeki adlar "./" ile başlıyor
	Zones    map[string]MigSrc `json:"zones,omitempty"`
	CronSrc  *MigSrc           `json:"cron_src,omitempty"`
	Notes    []MigMsg          `json:"notes,omitempty"`
}

type MigStep struct {
	Key    string   `json:"key"`   // files | dbs | dns | cron | mail
	State  string   `json:"state"` // pending | running | done | warn | failed | skipped
	Detail []MigMsg `json:"detail,omitempty"`
}

type MigItem struct {
	Source   string    `json:"source"`
	Target   string    `json:"target"`
	What     MigWhat   `json:"what"`
	State    string    `json:"state"` // queued | running | done | failed
	Steps    []MigStep `json:"steps"`
	Created  []string  `json:"created,omitempty"` // açılan veritabanı kullanıcıları ve parolası bilinmeyenler için yeni parolalar
	Started  time.Time `json:"started,omitempty"`
	Finished time.Time `json:"finished,omitempty"`
}

type MigWhat struct {
	Files bool `json:"files"`
	DBs   bool `json:"dbs"`
	DNS   bool `json:"dns"`
	Cron  bool `json:"cron"`
	Mail  bool `json:"mail"`
}

type MigMailBox struct {
	Addr   string `json:"addr"`
	Hash   string `json:"hash"`
	QuotaB int64  `json:"quota_b"`
	Dir    string `json:"dir"` // eski sunucuda Maildir yolu
}

type MigMailAlias struct {
	Addr string   `json:"addr"`
	To   []string `json:"to"`
}

type MigSession struct {
	ID          string       `json:"id"`
	Mode        string       `json:"mode"` // ssh | archive
	Host        string       `json:"host,omitempty"`
	Port        int          `json:"port,omitempty"`
	FromIP      string       `json:"from_ip,omitempty"`
	PubKey      string       `json:"pubkey,omitempty"`
	Fingerprint string       `json:"fingerprint,omitempty"` // eski sunucunun ana bilgisayar anahtarı
	Path        string       `json:"path,omitempty"`
	SrcHost     string       `json:"src_host,omitempty"`
	SrcIPs      []string     `json:"src_ips,omitempty"`
	Panel       string       `json:"panel,omitempty"` // cwp | cpanel | generic
	Accounts    []MigAccount `json:"accounts,omitempty"`
	Items       []MigItem    `json:"items,omitempty"`
	Scanned     time.Time    `json:"scanned,omitempty"`
	Created     time.Time    `json:"created"`
	Closed      bool         `json:"closed,omitempty"`
	KeyRemoved  bool         `json:"key_removed,omitempty"`
	Notes       []MigMsg     `json:"notes,omitempty"`
}

func init() {
	register(Op{Name: "migrate.create", Run: migrateCreate})
	register(Op{Name: "migrate.scan", Run: migrateScan})
	register(Op{Name: "migrate.run", Run: migrateRunOp})
	register(Op{Name: "migrate.status", ReadOnly: true, Run: migrateStatus})
	register(Op{Name: "migrate.list", ReadOnly: true, Run: migrateList})
	register(Op{Name: "migrate.close", Run: migrateClose})
}

func migPath(id string, f ...string) string {
	return filepath.Join(append([]string{migDir, id}, f...)...)
}

func loadMig(id string) (*MigSession, *Error) {
	if !reMigID.MatchString(id) {
		return nil, Errf("invalid_params", "geçersiz taşıma kimliği")
	}
	var s MigSession
	if !readJSON(migPath(id, "session.json"), &s) {
		return nil, Errf("not_found", "taşıma bulunamadı")
	}
	return &s, nil
}

func saveMig(s *MigSession) error { return writeJSON(migPath(s.ID, "session.json"), s) }

// ---------------------------------------------------------------- oturum

func migrateCreate(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Mode     string `json:"mode"`
		Path     string `json:"path"`
		Restrict bool   `json:"restrict"` // açık anahtar yalnızca bu sunucunun IP'sinden kullanılabilsin
		FromIP   string `json:"from_ip"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s := &MigSession{ID: "m" + randHex(6), Mode: p.Mode, Created: time.Now().UTC()}
	switch p.Mode {
	case "ssh":
		if p.Restrict {
			ip := strings.TrimSpace(p.FromIP)
			if ip == "" {
				ip = primaryIP()
			}
			if net.ParseIP(ip) == nil {
				return nil, Errf("invalid_params", "geçersiz IP: %s", ip)
			}
			s.FromIP = ip
		}
	case "archive":
		ap, e := migCleanPath(p.Path)
		if e != nil {
			return nil, e
		}
		s.Path = ap
	default:
		return nil, Errf("invalid_params", "kip ssh ya da archive olmalı")
	}
	if err := os.MkdirAll(migPath(s.ID), 0o700); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = os.Chmod(migDir, 0o700)
	if s.Mode == "ssh" {
		r, err := execx.Run(ctx, 30*time.Second, "/usr/bin/ssh-keygen", "-q", "-t", "ed25519", "-N", "", "-C", "nonepanel-migrate-"+s.ID, "-f", migPath(s.ID, "key"))
		if err != nil || r.ExitCode != 0 {
			_ = os.RemoveAll(migPath(s.ID))
			return nil, Errf("failed", "anahtar üretilemedi: %s", firstLine(r.Stderr))
		}
		b, err := os.ReadFile(migPath(s.ID, "key.pub"))
		if err != nil {
			return nil, Errf("failed", "%v", err)
		}
		opts := "restrict"
		if s.FromIP != "" {
			opts += `,from="` + s.FromIP + `"`
		}
		s.PubKey = opts + " " + strings.TrimSpace(string(b))
	}
	if err := saveMig(s); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return migView(ctx, s), nil
}

// migCleanPath yedek dosyası/klasörü için yol: mutlak, var, sistem klasörlerinde değil
func migCleanPath(p string) (string, *Error) {
	p = filepath.Clean(strings.TrimSpace(p))
	if !filepath.IsAbs(p) {
		return "", Errf("invalid_params", "yol / ile başlamalı (ör. /backup/ali.tar.gz)")
	}
	for _, bad := range []string{"/proc", "/sys", "/dev", "/etc", "/run", "/boot", "/usr", "/var/lib/nonepanel/migrate"} {
		if p == bad || strings.HasPrefix(p, bad+"/") || p == "/" {
			return "", Errf("invalid_params", "bu klasör kullanılamaz: %s", p)
		}
	}
	fi, err := os.Stat(p)
	if err != nil {
		return "", Errf("not_found", "bulunamadı: %s", p)
	}
	if !fi.IsDir() && !fi.Mode().IsRegular() {
		return "", Errf("invalid_params", "dosya ya da klasör olmalı")
	}
	return p, nil
}

func migView(ctx context.Context, s *MigSession) map[string]any {
	tr := func(ms []MigMsg) []string {
		out := []string{}
		for _, m := range ms {
			a := make([]any, len(m.A))
			for i, x := range m.A {
				a[i] = x
			}
			out = append(out, T(ctx, m.F, a...))
		}
		return out
	}
	accts := []map[string]any{}
	for _, a := range s.Accounts {
		dbs := []map[string]any{}
		for _, d := range a.DBs {
			us := d.Users
			if us == nil {
				us = []string{}
			}
			dbs = append(dbs, map[string]any{"name": d.Name, "size_mb": d.SizeMB, "users": us})
		}
		zones := []string{}
		for z := range a.Zones {
			zones = append(zones, z)
		}
		sort.Strings(zones)
		if a.Domains == nil {
			a.Domains = []MigDomain{}
		}
		if a.Mail == nil {
			a.Mail = []string{}
		}
		accts = append(accts, map[string]any{"username": a.Username, "domain": a.Domain, "email": a.Email, "domains": a.Domains,
			"dbs": dbs, "disk_mb": a.DiskMB, "cron": a.Cron, "mail": a.Mail, "mail_movable": len(a.MailBox) > 0, "mail_aliases": len(a.MailAl), "zones": zones, "notes": tr(a.Notes), "has_home": a.Home.File != "" || a.Home.Remote != ""})
	}
	items := []map[string]any{}
	for _, it := range s.Items {
		steps := []map[string]any{}
		for _, st := range it.Steps {
			steps = append(steps, map[string]any{"key": st.Key, "state": st.State, "detail": tr(st.Detail)})
		}
		items = append(items, map[string]any{"source": it.Source, "target": it.Target, "state": it.State, "what": it.What, "steps": steps,
			"created": nz(it.Created), "started": it.Started, "finished": it.Finished})
	}
	running := false
	for _, it := range s.Items {
		if it.State == "queued" || it.State == "running" {
			running = true
		}
	}
	return map[string]any{"id": s.ID, "mode": s.Mode, "host": s.Host, "port": s.Port, "from_ip": s.FromIP, "pubkey": s.PubKey,
		"fingerprint": s.Fingerprint, "path": s.Path, "src_host": s.SrcHost, "src_ips": s.SrcIPs, "panel": s.Panel, "accounts": accts,
		"items": items, "scanned": s.Scanned, "created": s.Created, "closed": s.Closed, "key_removed": s.KeyRemoved,
		"notes": tr(s.Notes), "running": running}
}

func migrateStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID string `json:"id"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s, e := loadMig(p.ID)
	if e != nil {
		return nil, e
	}
	return migView(ctx, s), nil
}

func migrateList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ents, _ := os.ReadDir(migDir)
	out := []map[string]any{}
	for _, d := range ents {
		s, e := loadMig(d.Name())
		if e != nil {
			continue
		}
		done, failed := 0, 0
		for _, it := range s.Items {
			switch it.State {
			case "done":
				done++
			case "failed":
				failed++
			}
		}
		out = append(out, map[string]any{"id": s.ID, "mode": s.Mode, "host": s.Host, "path": s.Path, "created": s.Created,
			"closed": s.Closed, "accounts": len(s.Accounts), "items": len(s.Items), "done": done, "failed": failed})
	}
	sort.Slice(out, func(i, j int) bool { return out[i]["created"].(time.Time).After(out[j]["created"].(time.Time)) })
	return map[string]any{"sessions": out}, nil
}

// ---------------------------------------------------------------- SSH

func migSSHArgs(s *MigSession) []string {
	return []string{"-i", migPath(s.ID, "key"), "-p", strconv.Itoa(s.Port), "-o", "BatchMode=yes", "-o", "IdentitiesOnly=yes",
		"-o", "StrictHostKeyChecking=accept-new", "-o", "UserKnownHostsFile=" + migPath(s.ID, "known_hosts"),
		"-o", "ConnectTimeout=15", "-o", "ServerAliveInterval=30", "-o", "ServerAliveCountMax=6", "-o", "LogLevel=ERROR",
		"-o", "GlobalKnownHostsFile=/dev/null", "root@" + s.Host}
}

// migSSH uzak sunucuda bir komut çalıştırır (komut sabit betik ya da doğrulanmış adlarla kurulur)
func migSSH(ctx context.Context, s *MigSession, timeout time.Duration, cmd string) (execx.Result, error) {
	return execx.Run(ctx, timeout, "/usr/bin/ssh", append(migSSHArgs(s), "--", cmd)...)
}

// shq tek tırnaklı kabuk dizgisi
func shq(v string) string { return "'" + strings.ReplaceAll(v, "'", `'\''`) + "'" }

// migDiscover uzak sunucuda çalışan keşif betiği: yalnızca okur
const migDiscover = `export LC_ALL=C
echo '#HOST'; hostname -f 2>/dev/null || hostname
echo '#IPS'; hostname -I 2>/dev/null
echo '#CWPUSER'; mysql -B root_cwp -e 'SELECT * FROM user' 2>/dev/null
echo '#CWPDOM'; mysql -B root_cwp -e 'SELECT * FROM domains' 2>/dev/null
echo '#CWPSUB'; mysql -B root_cwp -e 'SELECT * FROM subdomains' 2>/dev/null
echo '#HOMES'; getent passwd | awk -F: '$3>=1000 && $3<60000 && $6 ~ /^\/home\// {print $1"\t"$6}'
echo '#DBSIZE'; mysql -N -B -e 'SELECT table_schema, ROUND(SUM(data_length+index_length)/1048576,1) FROM information_schema.tables GROUP BY table_schema' 2>/dev/null
echo '#DBS'; mysql -N -B -e 'SELECT schema_name FROM information_schema.schemata' 2>/dev/null
echo '#GRANTS'; mysql -N -B -e 'SELECT Db,User,Host FROM mysql.db' 2>/dev/null
echo '#CRON'; for f in /var/spool/cron/*; do [ -f "$f" ] && printf '%s\t%s\n' "$(basename "$f")" "$(grep -cvE '^[[:space:]]*(#|$|[A-Za-z_]+=)' "$f")"; done
echo '#MAIL'; mysql -N -B postfix -e 'SELECT username, password, quota, maildir FROM mailbox' 2>/dev/null
echo '#MAILALIAS'; mysql -N -B postfix -e 'SELECT address, goto FROM alias WHERE address <> goto' 2>/dev/null
echo '#ZONES'; ls -1 /var/named/ 2>/dev/null | grep -E '\.db$'
echo '#DU'; for h in /home/*/; do timeout 20 du -sm "$h" 2>/dev/null; done
echo '#END'`

func migrateScan(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID   string `json:"id"`
		Host string `json:"host"`
		Port int    `json:"port"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	migMu.Lock()
	defer migMu.Unlock()
	s, e := loadMig(p.ID)
	if e != nil {
		return nil, e
	}
	if s.Closed {
		return nil, Errf("closed", "bu taşıma kapatıldı; yenisini başlat")
	}
	for _, it := range s.Items {
		if it.State == "queued" || it.State == "running" {
			return nil, Errf("busy", "taşıma sürerken yeniden taranamaz")
		}
	}
	s.Notes = nil
	switch s.Mode {
	case "ssh":
		host := strings.TrimSpace(p.Host)
		if !reMigHost.MatchString(host) || strings.HasPrefix(host, "-") {
			return nil, Errf("invalid_params", "geçersiz sunucu adresi")
		}
		if p.Port == 0 {
			p.Port = 22
		}
		if p.Port < 1 || p.Port > 65535 {
			return nil, Errf("invalid_params", "geçersiz port")
		}
		if s.Host != host || s.Port != p.Port {
			_ = os.Remove(migPath(s.ID, "known_hosts")) // başka sunucu: anahtarı yeniden öğren
		}
		s.Host, s.Port = host, p.Port
		if e := migScanSSH(ctx, s); e != nil {
			_ = saveMig(s)
			return nil, e
		}
	case "archive":
		if e := migScanArchive(ctx, s); e != nil {
			return nil, e
		}
	}
	s.Scanned = time.Now().UTC()
	if err := saveMig(s); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return migView(ctx, s), nil
}

func migScanSSH(ctx context.Context, s *MigSession) *Error {
	r, err := migSSH(ctx, s, 3*time.Minute, migDiscover)
	if err != nil {
		return Errf("failed", "bağlanılamadı: %v", err)
	}
	if r.ExitCode == 255 || !strings.Contains(r.Stdout, "#END") {
		m := firstLine(r.Stderr)
		hint := ""
		switch {
		case strings.Contains(m, "Permission denied"):
			hint = T(ctx, "açık anahtar eski sunucunun /root/.ssh/authorized_keys dosyasına eklenmemiş ya da IP kısıtı (from=) bu sunucunun çıkış adresiyle uyuşmuyor")
		case strings.Contains(m, "Connection refused"), strings.Contains(m, "timed out"), strings.Contains(m, "No route"):
			hint = T(ctx, "adres ya da port yanlış, ya da eski sunucunun güvenlik duvarı bu sunucuyu engelliyor")
		case strings.Contains(m, "Host key verification failed"), strings.Contains(m, "REMOTE HOST IDENTIFICATION"):
			hint = T(ctx, "eski sunucunun anahtarı ilk bağlantıdan bu yana değişti; taşımayı kapatıp yeniden başlat")
		}
		if hint != "" {
			return Errf("connect_failed", "bağlanılamadı: %s (%s)", m, hint)
		}
		return Errf("connect_failed", "bağlanılamadı: %s", m)
	}
	// ana bilgisayar anahtarının parmak izi (yönetici eski sunucuda karşılaştırabilir)
	if kr, err := execx.Run(ctx, 10*time.Second, "/usr/bin/ssh-keygen", "-l", "-f", migPath(s.ID, "known_hosts")); err == nil && kr.ExitCode == 0 {
		if f := strings.Fields(firstLine(kr.Stdout)); len(f) >= 2 {
			s.Fingerprint = f[1]
		}
	}
	sec := migSections(r.Stdout)
	s.SrcHost = strings.TrimSpace(strings.Join(sec["HOST"], ""))
	s.SrcIPs = strings.Fields(strings.Join(sec["IPS"], " "))
	s.Accounts = migBuildSSH(sec)
	s.Panel = "generic"
	if len(sec["CWPUSER"]) > 0 {
		s.Panel = "cwp"
	}
	if len(s.Accounts) == 0 {
		s.Notes = append(s.Notes, mmsg("eski sunucuda taşınacak hesap bulunamadı (/home altında kullanıcı yok)"))
	}
	return nil
}

func migSections(out string) map[string][]string {
	sec := map[string][]string{}
	cur := ""
	for _, l := range strings.Split(out, "\n") {
		l = strings.TrimRight(l, "\r")
		if strings.HasPrefix(l, "#") && len(l) > 1 && strings.ToUpper(l) == l && !strings.ContainsAny(l, " \t") {
			cur = l[1:]
			continue
		}
		if cur != "" && strings.TrimSpace(l) != "" {
			sec[cur] = append(sec[cur], l)
		}
	}
	return sec
}

// migTable başlıklı TSV (mysql -B) → satır başına sütun adı → değer
func migTable(lines []string) []map[string]string {
	if len(lines) < 2 {
		return nil
	}
	head := strings.Split(lines[0], "\t")
	out := []map[string]string{}
	for _, l := range lines[1:] {
		f := strings.Split(l, "\t")
		m := map[string]string{}
		for i, h := range head {
			if i < len(f) {
				m[strings.ToLower(h)] = f[i]
			}
		}
		out = append(out, m)
	}
	return out
}

func pick(m map[string]string, keys ...string) string {
	for _, k := range keys {
		if v := strings.TrimSpace(m[k]); v != "" && v != "NULL" {
			return v
		}
	}
	return ""
}

func migBuildSSH(sec map[string][]string) []MigAccount {
	homes := map[string]string{}
	for _, l := range sec["HOMES"] {
		if f := strings.SplitN(l, "\t", 2); len(f) == 2 && reMigUser.MatchString(f[0]) {
			homes[f[0]] = f[1]
		}
	}
	byUser := map[string]*MigAccount{}
	order := []string{}
	add := func(u string) *MigAccount {
		if a, ok := byUser[u]; ok {
			return a
		}
		h, ok := homes[u]
		if !ok {
			return nil
		}
		a := &MigAccount{Username: u, Home: MigSrc{Remote: h}, Zones: map[string]MigSrc{}}
		byUser[u] = a
		order = append(order, u)
		return a
	}
	// CWP: hesaplar ve alan adları root_cwp'den
	for _, r := range migTable(sec["CWPUSER"]) {
		u := pick(r, "username", "user")
		if a := add(u); a != nil {
			a.Domain = strings.ToLower(pick(r, "domain"))
			a.Email = pick(r, "email")
		}
	}
	rel := func(home, p string) string {
		p = strings.TrimSuffix(strings.TrimSpace(p), "/")
		if strings.HasPrefix(p, home+"/") {
			return strings.TrimPrefix(p, home+"/")
		}
		return ""
	}
	for _, r := range migTable(sec["CWPDOM"]) {
		if a := add(pick(r, "user", "username")); a != nil {
			d := strings.ToLower(pick(r, "domain"))
			if validate.Domain(d) == nil && d != a.Domain {
				a.Domains = append(a.Domains, MigDomain{Name: d, Kind: "addon", DocRoot: rel(homes[a.Username], pick(r, "path"))})
			}
		}
	}
	for _, r := range migTable(sec["CWPSUB"]) {
		if a := add(pick(r, "user", "username")); a != nil {
			sub, dom := strings.ToLower(pick(r, "subdomain")), strings.ToLower(pick(r, "domain"))
			name := sub
			if dom != "" && !strings.HasSuffix(sub, "."+dom) {
				name = sub + "." + dom
			}
			if validate.Domain(name) == nil {
				a.Domains = append(a.Domains, MigDomain{Name: name, Kind: "sub", DocRoot: rel(homes[a.Username], pick(r, "path"))})
			}
		}
	}
	// CWP dışı: /home altındaki her kullanıcı (alan adını yönetici yazar)
	if len(sec["CWPUSER"]) == 0 {
		us := []string{}
		for u := range homes {
			us = append(us, u)
		}
		sort.Strings(us)
		for _, u := range us {
			add(u)
		}
	}
	// veritabanları: kullanıcı_ önekiyle eşleşenler
	sizes := map[string]float64{}
	for _, l := range sec["DBSIZE"] {
		if f := strings.Split(l, "\t"); len(f) == 2 {
			sizes[f[0]], _ = strconv.ParseFloat(f[1], 64)
		}
	}
	grants := map[string][]string{}
	for _, l := range sec["GRANTS"] {
		if f := strings.Split(l, "\t"); len(f) == 3 {
			db := strings.ReplaceAll(f[0], `\_`, "_")
			grants[db] = append(grants[db], f[1]+"@"+f[2])
		}
	}
	for _, l := range sec["DBS"] {
		db := strings.TrimSpace(l)
		if !reMigDB.MatchString(db) {
			continue
		}
		for _, u := range order {
			if strings.HasPrefix(db, u+"_") {
				a := byUser[u]
				a.DBs = append(a.DBs, MigDB{Name: db, SizeMB: sizes[db], Users: grants[db], Src: MigSrc{Remote: db}})
			}
		}
	}
	for _, l := range sec["CRON"] {
		if f := strings.Split(l, "\t"); len(f) == 2 {
			if a := byUser[f[0]]; a != nil {
				a.Cron, _ = strconv.Atoi(strings.TrimSpace(f[1]))
				a.CronSrc = &MigSrc{Remote: "/var/spool/cron/" + f[0]}
			}
		}
	}
	zones := map[string]bool{}
	for _, l := range sec["ZONES"] {
		zones[strings.TrimSuffix(strings.TrimSpace(l), ".db")] = true
	}
	for _, l := range sec["MAIL"] {
		f := strings.Split(l, "\t")
		box := strings.ToLower(strings.TrimSpace(f[0]))
		at := strings.LastIndex(box, "@")
		if at < 0 || !reMailAddr.MatchString(box) {
			continue
		}
		for _, u := range order {
			a := byUser[u]
			if a.ownsDomain(box[at+1:]) {
				a.Mail = append(a.Mail, box)
				if len(f) >= 4 {
					q, _ := strconv.ParseInt(strings.TrimSpace(f[2]), 10, 64)
					dir := strings.Trim(strings.TrimSpace(f[3]), "/")
					a.MailBox = append(a.MailBox, MigMailBox{Addr: box, Hash: strings.TrimSpace(f[1]), QuotaB: q, Dir: dir})
				}
			}
		}
	}
	for _, l := range sec["MAILALIAS"] {
		f := strings.Split(l, "\t")
		if len(f) != 2 {
			continue
		}
		addr := strings.ToLower(strings.TrimSpace(f[0]))
		at := strings.LastIndex(addr, "@")
		if at <= 0 || !reMailAddr.MatchString(addr) {
			continue
		}
		to := []string{}
		for _, t := range strings.Split(f[1], ",") {
			if t = strings.ToLower(strings.TrimSpace(t)); t != "" && t != addr && reMailAddr.MatchString(t) {
				to = append(to, t)
			}
		}
		for _, u := range order {
			if a := byUser[u]; a.ownsDomain(addr[at+1:]) && len(to) > 0 {
				a.MailAl = append(a.MailAl, MigMailAlias{Addr: addr, To: to})
			}
		}
	}
	for _, l := range sec["DU"] {
		if f := strings.Fields(l); len(f) == 2 {
			u := filepath.Base(strings.TrimSuffix(f[1], "/"))
			if a := byUser[u]; a != nil {
				a.DiskMB, _ = strconv.Atoi(f[0])
			}
		}
	}
	out := []MigAccount{}
	for _, u := range order {
		a := byUser[u]
		for _, d := range a.allDomains() {
			if zones[d] {
				a.Zones[d] = MigSrc{Remote: "/var/named/" + d + ".db"}
			}
		}
		out = append(out, *a)
	}
	return out
}

func (a *MigAccount) allDomains() []string {
	out := []string{}
	if a.Domain != "" {
		out = append(out, a.Domain)
	}
	for _, d := range a.Domains {
		out = append(out, d.Name)
	}
	return out
}

func (a *MigAccount) ownsDomain(d string) bool {
	for _, x := range a.allDomains() {
		if x == d {
			return true
		}
	}
	return false
}

// ---------------------------------------------------------------- yedek dosyası / klasör

type migEntry struct {
	File   string // yerel dosya (arşiv ya da düz dosya)
	Member string // arşiv içi ad ("" = düz dosya ya da klasör)
	Dir    bool
	Size   int64
	Dot    bool // arşivdeki asıl ad "./" ile başlıyor
}

var (
	reMigArchive = regexp.MustCompile(`(?i)\.(tar|tar\.gz|tgz|tar\.bz2|tbz2?)$`)
	reMigSQL     = regexp.MustCompile(`(?i)\.sql(\.gz)?$`)
	reMigDomain  = regexp.MustCompile(`^[a-z0-9]([a-z0-9-]*[a-z0-9])?(\.[a-z0-9]([a-z0-9-]*[a-z0-9])?)+$`)
)

// migOpenArchive sıkıştırmayı içeriğinden tanır (gzip, bzip2, düz tar)
func migOpenArchive(p string) (io.ReadCloser, error) {
	f, err := os.Open(p)
	if err != nil {
		return nil, err
	}
	br := bufio.NewReaderSize(f, 1<<20)
	head, _ := br.Peek(4)
	type rc struct {
		io.Reader
		io.Closer
	}
	switch {
	case len(head) >= 2 && head[0] == 0x1f && head[1] == 0x8b:
		gz, err := gzip.NewReader(br)
		if err != nil {
			f.Close()
			return nil, err
		}
		return rc{gz, f}, nil
	case len(head) >= 3 && string(head[:3]) == "BZh":
		return rc{bzip2.NewReader(br), f}, nil
	case len(head) >= 4 && head[0] == 0x28 && head[1] == 0xb5 && head[2] == 0x2f && head[3] == 0xfd:
		f.Close()
		return nil, errf("zstd sıkıştırması desteklenmiyor; .tar.gz olarak yeniden paketle")
	case len(head) >= 4 && head[0] == 0xfd && string(head[1:4]) == "7zX":
		f.Close()
		return nil, errf("xz sıkıştırması desteklenmiyor; .tar.gz olarak yeniden paketle")
	}
	return rc{br, f}, nil
}

func migListArchive(ctx context.Context, p string, out *[]migEntry, limit int) error {
	r, err := migOpenArchive(p)
	if err != nil {
		return err
	}
	defer r.Close()
	tr := tar.NewReader(r)
	for {
		if ctx.Err() != nil {
			return ctx.Err()
		}
		h, err := tr.Next()
		if err == io.EOF {
			return nil
		}
		if err != nil {
			return errf("arşiv okunamadı: %v", err)
		}
		name := strings.TrimPrefix(path.Clean("/"+h.Name), "/")
		if name == "" || name == "." {
			continue
		}
		*out = append(*out, migEntry{File: p, Member: name, Dir: h.Typeflag == tar.TypeDir, Size: h.Size, Dot: strings.HasPrefix(h.Name, "./")})
		if len(*out) > limit {
			return errf("arşivde çok fazla dosya var (%d+)", limit)
		}
	}
}

func migScanArchive(ctx context.Context, s *MigSession) *Error {
	ctx, cancel := context.WithTimeout(ctx, 9*time.Minute)
	defer cancel()
	entries := []migEntry{}
	const limit = 3_000_000
	fi, err := os.Stat(s.Path)
	if err != nil {
		return Errf("not_found", "bulunamadı: %s", s.Path)
	}
	if fi.IsDir() {
		n := 0
		err = filepath.WalkDir(s.Path, func(p string, d fs.DirEntry, err error) error {
			if err != nil {
				return nil
			}
			if n++; n > limit {
				return errf("klasörde çok fazla dosya var")
			}
			rel, _ := filepath.Rel(s.Path, p)
			if rel == "." {
				return nil
			}
			if d.Type()&fs.ModeSymlink != 0 {
				return nil
			}
			if d.IsDir() {
				entries = append(entries, migEntry{File: s.Path, Member: filepath.ToSlash(rel), Dir: true})
				// bir ana dizinin içi taranmaz (çok büyük olabilir): public_html'i görmek yeter
				if d.Name() == "public_html" || strings.Count(filepath.ToSlash(rel), "/") > 6 {
					return filepath.SkipDir
				}
				return nil
			}
			info, _ := d.Info()
			sz := int64(0)
			if info != nil {
				sz = info.Size()
			}
			if reMigArchive.MatchString(p) {
				if err := migListArchive(ctx, p, &entries, limit); err != nil {
					s.Notes = append(s.Notes, mmsg("%s okunamadı: %s", rel, err.Error()))
				}
				return nil
			}
			entries = append(entries, migEntry{File: s.Path, Member: filepath.ToSlash(rel), Size: sz})
			return nil
		})
		if err != nil {
			return Errf("failed", "%v", err)
		}
	} else {
		if err := migListArchive(ctx, s.Path, &entries, limit); err != nil {
			return Errf("failed", "%v", err)
		}
	}
	s.Accounts = migBuildArchive(s, entries)
	s.Panel = "generic"
	for _, e := range entries {
		if strings.HasPrefix(e.Member, "homedir/") || strings.Contains(e.Member, "/homedir/") {
			s.Panel = "cpanel"
			break
		}
	}
	if len(s.Accounts) == 0 {
		return Errf("not_found", "yedekte bir site klasörü (public_html) ya da veritabanı dökümü bulunamadı")
	}
	return nil
}

// migBuildArchive girdilerden hesapları çıkarır
func migBuildArchive(s *MigSession, entries []migEntry) []MigAccount {
	type homeKey struct{ file, prefix string }
	dot := map[string]bool{}
	for _, e := range entries {
		if e.Dot {
			dot[e.File] = true
		}
	}
	homes := []homeKey{}
	seen := map[homeKey]bool{}
	dirs := map[string]map[string]bool{} // dosya → dizin adları
	for _, e := range entries {
		m := e.Member
		if dirs[e.File] == nil {
			dirs[e.File] = map[string]bool{}
		}
		if e.Dir {
			dirs[e.File][strings.TrimSuffix(m, "/")] = true
		} else if i := strings.LastIndex(m, "/"); i > 0 {
			dirs[e.File][m[:i]] = true // dizin girdisi olmayan arşivler
		}
		var prefix string
		switch {
		case m == "public_html" || strings.HasPrefix(m, "public_html/"):
			prefix = ""
		case strings.Contains(m, "/public_html/") || strings.HasSuffix(m, "/public_html"):
			i := strings.Index(m+"/", "/public_html/")
			prefix = m[:i] + "/"
		default:
			continue
		}
		// en kısa önek: public_html/x/public_html gibi iç içe olanlar ayrı hesap sayılmaz
		k := homeKey{e.File, prefix}
		if seen[k] {
			continue
		}
		nested := false
		for _, h := range homes {
			if h.file == k.file && strings.HasPrefix(k.prefix, h.prefix) {
				nested = true
			}
		}
		if !nested {
			seen[k] = true
			homes = append(homes, k)
		}
	}
	// daha kısa önek sonradan bulunduysa uzun olanları at
	sort.Slice(homes, func(i, j int) bool { return len(homes[i].prefix) < len(homes[j].prefix) })
	uniq := []homeKey{}
	for _, h := range homes {
		dup := false
		for _, u := range uniq {
			if u.file == h.file && strings.HasPrefix(h.prefix, u.prefix) {
				dup = true
			}
		}
		if !dup {
			uniq = append(uniq, h)
		}
	}
	userOf := func(h homeKey) string {
		segs := strings.Split(strings.Trim(h.prefix, "/"), "/")
		for i := len(segs) - 1; i >= 0; i-- {
			if sg := strings.ToLower(segs[i]); sg != "" && sg != "homedir" && sg != "home" && sg != "." {
				return sg
			}
		}
		base := strings.ToLower(filepath.Base(h.file))
		base = reMigArchive.ReplaceAllString(base, "")
		f := strings.FieldsFunc(base, func(r rune) bool { return r == '_' || r == '-' || r == '.' })
		for i := len(f) - 1; i >= 0; i-- {
			if reMigUser.MatchString(f[i]) && !strings.HasPrefix(f[i], "backup") {
				return f[i]
			}
		}
		return "site"
	}
	accts := []MigAccount{}
	for _, h := range uniq {
		a := MigAccount{Username: userOf(h), Home: MigSrc{File: h.file, Member: strings.TrimSuffix(h.prefix, "/")}, Zones: map[string]MigSrc{}, Dot: dot[h.file]}
		if h.prefix != "" {
			a.Strip = strings.Count(strings.Trim(h.prefix, "/"), "/") + 1
		}
		// ek alan adı adayları: ana dizinde ya da public_html'de alan adı biçiminde klasörler
		for d := range dirs[h.file] {
			if !strings.HasPrefix(d, h.prefix) {
				continue
			}
			rel := strings.TrimPrefix(d, h.prefix)
			name := ""
			doc := rel
			switch {
			case !strings.Contains(rel, "/") && reMigDomain.MatchString(strings.ToLower(rel)):
				name = strings.ToLower(rel)
				if dirs[h.file][d+"/public_html"] {
					doc = rel + "/public_html"
				}
			case strings.HasPrefix(rel, "public_html/") && strings.Count(rel, "/") == 1 && reMigDomain.MatchString(strings.ToLower(strings.TrimPrefix(rel, "public_html/"))):
				name = strings.ToLower(strings.TrimPrefix(rel, "public_html/"))
			}
			if name != "" && validate.Domain(name) == nil {
				a.Domains = append(a.Domains, MigDomain{Name: name, Kind: "addon", DocRoot: doc})
			}
		}
		sort.Slice(a.Domains, func(i, j int) bool { return a.Domains[i].Name < a.Domains[j].Name })
		accts = append(accts, a)
	}
	// veritabanları, bölgeler, cron: önekle eşleşen hesaba, yoksa tek hesaba
	owner := func(name string) *MigAccount {
		for i := range accts {
			if strings.HasPrefix(name, accts[i].Username+"_") {
				return &accts[i]
			}
		}
		if len(accts) == 1 {
			return &accts[0]
		}
		return nil
	}
	inHome := func(e migEntry) bool {
		for _, h := range uniq {
			if h.file == e.File && h.prefix != "" && strings.HasPrefix(e.Member, h.prefix) {
				return true
			}
			if h.file == e.File && h.prefix == "" && (strings.HasPrefix(e.Member, "public_html/")) {
				return true
			}
		}
		return false
	}
	for _, e := range entries {
		if e.Dir || inHome(e) {
			continue
		}
		base := path.Base(e.Member)
		src := MigSrc{File: e.File, Member: e.Member}
		if e.File == s.Path && migIsDir(s.Path) {
			src = MigSrc{File: filepath.Join(s.Path, filepath.FromSlash(e.Member))}
		}
		switch {
		case reMigSQL.MatchString(base):
			db := reMigSQL.ReplaceAllString(base, "")
			if !reMigDB.MatchString(db) || strings.EqualFold(db, "mysql") || db == "information_schema" || db == "performance_schema" {
				continue
			}
			if a := owner(db); a != nil {
				a.DBs = append(a.DBs, MigDB{Name: db, SizeMB: float64(e.Size) / 1048576, Src: src})
			} else if len(accts) == 0 {
				accts = append(accts, MigAccount{Username: "site", Zones: map[string]MigSrc{}})
				accts[0].DBs = append(accts[0].DBs, MigDB{Name: db, Src: src})
			}
		case strings.HasSuffix(base, ".db") && reMigDomain.MatchString(strings.TrimSuffix(base, ".db")):
			z := strings.TrimSuffix(base, ".db")
			for i := range accts {
				accts[i].Zones[z] = src
			}
		case (strings.HasPrefix(e.Member, "cron/") || strings.Contains(e.Member, "/cron/")) && e.Size > 0 && e.Size < 1<<20:
			if a := owner(base + "_"); a != nil {
				c := src
				a.CronSrc = &c
				a.Cron = -1 // içerik taşımada okunur
			}
		}
	}
	for i := range accts {
		a := &accts[i]
		if !reMigUser.MatchString(a.Username) {
			a.Username = "site"
		}
		// ana alan adı tahmini: tek bölge varsa o; yoksa ilk ek alan adı (yönetici düzeltebilir)
		zs := []string{}
		for z := range a.Zones {
			zs = append(zs, z)
		}
		sort.Strings(zs)
		if len(zs) > 0 {
			a.Domain = zs[0]
		} else if len(a.Domains) > 0 {
			a.Domain = a.Domains[0].Name
		}
		ds := []MigDomain{}
		for _, d := range a.Domains {
			if d.Name != a.Domain {
				ds = append(ds, d)
			}
		}
		a.Domains = ds
		// yalnızca hesabın alan adlarına ait bölgeler
		zones := map[string]MigSrc{}
		for z, src := range a.Zones {
			if a.ownsDomain(z) || len(accts) == 1 {
				zones[z] = src
			}
		}
		a.Zones = zones
		if a.Home.File == "" {
			a.Notes = append(a.Notes, mmsg("yedekte site dosyaları yok; yalnızca veritabanları taşınır"))
		}
	}
	return accts
}

func migIsDir(p string) bool {
	fi, err := os.Stat(p)
	return err == nil && fi.IsDir()
}

// ---------------------------------------------------------------- çalıştırma ve kapatma

func migrateRunOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID     string  `json:"id"`
		Source string  `json:"source"`
		Target string  `json:"target"`
		What   MigWhat `json:"what"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	migMu.Lock()
	defer migMu.Unlock()
	s, e := loadMig(p.ID)
	if e != nil {
		return nil, e
	}
	if s.Closed {
		return nil, Errf("closed", "bu taşıma kapatıldı")
	}
	found := false
	for _, a := range s.Accounts {
		if a.Username == p.Source {
			found = true
		}
	}
	if !found {
		return nil, Errf("not_found", "kaynak hesap taramada yok: %s", p.Source)
	}
	if e := ownAccount(p.Target); e != nil {
		return nil, e
	}
	for _, it := range s.Items {
		if it.Target == p.Target && (it.State == "queued" || it.State == "running") {
			return nil, Errf("busy", "%s için taşıma zaten sırada", p.Target)
		}
	}
	it := MigItem{Source: p.Source, Target: p.Target, What: p.What, State: "queued"}
	for _, k := range []string{"files", "dbs", "dns", "cron", "mail"} {
		it.Steps = append(it.Steps, MigStep{Key: k, State: "pending"})
	}
	s.Items = append(s.Items, it)
	if err := saveMig(s); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	unit := "nonepanel-migrate-" + s.ID
	if st, _ := unitState(ctx, unit+".service"); st != "active" && st != "activating" {
		_, _ = execx.Run(ctx, 10*time.Second, "/usr/bin/systemctl", "reset-failed", unit+".service")
		r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemd-run", "--unit="+unit, "--property=Type=oneshot", "--no-block",
			"--property=TimeoutStartSec=infinity", "--nice=10", "--property=IOSchedulingClass=idle", "--", fmBin, "migrate-run", s.ID)
		if err != nil || r.ExitCode != 0 {
			return nil, Errf("start_failed", "taşıma başlatılamadı: %s", firstLine(r.Stderr))
		}
	}
	return map[string]any{"queued": true, "id": s.ID}, nil
}

func migrateClose(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID string `json:"id"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	migMu.Lock()
	defer migMu.Unlock()
	s, e := loadMig(p.ID)
	if e != nil {
		return nil, e
	}
	for _, it := range s.Items {
		if it.State == "queued" || it.State == "running" {
			return nil, Errf("busy", "taşıma sürerken kapatılamaz")
		}
	}
	remote := false
	if s.Mode == "ssh" && s.Host != "" && !s.KeyRemoved {
		if _, err := os.Stat(migPath(s.ID, "key")); err == nil {
			// eski sunucudaki satırı sil (yalnızca bu taşımanın yorumuyla işaretli satır)
			cmd := "f=/root/.ssh/authorized_keys; [ -f \"$f\" ] && grep -v " + shq("nonepanel-migrate-"+s.ID) + " \"$f\" > \"$f.np\" && cat \"$f.np\" > \"$f\" && rm -f \"$f.np\"; echo ok"
			if r, err := migSSH(ctx, s, 30*time.Second, cmd); err == nil && strings.Contains(r.Stdout, "ok") {
				remote = true
			}
		}
	}
	for _, f := range []string{"key", "key.pub", "known_hosts"} {
		_ = os.Remove(migPath(s.ID, f))
	}
	_ = os.RemoveAll(migPath(s.ID, "work"))
	for i := range s.Accounts {
		s.Accounts[i].MailBox = nil // e-posta parola özetleri saklanmaz
	}
	s.Closed, s.KeyRemoved = true, remote || s.Mode != "ssh" || s.Host == ""
	_ = saveMig(s)
	return map[string]any{"closed": true, "remote_key_removed": remote}, nil
}

func nz(v []string) []string {
	if v == nil {
		return []string{}
	}
	return v
}
