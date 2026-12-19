package ops

// Hesap veritabanları (MariaDB). Adlar hesap kullanıcı adıyla başlar: <hesap>_<ad>.
// Bu ön ek sahipliği belirler: bir hesap yalnızca kendi ön ekli veritabanı ve kullanıcılarına dokunabilir.
// Kullanıcılar varsayılan olarak yalnızca sunucunun kendisinden bağlanır (localhost + 127.0.0.1);
// uzaktan erişim izinleri mysql_remote.go'da (aynı kullanıcının <ad>@<kaynak> kopyası).

import (
	"compress/gzip"
	"context"
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"
	"unicode"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

var (
	reDBSuffix = regexp.MustCompile(`^[a-z0-9][a-z0-9_]{0,31}$`)
	dbHosts    = []string{"localhost", "127.0.0.1"}
	dbDumpDir  = filepath.Join(quarantineDir, "databases")
)

// dbPrivs veritabanı düzeyindeki yetkiler: SQL adı → mysql.db sütunu. "Tam yetki" bunların tamamıdır
// (ALL PRIVILEGES yerine açık liste: panelde ne verildiği tek tek görünür; GRANT OPTION hiçbir zaman verilmez).
var dbPrivs = []struct{ SQL, Col string }{
	{"SELECT", "Select_priv"}, {"INSERT", "Insert_priv"}, {"UPDATE", "Update_priv"}, {"DELETE", "Delete_priv"},
	{"CREATE", "Create_priv"}, {"ALTER", "Alter_priv"}, {"DROP", "Drop_priv"}, {"INDEX", "Index_priv"},
	{"REFERENCES", "References_priv"}, {"CREATE TEMPORARY TABLES", "Create_tmp_table_priv"}, {"LOCK TABLES", "Lock_tables_priv"},
	{"CREATE VIEW", "Create_view_priv"}, {"SHOW VIEW", "Show_view_priv"},
	{"CREATE ROUTINE", "Create_routine_priv"}, {"ALTER ROUTINE", "Alter_routine_priv"}, {"EXECUTE", "Execute_priv"},
	{"EVENT", "Event_priv"}, {"TRIGGER", "Trigger_priv"}, {"DELETE HISTORY", "Delete_history_priv"},
}

var dbReadonly = []string{"SELECT", "SHOW VIEW", "LOCK TABLES"}

func privLevel(have []string) string {
	switch {
	case len(have) == len(dbPrivs):
		return "all"
	case len(have) == len(dbReadonly) && containsAll(have, dbReadonly):
		return "readonly"
	}
	return "custom"
}

func containsAll(have, want []string) bool {
	m := map[string]bool{}
	for _, h := range have {
		m[h] = true
	}
	for _, w := range want {
		if !m[w] {
			return false
		}
	}
	return true
}

const dbMaxUserConn = 40 // tek kullanıcının açabileceği bağlantı: bir site tüm sunucuyu tüketemesin

func init() {
	register(Op{Name: "db.list", ReadOnly: true, Run: dbList})
	register(Op{Name: "db.create", Run: dbCreate})
	register(Op{Name: "db.delete", Run: dbDelete})
	register(Op{Name: "db.user.create", Run: dbUserCreate})
	register(Op{Name: "db.user.password", Run: dbUserPassword})
	register(Op{Name: "db.user.delete", Run: dbUserDelete})
	register(Op{Name: "db.grant", Run: dbGrant})
}

// ------------------------------------------------------------------ yardımcılar

// sqlStr MariaDB metin sabiti (NO_BACKSLASH_ESCAPES kapalı varsayılır)
func sqlStr(s string) string {
	r := strings.NewReplacer(`\`, `\\`, `'`, `\'`, "\x00", `\0`)
	return "'" + r.Replace(s) + "'"
}

// sqlIdent yalnızca doğrulanmış adlar için (ters tırnak içinde)
func sqlIdent(s string) string { return "`" + strings.ReplaceAll(s, "`", "``") + "`" }

func likePrefix(account string) string {
	return sqlStr(strings.ReplaceAll(account, "_", `\_`) + `\_%`)
}

// sql SQL'i standart girdiden çalıştırır (parolalar argümanlarda görünmez)
func sql(ctx context.Context, q string) (string, error) {
	r, err := execx.RunInput(ctx, 60*time.Second, q, "/usr/bin/mariadb", "--protocol=socket", "-N", "-B")
	if err != nil {
		return "", err
	}
	if r.ExitCode != 0 {
		msg := strings.TrimSpace(r.Stderr)
		if i := strings.Index(msg, ": "); strings.HasPrefix(msg, "ERROR") && i > 0 {
			msg = msg[i+2:]
		}
		return "", errf("%s", firstLine(msg))
	}
	return r.Stdout, nil
}

// fullName hesap + ad → hesap_ad (64 karakter sınırı)
func fullName(account, suffix string) (string, *Error) {
	if err := validate.Username(account); err != nil {
		return "", Errf("invalid_params", "%v", err)
	}
	suffix = strings.ToLower(strings.TrimSpace(strings.TrimPrefix(suffix, account+"_")))
	if !reDBSuffix.MatchString(suffix) {
		return "", Errf("invalid_params", "ad 1–32 karakter, küçük harf, rakam ve _ olmalı (ör. wordpress)")
	}
	return account + "_" + suffix, nil
}

func ownAccount(account string) *Error {
	if _, e := loadState(account); e != nil {
		return e
	}
	return nil
}

func validDBPassword(p string) *Error {
	if len(p) < 12 || len(p) > 128 {
		return Errf("invalid_params", "parola 12–128 karakter olmalı")
	}
	for _, r := range p {
		if !unicode.IsPrint(r) || r > unicode.MaxASCII {
			return Errf("invalid_params", "parola yalnızca yazdırılabilir ASCII karakterler içermeli")
		}
	}
	return nil
}

// ------------------------------------------------------------------ db.list

type DBUserRef struct {
	User       string   `json:"user"`
	Level      string   `json:"level"` // all | readonly | custom
	Privileges []string `json:"privileges"`
}

type DBInfo struct {
	Name    string      `json:"name"`
	Account string      `json:"account"`
	SizeMB  float64     `json:"size_mb"`
	Tables  int         `json:"tables"`
	Users   []DBUserRef `json:"users"`
}

type DBUser struct {
	User    string   `json:"user"`
	Account string   `json:"account"`
	Hosts   []string `json:"hosts"`
	DBs     []string `json:"dbs"`
}

func dbList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"` // boş = tüm hesaplar
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	accounts := map[string]bool{}
	states, _ := allStates()
	for _, s := range states {
		accounts[s.Username] = true
	}
	owner := func(name string) string {
		if i := strings.Index(name, "_"); i > 0 && accounts[name[:i]] {
			return name[:i]
		}
		return ""
	}
	where := "SCHEMA_NAME NOT IN ('mysql','information_schema','performance_schema','sys','nonepanel')"
	if p.Username != "" {
		if err := validate.Username(p.Username); err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		where += " AND SCHEMA_NAME LIKE " + likePrefix(p.Username)
	}
	out, err := sql(ctx, `SELECT s.SCHEMA_NAME, COALESCE(SUM(t.DATA_LENGTH+t.INDEX_LENGTH),0), COUNT(t.TABLE_NAME)
		FROM information_schema.SCHEMATA s LEFT JOIN information_schema.TABLES t ON t.TABLE_SCHEMA=s.SCHEMA_NAME
		WHERE `+where+` GROUP BY s.SCHEMA_NAME ORDER BY s.SCHEMA_NAME`)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	dbs := []DBInfo{}
	idx := map[string]int{}
	for _, line := range strings.Split(strings.TrimSpace(out), "\n") {
		f := strings.Split(line, "\t")
		if len(f) < 3 || f[0] == "" {
			continue
		}
		size, _ := strconv.ParseFloat(f[1], 64)
		n, _ := strconv.Atoi(f[2])
		idx[f[0]] = len(dbs)
		dbs = append(dbs, DBInfo{Name: f[0], Account: owner(f[0]), SizeMB: float64(int(size/1048576*10)) / 10, Tables: n, Users: []DBUserRef{}})
	}

	// hesap kullanıcıları ve veritabanı yetkileri
	userWhere := "User LIKE '%\\_%'"
	if p.Username != "" {
		userWhere = "User LIKE " + likePrefix(p.Username)
	}
	uout, err := sql(ctx, "SELECT User, GROUP_CONCAT(Host ORDER BY Host) FROM mysql.user WHERE "+userWhere+" GROUP BY User ORDER BY User")
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	users := []DBUser{}
	uidx := map[string]int{}
	for _, line := range strings.Split(strings.TrimSpace(uout), "\n") {
		f := strings.Split(line, "\t")
		if len(f) < 2 || owner(f[0]) == "" {
			continue
		}
		uidx[f[0]] = len(users)
		users = append(users, DBUser{User: f[0], Account: owner(f[0]), Hosts: strings.Split(f[1], ","), DBs: []string{}})
	}
	cols := make([]string, len(dbPrivs))
	for i, p := range dbPrivs {
		cols[i] = p.Col
	}
	gout, err := sql(ctx, "SELECT Db, User, "+strings.Join(cols, ", ")+" FROM mysql.db WHERE Host='localhost'")
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	for _, line := range strings.Split(strings.TrimSpace(gout), "\n") {
		f := strings.Split(line, "\t")
		if len(f) < 2+len(dbPrivs) {
			continue
		}
		db := strings.ReplaceAll(f[0], `\_`, "_")
		have := []string{}
		for k, p := range dbPrivs {
			if f[2+k] == "Y" {
				have = append(have, p.SQL)
			}
		}
		level := privLevel(have)
		if i, ok := idx[db]; ok {
			dbs[i].Users = append(dbs[i].Users, DBUserRef{User: f[1], Level: level, Privileges: have})
		}
		if i, ok := uidx[f[1]]; ok {
			users[i].DBs = append(users[i].DBs, db)
		}
	}
	for i := range users {
		sort.Strings(users[i].DBs)
	}
	catalog := make([]string, len(dbPrivs))
	for i, d := range dbPrivs {
		catalog[i] = d.SQL
	}
	return map[string]any{"databases": dbs, "users": users, "privileges": catalog, "readonly": dbReadonly}, nil
}

// ------------------------------------------------------------------ veritabanı

type dbParams struct {
	Username string `json:"username"`
	Name     string `json:"name"`
	Confirm  string `json:"confirm"`
}

func dbCreate(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p dbParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	name, e := fullName(p.Username, p.Name)
	if e != nil {
		return nil, e
	}
	if e := ownAccount(p.Username); e != nil {
		return nil, e
	}
	if _, err := sql(ctx, "CREATE DATABASE "+sqlIdent(name)+" CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci"); err != nil {
		if strings.Contains(err.Error(), "exists") {
			return nil, Errf("conflict", "%s zaten var", name)
		}
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"name": name}, nil
}

// dumpDB veritabanını sıkıştırılmış SQL olarak karantinaya yazar (root'a ait, 0600)
func dumpDB(ctx context.Context, name string) (string, error) {
	if err := os.MkdirAll(dbDumpDir, 0o700); err != nil {
		return "", err
	}
	_ = os.Chmod(dbDumpDir, 0o700)
	path := filepath.Join(dbDumpDir, name+"-"+time.Now().UTC().Format("20060102T150405Z")+".sql.gz")
	f, err := os.OpenFile(path, os.O_CREATE|os.O_EXCL|os.O_WRONLY, 0o600)
	if err != nil {
		return "", err
	}
	gz := gzip.NewWriter(f)
	r, err := execx.RunToWriter(ctx, 30*time.Minute, gz, "/usr/bin/mariadb-dump", "--protocol=socket", "--single-transaction", "--routines", "--triggers", "--events", "--databases", name)
	gz.Close()
	f.Close()
	if err == nil && r.ExitCode != 0 {
		err = errf("%s", firstLine(r.Stderr))
	}
	if err != nil {
		os.Remove(path)
		return "", errf("yedek alınamadı, silinmedi: %w", err)
	}
	return path, nil
}

func dbDelete(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p dbParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	name, e := fullName(p.Username, p.Name)
	if e != nil {
		return nil, e
	}
	if p.Confirm != name {
		return nil, Errf("confirm_required", "silme için confirm alanı veritabanı adıyla aynı olmalı")
	}
	if e := ownAccount(p.Username); e != nil {
		return nil, e
	}
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 35*time.Minute)
	defer cancel()
	if out, _ := sql(ctx, "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME="+sqlStr(name)); strings.TrimSpace(out) != "1" {
		return nil, Errf("not_found", "%s yok", name)
	}
	backup, err := dumpDB(ctx, name)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if _, err := sql(ctx, "DROP DATABASE "+sqlIdent(name)); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"name": name, "deleted": true, "backup": backup}, nil
}

// ------------------------------------------------------------------ kullanıcılar

type dbUserParams struct {
	Username string `json:"username"`
	User     string `json:"user"`
	Password string `json:"password"`
}

func decodeDBUser(raw json.RawMessage, needPass bool) (dbUserParams, string, *Error) {
	var p dbUserParams
	if e := decodeParams(raw, &p); e != nil {
		return p, "", e
	}
	user, e := fullName(p.Username, p.User)
	if e != nil {
		return p, "", e
	}
	if len(user) > 80 {
		return p, "", Errf("invalid_params", "kullanıcı adı çok uzun")
	}
	if needPass {
		if e := validDBPassword(p.Password); e != nil {
			return p, "", e
		}
	}
	if e := ownAccount(p.Username); e != nil {
		return p, "", e
	}
	return p, user, nil
}

func dbUserCreate(ctx context.Context, raw json.RawMessage) (any, *Error) {
	p, user, e := decodeDBUser(raw, true)
	if e != nil {
		return nil, e
	}
	var q strings.Builder
	for _, h := range dbHosts {
		fmt.Fprintf(&q, "CREATE USER %s@%s IDENTIFIED BY %s WITH MAX_USER_CONNECTIONS %d;\n", sqlStr(user), sqlStr(h), sqlStr(p.Password), dbMaxUserConn)
	}
	if _, err := sql(ctx, q.String()); err != nil {
		_, _ = sql(ctx, "DROP USER IF EXISTS "+sqlStr(user)+"@'localhost', "+sqlStr(user)+"@'127.0.0.1'")
		if strings.Contains(err.Error(), "CREATE USER failed") {
			return nil, Errf("conflict", "%s zaten var", user)
		}
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"user": user}, nil
}

func dbUserPassword(ctx context.Context, raw json.RawMessage) (any, *Error) {
	p, user, e := decodeDBUser(raw, true)
	if e != nil {
		return nil, e
	}
	if out, err := sql(ctx, "SELECT COUNT(*) FROM mysql.user WHERE User="+sqlStr(user)); err == nil && strings.TrimSpace(out) == "0" {
		return nil, Errf("not_found", "veritabanı kullanıcısı yok: %s", user)
	}
	hosts := userHosts(ctx, user)
	var q strings.Builder
	for _, h := range hosts { // uzaktan erişim kopyaları da aynı parolayı alır
		fmt.Fprintf(&q, "ALTER USER %s@%s IDENTIFIED BY %s;\n", sqlStr(user), sqlStr(h), sqlStr(p.Password))
	}
	if _, err := sql(ctx, q.String()); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"user": user, "changed": true}, nil
}

func dbUserDelete(ctx context.Context, raw json.RawMessage) (any, *Error) {
	_, user, e := decodeDBUser(raw, false)
	if e != nil {
		return nil, e
	}
	hs := []string{}
	for _, h := range userHosts(ctx, user) {
		hs = append(hs, sqlStr(user)+"@"+sqlStr(h))
	}
	if _, err := sql(ctx, "DROP USER IF EXISTS "+strings.Join(hs, ", ")); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	forgetRemote(ctx, func(r RemoteRule) bool { return r.User == user })
	return map[string]any{"user": user, "deleted": true}, nil
}

func dbGrant(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username   string   `json:"username"`
		DB         string   `json:"db"`
		User       string   `json:"user"`
		Level      string   `json:"level"`      // all | readonly | none | custom
		Privileges []string `json:"privileges"` // custom için
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	db, e := fullName(p.Username, p.DB)
	if e != nil {
		return nil, e
	}
	user, e := fullName(p.Username, p.User)
	if e != nil {
		return nil, e
	}
	if e := ownAccount(p.Username); e != nil {
		return nil, e
	}
	// olmayan veritabanına ya da kullanıcıya yetki verilmez (MariaDB buna izin verir, biz vermeyiz)
	if out, _ := sql(ctx, "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME="+sqlStr(db)); strings.TrimSpace(out) != "1" {
		return nil, Errf("not_found", "veritabanı yok: %s", db)
	}
	if out, _ := sql(ctx, "SELECT COUNT(*) FROM mysql.user WHERE User="+sqlStr(user)); strings.TrimSpace(out) == "0" {
		return nil, Errf("not_found", "kullanıcı yok: %s", user)
	}
	list := []string{}
	switch p.Level {
	case "all":
		for _, d := range dbPrivs {
			list = append(list, d.SQL)
		}
	case "readonly":
		list = dbReadonly
	case "none":
	case "custom":
		ok := map[string]bool{}
		for _, d := range dbPrivs {
			ok[d.SQL] = true
		}
		seen := map[string]bool{}
		for _, x := range p.Privileges {
			x = strings.ToUpper(strings.TrimSpace(x))
			if !ok[x] {
				return nil, Errf("invalid_params", "bilinmeyen yetki: %q", x)
			}
			if !seen[x] {
				seen[x] = true
				list = append(list, x)
			}
		}
	default:
		return nil, Errf("invalid_params", "level all, readonly, custom ya da none olmalı")
	}
	pr := strings.Join(list, ", ")
	hosts := userHosts(ctx, user) // uzaktan erişim kopyaları da aynı yetkileri alır
	var q strings.Builder
	for _, h := range hosts {
		// önce bu veritabanındaki tüm yetkiler kaldırılır; yoksa hata vermesin diye tek tek
		fmt.Fprintf(&q, "REVOKE ALL PRIVILEGES ON %s.* FROM %s@%s;\n", sqlIdent(db), sqlStr(user), sqlStr(h))
	}
	if _, err := sql(ctx, q.String()); err != nil && !strings.Contains(err.Error(), "no such grant") {
		if strings.Contains(err.Error(), "does not exist") || strings.Contains(err.Error(), "Can't find any matching row") {
			return nil, Errf("not_found", "kullanıcı yok: %s", user)
		}
	}
	if pr != "" {
		q.Reset()
		for _, h := range hosts {
			fmt.Fprintf(&q, "GRANT %s ON %s.* TO %s@%s;\n", pr, sqlIdent(db), sqlStr(user), sqlStr(h))
		}
		if _, err := sql(ctx, q.String()); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	}
	return map[string]any{"db": db, "user": user, "level": privLevel(list), "privileges": list}, nil
}

// dropAccountDatabases hesap silinirken: tüm veritabanlarını yedekleyip siler, kullanıcıları kaldırır
func dropAccountDatabases(ctx context.Context, account string) (backups []string, warn []string) {
	out, err := sql(ctx, "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE "+likePrefix(account))
	if err != nil {
		return nil, []string{T(ctx, "veritabanları listelenemedi: %v", err)}
	}
	for _, name := range strings.Fields(out) {
		b, err := dumpDB(ctx, name)
		if err != nil {
			warn = append(warn, name+": "+err.Error())
			continue // yedeklenemeyen veritabanı silinmez
		}
		backups = append(backups, b)
		if _, err := sql(ctx, "DROP DATABASE "+sqlIdent(name)); err != nil {
			warn = append(warn, name+": "+err.Error())
		}
	}
	uout, err := sql(ctx, "SELECT CONCAT(QUOTE(User),'@',QUOTE(Host)) FROM mysql.user WHERE User LIKE "+likePrefix(account))
	if err == nil && strings.TrimSpace(uout) != "" {
		if _, err := sql(ctx, "DROP USER "+strings.Join(strings.Fields(uout), ", ")); err != nil {
			warn = append(warn, T(ctx, "kullanıcılar: %v", err))
		}
	}
	forgetRemote(ctx, func(r RemoteRule) bool { return r.Account == account })
	return
}
