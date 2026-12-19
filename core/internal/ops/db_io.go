package ops

// Veritabanı içe / dışa aktarma (karar #130, müşteri paneli). Dışa aktarma hesabın ~/backups klasörüne
// .sql.gz yazar (dosya hesap kullanıcısı olarak yazılır, kotadan düşer). İçe aktarma hesabın kendi dosyasını
// hesap kullanıcısı olarak okur ve yalnızca o veritabanına yetkili, geçici bir MariaDB kullanıcısıyla yükler:
// dökümdeki USE / CREATE DATABASE atılır, DEFINER'lar geçici kullanıcıya çevrilir; başka veritabanına, GRANT'a
// ya da sunucu dosyalarına (LOAD DATA, INTO OUTFILE) erişemez.

import (
	"compress/gzip"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/fm"
)

var reImportFile = regexp.MustCompile(`(?i)\.sql(\.gz)?$`)

func init() {
	register(Op{Name: "db.export", Run: dbExport})
	register(Op{Name: "db.import", Run: dbImport})
}

func dbOwnedExisting(ctx context.Context, account, name string) (string, AccountState, *Error) {
	full, e := fullName(account, name)
	if e != nil {
		return "", AccountState{}, e
	}
	st, e := loadState(account)
	if e != nil {
		return "", AccountState{}, e
	}
	if out, _ := sql(ctx, "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME="+sqlStr(full)); strings.TrimSpace(out) != "1" {
		return "", AccountState{}, Errf("not_found", "%s yok", full)
	}
	return full, st, nil
}

func dbExport(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 2*time.Hour)
	defer cancel()
	full, st, e := dbOwnedExisting(ctx, p.Username, p.Name)
	if e != nil {
		return nil, e
	}
	// home kökü root'a ait: ~/backups klasörünü root açar, sahibini hesap yapar (bağlantıysa dokunmaz)
	bd := filepath.Join(homeRoot, st.Username, "backups")
	if err := os.Mkdir(bd, 0o750); err != nil && !os.IsExist(err) {
		return nil, Errf("failed", "%v", err)
	}
	if fi, err := os.Lstat(bd); err != nil || !fi.IsDir() {
		return nil, Errf("failed", "~/backups bir klasör değil")
	}
	_ = os.Lchown(bd, st.UID, st.GID)
	_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/restorecon", bd)
	name := fmt.Sprintf("%s-%s.sql.gz", full, time.Now().Format("20060102-150405"))
	pr, pw := io.Pipe()
	errc := make(chan error, 1)
	go func() {
		gz := gzip.NewWriter(pw)
		r, err := execx.RunIO(ctx, 2*time.Hour, execx.IO{Stdout: gz, Low: true}, "/usr/bin/mariadb-dump", "--single-transaction", "--quick",
			"--routines", "--triggers", "--default-character-set=utf8mb4", "--skip-comments", full)
		cerr := gz.Close()
		if err == nil && r.ExitCode != 0 {
			err = fmt.Errorf("%s", firstLine(r.Stderr))
		}
		if err == nil {
			err = cerr
		}
		pw.CloseWithError(err)
		errc <- err
	}()
	_, fe := runFM(ctx, st, fm.Request{Op: "upload", Path: filepath.Join("backups", name), Overwrite: false}, pr, nil, 2*time.Hour)
	pr.Close()
	err := <-errc
	if fe != nil {
		return nil, fe
	}
	if err != nil {
		return nil, Errf("failed", "döküm alınamadı: %v", err)
	}
	return map[string]any{"name": full, "path": "backups/" + name}, nil
}

func dbImport(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Path     string `json:"path"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	rel := strings.TrimPrefix(filepath.Clean("/"+strings.TrimSpace(p.Path)), "/")
	if rel == "" || !reImportFile.MatchString(rel) {
		return nil, Errf("invalid_params", "içe aktarılacak dosya .sql ya da .sql.gz olmalı")
	}
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 2*time.Hour)
	defer cancel()
	full, st, e := dbOwnedExisting(ctx, p.Username, p.Name)
	if e != nil {
		return nil, e
	}
	// içe aktarma, veritabanına yetkili hesabın kendi MariaDB kullanıcısıyla yapılır (root değil); DEFINER'lar ona
	// çevrilir, böylece görünüm ve yordamlar içe aktarmadan sonra da çalışır. Parolası panelde bilinmediğinden
	// içe aktarma süresince geçici parola verilir, bitince eski parola özeti geri yazılır (karar #122'deki yöntem).
	out, _ := sql(ctx, "SELECT DISTINCT User FROM mysql.db WHERE Db="+sqlStr(strings.ReplaceAll(full, "_", "\\_"))+" AND User LIKE "+sqlStr(p.Username+"\\_%")+" AND Insert_priv='Y' AND Create_priv='Y' ORDER BY User LIMIT 1")
	impUser := strings.TrimSpace(out)
	if impUser == "" {
		out, _ = sql(ctx, "SELECT DISTINCT User FROM mysql.db WHERE Db="+sqlStr(full)+" AND User LIKE "+sqlStr(p.Username+"\\_%")+" AND Insert_priv='Y' AND Create_priv='Y' ORDER BY User LIMIT 1")
		impUser = strings.TrimSpace(out)
	}
	if impUser == "" {
		return nil, Errf("no_user", "önce bu veritabanına tam yetkili bir kullanıcı ekle; içe aktarma o kullanıcıyla yapılır")
	}
	hashOut, err := sql(ctx, "SELECT Password FROM mysql.user WHERE User="+sqlStr(impUser)+" AND Host='localhost'")
	hash := strings.TrimSpace(hashOut)
	if err != nil || !regexp.MustCompile(`^\*[0-9A-F]{40}$`).MatchString(hash) {
		return nil, Errf("failed", "kullanıcı %s için içe aktarma hazırlanamadı", impUser)
	}
	pass := migPassword()
	if _, err := sql(ctx, "ALTER USER "+sqlStr(impUser)+"@'localhost' IDENTIFIED BY "+sqlStr(pass)); err != nil {
		return nil, Errf("failed", "içe aktarma hazırlanamadı: %v", err)
	}
	defer func() {
		_, _ = sql(context.Background(), "ALTER USER "+sqlStr(impUser)+"@'localhost' IDENTIFIED BY PASSWORD "+sqlStr(hash))
	}()
	tmpUser := impUser
	pr, pw := io.Pipe()
	go func() {
		_, fe := runFM(ctx, st, fm.Request{Op: "download", Path: rel}, nil, pw, 2*time.Hour)
		if fe != nil {
			pw.CloseWithError(fmt.Errorf("%s", fe.Message))
			return
		}
		pw.Close()
	}()
	cr := &countReader{r: migMaybeGz(pr, rel)}
	t0 := time.Now()
	res, err := execx.RunIO(ctx, 2*time.Hour, execx.IO{Stdin: migSQLFilter(cr, tmpUser), Env: []string{"MYSQL_PWD=" + pass}, Low: true},
		"/usr/bin/mariadb", "--user="+tmpUser, "--host=localhost", "--binary-mode", "--max-allowed-packet=1073741824",
		"--default-character-set=utf8mb4", full)
	pr.Close()
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if res.ExitCode != 0 {
		return nil, Errf("failed", "içe aktarılamadı: %s", firstLine(res.Stderr))
	}
	if cr.n == 0 {
		return nil, Errf("failed", "dosya okunamadı ya da boş: %s", rel)
	}
	return map[string]any{"name": full, "bytes": cr.n, "seconds": int(time.Since(t0).Seconds())}, nil
}
