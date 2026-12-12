package fm

// htfind (karar #109): Apache uyumluluk modu için sitenin .htaccess dosyalarını bulur.
// Hesabın kimliğiyle çalışır; bağlantıları izlemez, ana dizinin dışına çıkamaz (openat2 RESOLVE_BENEATH).

import (
	"io"
	"os"
	"path"
	"sort"
	"strings"
	"unicode/utf8"

	"golang.org/x/sys/unix"
)

const (
	htMaxFiles = 300
	htMaxSize  = 64 << 10
	htMaxDepth = 12
	htMaxVisit = 50000
)

// HtFile bulunan .htaccess
type HtFile struct {
	Path    string `json:"path"`
	Content string `json:"content"`
	MTime   int64  `json:"mtime"`
	Skipped string `json:"skipped,omitempty"` // too_large | binary
}

func (w *worker) htfind(rel string) (any, error) {
	fd, err := w.open(rel, unix.O_RDONLY|unix.O_DIRECTORY, 0)
	if err != nil {
		return nil, sysFail(err, rel)
	}
	out := []HtFile{}
	visited, more := 0, false
	var walk func(dfd int, dir string, depth int)
	walk = func(dfd int, dir string, depth int) {
		f := os.NewFile(uintptr(dfd), "dir")
		defer f.Close()
		names, err := f.Readdirnames(-1)
		if err != nil {
			return
		}
		sort.Strings(names)
		for _, n := range names {
			if more {
				return
			}
			visited++
			if visited > htMaxVisit || len(out) >= htMaxFiles {
				more = true
				return
			}
			st, err := lstatAt(dfd, n)
			if err != nil {
				continue
			}
			p := path.Join(dir, n)
			switch st.Mode & unix.S_IFMT {
			case unix.S_IFDIR:
				if depth >= htMaxDepth || n == "node_modules" || n == ".git" {
					continue
				}
				if c, err := openAt(dfd, n, unix.O_RDONLY|unix.O_DIRECTORY|unix.O_NOFOLLOW, 0); err == nil {
					walk(c, p, depth+1)
				}
			case unix.S_IFREG:
				if n != ".htaccess" {
					continue
				}
				h := HtFile{Path: p, MTime: st.Mtim.Sec}
				if st.Size > htMaxSize {
					h.Skipped = "too_large"
					out = append(out, h)
					continue
				}
				c, err := openAt(dfd, n, unix.O_RDONLY|unix.O_NOFOLLOW|unix.O_NONBLOCK|unix.O_NOCTTY, 0)
				if err != nil {
					continue
				}
				r := os.NewFile(uintptr(c), "f")
				b, _ := io.ReadAll(io.LimitReader(r, htMaxSize+1))
				r.Close()
				if len(b) > htMaxSize {
					h.Skipped = "too_large"
				} else if !utf8.Valid(b) || strings.ContainsRune(string(b), 0) {
					h.Skipped = "binary"
				} else {
					h.Content = string(b)
				}
				out = append(out, h)
			}
		}
	}
	walk(fd, rel, 0)
	return map[string]any{"files": out, "more": more}, nil
}
