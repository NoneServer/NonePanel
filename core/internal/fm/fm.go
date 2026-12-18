// Package fm dosya yöneticisi işçisi (karar #93). NoneCore bu programı (nonecore fm) hesap kullanıcısının
// kimliğiyle (setpriv, yetkisiz, no_new_privs) çalıştırır: dosya izinlerini çekirdek denetler. Ek olarak
// tüm yollar ana dizine bağlı bir dosya tanıtıcısından openat2(RESOLVE_BENEATH | RESOLVE_NO_MAGICLINKS)
// ile çözülür: "..", mutlak bağlantılar ve ana dizin dışına çıkan sembolik bağlantılar çözülemez. Son
// bileşeni değiştiren işlemler (silme, taşıma, izin) bağlantıyı izlemez. Arşivden bağlantı çıkarılmaz.
//
// Protokol: stdin'in ilk satırı JSON istek; yükleme işleminde ardından ham dosya içeriği gelir.
// stdout: tek satır JSON yanıt; "download" işleminde ham dosya içeriği (hata stderr + çıkış kodu 3).
package fm

import (
	"archive/tar"
	"archive/zip"
	"bufio"
	"compress/gzip"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"os"
	"path"
	"sort"
	"strconv"
	"strings"
	"time"
	"unicode/utf8"

	"golang.org/x/sys/unix"
)

const (
	MaxEdit     = 2 << 20 // düzenleyicide açılabilecek en büyük dosya
	maxEntries  = 200000  // kopyalama/arşivleme/çıkarma başına
	maxDepth    = 64
	maxList     = 10000
	resolveFlag = unix.RESOLVE_BENEATH | unix.RESOLVE_NO_MAGICLINKS
)

// Request işçiye gelen istek
type Request struct {
	Op        string   `json:"op"`
	Home      string   `json:"home"`
	Path      string   `json:"path"`
	Paths     []string `json:"paths,omitempty"`
	To        string   `json:"to,omitempty"`
	Name      string   `json:"name,omitempty"`
	Content   *string  `json:"content,omitempty"`
	MTime     int64    `json:"mtime,omitempty"` // yazarken: dosya bu zamandan sonra değiştiyse "changed"
	New       bool     `json:"new,omitempty"`
	Overwrite bool     `json:"overwrite,omitempty"`
	Mode      string   `json:"mode,omitempty"`
	Format    string   `json:"format,omitempty"` // compress: zip | tar.gz
}

// Fail işçi hatası: kod + ilgili yol (NoneCore isteğin dilinde mesaja çevirir)
type Fail struct {
	Code   string `json:"code"`
	Path   string `json:"path,omitempty"`
	Detail string `json:"detail,omitempty"`
}

func (f *Fail) Error() string { return f.Code + ": " + f.Path + " " + f.Detail }

func fail(code, p string) *Fail { return &Fail{Code: code, Path: p} }

// sysFail sistem hatasını koda çevirir
func sysFail(err error, p string) *Fail {
	var f *Fail
	if errors.As(err, &f) {
		return f
	}
	switch {
	case errors.Is(err, unix.ENOENT):
		return fail("not_found", p)
	case errors.Is(err, unix.EEXIST):
		return fail("exists", p)
	case errors.Is(err, unix.EACCES), errors.Is(err, unix.EPERM):
		return fail("permission", p)
	case errors.Is(err, unix.EXDEV):
		return fail("outside", p)
	case errors.Is(err, unix.ELOOP):
		return fail("symlink", p)
	case errors.Is(err, unix.ENOTDIR):
		return fail("not_dir", p)
	case errors.Is(err, unix.EISDIR):
		return fail("is_dir", p)
	case errors.Is(err, unix.EDQUOT):
		return fail("quota", p)
	case errors.Is(err, unix.ENOSPC):
		return fail("no_space", p)
	case errors.Is(err, unix.ENOTEMPTY):
		return fail("not_empty", p)
	case errors.Is(err, unix.EINVAL):
		return fail("invalid", p)
	case errors.Is(err, unix.ENAMETOOLONG):
		return fail("invalid_name", p)
	}
	return &Fail{Code: "failed", Path: p, Detail: err.Error()}
}

// Clean kullanıcının yolunu ana dizine göre göreli, temiz biçime getirir ("" = ana dizin)
func Clean(p string) (string, *Fail) {
	if len(p) > 4096 || strings.ContainsRune(p, 0) {
		return "", fail("invalid", "")
	}
	c := strings.TrimPrefix(path.Clean("/"+p), "/")
	return c, nil
}

// protectedPaths ana klasörde NonePanel'in kullandığı klasörler (#120): silinemez, taşınamaz, izinleri
// değiştirilemez (içindekiler serbest). Silinirse site, günlükler ya da uygulamalar bozulur.
var protectedPaths = map[string]bool{"public_html": true, "logs": true, "tmp": true, "apps": true, ".ssh": true}

func isProtected(rel string) bool { return protectedPaths[strings.Trim(rel, "/")] }

// ValidName yeni oluşturulacak bir ad
func ValidName(n string) bool {
	return n != "" && n != "." && n != ".." && len(n) <= 255 && !strings.ContainsAny(n, "/\x00")
}

type worker struct{ root int }

func (w *worker) open(rel string, flags int, mode uint32) (int, error) {
	if rel == "" {
		rel = "."
	}
	how := &unix.OpenHow{Flags: uint64(flags | unix.O_CLOEXEC), Resolve: resolveFlag}
	if flags&unix.O_CREAT != 0 {
		how.Mode = uint64(mode)
	}
	for {
		fd, err := unix.Openat2(w.root, rel, how)
		if err == unix.EINTR || err == unix.EAGAIN {
			continue
		}
		return fd, err
	}
}

// openAt bir dizin tanıtıcısına göre (yine onun altında kalarak) açar
func openAt(dir int, name string, flags int, mode uint32) (int, error) {
	how := &unix.OpenHow{Flags: uint64(flags | unix.O_CLOEXEC), Resolve: resolveFlag}
	if flags&unix.O_CREAT != 0 {
		how.Mode = uint64(mode)
	}
	for {
		fd, err := unix.Openat2(dir, name, how)
		if err == unix.EINTR || err == unix.EAGAIN {
			continue
		}
		return fd, err
	}
}

// parent yolun üst dizinini (O_PATH) ve son bileşeni döndürür
func (w *worker) parent(rel string) (int, string, error) {
	if rel == "" {
		return -1, "", fail("root", "")
	}
	dir := path.Dir(rel)
	if dir == "." {
		dir = ""
	}
	fd, err := w.open(dir, unix.O_PATH|unix.O_DIRECTORY, 0)
	if err != nil {
		return -1, "", sysFail(err, dir)
	}
	return fd, path.Base(rel), nil
}

func lstatAt(dir int, name string) (unix.Stat_t, error) {
	var st unix.Stat_t
	err := unix.Fstatat(dir, name, &st, unix.AT_SYMLINK_NOFOLLOW)
	return st, err
}

func kind(m uint32) string {
	switch m & unix.S_IFMT {
	case unix.S_IFDIR:
		return "dir"
	case unix.S_IFREG:
		return "file"
	case unix.S_IFLNK:
		return "link"
	}
	return "other"
}

// Entry liste satırı
type Entry struct {
	Name   string `json:"name"`
	Type   string `json:"type"`
	Size   int64  `json:"size"`
	Mode   string `json:"mode"`
	MTime  int64  `json:"mtime"`
	Target string `json:"target,omitempty"`
	ToDir  bool   `json:"to_dir,omitempty"` // bağlantı ana dizin içinde bir klasörü gösteriyor
	Broken bool   `json:"broken,omitempty"` // bağlantı çözülemiyor ya da ana dizin dışını gösteriyor
}

func (w *worker) list(rel string) (any, error) {
	fd, err := w.open(rel, unix.O_RDONLY|unix.O_DIRECTORY, 0)
	if err != nil {
		return nil, sysFail(err, rel)
	}
	f := os.NewFile(uintptr(fd), "dir")
	defer f.Close()
	names, err := f.Readdirnames(-1)
	if err != nil {
		return nil, sysFail(err, rel)
	}
	sort.Strings(names)
	out := []Entry{}
	more := false
	for _, n := range names {
		if len(out) >= maxList {
			more = true
			break
		}
		st, err := lstatAt(fd, n)
		if err != nil {
			continue
		}
		e := Entry{Name: n, Type: kind(st.Mode), Size: st.Size, Mode: fmt.Sprintf("%04o", st.Mode&0o7777), MTime: st.Mtim.Sec}
		if e.Type == "link" {
			buf := make([]byte, 4096)
			if k, err := unix.Readlinkat(fd, n, buf); err == nil {
				e.Target = string(buf[:k])
			}
			if lf, err := openAt(fd, n, unix.O_PATH, 0); err == nil {
				var ts unix.Stat_t
				if unix.Fstat(lf, &ts) == nil {
					e.ToDir = ts.Mode&unix.S_IFMT == unix.S_IFDIR
					if !e.ToDir {
						e.Size = ts.Size
					}
				}
				unix.Close(lf)
			} else {
				e.Broken = true
			}
		}
		out = append(out, e)
	}
	return map[string]any{"path": rel, "entries": out, "more": more}, nil
}

func (w *worker) stat(rel string) (any, error) {
	if rel == "" {
		return map[string]any{"type": "dir"}, nil
	}
	dfd, name, err := w.parent(rel)
	if err != nil {
		return nil, err
	}
	defer unix.Close(dfd)
	st, err := lstatAt(dfd, name)
	if err != nil {
		return nil, sysFail(err, rel)
	}
	return Entry{Name: name, Type: kind(st.Mode), Size: st.Size, Mode: fmt.Sprintf("%04o", st.Mode&0o7777), MTime: st.Mtim.Sec}, nil
}

func (w *worker) read(rel string) (any, error) {
	fd, err := w.open(rel, unix.O_RDONLY|unix.O_NOCTTY|unix.O_NONBLOCK, 0)
	if err != nil {
		return nil, sysFail(err, rel)
	}
	f := os.NewFile(uintptr(fd), "f")
	defer f.Close()
	var st unix.Stat_t
	if err := unix.Fstat(fd, &st); err != nil {
		return nil, sysFail(err, rel)
	}
	if st.Mode&unix.S_IFMT != unix.S_IFREG {
		return nil, fail("not_file", rel)
	}
	if st.Size > MaxEdit {
		return nil, fail("too_large", rel)
	}
	b, err := io.ReadAll(io.LimitReader(f, MaxEdit+1))
	if err != nil {
		return nil, sysFail(err, rel)
	}
	if len(b) > MaxEdit {
		return nil, fail("too_large", rel)
	}
	if !utf8.Valid(b) || strings.ContainsRune(string(b), 0) {
		return nil, fail("binary", rel)
	}
	return map[string]any{"content": string(b), "mtime": st.Mtim.Sec, "size": st.Size, "mode": fmt.Sprintf("%04o", st.Mode&0o7777)}, nil
}

func tmpName() string {
	b := make([]byte, 8)
	_, _ = rand.Read(b)
	return ".np-" + hex.EncodeToString(b) + ".tmp"
}

// writeFile içeriği geçici dosyaya yazıp atomik olarak yerine taşır; var olanın izinlerini korur
func (w *worker) writeFile(rel string, src io.Reader, newOnly, overwrite bool, mtime int64) (any, error) {
	dfd, name, err := w.parent(rel)
	if err != nil {
		return nil, err
	}
	defer unix.Close(dfd)
	if !ValidName(name) {
		return nil, fail("invalid_name", rel)
	}
	mode := uint32(0o644)
	if st, err := lstatAt(dfd, name); err == nil {
		switch {
		case newOnly || !overwrite:
			return nil, fail("exists", rel)
		case st.Mode&unix.S_IFMT == unix.S_IFLNK:
			return nil, fail("symlink", rel)
		case st.Mode&unix.S_IFMT != unix.S_IFREG:
			return nil, fail("not_file", rel)
		case mtime != 0 && st.Mtim.Sec != mtime:
			return nil, fail("changed", rel)
		}
		mode = st.Mode & 0o7777
	} else if !errors.Is(err, unix.ENOENT) {
		return nil, sysFail(err, rel)
	}
	tmp := tmpName()
	fd, err := openAt(dfd, tmp, unix.O_WRONLY|unix.O_CREAT|unix.O_EXCL|unix.O_NOFOLLOW, 0o600)
	if err != nil {
		return nil, sysFail(err, rel)
	}
	f := os.NewFile(uintptr(fd), "tmp")
	n, err := io.Copy(f, src)
	if err == nil {
		err = f.Chmod(os.FileMode(mode&0o777) | modeBits(mode))
	}
	if err == nil {
		err = f.Sync()
	}
	cerr := f.Close()
	if err == nil {
		err = cerr
	}
	if err == nil {
		flags := uint(0)
		if newOnly || !overwrite {
			flags = unix.RENAME_NOREPLACE
		}
		err = unix.Renameat2(dfd, tmp, dfd, name, flags)
	}
	if err != nil {
		_ = unix.Unlinkat(dfd, tmp, 0)
		return nil, sysFail(err, rel)
	}
	var st unix.Stat_t
	_ = unix.Fstatat(dfd, name, &st, unix.AT_SYMLINK_NOFOLLOW)
	return map[string]any{"path": rel, "size": n, "mtime": st.Mtim.Sec}, nil
}

func modeBits(m uint32) os.FileMode {
	var o os.FileMode
	if m&unix.S_ISUID != 0 {
		o |= os.ModeSetuid
	}
	if m&unix.S_ISGID != 0 {
		o |= os.ModeSetgid
	}
	if m&unix.S_ISVTX != 0 {
		o |= os.ModeSticky
	}
	return o
}

func (w *worker) mkdir(rel string) (any, error) {
	dfd, name, err := w.parent(rel)
	if err != nil {
		return nil, err
	}
	defer unix.Close(dfd)
	if !ValidName(name) {
		return nil, fail("invalid_name", rel)
	}
	if err := unix.Mkdirat(dfd, name, 0o755); err != nil {
		return nil, sysFail(err, rel)
	}
	return map[string]any{"path": rel}, nil
}

func (w *worker) rename(from, to string) (any, error) {
	if from == "" || to == "" {
		return nil, fail("root", "")
	}
	if to == from || strings.HasPrefix(to+"/", from+"/") {
		return nil, fail("into_self", from)
	}
	if isProtected(from) {
		return nil, fail("protected", from)
	}
	if isProtected(to) {
		return nil, fail("protected", to)
	}
	a, an, err := w.parent(from)
	if err != nil {
		return nil, err
	}
	defer unix.Close(a)
	b, bn, err := w.parent(to)
	if err != nil {
		return nil, err
	}
	defer unix.Close(b)
	if !ValidName(bn) {
		return nil, fail("invalid_name", to)
	}
	if err := unix.Renameat2(a, an, b, bn, unix.RENAME_NOREPLACE); err != nil {
		if errors.Is(err, unix.EEXIST) {
			return nil, fail("exists", to)
		}
		return nil, sysFail(err, from)
	}
	return map[string]any{"from": from, "to": to}, nil
}

type counter struct{ n int }

func (c *counter) tick(p string) error {
	c.n++
	if c.n > maxEntries {
		return fail("too_many", p)
	}
	return nil
}

// copyAt kaynağı (sdir/sname) hedefe (ddir/dname) özyinelemeli kopyalar; bağlantılar bağlantı olarak kopyalanır
func copyAt(sdir int, sname string, ddir int, dname string, depth int, c *counter, rel string) error {
	if depth > maxDepth {
		return fail("too_deep", rel)
	}
	if err := c.tick(rel); err != nil {
		return err
	}
	st, err := lstatAt(sdir, sname)
	if err != nil {
		return sysFail(err, rel)
	}
	switch st.Mode & unix.S_IFMT {
	case unix.S_IFLNK:
		buf := make([]byte, 4096)
		k, err := unix.Readlinkat(sdir, sname, buf)
		if err != nil {
			return sysFail(err, rel)
		}
		return sysFailNil(unix.Symlinkat(string(buf[:k]), ddir, dname), rel)
	case unix.S_IFREG:
		in, err := openAt(sdir, sname, unix.O_RDONLY|unix.O_NOFOLLOW, 0)
		if err != nil {
			return sysFail(err, rel)
		}
		fi := os.NewFile(uintptr(in), "in")
		defer fi.Close()
		out, err := openAt(ddir, dname, unix.O_WRONLY|unix.O_CREAT|unix.O_EXCL|unix.O_NOFOLLOW, st.Mode&0o777)
		if err != nil {
			return sysFail(err, rel)
		}
		fo := os.NewFile(uintptr(out), "out")
		_, err = io.Copy(fo, fi)
		if err == nil {
			err = fo.Chmod(os.FileMode(st.Mode & 0o777))
		}
		if cerr := fo.Close(); err == nil {
			err = cerr
		}
		return sysFailNil(err, rel)
	case unix.S_IFDIR:
		if err := unix.Mkdirat(ddir, dname, 0o700); err != nil {
			return sysFail(err, rel)
		}
		sfd, err := openAt(sdir, sname, unix.O_RDONLY|unix.O_DIRECTORY|unix.O_NOFOLLOW, 0)
		if err != nil {
			return sysFail(err, rel)
		}
		sf := os.NewFile(uintptr(sfd), "sd")
		defer sf.Close()
		dfd, err := openAt(ddir, dname, unix.O_PATH|unix.O_DIRECTORY|unix.O_NOFOLLOW, 0)
		if err != nil {
			return sysFail(err, rel)
		}
		defer unix.Close(dfd)
		names, err := sf.Readdirnames(-1)
		if err != nil {
			return sysFail(err, rel)
		}
		for _, n := range names {
			if err := copyAt(sfd, n, dfd, n, depth+1, c, rel+"/"+n); err != nil {
				return err
			}
		}
		return sysFailNil(unix.Fchmodat(ddir, dname, st.Mode&0o777, 0), rel)
	}
	return nil // aygıt, soket vb. atlanır
}

func sysFailNil(err error, p string) error {
	if err == nil {
		return nil
	}
	return sysFail(err, p)
}

func (w *worker) copy(from, to string) (any, error) {
	if from == "" || to == "" {
		return nil, fail("root", "")
	}
	if to == from || strings.HasPrefix(to+"/", from+"/") {
		return nil, fail("into_self", from)
	}
	a, an, err := w.parent(from)
	if err != nil {
		return nil, err
	}
	defer unix.Close(a)
	b, bn, err := w.parent(to)
	if err != nil {
		return nil, err
	}
	defer unix.Close(b)
	if !ValidName(bn) {
		return nil, fail("invalid_name", to)
	}
	if _, err := lstatAt(b, bn); err == nil {
		return nil, fail("exists", to)
	}
	c := &counter{}
	if err := copyAt(a, an, b, bn, 0, c, from); err != nil {
		return nil, err
	}
	return map[string]any{"from": from, "to": to, "items": c.n}, nil
}

// removeAt dizin girdisini (bağlantıyı izlemeden) özyinelemeli siler
func removeAt(dir int, name string, depth int, c *counter, rel string) error {
	if depth > maxDepth {
		return fail("too_deep", rel)
	}
	if err := c.tick(rel); err != nil {
		return err
	}
	st, err := lstatAt(dir, name)
	if err != nil {
		return sysFail(err, rel)
	}
	if st.Mode&unix.S_IFMT != unix.S_IFDIR {
		return sysFailNil(unix.Unlinkat(dir, name, 0), rel)
	}
	fd, err := openAt(dir, name, unix.O_RDONLY|unix.O_DIRECTORY|unix.O_NOFOLLOW, 0)
	if err != nil {
		return sysFail(err, rel)
	}
	f := os.NewFile(uintptr(fd), "d")
	for {
		names, err := f.Readdirnames(1024)
		for _, n := range names {
			if e := removeAt(fd, n, depth+1, c, rel+"/"+n); e != nil {
				f.Close()
				return e
			}
		}
		if err != nil || len(names) == 0 {
			break
		}
	}
	f.Close()
	return sysFailNil(unix.Unlinkat(dir, name, unix.AT_REMOVEDIR), rel)
}

func (w *worker) remove(paths []string) (any, error) {
	c := &counter{}
	done := []string{}
	for _, p := range paths {
		if p == "" {
			return nil, fail("root", "")
		}
		if isProtected(p) {
			return map[string]any{"deleted": done}, fail("protected", p)
		}
		dfd, name, err := w.parent(p)
		if err != nil {
			return map[string]any{"deleted": done}, err
		}
		err = removeAt(dfd, name, 0, c, p)
		unix.Close(dfd)
		if err != nil {
			return map[string]any{"deleted": done}, err
		}
		done = append(done, p)
	}
	return map[string]any{"deleted": done, "items": c.n}, nil
}

func (w *worker) chmod(rel, mode string) (any, error) {
	m, err := strconv.ParseUint(mode, 8, 32)
	if err != nil || m > 0o777 {
		return nil, fail("invalid_mode", mode)
	}
	// herkese yazma izni (ör. 777, 666) ve sahibinin okuyamadığı izin verilmez (#120)
	if m&0o002 != 0 || m&0o400 == 0 {
		return nil, fail("unsafe_mode", mode)
	}
	if isProtected(rel) {
		return nil, fail("protected", rel)
	}
	dfd, name, err := w.parent(rel)
	if err != nil {
		return nil, err
	}
	defer unix.Close(dfd)
	st, err := lstatAt(dfd, name)
	if err != nil {
		return nil, sysFail(err, rel)
	}
	if st.Mode&unix.S_IFMT == unix.S_IFLNK {
		return nil, fail("symlink", rel)
	}
	if err := unix.Fchmodat(dfd, name, uint32(m), 0); err != nil {
		return nil, sysFail(err, rel)
	}
	return map[string]any{"path": rel, "mode": fmt.Sprintf("%04o", m)}, nil
}

// ------------------------------------------------------------------ arşivler

// mkdirAll dest dizini altında (beneath) iç içe klasörleri oluşturur, son klasörün tanıtıcısını döndürür
func mkdirAll(base int, rel string) (int, error) {
	cur, err := unix.Dup(base)
	if err != nil {
		return -1, err
	}
	if rel == "" || rel == "." {
		return cur, nil
	}
	for _, part := range strings.Split(rel, "/") {
		if err := unix.Mkdirat(cur, part, 0o755); err != nil && !errors.Is(err, unix.EEXIST) {
			unix.Close(cur)
			return -1, err
		}
		nfd, err := openAt(cur, part, unix.O_PATH|unix.O_DIRECTORY|unix.O_NOFOLLOW, 0)
		unix.Close(cur)
		if err != nil {
			return -1, err
		}
		cur = nfd
	}
	return cur, nil
}

// entryName arşiv girdisi adını temizler; dışarı çıkan ya da mutlak adlar reddedilir
func entryName(n string) (string, bool) {
	n = strings.ReplaceAll(n, "\\", "/")
	if strings.HasPrefix(n, "/") || strings.ContainsRune(n, 0) {
		return "", false
	}
	c := path.Clean(n)
	if c == "." || c == ".." || strings.HasPrefix(c, "../") {
		return "", false
	}
	for _, p := range strings.Split(c, "/") {
		if len(p) > 255 {
			return "", false
		}
	}
	return c, true
}

func writeEntry(dest int, name string, r io.Reader, mode uint32, overwrite bool) error {
	dir, base := path.Split(name)
	dfd, err := mkdirAll(dest, strings.TrimSuffix(dir, "/"))
	if err != nil {
		return err
	}
	defer unix.Close(dfd)
	flags := unix.O_WRONLY | unix.O_CREAT | unix.O_NOFOLLOW
	if overwrite {
		if st, err := lstatAt(dfd, base); err == nil && st.Mode&unix.S_IFMT != unix.S_IFREG {
			return fail("exists", name)
		}
		flags |= unix.O_TRUNC
	} else {
		flags |= unix.O_EXCL
	}
	fd, err := openAt(dfd, base, flags, mode)
	if err != nil {
		if errors.Is(err, unix.EEXIST) {
			return fail("exists", name)
		}
		return err
	}
	f := os.NewFile(uintptr(fd), "e")
	_, err = io.Copy(f, r)
	if cerr := f.Close(); err == nil {
		err = cerr
	}
	return err
}

func safeMode(m os.FileMode, dir bool) uint32 {
	p := uint32(m.Perm()) | 0o600 // sahibi her zaman okuyup yazabilsin
	if dir {
		p |= 0o700
	}
	return p & 0o755
}

func (w *worker) extract(rel, to string, overwrite bool) (any, error) {
	fd, err := w.open(rel, unix.O_RDONLY, 0)
	if err != nil {
		return nil, sysFail(err, rel)
	}
	f := os.NewFile(uintptr(fd), "a")
	defer f.Close()
	var st unix.Stat_t
	if err := unix.Fstat(fd, &st); err != nil || st.Mode&unix.S_IFMT != unix.S_IFREG {
		return nil, fail("not_file", rel)
	}
	dest, err := w.open(to, unix.O_PATH|unix.O_DIRECTORY, 0)
	if err != nil {
		return nil, sysFail(err, to)
	}
	defer unix.Close(dest)
	c := &counter{}
	skipped := 0
	lower := strings.ToLower(rel)
	put := func(name string, isDir bool, mode os.FileMode, open func() (io.ReadCloser, error)) error {
		n, ok := entryName(name)
		if !ok {
			skipped++
			return nil
		}
		if err := c.tick(n); err != nil {
			return err
		}
		if isDir {
			d, err := mkdirAll(dest, n)
			if err == nil {
				unix.Close(d)
			}
			return sysFailNil(err, n)
		}
		r, err := open()
		if err != nil {
			return &Fail{Code: "bad_archive", Path: rel, Detail: err.Error()}
		}
		defer r.Close()
		if err := writeEntry(dest, n, r, safeMode(mode, false), overwrite); err != nil {
			return sysFail(err, n)
		}
		return nil
	}
	switch {
	case strings.HasSuffix(lower, ".zip"):
		zr, err := zip.NewReader(f, st.Size)
		if err != nil {
			return nil, &Fail{Code: "bad_archive", Path: rel, Detail: err.Error()}
		}
		for _, e := range zr.File {
			m := e.Mode()
			if m&os.ModeSymlink != 0 || (!m.IsDir() && !m.IsRegular()) {
				skipped++
				continue
			}
			if err := put(e.Name, m.IsDir() || strings.HasSuffix(e.Name, "/"), m, e.Open); err != nil {
				return nil, err
			}
		}
	case strings.HasSuffix(lower, ".tar.gz"), strings.HasSuffix(lower, ".tgz"), strings.HasSuffix(lower, ".tar"):
		var r io.Reader = bufio.NewReader(f)
		if !strings.HasSuffix(lower, ".tar") {
			gz, err := gzip.NewReader(r)
			if err != nil {
				return nil, &Fail{Code: "bad_archive", Path: rel, Detail: err.Error()}
			}
			defer gz.Close()
			r = gz
		}
		tr := tar.NewReader(r)
		for {
			h, err := tr.Next()
			if err == io.EOF {
				break
			}
			if err != nil {
				return nil, &Fail{Code: "bad_archive", Path: rel, Detail: err.Error()}
			}
			switch h.Typeflag {
			case tar.TypeDir:
				if err := put(h.Name, true, h.FileInfo().Mode(), nil); err != nil {
					return nil, err
				}
			case tar.TypeReg:
				if err := put(h.Name, false, h.FileInfo().Mode(), func() (io.ReadCloser, error) { return io.NopCloser(tr), nil }); err != nil {
					return nil, err
				}
			default:
				skipped++ // bağlantı, aygıt vb. çıkarılmaz
			}
		}
	default:
		return nil, fail("unsupported", rel)
	}
	return map[string]any{"items": c.n, "skipped": skipped}, nil
}

// addTree dizin girdisini arşive ekler (bağlantılar atlanır)
func addTree(dir int, name, arc string, depth int, c *counter, add func(string, unix.Stat_t, io.Reader) error) error {
	if depth > maxDepth {
		return fail("too_deep", arc)
	}
	if err := c.tick(arc); err != nil {
		return err
	}
	st, err := lstatAt(dir, name)
	if err != nil {
		return sysFail(err, arc)
	}
	switch st.Mode & unix.S_IFMT {
	case unix.S_IFREG:
		fd, err := openAt(dir, name, unix.O_RDONLY|unix.O_NOFOLLOW, 0)
		if err != nil {
			return sysFail(err, arc)
		}
		f := os.NewFile(uintptr(fd), "f")
		defer f.Close()
		return add(arc, st, f)
	case unix.S_IFDIR:
		if err := add(arc+"/", st, nil); err != nil {
			return err
		}
		fd, err := openAt(dir, name, unix.O_RDONLY|unix.O_DIRECTORY|unix.O_NOFOLLOW, 0)
		if err != nil {
			return sysFail(err, arc)
		}
		f := os.NewFile(uintptr(fd), "d")
		defer f.Close()
		names, err := f.Readdirnames(-1)
		if err != nil {
			return sysFail(err, arc)
		}
		sort.Strings(names)
		for _, n := range names {
			if err := addTree(fd, n, arc+"/"+n, depth+1, c, add); err != nil {
				return err
			}
		}
	}
	return nil
}

func (w *worker) compress(paths []string, to, format string) (any, error) {
	if len(paths) == 0 {
		return nil, fail("invalid", "")
	}
	base := path.Dir(paths[0])
	for _, p := range paths {
		if p == "" || path.Dir(p) != base {
			return nil, fail("invalid", p) // aynı klasördeki öğeler
		}
	}
	src, err := w.open(strings.TrimPrefix(base, "."), unix.O_PATH|unix.O_DIRECTORY, 0)
	if err != nil {
		return nil, sysFail(err, base)
	}
	defer unix.Close(src)
	dfd, dname, err := w.parent(to)
	if err != nil {
		return nil, err
	}
	defer unix.Close(dfd)
	if !ValidName(dname) {
		return nil, fail("invalid_name", to)
	}
	tmp := tmpName()
	fd, err := openAt(dfd, tmp, unix.O_WRONLY|unix.O_CREAT|unix.O_EXCL|unix.O_NOFOLLOW, 0o644)
	if err != nil {
		return nil, sysFail(err, to)
	}
	out := os.NewFile(uintptr(fd), "out")
	bw := bufio.NewWriterSize(out, 1<<20)
	c := &counter{}
	var add func(string, unix.Stat_t, io.Reader) error
	var closeAll func() error
	if format == "tar.gz" {
		gz := gzip.NewWriter(bw)
		tw := tar.NewWriter(gz)
		add = func(n string, st unix.Stat_t, r io.Reader) error {
			h := &tar.Header{Name: n, Mode: int64(st.Mode & 0o777), ModTime: time.Unix(st.Mtim.Sec, 0), Typeflag: tar.TypeDir}
			if r != nil {
				h.Typeflag, h.Size = tar.TypeReg, st.Size
			}
			if err := tw.WriteHeader(h); err != nil {
				return err
			}
			if r != nil {
				_, err := io.CopyN(tw, r, st.Size)
				return err
			}
			return nil
		}
		closeAll = func() error {
			if err := tw.Close(); err != nil {
				return err
			}
			return gz.Close()
		}
	} else {
		zw := zip.NewWriter(bw)
		add = func(n string, st unix.Stat_t, r io.Reader) error {
			h := &zip.FileHeader{Name: n, Method: zip.Deflate, Modified: time.Unix(st.Mtim.Sec, 0)}
			h.SetMode(os.FileMode(st.Mode & 0o777))
			if r == nil {
				h.Method = zip.Store
				h.SetMode(os.ModeDir | os.FileMode(st.Mode&0o777))
			}
			wr, err := zw.CreateHeader(h)
			if err != nil {
				return err
			}
			if r != nil {
				_, err = io.Copy(wr, r)
			}
			return err
		}
		closeAll = zw.Close
	}
	for _, p := range paths {
		if err = addTree(src, path.Base(p), path.Base(p), 0, c, add); err != nil {
			break
		}
	}
	if err == nil {
		err = closeAll()
	}
	if err == nil {
		err = bw.Flush()
	}
	if cerr := out.Close(); err == nil {
		err = cerr
	}
	if err == nil {
		err = unix.Renameat2(dfd, tmp, dfd, dname, unix.RENAME_NOREPLACE)
	}
	if err != nil {
		_ = unix.Unlinkat(dfd, tmp, 0)
		if errors.Is(err, unix.EEXIST) {
			return nil, fail("exists", to)
		}
		return nil, sysFail(err, to)
	}
	return map[string]any{"path": to, "items": c.n}, nil
}

// download dosyayı stdout'a ham olarak yazar
func (w *worker) download(rel string, out io.Writer) error {
	fd, err := w.open(rel, unix.O_RDONLY|unix.O_NOCTTY|unix.O_NONBLOCK, 0)
	if err != nil {
		return sysFail(err, rel)
	}
	f := os.NewFile(uintptr(fd), "f")
	defer f.Close()
	var st unix.Stat_t
	if err := unix.Fstat(fd, &st); err != nil || st.Mode&unix.S_IFMT != unix.S_IFREG {
		return fail("not_file", rel)
	}
	_, err = io.Copy(out, f)
	return err
}

// Main "nonecore fm" girişi; yalnızca root olmayan bir kullanıcı olarak çalışır
func Main() {
	enc := json.NewEncoder(os.Stdout)
	reply := func(res any, err error) {
		if err != nil {
			var f *Fail
			if !errors.As(err, &f) {
				f = &Fail{Code: "failed", Detail: err.Error()}
			}
			_ = enc.Encode(map[string]any{"ok": false, "error": f})
			os.Exit(0)
		}
		_ = enc.Encode(map[string]any{"ok": true, "result": res})
		os.Exit(0)
	}
	if os.Geteuid() == 0 || os.Getegid() == 0 {
		reply(nil, &Fail{Code: "failed", Detail: "fm root olarak çalıştırılamaz"})
	}
	unix.Umask(0o022)
	in := bufio.NewReaderSize(os.Stdin, 1<<16)
	line, err := in.ReadBytes('\n')
	if err != nil && len(line) == 0 {
		reply(nil, fail("invalid", ""))
	}
	var q Request
	if err := json.Unmarshal(line, &q); err != nil || !strings.HasPrefix(q.Home, "/") {
		reply(nil, fail("invalid", ""))
	}
	root, err := unix.Open(q.Home, unix.O_PATH|unix.O_DIRECTORY|unix.O_NOFOLLOW|unix.O_CLOEXEC, 0)
	if err != nil {
		reply(nil, sysFail(err, ""))
	}
	w := &worker{root: root}
	cl := func(p string) string {
		c, f := Clean(p)
		if f != nil {
			reply(nil, f)
		}
		return c
	}
	switch q.Op {
	case "list":
		reply(w.list(cl(q.Path)))
	case "stat":
		reply(w.stat(cl(q.Path)))
	case "read":
		reply(w.read(cl(q.Path)))
	case "write":
		if q.Content == nil {
			reply(nil, fail("invalid", ""))
		}
		reply(w.writeFile(cl(q.Path), strings.NewReader(*q.Content), q.New, !q.New, q.MTime))
	case "upload":
		reply(w.writeFile(cl(q.Path), in, false, q.Overwrite, 0))
	case "mkdir":
		reply(w.mkdir(cl(q.Path)))
	case "htfind":
		reply(w.htfind(cl(q.Path)))
	case "rename":
		reply(w.rename(cl(q.Path), cl(q.To)))
	case "copy":
		reply(w.copy(cl(q.Path), cl(q.To)))
	case "delete":
		ps := []string{}
		for _, p := range q.Paths {
			ps = append(ps, cl(p))
		}
		reply(w.remove(ps))
	case "chmod":
		reply(w.chmod(cl(q.Path), q.Mode))
	case "extract":
		reply(w.extract(cl(q.Path), cl(q.To), q.Overwrite))
	case "compress":
		ps := []string{}
		for _, p := range q.Paths {
			ps = append(ps, cl(p))
		}
		reply(w.compress(ps, cl(q.To), q.Format))
	case "download":
		if err := w.download(cl(q.Path), os.Stdout); err != nil {
			b, _ := json.Marshal(sysFail(err, q.Path))
			fmt.Fprintln(os.Stderr, string(b))
			os.Exit(3)
		}
		os.Exit(0)
	}
	reply(nil, fail("invalid", q.Op))
}
