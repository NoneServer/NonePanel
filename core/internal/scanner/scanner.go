// Package scanner kötü amaçlı yazılım tarama işçisidir (karar #102): "nonecore scanwork" olarak, hesap
// kullanıcısının kimliğiyle ve hesap kafesinin içinde (bubblewrap + setpriv) çalışır; root olarak çalışmayı
// reddeder. Ana klasörü bağlantıları izlemeden dolaşır, PHP dosyalarında web shell sezgilerini uygular ve
// ClamAV kuruluysa dosya listesini clamscan'e verir. Sonuçlar stdout'a JSON satırları olarak yazılır:
//
//	{"t":"p","phase":"walk|clam","n":..,"total":..}   ilerleme
//	{"t":"hit","path":"public_html/x.php","engine":"clamav|heur","sig":"..","level":"high|medium","size":..,"mtime":..,"sha256":".."}
//	{"t":"done","files":..,"bytes":..,"clamav":true,"skipped":..,"error":""}
package scanner

import (
	"bufio"
	"bytes"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"io/fs"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"syscall"
	"time"
)

const (
	MaxFiles    = 2_000_000
	MaxHits     = 5000
	maxClamSize = 50 << 20 // daha büyük dosyalar ClamAV'e verilmez
	maxHeurRead = 1 << 20  // sezgiler dosyanın ilk 1 MB'ına bakar
	clamscanBin = "/usr/bin/clamscan"
)

type Hit struct {
	T      string `json:"t"`
	Path   string `json:"path"`
	Engine string `json:"engine"`
	Sig    string `json:"sig"`
	Level  string `json:"level"`
	Size   int64  `json:"size"`
	MTime  int64  `json:"mtime"`
	SHA256 string `json:"sha256"`
}

type Done struct {
	T       string `json:"t"`
	Files   int    `json:"files"`
	Bytes   int64  `json:"bytes"`
	ClamAV  bool   `json:"clamav"`
	Skipped int    `json:"skipped"`
	Error   string `json:"error,omitempty"`
}

type rule struct {
	sig   string
	level string
	re    *regexp.Regexp
}

// sezgiler: yalnızca web shell'lere özgü kalıplar (meşru eklentilerde nadiren görülür)
var rules = []rule{
	{"NP.PHP.EvalEncoded", "high", regexp.MustCompile(`(?i)\b(eval|assert)\s*\(\s*(@\s*)?(base64_decode|gzinflate|gzuncompress|gzdecode|str_rot13|strrev|rawurldecode|hex2bin|convert_uudecode)\s*\(`)},
	{"NP.PHP.InputExec", "high", regexp.MustCompile(`(?i)\b(eval|assert|system|shell_exec|passthru|exec|popen|proc_open|pcntl_exec|create_function)\s*\(\s*(@\s*)?(stripslashes\s*\(\s*)?\$_(GET|POST|REQUEST|COOKIE|SERVER|FILES)\b`)},
	{"NP.PHP.VarFuncInput", "high", regexp.MustCompile(`(?i)\$[a-z_][a-z0-9_]*\s*\(\s*(@\s*)?\$_(GET|POST|REQUEST|COOKIE)\s*\[`)},
	{"NP.PHP.PregReplaceE", "high", regexp.MustCompile(`(?i)preg_replace\s*\(\s*['"]/[^'"]*/[a-df-z]*e[a-z]*['"]\s*,`)},
	{"NP.PHP.KnownShell", "high", regexp.MustCompile(`(?i)(filesman|wso\s*shell|b374k|c99shell|r57shell|indoxploit|alfa[\s_-]?shell|uname\s+-a.{0,200}passthru)`)},
}

var reDynamic = regexp.MustCompile(`(?i)\b(eval|assert|create_function|preg_replace|call_user_func)\s*\(`)

var phpExt = map[string]bool{".php": true, ".php3": true, ".php4": true, ".php5": true, ".php7": true, ".php8": true,
	".phtml": true, ".pht": true, ".phar": true, ".inc": true, ".suspected": true}

var hiddenExt = map[string]bool{".jpg": true, ".jpeg": true, ".png": true, ".gif": true, ".ico": true, ".webp": true,
	".bmp": true, ".svg": true, ".txt": true, ".css": true, ".js": true, ".pdf": true}

func emit(w *bufio.Writer, v any) {
	b, _ := json.Marshal(v)
	w.Write(b)
	w.WriteByte('\n')
	w.Flush()
}

// longRun base64 benzeri en uzun kesintisiz dizinin uzunluğu
func longRun(b []byte) int {
	best, cur := 0, 0
	for _, c := range b {
		if c >= 'A' && c <= 'Z' || c >= 'a' && c <= 'z' || c >= '0' && c <= '9' || c == '+' || c == '/' || c == '=' {
			cur++
			if cur > best {
				best = cur
			}
		} else {
			cur = 0
		}
	}
	return best
}

func inUploads(rel string) bool {
	return strings.Contains("/"+strings.ToLower(rel), "/uploads/")
}

// Check bir dosyanın içeriğine sezgileri uygular (testlerde de kullanılır)
func Check(rel string, head []byte) (sig, level string) {
	ext := strings.ToLower(filepath.Ext(rel))
	if phpExt[ext] {
		for _, r := range rules {
			if r.re.Match(head) {
				return r.sig, r.level
			}
		}
		if longRun(head) >= 2000 && reDynamic.Match(head) {
			return "NP.PHP.LongEncoded", "medium"
		}
		if inUploads(rel) {
			t := bytes.TrimSpace(head)
			if len(t) < 200 && bytes.Contains(bytes.ToLower(t), []byte("silence is golden")) {
				return "", ""
			}
			return "NP.PHP.InUploads", "medium"
		}
		return "", ""
	}
	if hiddenExt[ext] && (inUploads(rel) || ext == ".ico") && bytes.Contains(bytes.ToLower(head), []byte("<?php")) {
		return "NP.PHP.Hidden", "medium"
	}
	return "", ""
}

func fileHash(p string) string {
	f, err := os.OpenFile(p, os.O_RDONLY|syscall.O_NOFOLLOW|syscall.O_NONBLOCK, 0)
	if err != nil {
		return ""
	}
	defer f.Close()
	h := sha256.New()
	if _, err := io.Copy(h, io.LimitReader(f, maxClamSize)); err != nil {
		return ""
	}
	return hex.EncodeToString(h.Sum(nil))
}

func readHead(p string) []byte {
	f, err := os.OpenFile(p, os.O_RDONLY|syscall.O_NOFOLLOW|syscall.O_NONBLOCK, 0)
	if err != nil {
		return nil
	}
	defer f.Close()
	if fi, err := f.Stat(); err != nil || !fi.Mode().IsRegular() {
		return nil
	}
	b, _ := io.ReadAll(io.LimitReader(f, maxHeurRead))
	return b
}

// Main "nonecore scanwork" girişi. Ortam: HOME, NP_SCAN_SINCE (unix; 0 = tümü)
func Main() {
	out := bufio.NewWriter(os.Stdout)
	if os.Geteuid() == 0 {
		emit(out, Done{T: "done", Error: "root olarak çalışmaz"})
		os.Exit(2)
	}
	home := filepath.Clean(os.Getenv("HOME"))
	if home == "/" || !filepath.IsAbs(home) {
		emit(out, Done{T: "done", Error: "geçersiz ana klasör"})
		os.Exit(2)
	}
	since, _ := strconv.ParseInt(os.Getenv("NP_SCAN_SINCE"), 10, 64)
	done := Done{T: "done"}
	hits := 0
	type ent struct {
		rel   string
		size  int64
		mtime int64
	}
	var list []ent
	last := time.Now()
	_ = filepath.WalkDir(home, func(p string, d fs.DirEntry, err error) error {
		if err != nil {
			return nil // okunamayan klasör atlanır
		}
		if done.Files >= MaxFiles {
			return filepath.SkipAll
		}
		if !d.Type().IsRegular() {
			return nil // klasörler dolaşılır; bağlantı, aygıt, soket atlanır
		}
		fi, err := d.Info()
		if err != nil {
			return nil
		}
		st, _ := fi.Sys().(*syscall.Stat_t)
		if since > 0 && st != nil && fi.ModTime().Unix() < since && st.Ctim.Sec < since {
			return nil
		}
		rel, _ := filepath.Rel(home, p)
		done.Files++
		done.Bytes += fi.Size()
		if time.Since(last) > 2*time.Second {
			emit(out, map[string]any{"t": "p", "phase": "walk", "n": done.Files})
			last = time.Now()
		}
		if strings.ContainsAny(rel, "\n\r") {
			done.Skipped++
			return nil
		}
		ext := strings.ToLower(filepath.Ext(rel))
		if (phpExt[ext] || hiddenExt[ext]) && fi.Size() <= 20<<20 {
			if sig, lvl := Check(rel, readHead(p)); sig != "" && hits < MaxHits {
				emit(out, Hit{T: "hit", Path: rel, Engine: "heur", Sig: sig, Level: lvl, Size: fi.Size(), MTime: fi.ModTime().Unix(), SHA256: fileHash(p)})
				hits++
			}
		}
		if fi.Size() > maxClamSize {
			done.Skipped++
			return nil
		}
		list = append(list, ent{rel, fi.Size(), fi.ModTime().Unix()})
		return nil
	})
	if _, err := os.Stat(clamscanBin); err == nil && len(list) > 0 {
		done.ClamAV = true
		idx := make(map[string]int, len(list))
		for i, e := range list {
			idx[e.rel] = i
		}
		if err := clam(out, home, list2(list, func(e ent) string { return e.rel }), func(rel, sig string) {
			if hits >= MaxHits {
				return
			}
			if i, ok := idx[rel]; ok {
				e := list[i]
				emit(out, Hit{T: "hit", Path: rel, Engine: "clamav", Sig: sig, Level: "high", Size: e.size, MTime: e.mtime, SHA256: fileHash(filepath.Join(home, rel))})
				hits++
			}
		}); err != nil {
			done.Error = err.Error()
		}
	} else if err == nil {
		done.ClamAV = true
	}
	emit(out, done)
}

func list2[T any](l []T, f func(T) string) []string {
	o := make([]string, len(l))
	for i, x := range l {
		o[i] = f(x)
	}
	return o
}

func clam(out *bufio.Writer, home string, rels []string, found func(rel, sig string)) error {
	tmp, err := os.CreateTemp("", "np-scan-*.list")
	if err != nil {
		return err
	}
	defer os.Remove(tmp.Name())
	set := make(map[string]bool, len(rels))
	w := bufio.NewWriter(tmp)
	for _, r := range rels {
		w.WriteString(filepath.Join(home, r) + "\n")
		set[filepath.Join(home, r)] = true
	}
	w.Flush()
	tmp.Close()
	cmd := exec.Command(clamscanBin, "--infected", "--no-summary", "--stdout", "--verbose", "--file-list="+tmp.Name(),
		"--max-filesize=50M", "--max-scansize=150M", "--cross-fs=no", "--follow-dir-symlinks=0", "--follow-file-symlinks=0")
	cmd.Stderr = io.Discard
	so, err := cmd.StdoutPipe()
	if err != nil {
		return err
	}
	if err := cmd.Start(); err != nil {
		return err
	}
	n, last := 0, time.Now()
	sc := bufio.NewScanner(so)
	sc.Buffer(make([]byte, 64<<10), 1<<20)
	for sc.Scan() {
		line := sc.Text()
		if strings.HasSuffix(line, " FOUND") {
			s := strings.TrimSuffix(line, " FOUND")
			if i := strings.LastIndex(s, ": "); i > 0 && set[s[:i]] {
				rel, _ := filepath.Rel(home, s[:i])
				found(rel, s[i+2:])
				continue
			}
		}
		if strings.HasPrefix(line, "Scanning ") {
			n++
			if time.Since(last) > 2*time.Second {
				emit(out, map[string]any{"t": "p", "phase": "clam", "n": n, "total": len(rels)})
				last = time.Now()
			}
		}
	}
	err = cmd.Wait()
	if ee, ok := err.(*exec.ExitError); ok && ee.ExitCode() == 1 {
		return nil // virüs bulundu
	}
	if err != nil {
		// 2: bazı dosyalar okunamadı vb.; bulunanlar yine raporlandı
		if ee, ok := err.(*exec.ExitError); ok && ee.ExitCode() == 2 {
			return nil
		}
		return fmt.Errorf("clamscan: %v", err)
	}
	return nil
}
