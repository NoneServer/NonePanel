package ops

// MySQL / MariaDB yönetimi (karar #72): süreç listesi, ayarlar ve performans profilleri.

import (
	"context"
	"encoding/json"
	"fmt"
	"math"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"
)

var (
	mysqlTuningConf = "/etc/my.cnf.d/zz-nonepanel-tuning.cnf"
	// sonlandırılamayan bağlantılar: sistem iş parçacıkları, root, panelin kendisi
	mysqlProtectedUsers = map[string]bool{"": true, "root": true, "system user": true, "event_scheduler": true, "mariadb.sys": true, "unauthenticated user": true, "nonepanel": true}
)

func init() {
	register(Op{Name: "mysql.processlist", ReadOnly: true, Run: mysqlProcesslist})
	register(Op{Name: "mysql.kill", Run: mysqlKill})
	register(Op{Name: "mysql.config", ReadOnly: true, Run: mysqlConfigGet})
	register(Op{Name: "mysql.config.set", Run: mysqlConfigSet})
}

// ------------------------------------------------------------------ süreç listesi

type MyProc struct {
	ID       int64   `json:"id"`
	User     string  `json:"user"`
	Account  string  `json:"account"`
	Host     string  `json:"host"`
	DB       string  `json:"db"`
	Command  string  `json:"command"`
	Time     int64   `json:"time"`
	State    string  `json:"state"`
	Info     string  `json:"info"`
	Progress float64 `json:"progress"`
	System   bool    `json:"system"`
}

// accountOfUser veritabanı kullanıcısının hesabı (ön ek kayıtlı bir hesapsa)
func accountOfUser(user string, accounts map[string]bool) string {
	if i := strings.Index(user, "_"); i > 0 && accounts[user[:i]] {
		return user[:i]
	}
	return ""
}

func mysqlProcesslist(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	// -B çıktısı sekme, satır sonu ve ters bölüyü kaçışlar; aşağıda çözülür
	out, err := sql(ctx, "SELECT ID, USER, HOST, IFNULL(DB,''), COMMAND, TIME, IFNULL(STATE,''), LEFT(IFNULL(INFO,''), 2000), IFNULL(PROGRESS,0) "+
		"FROM information_schema.PROCESSLIST WHERE ID <> CONNECTION_ID() ORDER BY TIME DESC")
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	accs := map[string]bool{}
	if states, err := allStates(); err == nil {
		for _, s := range states {
			accs[s.Username] = true
		}
	}
	list := []MyProc{}
	for _, line := range strings.Split(strings.TrimRight(out, "\n"), "\n") {
		f := strings.Split(line, "\t")
		if len(f) < 9 {
			continue
		}
		id, _ := strconv.ParseInt(f[0], 10, 64)
		t, _ := strconv.ParseInt(f[5], 10, 64)
		pr, _ := strconv.ParseFloat(f[8], 64)
		info := strings.NewReplacer(`\\`, `\`, `\n`, " ", `\t`, " ", `\0`, "").Replace(f[7])
		if info == "NULL" {
			info = ""
		}
		list = append(list, MyProc{ID: id, User: f[1], Account: accountOfUser(f[1], accs), Host: f[2], DB: f[3], Command: f[4], Time: t,
			State: f[6], Info: info, Progress: pr, System: mysqlProtectedUsers[f[1]] || f[4] == "Daemon" || f[4] == "Binlog Dump"})
	}
	return map[string]any{"processes": list, "at": time.Now().UTC()}, nil
}

func mysqlKill(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID        int64 `json:"id"`
		QueryOnly bool  `json:"query_only"` // yalnızca sorguyu durdur, bağlantı kalsın
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.ID <= 0 {
		return nil, Errf("invalid_params", "geçersiz süreç numarası")
	}
	out, err := sql(ctx, fmt.Sprintf("SELECT USER, COMMAND FROM information_schema.PROCESSLIST WHERE ID=%d", p.ID))
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	f := strings.Split(strings.TrimSpace(out), "\t")
	if strings.TrimSpace(out) == "" || len(f) < 2 {
		return nil, Errf("not_found", "süreç bulunamadı (bitmiş olabilir)")
	}
	if mysqlProtectedUsers[f[0]] || f[1] == "Daemon" {
		return nil, Errf("forbidden", "sistem ve yönetici bağlantıları buradan sonlandırılamaz")
	}
	q := fmt.Sprintf("KILL CONNECTION %d", p.ID)
	if p.QueryOnly {
		q = fmt.Sprintf("KILL QUERY %d", p.ID)
	}
	if _, err := sql(ctx, q); err != nil && !strings.Contains(err.Error(), "Unknown thread") {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"id": p.ID, "user": f[0], "killed": true, "query_only": p.QueryOnly}, nil
}

// ------------------------------------------------------------------ ayarlar ve profiller

type mySetting struct {
	Key      string
	Kind     string // size | int | float | bool | enum
	Min, Max float64
	Enum     []string
}

var mySettings = []mySetting{
	{Key: "innodb_buffer_pool_size", Kind: "size", Min: 32 << 20},
	{Key: "innodb_log_file_size", Kind: "size", Min: 16 << 20, Max: 4 << 30},
	{Key: "max_connections", Kind: "int", Min: 10, Max: 5000},
	{Key: "tmp_table_size", Kind: "size", Min: 1 << 20, Max: 1 << 30},
	{Key: "max_heap_table_size", Kind: "size", Min: 1 << 20, Max: 1 << 30},
	{Key: "table_open_cache", Kind: "int", Min: 64, Max: 50000},
	{Key: "thread_cache_size", Kind: "int", Min: 0, Max: 1000},
	{Key: "max_allowed_packet", Kind: "size", Min: 1 << 20, Max: 1 << 30},
	{Key: "wait_timeout", Kind: "int", Min: 10, Max: 28800},
	{Key: "innodb_flush_log_at_trx_commit", Kind: "enum", Enum: []string{"0", "1", "2"}},
	{Key: "slow_query_log", Kind: "bool"},
	{Key: "long_query_time", Kind: "float", Min: 0.1, Max: 60},
}

var reMySize = regexp.MustCompile(`^(\d+)([KMG]?)$`)

func parseSize(v string) (int64, bool) {
	m := reMySize.FindStringSubmatch(strings.ToUpper(strings.TrimSpace(v)))
	if m == nil {
		return 0, false
	}
	n, err := strconv.ParseInt(m[1], 10, 64)
	if err != nil {
		return 0, false
	}
	switch m[2] {
	case "K":
		n <<= 10
	case "M":
		n <<= 20
	case "G":
		n <<= 30
	}
	return n, true
}

// fmtSize baytı en okunur birime çevirir (tam bölünüyorsa G/M/K)
func fmtSize(n int64) string {
	switch {
	case n >= 1<<30 && n%(1<<30) == 0:
		return fmt.Sprintf("%dG", n>>30)
	case n >= 1<<20 && n%(1<<20) == 0:
		return fmt.Sprintf("%dM", n>>20)
	case n >= 1<<10 && n%(1<<10) == 0:
		return fmt.Sprintf("%dK", n>>10)
	}
	return strconv.FormatInt(n, 10)
}

func memTotalBytes() int64 { return meminfo()["MemTotal"] << 20 }

// normalizeSetting değeri doğrular ve dosyaya yazılacak biçime çevirir
func normalizeSetting(st mySetting, v string, ram int64) (string, error) {
	v = strings.TrimSpace(v)
	switch st.Kind {
	case "size":
		n, ok := parseSize(v)
		if !ok {
			return "", errf("%s: 128M ya da 1G biçiminde olmalı", st.Key)
		}
		max := st.Max
		if st.Key == "innodb_buffer_pool_size" {
			max = float64(ram) * 0.8
		}
		if float64(n) < st.Min || (max > 0 && float64(n) > max) {
			return "", errf("%s: %s ile %s arasında olmalı", st.Key, fmtSize(int64(st.Min)), fmtSize(int64(max)/(1<<20)*(1<<20)))
		}
		return fmtSize(n), nil
	case "int":
		n, err := strconv.ParseInt(v, 10, 64)
		if err != nil || float64(n) < st.Min || float64(n) > st.Max {
			return "", errf("%s: %d ile %d arasında tam sayı olmalı", st.Key, int64(st.Min), int64(st.Max))
		}
		return strconv.FormatInt(n, 10), nil
	case "float":
		f, err := strconv.ParseFloat(v, 64)
		if err != nil || f < st.Min || f > st.Max || math.IsNaN(f) {
			return "", errf("%s: %g ile %g arasında olmalı", st.Key, st.Min, st.Max)
		}
		return strconv.FormatFloat(f, 'f', -1, 64), nil
	case "bool":
		switch strings.ToUpper(v) {
		case "ON", "1", "TRUE":
			return "ON", nil
		case "OFF", "0", "FALSE":
			return "OFF", nil
		}
		return "", errf("%s: On ya da Off olmalı", st.Key)
	case "enum":
		for _, e := range st.Enum {
			if v == e {
				return v, nil
			}
		}
		return "", errf("%s: geçersiz değer", st.Key)
	}
	return "", errf("%s: geçersiz değer", st.Key)
}

// mysqlProfiles sunucunun RAM'ine göre hazır ayar setleri. Web + PHP aynı sunucuda çalıştığı için
// tampon havuzu RAM'in tamamını almaz.
func mysqlProfiles(ram int64) map[string]map[string]string {
	pool := func(pct float64, min int64) string {
		n := int64(float64(ram)*pct) / (128 << 20) * (128 << 20)
		if n < min {
			n = min
		}
		return fmtSize(n)
	}
	base := map[string]string{"max_allowed_packet": "64M", "wait_timeout": "600", "slow_query_log": "ON", "long_query_time": "2", "innodb_flush_log_at_trx_commit": "1"}
	mk := func(m map[string]string) map[string]string {
		out := map[string]string{}
		for k, v := range base {
			out[k] = v
		}
		for k, v := range m {
			out[k] = v
		}
		return out
	}
	return map[string]map[string]string{
		"light": mk(map[string]string{"innodb_buffer_pool_size": pool(0.15, 128<<20), "innodb_log_file_size": "64M", "max_connections": "100",
			"tmp_table_size": "32M", "max_heap_table_size": "32M", "table_open_cache": "1000", "thread_cache_size": "16"}),
		"balanced": mk(map[string]string{"innodb_buffer_pool_size": pool(0.30, 256<<20), "innodb_log_file_size": "256M", "max_connections": "200",
			"tmp_table_size": "64M", "max_heap_table_size": "64M", "table_open_cache": "4000", "thread_cache_size": "50"}),
		"heavy": mk(map[string]string{"innodb_buffer_pool_size": pool(0.50, 512<<20), "innodb_log_file_size": "512M", "max_connections": "400",
			"tmp_table_size": "128M", "max_heap_table_size": "128M", "table_open_cache": "8000", "thread_cache_size": "100", "innodb_flush_log_at_trx_commit": "2"}),
	}
}

func readTuningFile() (map[string]string, string) {
	vals, profile := map[string]string{}, ""
	b, err := os.ReadFile(mysqlTuningConf)
	if err != nil {
		return vals, ""
	}
	for _, l := range strings.Split(string(b), "\n") {
		l = strings.TrimSpace(l)
		if strings.HasPrefix(l, "# profil: ") {
			profile = strings.TrimPrefix(l, "# profil: ")
		}
		if k, v, ok := strings.Cut(l, "="); ok && !strings.HasPrefix(l, "#") {
			vals[strings.TrimSpace(k)] = strings.TrimSpace(v)
		}
	}
	return vals, profile
}

func mysqlConfigGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	keys := []string{}
	for _, s := range mySettings {
		keys = append(keys, sqlStr(s.Key))
	}
	cur := map[string]string{}
	if out, err := sql(ctx, "SHOW GLOBAL VARIABLES WHERE Variable_name IN ("+strings.Join(keys, ",")+")"); err == nil {
		for _, l := range strings.Split(strings.TrimSpace(out), "\n") {
			if k, v, ok := strings.Cut(l, "\t"); ok {
				cur[k] = v
			}
		}
	} else {
		return nil, Errf("failed", "%v", err)
	}
	// boyutları okunur biçime çevir (çalışan değer bayt olarak gelir)
	for _, s := range mySettings {
		if s.Kind == "size" {
			if n, err := strconv.ParseInt(cur[s.Key], 10, 64); err == nil {
				cur[s.Key] = fmtSize(n)
			}
		}
	}
	status := map[string]int64{}
	if out, err := sql(ctx, "SHOW GLOBAL STATUS WHERE Variable_name IN ('Uptime','Threads_connected','Max_used_connections','Slow_queries','Created_tmp_tables','Created_tmp_disk_tables','Innodb_buffer_pool_reads','Innodb_buffer_pool_read_requests','Opened_tables','Open_tables','Questions','Aborted_connects')"); err == nil {
		for _, l := range strings.Split(strings.TrimSpace(out), "\n") {
			if k, v, ok := strings.Cut(l, "\t"); ok {
				n, _ := strconv.ParseInt(v, 10, 64)
				status[k] = n
			}
		}
	}
	file, profile := readTuningFile()
	ram := memTotalBytes()
	defs := []map[string]any{}
	for _, s := range mySettings {
		d := map[string]any{"key": s.Key, "kind": s.Kind, "min": s.Min, "max": s.Max, "enum": s.Enum}
		if s.Key == "innodb_buffer_pool_size" {
			d["max"] = float64(ram) * 0.8
		}
		defs = append(defs, d)
	}
	return map[string]any{"current": cur, "file": file, "profile": profile, "profiles": mysqlProfiles(ram), "settings": defs,
		"status": status, "ram_bytes": ram}, nil
}

func mysqlConfigSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Profile string            `json:"profile"` // light | balanced | heavy | custom | "" (= custom)
		Values  map[string]string `json:"values"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ram := memTotalBytes()
	vals := map[string]string{}
	if p.Profile != "" && p.Profile != "custom" {
		pr, ok := mysqlProfiles(ram)[p.Profile]
		if !ok {
			return nil, Errf("invalid_params", "bilinmeyen profil: %q", p.Profile)
		}
		for k, v := range pr {
			vals[k] = v
		}
	}
	for k, v := range p.Values {
		vals[k] = v
	}
	byKey := map[string]mySetting{}
	for _, s := range mySettings {
		byKey[s.Key] = s
	}
	clean := map[string]string{}
	for k, v := range vals {
		st, ok := byKey[k]
		if !ok {
			return nil, Errf("invalid_params", "bu ayar panelden değiştirilemez: %s", k)
		}
		if strings.TrimSpace(v) == "" {
			continue // boş = MariaDB varsayılanı
		}
		n, err := normalizeSetting(st, v, ram)
		if err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		clean[k] = n
	}
	if a, b := clean["tmp_table_size"], clean["max_heap_table_size"]; a != "" && b != "" {
		x, _ := parseSize(a)
		y, _ := parseSize(b)
		if x > y {
			return nil, Errf("invalid_params", "tmp_table_size, max_heap_table_size'dan büyük olamaz (küçük olan geçerli olur)")
		}
	}
	profile := p.Profile
	if profile == "" {
		profile = "custom"
	}
	ks := make([]string, 0, len(clean))
	for k := range clean {
		ks = append(ks, k)
	}
	sort.Strings(ks)
	var b strings.Builder
	b.WriteString("# NonePanel tarafından üretildi — MySQL → Ayarlar ve performans profilleri\n# profil: " + profile + "\n[mysqld]\n")
	for _, k := range ks {
		b.WriteString(k + " = " + clean[k] + "\n")
	}

	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 4*time.Minute)
	defer cancel()
	old, oldErr := os.ReadFile(mysqlTuningConf)
	if oldErr == nil {
		bk := filepath.Join("/var/lib/nonepanel/backups", "mysql-tuning-"+time.Now().UTC().Format("20060102T150405Z")+".cnf")
		_ = os.MkdirAll(filepath.Dir(bk), 0o700)
		_ = os.WriteFile(bk, old, 0o600)
	}
	if err := writeFileAtomic(mysqlTuningConf, []byte(b.String()), 0o644); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	_ = run(ctx, "/usr/sbin/restorecon", mysqlTuningConf)
	restart := func() error {
		if err := systemctl(ctx, "restart", "mariadb"); err != nil {
			return err
		}
		_, err := sql(ctx, "SELECT 1")
		return err
	}
	if err := restart(); err != nil {
		// geri al: eski dosya (ya da hiç dosya yok) ile yeniden başlat
		if oldErr == nil {
			_ = writeFileAtomic(mysqlTuningConf, old, 0o644)
		} else {
			_ = os.Remove(mysqlTuningConf)
		}
		if rerr := restart(); rerr != nil {
			return nil, Errf("failed", "MariaDB yeni ayarlarla başlamadı ve eski ayarlarla da başlatılamadı: %v — sunucuda journalctl -u mariadb ile bak", rerr)
		}
		return nil, Errf("failed", "MariaDB yeni ayarlarla başlamadı, eski ayarlara dönüldü: %v", err)
	}
	return map[string]any{"profile": profile, "values": clean, "restarted": true}, nil
}
