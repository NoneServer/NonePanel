package ops

// Karantinadan geri yükleme (karar #119). Klasörler (kaldırılan alan adı klasörü, Git'in kenara aldığı klasör,
// silinen hesabın dosyaları) hesabın ana dizininde ~/geri-yuklenen/<öğe> altına taşınır; var olan dosyaların
// üzerine hiçbir zaman yazılmaz, kullanıcı dosya yöneticisiyle yerine koyar. Veritabanı dökümleri (MySQL .sql.gz,
// PostgreSQL .dump) aynı adla yeniden oluşturulur; aynı adda veritabanı varsa geri yükleme yapılmaz.
// Sistem dosyaları (tutarlılık denetiminin kaldırdığı yapılandırmalar) geri yüklenmez: NonePanel onları kayıttan üretir.

import (
	"compress/gzip"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"io/fs"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

const (
	restoreFolder = "geri-yuklenen"
	siteLabel     = "system_u:object_r:httpd_user_rw_content_t:s0"
)

var reQDump = regexp.MustCompile(`^(pg-)?([a-z0-9_]+)-\d{8}T\d{6}Z\.(sql\.gz|dump)$`)

func init() {
	register(Op{Name: "quarantine.restore", Run: quarantineRestore})
}

// qOwner öğe adının başındaki hesap adı (hesap adları yalnızca a-z0-9, tire içermez)
func qOwner(name string) string {
	if i := strings.IndexAny(name, "-_"); i > 0 {
		return name[:i]
	}
	return ""
}

func quarantineRestore(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID string `json:"id"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	path, ok := qPath(p.ID)
	if !ok {
		return nil, Errf("invalid_params", "geçersiz öğe")
	}
	var it *QItem
	for _, q := range listQuarantine() {
		if q.ID == p.ID {
			q := q
			it = &q
		}
	}
	if it == nil {
		return nil, Errf("not_found", "öğe karantinada yok")
	}
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 2*time.Hour)
	defer cancel()
	switch it.Kind {
	case "domain", "account":
		return restoreQDir(path, it.Name)
	case "database":
		return restoreQDB(ctx, path, it.Name)
	default:
		return nil, Errf("invalid_params", "sistem dosyaları geri yüklenmez; NonePanel bunları hesap kayıtlarından yeniden üretir (Tutarlılık denetimi)")
	}
}

func restoreQDir(path, name string) (any, *Error) {
	u := qOwner(name)
	acctMu.Lock()
	defer acctMu.Unlock()
	if _, e := loadState(u); e != nil {
		return nil, Errf("not_found", "%s hesabı yok; silinen bir hesabın dosyaları ancak aynı adla bir hesap varken geri yüklenebilir (önce yedekten yeniden oluştur ya da hesabı aç)", u)
	}
	ids, err := userIDs(u)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	home := filepath.Join("/home", u)
	base := filepath.Join(home, restoreFolder)
	if fi, err := os.Lstat(base); err == nil && !fi.IsDir() {
		return nil, Errf("conflict", "~/%s bir klasör değil", restoreFolder)
	}
	if err := os.MkdirAll(base, 0o750); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = os.Lchown(base, ids[0], ids[1])
	dst := filepath.Join(base, name)
	for i := 2; ; i++ {
		if _, err := os.Lstat(dst); os.IsNotExist(err) {
			break
		}
		dst = filepath.Join(base, fmt.Sprintf("%s-%d", name, i))
	}
	if err := os.Rename(path, dst); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	// sahiplik hesaba; sembolik bağlantıların hedefine dokunulmaz. SELinux etiketi site dosyalarınınki
	// (httpd_user_rw_content_t): dosya yöneticisiyle public_html'e taşınınca site 403 vermesin (taşıma etiketi korur)
	_, _ = execx.Run(context.Background(), 10*time.Minute, "/usr/sbin/restorecon", base)
	_ = filepath.WalkDir(dst, func(p string, d fs.DirEntry, err error) error {
		if err != nil {
			return nil
		}
		_ = os.Lchown(p, ids[0], ids[1])
		if d.Type()&fs.ModeSymlink == 0 {
			_ = syscall.Setxattr(p, "security.selinux", []byte(siteLabel+"\x00"), 0)
		}
		return nil
	})
	rel := strings.TrimPrefix(dst, home+"/")
	return map[string]any{"kind": "folder", "username": u, "path": rel}, nil
}

func restoreQDB(ctx context.Context, path, name string) (any, *Error) {
	m := reQDump.FindStringSubmatch(name)
	if m == nil {
		return nil, Errf("invalid_params", "döküm adı tanınmadı")
	}
	pg, db := m[1] == "pg-", m[2]
	u := qOwner(db)
	acctMu.Lock()
	st, e := loadState(u)
	acctMu.Unlock()
	if e != nil {
		return nil, Errf("not_found", "%s hesabı yok; veritabanı ancak sahibi hesap varken geri yüklenebilir", u)
	}
	f, err := os.Open(path)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	defer f.Close()
	if pg {
		if !pgInstalled() {
			return nil, Errf("failed", "PostgreSQL kurulu değil (Servisler → Bileşenler)")
		}
		if out, _ := pgSQL(ctx, "", "SELECT 1 FROM pg_database WHERE datname = "+pgLit(db)); strings.TrimSpace(out) == "1" {
			return nil, Errf("conflict", "%s adında bir veritabanı zaten var; üzerine yazılmaz. Önce onu sil ya da yedekle.", db)
		}
		j := &BackupJob{}
		noRoles := func(func(io.Reader) error) error { return nil }
		dump := func(fn func(io.Reader) error) error { return fn(f) }
		if err := restorePGFrom(ctx, j, st, db, noRoles, dump); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	} else {
		if out, _ := sql(ctx, "SELECT 1 FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = "+sqlStr(db)); strings.TrimSpace(out) == "1" {
			return nil, Errf("conflict", "%s adında bir veritabanı zaten var; üzerine yazılmaz. Önce onu sil ya da yedekle.", db)
		}
		gz, err := gzip.NewReader(f)
		if err != nil {
			return nil, Errf("failed", "döküm okunamadı: %v", err)
		}
		r, err := execx.RunIO(ctx, 2*time.Hour, execx.IO{Stdin: gz, Low: true}, "/usr/bin/mariadb", "--protocol=socket", "--binary-mode")
		if err == nil && r.ExitCode != 0 {
			err = errf("%s", firstLine(r.Stderr))
		}
		if err != nil {
			_, _ = sql(ctx, "DROP DATABASE IF EXISTS "+sqlIdent(db))
			return nil, Errf("failed", "geri yüklenemedi: %v", err)
		}
	}
	// döküm geri yüklendi; karantinadan kalkar
	_ = os.Remove(path)
	return map[string]any{"kind": "database", "username": u, "database": db, "postgres": pg}, nil
}
