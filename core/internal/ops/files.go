package ops

// Dosya yöneticisi (karar #93). İşlemler hesap kullanıcısının kimliğiyle, yetkisiz bir işçide
// (nonecore fm, internal/fm) yapılır: setpriv ile UID/GID, ek grup yok, yetenek yok, no_new_privs.
// İzinleri çekirdek denetler; işçi ayrıca tüm yolları ana dizine bağlı openat2(RESOLVE_BENEATH) ile
// çözer. Root bu işlemleri hesap seçerek yapar (yine hesap kullanıcısı olarak), müşteri yalnızca kendi
// hesabında (CustomerCore). Yükleme/indirme için panelin depolama klasöründe bir ara klasör kullanılır:
// NoneCore yalnızca panel kullanıcısına ait, bağlantı olmayan, adı rastgele olan dosyaları kabul eder.

import (
	"bytes"
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"io"
	"os"
	"os/user"
	"path"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/fm"
	"noneserver.com/nonecore/internal/validate"
)

var (
	fmBin     = "/usr/bin/nonecore"
	spoolDir  = "/opt/nonepanel/panel/storage/app/np-spool"
	panelUser = "nonepanel"
	// müşteri paneli süreci (karar #158): ayrı kullanıcı, ayrı ara klasör. Klasör zinciri root'a ait; müşteri süreci
	// yalnızca up/ (kendi) ve down/ (grup yazar) içine dosya koyabilir, klasörleri değiştiremez ya da bağlantıyla yönlendiremez.
	cspoolDir         = "/var/lib/nonepanel/cspool"
	customerPanelUser = "nonepanel-c"
	maxDownload       = int64(4 << 30)
	reSpoolName       = regexp.MustCompile(`^[a-f0-9]{32}$`)
)

func init() {
	register(Op{Name: "files.list", ReadOnly: true, Run: filesOp("list", 60*time.Second)})
	register(Op{Name: "files.stat", ReadOnly: true, Run: filesOp("stat", 30*time.Second)})
	register(Op{Name: "files.read", ReadOnly: true, Run: filesOp("read", 60*time.Second)})
	register(Op{Name: "files.write", Run: filesOp("write", 60*time.Second)})
	register(Op{Name: "files.mkdir", Run: filesOp("mkdir", 30*time.Second)})
	register(Op{Name: "files.rename", Run: filesOp("rename", 60*time.Second)})
	register(Op{Name: "files.copy", Run: filesOp("copy", 30*time.Minute)})
	register(Op{Name: "files.delete", Run: filesOp("delete", 30*time.Minute)})
	register(Op{Name: "files.chmod", Run: filesOp("chmod", 30*time.Second)})
	register(Op{Name: "files.extract", Run: filesOp("extract", 30*time.Minute)})
	register(Op{Name: "files.compress", Run: filesOp("compress", 30*time.Minute)})
	register(Op{Name: "files.upload", Run: filesUpload})
	register(Op{Name: "files.download", Run: filesDownload})
}

type filesParams struct {
	Username  string   `json:"username"`
	Path      string   `json:"path"`
	Paths     []string `json:"paths"`
	To        string   `json:"to"`
	Content   *string  `json:"content"`
	MTime     int64    `json:"mtime"`
	New       bool     `json:"new"`
	Overwrite bool     `json:"overwrite"`
	Mode      string   `json:"mode"`
	Format    string   `json:"format"`
	Spool     string   `json:"spool"`
	Name      string   `json:"name"`
	CSpool    bool     `json:"cspool"` // müşteri paneli süreci (aracı ekler)
}

// spoolTarget yükleme/indirme ara klasörü ve sahibi
type spoolTarget struct {
	dir      string
	uid, gid int
	customer bool
}

func spoolFor(customer bool) (spoolTarget, *Error) {
	if !customer {
		uid, gid, e := panelUID()
		return spoolTarget{dir: spoolDir, uid: uid, gid: gid}, e
	}
	u, err := user.Lookup(customerPanelUser)
	if err != nil {
		return spoolTarget{}, Errf("failed", "müşteri paneli kullanıcısı bulunamadı")
	}
	uid, _ := strconv.Atoi(u.Uid)
	gid, _ := strconv.Atoi(u.Gid)
	if e := ensureCSpool(uid, gid); e != nil {
		return spoolTarget{}, e
	}
	return spoolTarget{dir: cspoolDir, uid: uid, gid: gid, customer: true}, nil
}

// ensureCSpool /var/lib/nonepanel/cspool (root:root 0755), up (müşteri 0700), down (root:müşteri 0770).
// Bağlantı (symlink) ya da beklenmeyen sahip varsa reddedilir; NoneCore asla bir bağlantıyı izleyerek chown/yazma yapmaz.
func ensureCSpool(uid, gid int) *Error {
	dirOK := func(p string, wantUID, wantGID int) bool {
		fi, err := os.Lstat(p)
		if err != nil || !fi.IsDir() || fi.Mode()&os.ModeSymlink != 0 {
			return false
		}
		st, ok := fi.Sys().(*syscall.Stat_t)
		return ok && int(st.Uid) == wantUID && (wantGID < 0 || int(st.Gid) == wantGID)
	}
	mk := func(p string, mode os.FileMode, u, g int) *Error {
		if _, err := os.Lstat(p); os.IsNotExist(err) {
			if err := os.Mkdir(p, mode); err != nil {
				return Errf("failed", "%v", err)
			}
			if err := os.Lchown(p, u, g); err != nil {
				return Errf("failed", "%v", err)
			}
			_ = os.Chmod(p, mode)
		}
		if !dirOK(p, u, g) {
			return Errf("forbidden", "ara klasör güvenli değil: %s", p)
		}
		return nil
	}
	if e := mk(cspoolDir, 0o755, 0, 0); e != nil {
		return e
	}
	if e := mk(filepath.Join(cspoolDir, "up"), 0o700, uid, gid); e != nil {
		return e
	}
	return mk(filepath.Join(cspoolDir, "down"), 0o770, 0, gid)
}

func (p *filesParams) account() (AccountState, *Error) {
	if err := validate.Username(p.Username); err != nil {
		return AccountState{}, Errf("invalid_params", "%v", err)
	}
	if e := ownAccount(p.Username); e != nil {
		return AccountState{}, e
	}
	st, e := loadState(p.Username)
	if e != nil {
		return st, e
	}
	if st.UID < 1000 || st.GID < 1000 {
		return st, Errf("failed", "hesabın kullanıcı kimliği geçersiz")
	}
	return st, nil
}

// fmFail işçinin hata kodunu isteğin dilinde mesaja çevirir
func fmFail(f fm.Fail) *Error {
	p := f.Path
	if p == "" {
		p = "/"
	}
	switch f.Code {
	case "not_found":
		return Errf("not_found", "bulunamadı: %s", p)
	case "exists":
		return Errf("conflict", "bu adla bir öğe zaten var: %s", p)
	case "permission":
		return Errf("forbidden", "erişim izni yok: %s", p)
	case "outside":
		return Errf("forbidden", "ana klasörün dışına çıkılamaz: %s", p)
	case "symlink":
		return Errf("invalid_params", "sembolik bağlantı üzerinde bu işlem yapılamaz: %s", p)
	case "not_dir":
		return Errf("invalid_params", "klasör değil: %s", p)
	case "is_dir", "not_file":
		return Errf("invalid_params", "dosya değil: %s", p)
	case "quota":
		return Errf("quota", "disk kotan doldu; yer açıp yeniden dene")
	case "no_space":
		return Errf("failed", "sunucuda boş alan kalmadı")
	case "not_empty":
		return Errf("conflict", "klasör boş değil: %s", p)
	case "invalid_name":
		return Errf("invalid_params", "geçersiz ad: %s", p)
	case "unsafe_mode":
		return Errf("invalid_params", "güvenli olmayan izin: %s. Herkesin yazabileceği izinler (ör. 777, 666) verilemez; dosyalar için 644, klasörler için 755 kullan", f.Path)
	case "protected":
		return Errf("forbidden", "%s klasörü panel tarafından kullanılıyor; silinemez, taşınamaz ve izinleri değiştirilemez (içindekiler serbest)", p)
	case "invalid_mode":
		return Errf("invalid_params", "geçersiz izin: %s (ör. 644, 755)", f.Path)
	case "root":
		return Errf("invalid_params", "ana klasör üzerinde bu işlem yapılamaz")
	case "into_self":
		return Errf("invalid_params", "bir klasör kendi içine taşınamaz ya da kopyalanamaz: %s", p)
	case "too_large":
		return Errf("too_large", "dosya düzenleyicide açılamayacak kadar büyük (en fazla 2 MB); indirip düzenle: %s", p)
	case "binary":
		return Errf("binary", "bu bir metin dosyası değil; indirip açabilirsin: %s", p)
	case "changed":
		return Errf("changed", "dosya sen düzenlerken başka bir yerden değiştirildi: %s", p)
	case "too_many":
		return Errf("too_large", "çok fazla öğe (tek işlemde en fazla 200.000)")
	case "too_deep":
		return Errf("too_large", "klasör yapısı çok derin: %s", p)
	case "bad_archive":
		return Errf("invalid_params", "arşiv okunamadı: %s", p)
	case "unsupported":
		return Errf("invalid_params", "desteklenmeyen arşiv türü (zip, tar, tar.gz): %s", p)
	case "invalid":
		return Errf("invalid_params", "geçersiz istek")
	}
	if f.Detail != "" {
		return Errf("failed", "işlem başarısız: %s", firstLine(f.Detail))
	}
	return Errf("failed", "işlem başarısız: %s", p)
}

// runFM işçiyi hesap kullanıcısı olarak çalıştırır; body (varsa) istek satırından sonra stdin'e akar
func runFM(ctx context.Context, st AccountState, q fm.Request, body io.Reader, out io.Writer, timeout time.Duration) (json.RawMessage, *Error) {
	q.Home = filepath.Join(homeRoot, st.Username)
	hdr, _ := json.Marshal(q)
	in := io.Reader(bytes.NewReader(append(hdr, '\n')))
	if body != nil {
		in = io.MultiReader(in, body)
	}
	var buf bytes.Buffer
	o := execx.IO{Stdin: in, Stdout: &buf, Low: true}
	if out != nil {
		o.Stdout = out
	}
	r, err := execx.RunIO(ctx, timeout, o, "/usr/bin/setpriv",
		"--reuid="+strconv.Itoa(st.UID), "--regid="+strconv.Itoa(st.GID), "--clear-groups",
		"--inh-caps=-all", "--bounding-set=-all", "--no-new-privs", "--", fmBin, "fm")
	if err != nil {
		return nil, Errf("failed", "dosya işlemi başlatılamadı: %v", err)
	}
	if out != nil {
		if r.ExitCode != 0 {
			var f fm.Fail
			if json.Unmarshal([]byte(firstLine(r.Stderr)), &f) == nil && f.Code != "" {
				return nil, fmFail(f)
			}
			return nil, Errf("failed", "işlem başarısız: %s", firstLine(r.Stderr))
		}
		return nil, nil
	}
	var resp struct {
		OK     bool            `json:"ok"`
		Result json.RawMessage `json:"result"`
		Error  *fm.Fail        `json:"error"`
	}
	if json.Unmarshal(buf.Bytes(), &resp) != nil {
		if r.ExitCode != 0 {
			return nil, Errf("failed", "işlem başarısız: %s", firstLine(r.Stderr))
		}
		return nil, Errf("failed", "dosya işleminden beklenmeyen yanıt")
	}
	if !resp.OK {
		if resp.Error == nil {
			return nil, Errf("failed", "işlem başarısız")
		}
		return nil, fmFail(*resp.Error)
	}
	return resp.Result, nil
}

func filesOp(op string, timeout time.Duration) func(context.Context, json.RawMessage) (any, *Error) {
	return func(rctx context.Context, raw json.RawMessage) (any, *Error) {
		var p filesParams
		if e := decodeParams(raw, &p); e != nil {
			return nil, e
		}
		st, e := p.account()
		if e != nil {
			return nil, e
		}
		if len(p.Paths) > 1000 {
			return nil, Errf("invalid_params", "tek işlemde en fazla 1000 öğe seçilebilir")
		}
		if p.Format != "" && p.Format != "zip" && p.Format != "tar.gz" {
			return nil, Errf("invalid_params", "geçersiz arşiv biçimi")
		}
		if p.Content != nil && len(*p.Content) > fm.MaxEdit {
			return nil, Errf("too_large", "dosya düzenleyicide kaydedilemeyecek kadar büyük (en fazla 2 MB)")
		}
		q := fm.Request{Op: op, Path: p.Path, Paths: p.Paths, To: p.To, Content: p.Content, MTime: p.MTime, New: p.New,
			Overwrite: p.Overwrite, Mode: p.Mode, Format: p.Format}
		ctx := rctx
		if !strings.HasPrefix(op, "list") && op != "stat" && op != "read" {
			// uzun işlemler panel isteği zaman aşımına uğrasa da yarıda kesilmesin
			c, cancel := detached(rctx)
			defer cancel()
			ctx = c
		}
		res, e := runFM(ctx, st, q, nil, nil, timeout)
		if e != nil {
			return nil, e
		}
		return res, nil
	}
}

func panelUID() (int, int, *Error) {
	u, err := user.Lookup(panelUser)
	if err != nil {
		return 0, 0, Errf("failed", "panel kullanıcısı bulunamadı")
	}
	uid, _ := strconv.Atoi(u.Uid)
	gid, _ := strconv.Atoi(u.Gid)
	return uid, gid, nil
}

// filesUpload paneldeki ara dosyayı (np-spool/up/<32 hex>) hesabın klasörüne, hesap kullanıcısı olarak yazar
func filesUpload(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p filesParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	st, e := p.account()
	if e != nil {
		return nil, e
	}
	if !reSpoolName.MatchString(p.Spool) {
		return nil, Errf("invalid_params", "geçersiz yükleme")
	}
	if !fm.ValidName(p.Name) {
		return nil, Errf("invalid_params", "geçersiz ad: %s", p.Name)
	}
	sp0, e := spoolFor(p.CSpool)
	if e != nil {
		return nil, e
	}
	puid := sp0.uid
	sp := filepath.Join(sp0.dir, "up", p.Spool)
	defer os.Remove(sp)
	f, err := os.OpenFile(sp, os.O_RDONLY|syscall.O_NOFOLLOW, 0)
	if err != nil {
		return nil, Errf("not_found", "yüklenen dosya bulunamadı; yeniden yükle")
	}
	defer f.Close()
	fi, err := f.Stat()
	if err != nil || !fi.Mode().IsRegular() {
		return nil, Errf("invalid_params", "geçersiz yükleme")
	}
	if s, ok := fi.Sys().(*syscall.Stat_t); !ok || int(s.Uid) != puid || s.Nlink != 1 {
		return nil, Errf("forbidden", "geçersiz yükleme")
	}
	dir, _ := fm.Clean(p.Path)
	q := fm.Request{Op: "upload", Path: path.Join(dir, p.Name), Overwrite: p.Overwrite}
	ctx, cancel := detached(rctx)
	defer cancel()
	return runFM(ctx, st, q, f, nil, 2*time.Hour)
}

type capWriter struct {
	w    io.Writer
	n    int64
	max  int64
	over bool
}

func (c *capWriter) Write(b []byte) (int, error) {
	if c.n+int64(len(b)) > c.max {
		c.over = true
		return 0, io.ErrShortWrite
	}
	n, err := c.w.Write(b)
	c.n += int64(n)
	return n, err
}

// filesDownload dosyayı panelin okuyabileceği tek kullanımlık bir ara dosyaya kopyalar (np-spool/down/<token>)
func filesDownload(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p filesParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	st, e := p.account()
	if e != nil {
		return nil, e
	}
	sp0, e := spoolFor(p.CSpool)
	if e != nil {
		return nil, e
	}
	puid, pgid := sp0.uid, sp0.gid
	rel, _ := fm.Clean(p.Path)
	if rel == "" {
		return nil, Errf("invalid_params", "dosya değil: %s", "/")
	}
	down := filepath.Join(sp0.dir, "down")
	if !sp0.customer {
		if err := os.MkdirAll(down, 0o700); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		_ = os.Chown(spoolDir, puid, pgid)
		_ = os.Chown(down, puid, pgid)
	}
	// eski (alınmamış) indirmeler
	if ents, err := os.ReadDir(down); err == nil {
		for _, d := range ents {
			if fi, err := d.Info(); err == nil && time.Since(fi.ModTime()) > 15*time.Minute {
				_ = os.Remove(filepath.Join(down, d.Name()))
			}
		}
	}
	b := make([]byte, 16)
	_, _ = rand.Read(b)
	token := hex.EncodeToString(b)
	dst := filepath.Join(down, token)
	f, err := os.OpenFile(dst, os.O_WRONLY|os.O_CREATE|os.O_EXCL|syscall.O_NOFOLLOW, 0o600)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	cw := &capWriter{w: f, max: maxDownload}
	ctx, cancel := detached(rctx)
	defer cancel()
	_, fe := runFM(ctx, st, fm.Request{Op: "download", Path: rel}, nil, cw, time.Hour)
	_ = f.Close()
	if cw.over {
		fe = Errf("too_large", "dosya indirmek için çok büyük (en fazla 4 GB); SFTP ile indir")
	}
	if fe != nil {
		_ = os.Remove(dst)
		return nil, fe
	}
	_ = os.Lchown(dst, puid, pgid)
	return map[string]any{"token": token, "name": path.Base(rel), "size": cw.n}, nil
}
