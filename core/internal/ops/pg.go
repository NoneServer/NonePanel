package ops

// PostgreSQL hesap veritabanları (karar #113). MariaDB'deki gibi adlar hesap ön ekiyle: <hesap>_<ad>; ön ek sahipliği
// belirler. PostgreSQL'in yetki modeline uyarlama:
//   - Her veritabanının görünmez sahip rolü "nonepanel_o_<veritabanı>" (NOLOGIN). "Tam yetki" verilen kullanıcı bu
//     role üyedir ve o veritabanına bağlanınca oturumu otomatik bu role geçer (ALTER ROLE … IN DATABASE … SET role):
//     bir kullanıcının oluşturduğu tabloyu diğeri de kullanabilir (PostgreSQL'de nesne oluşturanındır).
//     Hesap adı "nonepanel" olamaz (sistem kullanıcısı), bu yüzden sahip rolleri hesap kullanıcılarıyla çakışmaz.
//   - "Salt okuma": CONNECT + şemada USAGE + tablolarda SELECT + ileride oluşturulacaklar için varsayılan yetki.
//   - Yalıtım: hesap veritabanlarında PUBLIC'in CONNECT'i yok; postgres ve template1'e hesap kullanıcıları bağlanamaz;
//     kullanıcılar süper kullanıcı değil, veritabanı/rol açamaz, en fazla 40 bağlantı.
//   - Parola düz metin olarak PostgreSQL'e gitmez: NoneCore SCRAM-SHA-256 özetini hesaplar (günlüklerde, süreç
//     listesinde ve pg_stat_activity'de görünmez).
//   - Yalnızca 127.0.0.1 / ::1 ve yerel soket, scram-sha-256 (pg_hba.conf NoneCore yazar).

import (
	"context"
	"crypto/hmac"
	"crypto/pbkdf2"
	"crypto/rand"
	"crypto/sha256"
	"encoding/base64"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"sort"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

const (
	pgData      = "/var/lib/pgsql/data"
	pgHBA       = "/var/lib/pgsql/data/pg_hba.conf"
	pgConfDrop  = "/var/lib/pgsql/data/conf.d"
	pgOwnerPfx  = "nonepanel_o_"
	pgMaxConn   = 40
	pgPsql      = "/usr/bin/psql"
	pgDumpBin   = "/usr/bin/pg_dump"
	pgSetupMark = "/var/lib/pgsql/data/conf.d/nonepanel.conf"
)

func init() {
	register(Op{Name: "pg.list", ReadOnly: true, Run: pgList})
	register(Op{Name: "pg.db.create", Run: pgDBCreate})
	register(Op{Name: "pg.db.delete", Run: pgDBDelete})
	register(Op{Name: "pg.user.create", Run: pgUserCreate})
	register(Op{Name: "pg.user.password", Run: pgUserPassword})
	register(Op{Name: "pg.user.delete", Run: pgUserDelete})
	register(Op{Name: "pg.grant", Run: pgGrant})
}

// pgNeedsSetup bileşen paketle kurulu ama NonePanel yapılandırması yapılmamış (önceki sürümden): "Güncelle"
func pgNeedsSetup() bool {
	_, err := os.Stat("/usr/bin/postgres")
	return err == nil && !pgInstalled()
}

func pgInstalled() bool {
	_, err := os.Stat(pgSetupMark)
	return err == nil
}

func pgIdent(s string) string  { return `"` + strings.ReplaceAll(s, `"`, `""`) + `"` }
func pgLit(s string) string    { return "'" + strings.ReplaceAll(s, "'", "''") + "'" }
func pgOwner(db string) string { return pgOwnerPfx + db }

// pgSQL psql'i postgres kullanıcısıyla çalıştırır; SQL stdin'den (komut satırında görünmez)
func pgSQL(ctx context.Context, db, q string) (string, error) {
	if db == "" {
		db = "postgres"
	}
	ids, err := userIDs("postgres")
	if err != nil {
		return "", errf("PostgreSQL kullanıcısı yok")
	}
	r, err := execx.RunInput(ctx, 2*time.Minute, q, "/usr/bin/setpriv", "--reuid="+strconv.Itoa(ids[0]), "--regid="+strconv.Itoa(ids[1]), "--clear-groups", "--",
		pgPsql, "-X", "-q", "-At", "-F", "\t", "-v", "ON_ERROR_STOP=1", "-d", db)
	if err != nil {
		return "", err
	}
	if r.ExitCode != 0 {
		msg := strings.TrimSpace(r.Stderr)
		if i := strings.Index(msg, "ERROR:"); i >= 0 {
			msg = strings.TrimSpace(msg[i+6:])
		}
		return "", errf("%s", firstLine(msg))
	}
	return r.Stdout, nil
}

// scramHash PostgreSQL'in kabul ettiği SCRAM-SHA-256 özeti (RFC 5802/7677; iterasyon 4096, PostgreSQL varsayılanı)
func scramHash(password string) string {
	salt := make([]byte, 16)
	_, _ = rand.Read(salt)
	const iter = 4096
	salted, err := pbkdf2.Key(sha256.New, password, salt, iter, 32)
	if err != nil {
		panic(err) // yalnızca geçersiz uzunlukta olur; sabit değerlerle olmaz
	}
	mac := func(key []byte, msg string) []byte {
		h := hmac.New(sha256.New, key)
		h.Write([]byte(msg))
		return h.Sum(nil)
	}
	clientKey := mac(salted, "Client Key")
	stored := sha256.Sum256(clientKey)
	server := mac(salted, "Server Key")
	b := base64.StdEncoding.EncodeToString
	return fmt.Sprintf("SCRAM-SHA-256$%d:%s$%s:%s", iter, b(salt), b(stored[:]), b(server))
}

// ------------------------------------------------------------------ bileşen kurulumu

const pgHBAText = `# NonePanel (karar #113) — NoneCore üretir; elle değiştirmeyin
# TÜR    VERİTABANI  KULLANICI  ADRES          YÖNTEM
local    all         postgres                  peer
local    all         all                       scram-sha-256
host     all         all        127.0.0.1/32   scram-sha-256
host     all         all        ::1/128        scram-sha-256
`

const pgConfText = `# NonePanel (karar #113) — NoneCore üretir
listen_addresses = 'localhost'
password_encryption = 'scram-sha-256'
max_connections = 200
log_statement = 'none'
`

func pgSetup(ctx context.Context) error {
	if _, err := os.Stat(filepath.Join(pgData, "PG_VERSION")); err != nil {
		if err := run(ctx, "/usr/bin/postgresql-setup", "--initdb"); err != nil {
			return err
		}
	}
	if err := os.MkdirAll(pgConfDrop, 0o700); err != nil {
		return err
	}
	ids, err := userIDs("postgres")
	if err != nil {
		return err
	}
	_ = os.Chown(pgConfDrop, ids[0], ids[1])
	// ana yapılandırma conf.d'yi içersin (bir kez)
	main := filepath.Join(pgData, "postgresql.conf")
	if b, err := os.ReadFile(main); err == nil && !strings.Contains(string(b), "include_dir = 'conf.d'") {
		if err := os.WriteFile(main, append(b, []byte("\n# NonePanel\ninclude_dir = 'conf.d'\n")...), 0o600); err != nil {
			return err
		}
	}
	for path, text := range map[string]string{pgHBA: pgHBAText, filepath.Join(pgConfDrop, "nonepanel.conf"): pgConfText} {
		if err := writeFileAtomic(path, []byte(text), 0o600); err != nil {
			return err
		}
		_ = os.Chown(path, ids[0], ids[1])
	}
	_ = run(ctx, "/usr/sbin/restorecon", "-R", pgData)
	if err := systemctl(ctx, "enable", "--now", "postgresql.service"); err != nil {
		return err
	}
	if err := systemctl(ctx, "restart", "postgresql.service"); err != nil {
		return err
	}
	for i := 0; i < 20; i++ {
		if _, err := pgSQL(ctx, "", "SELECT 1"); err == nil {
			break
		}
		time.Sleep(500 * time.Millisecond)
	}
	// hesap kullanıcıları sistem veritabanlarına bağlanamaz
	_, err = pgSQL(ctx, "", "REVOKE CONNECT ON DATABASE postgres FROM PUBLIC; REVOKE CONNECT ON DATABASE template1 FROM PUBLIC;")
	return err
}

// ------------------------------------------------------------------ işlemler

// PGDB / PGUser panel görünümü
type PGDB struct {
	Name    string            `json:"name"`
	Account string            `json:"account"`
	SizeMB  float64           `json:"size_mb"`
	Users   map[string]string `json:"users"` // kullanıcı → all | readonly
}

type PGUser struct {
	Name    string `json:"name"`
	Account string `json:"account"`
	Login   bool   `json:"login"`
}

func pgOwnerOf(name string, accounts map[string]bool) string {
	if i := strings.Index(name, "_"); i > 0 && accounts[name[:i]] {
		return name[:i]
	}
	return ""
}

func pgList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"` // boş = tüm hesaplar
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Username != "" {
		if err := validate.Username(p.Username); err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
	}
	out := map[string]any{"installed": pgInstalled(), "databases": []PGDB{}, "users": []PGUser{}, "host": "127.0.0.1", "port": 5432}
	if !pgInstalled() {
		return out, nil
	}
	accounts := map[string]bool{}
	if states, err := allStates(); err == nil {
		for _, s := range states {
			accounts[s.Username] = true
		}
	}
	mine := func(n string) bool {
		o := pgOwnerOf(n, accounts)
		return o != "" && (p.Username == "" || o == p.Username)
	}
	if v, err := pgSQL(ctx, "", "SHOW server_version"); err == nil {
		out["version"] = strings.TrimSpace(v)
	}
	dout, err := pgSQL(ctx, "", "SELECT datname, pg_database_size(datname) FROM pg_database WHERE NOT datistemplate AND datname <> 'postgres' ORDER BY datname")
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	dbs := []PGDB{}
	idx := map[string]int{}
	for _, l := range strings.Split(strings.TrimSpace(dout), "\n") {
		f := strings.Split(l, "\t")
		if len(f) < 2 || !mine(f[0]) {
			continue
		}
		size, _ := strconv.ParseFloat(f[1], 64)
		idx[f[0]] = len(dbs)
		dbs = append(dbs, PGDB{Name: f[0], Account: pgOwnerOf(f[0], accounts), SizeMB: float64(int(size/1048576*10)) / 10, Users: map[string]string{}})
	}
	uout, err := pgSQL(ctx, "", "SELECT rolname, rolcanlogin FROM pg_roles WHERE rolname NOT LIKE 'pg\\_%' AND rolname NOT LIKE 'nonepanel\\_%' AND rolname <> 'postgres' ORDER BY rolname")
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	users := []PGUser{}
	for _, l := range strings.Split(strings.TrimSpace(uout), "\n") {
		f := strings.Split(l, "\t")
		if len(f) < 2 || !mine(f[0]) {
			continue
		}
		users = append(users, PGUser{Name: f[0], Account: pgOwnerOf(f[0], accounts), Login: f[1] == "t"})
	}
	// tam yetki: sahip rolüne üyelik; salt okuma: CONNECT var, üyelik yok
	mout, _ := pgSQL(ctx, "", `SELECT r.rolname, m.rolname FROM pg_auth_members a JOIN pg_roles r ON r.oid = a.roleid JOIN pg_roles m ON m.oid = a.member WHERE r.rolname LIKE 'nonepanel\_o\_%'`)
	for _, l := range strings.Split(strings.TrimSpace(mout), "\n") {
		f := strings.Split(l, "\t")
		if len(f) == 2 {
			if i, ok := idx[strings.TrimPrefix(f[0], pgOwnerPfx)]; ok {
				dbs[i].Users[f[1]] = "all"
			}
		}
	}
	for _, d := range dbs {
		for _, u := range users {
			if _, ok := d.Users[u.Name]; ok {
				continue
			}
			if v, err := pgSQL(ctx, "", fmt.Sprintf("SELECT has_database_privilege(%s, %s, 'CONNECT')", pgLit(u.Name), pgLit(d.Name))); err == nil && strings.TrimSpace(v) == "t" {
				d.Users[u.Name] = "readonly"
			}
		}
	}
	out["databases"], out["users"] = dbs, users
	return out, nil
}

func pgNeed() *Error {
	if !pgInstalled() {
		return Errf("not_installed", "PostgreSQL kurulu değil (Servisler → Bileşenler)")
	}
	return nil
}

func pgFullName(account, suffix string) (string, *Error) {
	if err := validate.Username(account); err != nil {
		return "", Errf("invalid_params", "%v", err)
	}
	if !reDBSuffix.MatchString(suffix) {
		return "", Errf("invalid_params", "ad küçük harf, rakam ve alt çizgi olmalı (en fazla 32 karakter)")
	}
	if e := ownAccount(account); e != nil {
		return "", e
	}
	return account + "_" + suffix, nil
}

// pgOwnName tam adın hesaba ait olduğunu doğrular (panel tam adı gönderir)
func pgOwnName(account, name string) *Error {
	if err := validate.Username(account); err != nil {
		return Errf("invalid_params", "%v", err)
	}
	if !strings.HasPrefix(name, account+"_") || !reDBSuffix.MatchString(strings.TrimPrefix(name, account+"_")) {
		return Errf("forbidden", "%s bu hesaba ait değil", name)
	}
	return nil
}

func pgDBCreate(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := pgNeed(); e != nil {
		return nil, e
	}
	db, e := pgFullName(p.Username, p.Name)
	if e != nil {
		return nil, e
	}
	if err := pgCreateDB(ctx, db); err != nil {
		if strings.Contains(err.Error(), "already exists") {
			return nil, Errf("exists", "bu adla bir veritabanı zaten var")
		}
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"name": db}, nil
}

// pgCreateDB veritabanını sahip rolüyle ve yalıtım ayarlarıyla açar (oluşturma ve geri yükleme ortak)
func pgCreateDB(ctx context.Context, db string) error {
	owner := pgOwner(db)
	if _, err := pgSQL(ctx, "", fmt.Sprintf(`CREATE ROLE %s NOLOGIN NOINHERIT;`, pgIdent(owner))); err != nil && !strings.Contains(err.Error(), "already exists") {
		return err
	}
	if _, err := pgSQL(ctx, "", fmt.Sprintf(`CREATE DATABASE %s OWNER %s ENCODING 'UTF8' TEMPLATE template0;`, pgIdent(db), pgIdent(owner))); err != nil {
		return err
	}
	if _, err := pgSQL(ctx, "", fmt.Sprintf(`REVOKE ALL ON DATABASE %s FROM PUBLIC;`, pgIdent(db))); err != nil {
		return err
	}
	_, err := pgSQL(ctx, db, fmt.Sprintf(`ALTER SCHEMA public OWNER TO %s; REVOKE ALL ON SCHEMA public FROM PUBLIC;`, pgIdent(owner)))
	return err
}

// pgDump veritabanının dökümü karantinaya (silmeden önce)
func pgDump(ctx context.Context, db string) (string, error) {
	if err := os.MkdirAll(dbDumpDir, 0o700); err != nil {
		return "", err
	}
	path := filepath.Join(dbDumpDir, "pg-"+db+"-"+time.Now().UTC().Format("20060102T150405Z")+".dump")
	f, err := os.OpenFile(path, os.O_CREATE|os.O_EXCL|os.O_WRONLY, 0o600)
	if err != nil {
		return "", err
	}
	err = pgDumpTo(ctx, db, f, 30*time.Minute)
	f.Close()
	if err != nil {
		os.Remove(path)
		return "", errf("yedek alınamadı, silinmedi: %w", err)
	}
	return path, nil
}

// pgDumpTo özel biçimli döküm (sahiplik ve yetkiler olmadan: geri yüklemede NonePanel yeniden kurar)
func pgDumpTo(ctx context.Context, db string, w io.Writer, timeout time.Duration) error {
	ids, err := userIDs("postgres")
	if err != nil {
		return err
	}
	r, err := execx.RunIO(ctx, timeout, execx.IO{Stdout: w, Low: true}, "/usr/bin/setpriv", "--reuid="+strconv.Itoa(ids[0]), "--regid="+strconv.Itoa(ids[1]), "--clear-groups", "--",
		pgDumpBin, "-Fc", "--no-owner", "--no-privileges", db)
	if err == nil && r.ExitCode != 0 {
		err = errf("%s", firstLine(r.Stderr))
	}
	return err
}

func pgDropDB(ctx context.Context, db string) error {
	if _, err := pgSQL(ctx, "", fmt.Sprintf(`DROP DATABASE IF EXISTS %s WITH (FORCE);`, pgIdent(db))); err != nil {
		return err
	}
	_, _ = pgSQL(ctx, "", fmt.Sprintf(`DROP ROLE IF EXISTS %s;`, pgIdent(pgOwner(db))))
	return nil
}

func pgDBDelete(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Confirm  string `json:"confirm"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := pgNeed(); e != nil {
		return nil, e
	}
	if e := pgOwnName(p.Username, p.Name); e != nil {
		return nil, e
	}
	if p.Confirm != p.Name {
		return nil, Errf("invalid_params", "onay için veritabanının tam adını yaz")
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	backup, err := pgDump(ctx, p.Name)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	// üyelikler ve oturum ayarları rolle birlikte gider; kullanıcılar kalır
	if err := pgDropDB(ctx, p.Name); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"deleted": p.Name, "backup": backup}, nil
}

type pgUserParams struct {
	Username string `json:"username"`
	User     string `json:"user"` // ad (ön eksiz, oluştururken) ya da tam ad
	Password string `json:"password"`
}

func pgUserCreate(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p pgUserParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := pgNeed(); e != nil {
		return nil, e
	}
	name, e := pgFullName(p.Username, p.User)
	if e != nil {
		return nil, e
	}
	if e := validDBPassword(p.Password); e != nil {
		return nil, e
	}
	q := fmt.Sprintf(`CREATE ROLE %s LOGIN INHERIT NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS CONNECTION LIMIT %d PASSWORD %s;`,
		pgIdent(name), pgMaxConn, pgLit(scramHash(p.Password)))
	if _, err := pgSQL(ctx, "", q); err != nil {
		if strings.Contains(err.Error(), "already exists") {
			return nil, Errf("exists", "bu adla bir kullanıcı zaten var")
		}
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"user": name}, nil
}

func pgUserPassword(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p pgUserParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := pgNeed(); e != nil {
		return nil, e
	}
	if e := pgOwnName(p.Username, p.User); e != nil {
		return nil, e
	}
	if e := validDBPassword(p.Password); e != nil {
		return nil, e
	}
	if _, err := pgSQL(ctx, "", fmt.Sprintf(`ALTER ROLE %s PASSWORD %s;`, pgIdent(p.User), pgLit(scramHash(p.Password)))); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"user": p.User}, nil
}

func pgUserDelete(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p pgUserParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := pgNeed(); e != nil {
		return nil, e
	}
	if e := pgOwnName(p.Username, p.User); e != nil {
		return nil, e
	}
	if err := pgDropUser(ctx, p.User); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"deleted": p.User}, nil
}

// pgDropUser kullanıcının yetkilerini her veritabanında kaldırıp rolü siler (sahip olduğu nesne yoktur:
// tam yetkililer sahip rolüyle çalışır; varsa sahip rolüne devredilir)
func pgDropUser(ctx context.Context, user string) error {
	_, _ = pgSQL(ctx, "", fmt.Sprintf(`SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE usename = %s;`, pgLit(user)))
	dbs, _ := pgSQL(ctx, "", "SELECT datname FROM pg_database WHERE datallowconn AND NOT datistemplate AND datname <> 'postgres'")
	for _, db := range strings.Split(strings.TrimSpace(dbs), "\n") {
		if db == "" {
			continue
		}
		_, _ = pgSQL(ctx, db, fmt.Sprintf(`REASSIGN OWNED BY %[1]s TO %[2]s; DROP OWNED BY %[1]s;`, pgIdent(user), pgIdent(pgOwner(db))))
	}
	_, err := pgSQL(ctx, "", fmt.Sprintf(`DROP ROLE IF EXISTS %s;`, pgIdent(user)))
	return err
}

func pgGrant(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		DB       string `json:"db"`
		User     string `json:"user"`
		Level    string `json:"level"` // all | readonly | none
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := pgNeed(); e != nil {
		return nil, e
	}
	if e := pgOwnName(p.Username, p.DB); e != nil {
		return nil, e
	}
	if e := pgOwnName(p.Username, p.User); e != nil {
		return nil, e
	}
	if p.Level != "all" && p.Level != "readonly" && p.Level != "none" {
		return nil, Errf("invalid_params", "yetki all, readonly ya da none olmalı")
	}
	db, u, owner := pgIdent(p.DB), pgIdent(p.User), pgIdent(pgOwner(p.DB))
	// önce her şeyi geri al (seviye değişimi temiz olsun)
	reset := fmt.Sprintf(`REVOKE %[3]s FROM %[2]s; ALTER ROLE %[2]s IN DATABASE %[1]s RESET role; REVOKE ALL ON DATABASE %[1]s FROM %[2]s;`, db, u, owner)
	if _, err := pgSQL(ctx, "", reset); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	inner := fmt.Sprintf(`ALTER DEFAULT PRIVILEGES FOR ROLE %[2]s IN SCHEMA public REVOKE ALL ON TABLES FROM %[1]s;
ALTER DEFAULT PRIVILEGES FOR ROLE %[2]s IN SCHEMA public REVOKE ALL ON SEQUENCES FROM %[1]s;
REVOKE ALL ON ALL TABLES IN SCHEMA public FROM %[1]s; REVOKE ALL ON ALL SEQUENCES IN SCHEMA public FROM %[1]s; REVOKE ALL ON SCHEMA public FROM %[1]s;`, u, owner)
	if _, err := pgSQL(ctx, p.DB, inner); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	switch p.Level {
	case "all":
		q := fmt.Sprintf(`GRANT CONNECT, TEMPORARY ON DATABASE %[1]s TO %[2]s; GRANT %[3]s TO %[2]s; ALTER ROLE %[2]s IN DATABASE %[1]s SET role = %[4]s;`,
			db, u, owner, pgLit(pgOwner(p.DB)))
		if _, err := pgSQL(ctx, "", q); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	case "readonly":
		if _, err := pgSQL(ctx, "", fmt.Sprintf(`GRANT CONNECT ON DATABASE %s TO %s;`, db, u)); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		q := fmt.Sprintf(`GRANT USAGE ON SCHEMA public TO %[1]s; GRANT SELECT ON ALL TABLES IN SCHEMA public TO %[1]s; GRANT SELECT ON ALL SEQUENCES IN SCHEMA public TO %[1]s;
ALTER DEFAULT PRIVILEGES FOR ROLE %[2]s IN SCHEMA public GRANT SELECT ON TABLES TO %[1]s;
ALTER DEFAULT PRIVILEGES FOR ROLE %[2]s IN SCHEMA public GRANT SELECT ON SEQUENCES TO %[1]s;`, u, owner)
		if _, err := pgSQL(ctx, p.DB, q); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	}
	return map[string]any{"db": p.DB, "user": p.User, "level": p.Level}, nil
}

// ------------------------------------------------------------------ hesap olayları

// pgAccountRoles hesabın giriş yapabilen kullanıcıları ve veritabanları
func pgAccountObjects(ctx context.Context, account string) (dbs, users []string) {
	if !pgInstalled() {
		return nil, nil
	}
	like := pgLit(strings.ReplaceAll(account, "_", "\\_") + "\\_%")
	if out, err := pgSQL(ctx, "", "SELECT datname FROM pg_database WHERE datname LIKE "+like); err == nil {
		for _, l := range strings.Split(strings.TrimSpace(out), "\n") {
			if l != "" {
				dbs = append(dbs, l)
			}
		}
	}
	if out, err := pgSQL(ctx, "", "SELECT rolname FROM pg_roles WHERE rolname LIKE "+like); err == nil {
		for _, l := range strings.Split(strings.TrimSpace(out), "\n") {
			if l != "" {
				users = append(users, l)
			}
		}
	}
	sort.Strings(dbs)
	sort.Strings(users)
	return dbs, users
}

// pgSuspend askıya alma / açma: kullanıcıların girişi kapanır, açık bağlantılar kesilir
func pgSuspend(ctx context.Context, account string, suspend bool) {
	_, users := pgAccountObjects(ctx, account)
	for _, u := range users {
		if suspend {
			_, _ = pgSQL(ctx, "", fmt.Sprintf(`ALTER ROLE %s NOLOGIN; SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE usename = %s;`, pgIdent(u), pgLit(u)))
		} else {
			_, _ = pgSQL(ctx, "", fmt.Sprintf(`ALTER ROLE %s LOGIN;`, pgIdent(u)))
		}
	}
}

// pgDropAccount hesap silinirken: veritabanları karantinaya dökülüp silinir, kullanıcılar silinir
func pgDropAccount(ctx context.Context, account string) (backups, warn []string) {
	dbs, users := pgAccountObjects(ctx, account)
	for _, u := range users {
		if err := pgDropUser(ctx, u); err != nil {
			warn = append(warn, u+": "+err.Error())
		}
	}
	for _, db := range dbs {
		b, err := pgDump(ctx, db)
		if err != nil {
			warn = append(warn, db+": "+err.Error())
			continue // dökümü alınamayan veritabanı silinmez
		}
		backups = append(backups, b)
		if err := pgDropDB(ctx, db); err != nil {
			warn = append(warn, db+": "+err.Error())
		}
	}
	return backups, warn
}
