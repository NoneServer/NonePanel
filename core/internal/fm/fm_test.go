package fm

import (
	"archive/zip"
	"bytes"
	"errors"
	"os"
	"path/filepath"
	"strings"
	"testing"

	"golang.org/x/sys/unix"
)

func newW(t *testing.T) (*worker, string) {
	t.Helper()
	home := t.TempDir()
	fd, err := unix.Open(home, unix.O_PATH|unix.O_DIRECTORY|unix.O_CLOEXEC, 0)
	if err != nil {
		t.Fatal(err)
	}
	t.Cleanup(func() { unix.Close(fd) })
	return &worker{root: fd}, home
}

func code(err error) string {
	var f *Fail
	if errors.As(err, &f) {
		return f.Code
	}
	if err != nil {
		return "err:" + err.Error()
	}
	return ""
}

func TestBasicOps(t *testing.T) {
	w, home := newW(t)
	if _, err := w.mkdir("public_html"); err != nil {
		t.Fatal(err)
	}
	if _, err := w.writeFile("public_html/index.php", strings.NewReader("<?php echo 1;"), true, false, 0); err != nil {
		t.Fatal(err)
	}
	if _, err := w.writeFile("public_html/index.php", strings.NewReader("x"), true, false, 0); code(err) != "exists" {
		t.Fatalf("yeni dosya üzerine yazmamalı: %v", err)
	}
	r, err := w.read("public_html/index.php")
	if err != nil || r.(map[string]any)["content"] != "<?php echo 1;" {
		t.Fatalf("read: %v %v", r, err)
	}
	mt := r.(map[string]any)["mtime"].(int64)
	if _, err := w.writeFile("public_html/index.php", strings.NewReader("<?php echo 2;"), false, true, mt-100); code(err) != "changed" {
		t.Fatalf("değişiklik çakışması yakalanmalı: %v", err)
	}
	_ = os.Chmod(filepath.Join(home, "public_html/index.php"), 0o640)
	if _, err := w.writeFile("public_html/index.php", strings.NewReader("<?php echo 2;"), false, true, mt); err != nil {
		t.Fatal(err)
	}
	if st, _ := os.Stat(filepath.Join(home, "public_html/index.php")); st.Mode().Perm() != 0o640 {
		t.Fatalf("izin korunmalı: %v", st.Mode())
	}
	if _, err := w.copy("public_html", "kopya"); err != nil {
		t.Fatal(err)
	}
	if _, err := w.copy("public_html", "public_html/alt"); code(err) != "into_self" {
		t.Fatalf("kendi içine kopyalama: %v", err)
	}
	if _, err := w.rename("kopya", "tasindi"); err != nil {
		t.Fatal(err)
	}
	if _, err := w.rename("tasindi", "public_html"); code(err) != "protected" {
		t.Fatalf("panel klasörünün üzerine taşıma: %v", err)
	}
	if _, err := w.remove([]string{"public_html"}); code(err) != "protected" {
		t.Fatalf("panel klasörü silinmemeli: %v", err)
	}
	if _, err := w.rename("public_html", "baska"); code(err) != "protected" {
		t.Fatalf("panel klasörü taşınmamalı: %v", err)
	}
	if _, err := w.chmod("tasindi/index.php", "777"); code(err) != "unsafe_mode" {
		t.Fatalf("herkese yazma izni verilmemeli: %v", err)
	}
	if _, err := w.chmod("tasindi/index.php", "600"); err != nil {
		t.Fatal(err)
	}
	if _, err := w.chmod("tasindi/index.php", "4755"); code(err) != "invalid_mode" {
		t.Fatalf("setuid reddedilmeli: %v", err)
	}
	l, err := w.list("")
	if err != nil || len(l.(map[string]any)["entries"].([]Entry)) != 2 {
		t.Fatalf("list: %v %v", l, err)
	}
	if _, err := w.remove([]string{"tasindi"}); err != nil {
		t.Fatal(err)
	}
	if _, err := os.Stat(filepath.Join(home, "tasindi")); !os.IsNotExist(err) {
		t.Fatal("silinmedi")
	}
	if _, err := w.remove([]string{""}); code(err) != "root" {
		t.Fatalf("ana dizin silinmemeli: %v", err)
	}
}

func TestEscape(t *testing.T) {
	w, home := newW(t)
	outside := t.TempDir()
	_ = os.WriteFile(filepath.Join(outside, "gizli"), []byte("x"), 0o644)
	_ = os.Symlink(outside, filepath.Join(home, "dis"))
	_ = os.Symlink("/etc/passwd", filepath.Join(home, "passwd"))
	_ = os.Mkdir(filepath.Join(home, "ic"), 0o755)
	_ = os.WriteFile(filepath.Join(home, "ic/a.txt"), []byte("merhaba"), 0o644)
	_ = os.Symlink("ic/a.txt", filepath.Join(home, "icbag"))

	if _, err := w.read("dis/gizli"); err == nil {
		t.Fatal("dışarıyı gösteren bağlantı üzerinden okunmamalı")
	}
	if _, err := w.read("passwd"); err == nil {
		t.Fatal("mutlak bağlantı okunmamalı")
	}
	if _, err := w.list("dis"); err == nil {
		t.Fatal("dışarıyı listelememeli")
	}
	if _, err := w.read("../" + filepath.Base(outside) + "/gizli"); err == nil {
		// Clean bunu zaten kırpar; doğrudan worker'a gelirse de openat2 reddetmeli
		t.Fatal(".. ile çıkılmamalı")
	}
	if r, err := w.read("icbag"); err != nil || r.(map[string]any)["content"] != "merhaba" {
		t.Fatalf("içerideki bağlantı okunabilmeli: %v", err)
	}
	if _, err := w.writeFile("passwd", strings.NewReader("x"), false, true, 0); code(err) != "symlink" {
		t.Fatalf("bağlantının üzerine yazılmamalı: %v", err)
	}
	if _, err := w.chmod("passwd", "755"); code(err) != "symlink" {
		t.Fatalf("bağlantıda izin değişmemeli: %v", err)
	}
	// bağlantıyı silmek hedefi silmez
	if _, err := w.remove([]string{"dis"}); err != nil {
		t.Fatal(err)
	}
	if _, err := os.Stat(filepath.Join(outside, "gizli")); err != nil {
		t.Fatal("bağlantı silinirken hedef silindi")
	}
	l, _ := w.list("")
	for _, e := range l.(map[string]any)["entries"].([]Entry) {
		if e.Name == "passwd" && !e.Broken {
			t.Fatal("dışarıyı gösteren bağlantı kırık işaretlenmeli")
		}
		if e.Name == "icbag" && e.Broken {
			t.Fatal("içerideki bağlantı kırık sayılmamalı")
		}
	}
	if c, _ := Clean("../../etc/passwd"); c != "etc/passwd" {
		t.Fatalf("Clean: %q", c)
	}
}

func TestArchives(t *testing.T) {
	w, home := newW(t)
	_ = os.MkdirAll(filepath.Join(home, "site/css"), 0o755)
	_ = os.WriteFile(filepath.Join(home, "site/index.html"), []byte("<h1>x</h1>"), 0o644)
	_ = os.WriteFile(filepath.Join(home, "site/css/a.css"), []byte("body{}"), 0o644)
	for _, f := range []string{"zip", "tar.gz"} {
		name := "yedek." + f
		if _, err := w.compress([]string{"site"}, name, f); err != nil {
			t.Fatalf("%s: %v", f, err)
		}
		_ = os.Mkdir(filepath.Join(home, "cik-"+f), 0o755)
		r, err := w.extract(name, "cik-"+f, false)
		if err != nil {
			t.Fatalf("extract %s: %v", f, err)
		}
		if b, _ := os.ReadFile(filepath.Join(home, "cik-"+f, "site/css/a.css")); string(b) != "body{}" {
			t.Fatalf("%s içerik: %q (%v)", f, b, r)
		}
		if _, err := w.extract(name, "cik-"+f, false); code(err) != "exists" {
			t.Fatalf("üzerine yazma kapalıyken hata vermeli: %v", err)
		}
		if _, err := w.extract(name, "cik-"+f, true); err != nil {
			t.Fatalf("üzerine yaz: %v", err)
		}
	}
	// zararlı zip: ../ ile kaçma, mutlak yol, bağlantı
	var buf bytes.Buffer
	zw := zip.NewWriter(&buf)
	for _, n := range []string{"../kacis.txt", "/etc/kacis", "iyi/dosya.txt"} {
		wr, _ := zw.Create(n)
		_, _ = wr.Write([]byte("x"))
	}
	h := &zip.FileHeader{Name: "bag"}
	h.SetMode(os.ModeSymlink | 0o777)
	wr, _ := zw.CreateHeader(h)
	_, _ = wr.Write([]byte("/etc"))
	_ = zw.Close()
	_ = os.WriteFile(filepath.Join(home, "kotu.zip"), buf.Bytes(), 0o644)
	_ = os.Mkdir(filepath.Join(home, "hedef"), 0o755)
	r, err := w.extract("kotu.zip", "hedef", false)
	if err != nil {
		t.Fatal(err)
	}
	if r.(map[string]any)["skipped"] != 3 {
		t.Fatalf("3 girdi atlanmalı: %v", r)
	}
	if _, err := os.Stat(filepath.Join(home, "kacis.txt")); err == nil {
		t.Fatal("zip-slip")
	}
	if _, err := os.Lstat(filepath.Join(home, "hedef/bag")); err == nil {
		t.Fatal("arşivden bağlantı çıkarılmamalı")
	}
	if _, err := os.Stat(filepath.Join(home, "hedef/iyi/dosya.txt")); err != nil {
		t.Fatal("geçerli girdi çıkarılmalı")
	}
	// hedef klasördeki dışarı bağlantı üzerinden yazılamaz
	outside := t.TempDir()
	_ = os.Symlink(outside, filepath.Join(home, "hedef/iyi2"))
	var b2 bytes.Buffer
	z2 := zip.NewWriter(&b2)
	w2, _ := z2.Create("iyi2/kacis.txt")
	_, _ = w2.Write([]byte("x"))
	_ = z2.Close()
	_ = os.WriteFile(filepath.Join(home, "k2.zip"), b2.Bytes(), 0o644)
	if _, err := w.extract("k2.zip", "hedef", false); err == nil {
		t.Fatal("bağlantı üzerinden dışarı yazılmamalı")
	}
	if _, err := os.Stat(filepath.Join(outside, "kacis.txt")); err == nil {
		t.Fatal("dışarı yazıldı")
	}
}
