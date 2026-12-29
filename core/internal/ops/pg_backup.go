package ops

// PostgreSQL yedekleme ve geri yükleme (karar #113).
// Arşivde: db/pg-<veritabanı>.dump (pg_dump -Fc, sahiplik/yetki yok) ve meta/pg-roles.json (kullanıcılar SCRAM
// özetiyle, giriş durumu, veritabanı başına yetki seviyesi). Yedek listesinde PostgreSQL veritabanları "pg:<ad>"
// olarak görünür (MariaDB adlarında ":" olamaz, çakışmaz).
//
// Geri yükleme pg_restore'u süper kullanıcıyla ÇALIŞTIRMAZ: döküm dosyası içindeki SQL ne olursa olsun, bağlantı
// yalnızca o veritabanının sahip rolüne geçebilen geçici bir giriş rolüyledir (TCP, rastgele parola, iş bitince
// silinir). Böylece kurcalanmış bir döküm de hesabın kendi yetkisinin dışına çıkamaz.

import (
	"bufio"
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

const pgRolesEntry = "meta/pg-roles.json"

var reScram = regexp.MustCompile(`^SCRAM-SHA-256\$[0-9]{4,7}:[A-Za-z0-9+/=]{4,64}\$[A-Za-z0-9+/=]{44}:[A-Za-z0-9+/=]{44}$`)

type pgRoleBackup struct {
	Users []struct {
		Name  string `json:"name"`
		Hash  string `json:"hash"`
		Login bool   `json:"login"`
	} `json:"users"`
	Grants map[string]map[string]string `json:"grants"` // veritabanı → kullanıcı → all|readonly
}

// pgEntryPaths yedek listesindeki ada göre arşiv içi yollar (MariaDB ya da PostgreSQL)
func dbEntryPaths(db string) (users, dump string) {
	if n, ok := strings.CutPrefix(db, "pg:"); ok {
		return pgRolesEntry, "db/pg-" + n + ".dump"
	}
	return "meta/db-users.sql", "db/" + db + ".sql"
}

// dbNameFromEntry db/ altındaki dosya adından yedek listesi adı ("" = veritabanı dökümü değil)
func dbNameFromEntry(file string) string {
	if n, ok := strings.CutSuffix(file, ".dump"); ok && strings.HasPrefix(n, "pg-") {
		return "pg:" + strings.TrimPrefix(n, "pg-")
	}
	if n, ok := strings.CutSuffix(file, ".sql"); ok && n != "nonepanel" {
		return n
	}
	return ""
}

func mustJSON(v any) json.RawMessage {
	b, _ := json.Marshal(v)
	return b
}

// pgStage hesabın PostgreSQL veritabanlarını ve rollerini stage altına yazar
func pgStage(ctx context.Context, j *BackupJob, stage, u string) (dbs []string, warns []Msg) {
	if !pgInstalled() {
		return nil, nil
	}
	res, e := pgList(ctx, mustJSON(map[string]string{"username": u}))
	if e != nil {
		return nil, []Msg{newMsg("PostgreSQL: %v", e.Message)}
	}
	m := res.(map[string]any)
	list, _ := m["databases"].([]PGDB)
	users, _ := m["users"].([]PGUser)
	if len(list) == 0 && len(users) == 0 {
		return nil, nil
	}
	rb := pgRoleBackup{Grants: map[string]map[string]string{}}
	for _, us := range users {
		h, err := pgSQL(ctx, "", "SELECT coalesce(rolpassword,'') FROM pg_authid WHERE rolname = "+pgLit(us.Name))
		if err != nil {
			warns = append(warns, newMsg("%s: %v", us.Name, err))
			continue
		}
		rb.Users = append(rb.Users, struct {
			Name  string `json:"name"`
			Hash  string `json:"hash"`
			Login bool   `json:"login"`
		}{us.Name, strings.TrimSpace(h), us.Login})
	}
	for _, d := range list {
		rb.Grants[d.Name] = d.Users
	}
	b, _ := json.MarshalIndent(rb, "", " ")
	_ = os.WriteFile(filepath.Join(stage, pgRolesEntry), b, 0o600)
	for _, d := range list {
		_, rel := dbEntryPaths("pg:" + d.Name)
		path := filepath.Join(stage, rel)
		f, err := os.OpenFile(path, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
		if err != nil {
			warns = append(warns, newMsg("%s: %v", d.Name, err))
			continue
		}
		bw := bufio.NewWriterSize(f, 1<<20)
		err = pgDumpTo(ctx, d.Name, bw, 6*time.Hour)
		_ = bw.Flush()
		f.Close()
		if err != nil {
			os.Remove(path)
			warns = append(warns, newMsg("%s: %v", d.Name, err))
			j.logf("%s: %s (PostgreSQL) yedeklenemedi: %v", u, d.Name, err)
			continue
		}
		dbs = append(dbs, "pg:"+d.Name)
	}
	return dbs, warns
}

// restorePGFrom PostgreSQL veritabanını geri yükler: kullanıcılar (yoksa, kayıtlı özetle), mevcut hal karantinaya,
// yalıtımlı yeniden oluşturma, geçici kısıtlı rolle pg_restore, yetkiler
func restorePGFrom(ctx context.Context, j *BackupJob, st AccountState, db string, roles, dump func(func(io.Reader) error) error) error {
	if !pgInstalled() {
		return errf("PostgreSQL kurulu değil (Servisler → Bileşenler)")
	}
	if e := pgOwnName(st.Username, db); e != nil {
		return errf("veritabanı bu hesaba ait değil: %s", db)
	}
	var rb pgRoleBackup
	_ = roles(func(r io.Reader) error {
		return json.NewDecoder(io.LimitReader(r, 4<<20)).Decode(&rb)
	})
	for _, us := range rb.Users {
		if pgOwnName(st.Username, us.Name) != nil || !reScram.MatchString(us.Hash) {
			j.logf("atlandı (geçersiz kullanıcı kaydı): %.60s", us.Name)
			continue
		}
		login := "LOGIN"
		if !us.Login || st.Status == "suspended" {
			login = "NOLOGIN"
		}
		q := fmt.Sprintf(`CREATE ROLE %s %s INHERIT NOSUPERUSER NOCREATEDB NOCREATEROLE NOREPLICATION NOBYPASSRLS CONNECTION LIMIT %d PASSWORD %s;`,
			pgIdent(us.Name), login, pgMaxConn, pgLit(us.Hash))
		if _, err := pgSQL(ctx, "", q); err != nil && !strings.Contains(err.Error(), "already exists") {
			j.logf("%s: %v", us.Name, err)
		}
	}
	// döküm önce yerel geçici dosyaya (0.1.5): yedekte yoksa mevcut veritabanı silinmez
	df, err := stageDump(dump)
	if err != nil {
		return err
	}
	defer df.Close()
	if out, _ := pgSQL(ctx, "", "SELECT 1 FROM pg_database WHERE datname = "+pgLit(db)); strings.TrimSpace(out) == "1" {
		q, err := pgDump(ctx, db)
		if err != nil {
			return err
		}
		j.logf("%s: mevcut hali karantinaya alındı: %s", db, q)
		if err := pgDropDB(ctx, db); err != nil {
			return err
		}
	}
	if err := pgCreateDB(ctx, db); err != nil {
		return err
	}
	// geçici, yalnızca sahip rolüne geçebilen giriş rolü
	rnd := make([]byte, 6)
	_, _ = rand.Read(rnd)
	tmp := "nonepanel_r_" + hex.EncodeToString(rnd)
	pwb := make([]byte, 24)
	_, _ = rand.Read(pwb)
	pw := hex.EncodeToString(pwb)
	owner := pgOwner(db)
	setup := fmt.Sprintf(`CREATE ROLE %[1]s LOGIN NOINHERIT NOSUPERUSER NOCREATEDB NOCREATEROLE CONNECTION LIMIT 2 PASSWORD %[2]s VALID UNTIL %[5]s;
GRANT %[3]s TO %[1]s; GRANT CONNECT, TEMPORARY ON DATABASE %[4]s TO %[1]s; ALTER ROLE %[1]s IN DATABASE %[4]s SET role = %[6]s;`,
		pgIdent(tmp), pgLit(scramHash(pw)), pgIdent(owner), pgIdent(db), pgLit(time.Now().Add(13*time.Hour).UTC().Format(time.RFC3339)), pgLit(owner))
	if _, err := pgSQL(ctx, "", setup); err != nil {
		return err
	}
	defer func() {
		_, _ = pgSQL(ctx, "", fmt.Sprintf(`SELECT pg_terminate_backend(pid) FROM pg_stat_activity WHERE usename = %s;`, pgLit(tmp)))
		_, _ = pgSQL(ctx, db, fmt.Sprintf(`REASSIGN OWNED BY %[1]s TO %[2]s; DROP OWNED BY %[1]s;`, pgIdent(tmp), pgIdent(owner)))
		_, _ = pgSQL(ctx, "", fmt.Sprintf(`DROP ROLE IF EXISTS %s;`, pgIdent(tmp)))
	}()
	var warnLines string
	err = func(rd io.Reader) error {
		r, err := execx.RunIO(ctx, 12*time.Hour, execx.IO{Stdin: rd, Low: true, Env: []string{"PGPASSWORD=" + pw, "PGCONNECT_TIMEOUT=10"}},
			"/usr/bin/setpriv", "--reuid=65534", "--regid=65534", "--clear-groups", "--",
			"/usr/bin/pg_restore", "-h", "127.0.0.1", "-U", tmp, "-d", db, "--no-owner", "--no-privileges", "--no-acl")
		if err != nil {
			return err
		}
		if r.ExitCode != 0 {
			// pg_restore hata sayısını bildirip devam eder ("errors ignored on restore"): kısmi başarı günlüğe
			if strings.Contains(r.Stderr, "errors ignored on restore") {
				warnLines = r.Stderr
				return nil
			}
			return errf("pg_restore: %s", firstLine(r.Stderr))
		}
		return nil
	}(df)
	if err != nil {
		return err
	}
	if warnLines != "" {
		for _, l := range strings.Split(strings.TrimSpace(warnLines), "\n") {
			if strings.Contains(l, "error") || strings.Contains(l, "ERROR") {
				j.logf("%s: %.200s", db, l)
			}
		}
	}
	for user, level := range rb.Grants[db] {
		if pgOwnName(st.Username, user) != nil || (level != "all" && level != "readonly") {
			continue
		}
		if _, e := pgGrant(ctx, mustJSON(map[string]string{"username": st.Username, "db": db, "user": user, "level": level})); e != nil {
			j.logf("%s → %s: %v", user, db, e.Message)
		}
	}
	return nil
}
