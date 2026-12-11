package ops

// php.ini metin düzenleyici: dosyanın tamamı panelden düzenlenir. Kaydetmeden önce aday dosya
// PHP'ye okutulur (sözdizimi ve açılış uyarıları), mevcut dosya yedeklenir, son 10 yedek tutulur.

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"
	"unicode/utf8"

	"noneserver.com/nonecore/internal/execx"
)

const (
	iniMaxSize     = 512 << 10
	iniBackupKeep  = 10
	iniBackupStamp = "20060102-150405"
)

var reIniBackup = regexp.MustCompile(`^php\.ini\.nonepanel-[0-9]{8}-[0-9]{6}(-[0-9]{1,2})?$`)

func init() {
	register(Op{Name: "php.ini.raw.get", ReadOnly: true, Run: phpIniRawGet})
	register(Op{Name: "php.ini.raw.set", Run: phpIniRawSet})
	register(Op{Name: "php.ini.raw.restore", Run: phpIniRawRestore})
}

func iniPath(v string) string { return filepath.Join(phpEtc(v), "php.ini") }

func sha(b []byte) string {
	h := sha256.Sum256(b)
	return hex.EncodeToString(h[:])
}

type iniBackup struct {
	Name string `json:"name"`
	At   string `json:"at"`
	Size int64  `json:"size"`
}

func iniBackups(v string) []iniBackup {
	files, _ := filepath.Glob(filepath.Join(phpEtc(v), "php.ini.nonepanel-*"))
	out := []iniBackup{}
	for _, f := range files {
		name := filepath.Base(f)
		if !reIniBackup.MatchString(name) {
			continue
		}
		fi, err := os.Stat(f)
		if err != nil {
			continue
		}
		stamp := strings.TrimPrefix(name, "php.ini.nonepanel-")
		t, _ := time.ParseInLocation(iniBackupStamp, stamp[:len(iniBackupStamp)], time.Local)
		out = append(out, iniBackup{Name: name, At: t.Format(time.RFC3339), Size: fi.Size()})
	}
	sort.Slice(out, func(i, j int) bool { return backupKey(out[i].Name) > backupKey(out[j].Name) })
	return out
}

func phpIniRawGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	v, e := decodeVersion(raw)
	if e != nil {
		return nil, e
	}
	if !phpInstalled(v) {
		return nil, Errf("not_found", "PHP %s kurulu değil", v)
	}
	b, err := os.ReadFile(iniPath(v))
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	ov := readOverrides(v)
	keys := make([]string, 0, len(ov))
	for k := range ov {
		keys = append(keys, k)
	}
	sort.Strings(keys)
	return map[string]any{
		"version": v, "path": iniPath(v), "content": string(b), "sha256": sha(b),
		"backups": iniBackups(v), "overridden": keys, "override_file": iniOverridePath(v),
	}, nil
}

// testIni aday içeriği geçici dosyaya yazıp PHP'ye okutur; sorun varsa ilk satırını döndürür
func testIni(ctx context.Context, v string, content []byte) string {
	f, err := os.CreateTemp("", "nonepanel-php-*.ini")
	if err != nil {
		return err.Error()
	}
	defer os.Remove(f.Name())
	_, _ = f.Write(content)
	_ = f.Chmod(0o600)
	f.Close()
	r, err := execx.Run(ctx, 15*time.Second, phpCLI(v), "-c", f.Name(), "-d", "display_startup_errors=1", "-r", "echo 'ok';")
	if err != nil {
		return err.Error()
	}
	out := strings.TrimSpace(strings.Replace(r.Stdout+"\n"+r.Stderr, "ok", "", 1))
	if r.ExitCode != 0 || strings.Contains(out, "Warning") || strings.Contains(out, "Fatal") ||
		strings.Contains(out, "syntax error") || strings.Contains(out, "Unable to load") || strings.HasPrefix(out, "PHP:") {
		// geçici dosya adı kullanıcıya anlamsız: php.ini olarak göster
		return strings.ReplaceAll(firstLine(out), f.Name(), "php.ini")
	}
	return ""
}

// writeIni mevcut dosyayı yedekleyip yeni içeriği yazar, eski yedekleri budar, PHP'yi yeniden yükler
func writeIni(ctx context.Context, v string, content []byte) (string, error) {
	path := iniPath(v)
	cur, err := os.ReadFile(path)
	if err != nil {
		return "", err
	}
	// aynı saniyede ikinci yedek (ör. yedekten geri dönüş) öncekinin üzerine yazmasın
	base := filepath.Join(phpEtc(v), "php.ini.nonepanel-"+time.Now().Format(iniBackupStamp))
	backup := base
	for n := 2; ; n++ {
		if _, err := os.Lstat(backup); os.IsNotExist(err) {
			break
		}
		if n > 99 {
			return "", errf("yedek adı üretilemedi")
		}
		backup = fmt.Sprintf("%s-%d", base, n)
	}
	if err := writeFileAtomic(backup, cur, 0o644); err != nil {
		return "", errf("yedek alınamadı: %w", err)
	}
	if err := writeFileAtomic(path, content, 0o644); err != nil {
		return "", err
	}
	_ = run(ctx, "/usr/sbin/restorecon", path, backup)
	if bs := iniBackups(v); len(bs) > iniBackupKeep {
		for _, b := range bs[iniBackupKeep:] {
			_ = os.Remove(filepath.Join(phpEtc(v), b.Name))
		}
	}
	reloadPHP(ctx, v)
	return filepath.Base(backup), nil
}

func phpIniRawSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Version string `json:"version"`
		Content string `json:"content"`
		BaseSHA string `json:"base_sha256"` // düzenlemeye başlanan içerik: arada değiştiyse reddedilir
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	v, e := decodeVersion(json.RawMessage(fmt.Sprintf(`{"version":%q}`, p.Version)))
	if e != nil {
		return nil, e
	}
	if !phpInstalled(v) {
		return nil, Errf("not_found", "PHP %s kurulu değil", v)
	}
	content := []byte(strings.ReplaceAll(p.Content, "\r\n", "\n"))
	if len(content) == 0 || len(content) > iniMaxSize || !utf8.Valid(content) || strings.ContainsRune(p.Content, 0) {
		return nil, Errf("invalid_params", "içerik boş olamaz, en fazla 512 KB ve geçerli UTF-8 metin olmalı")
	}
	if content[len(content)-1] != '\n' {
		content = append(content, '\n')
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	cur, err := os.ReadFile(iniPath(v))
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if p.BaseSHA != sha(cur) {
		return nil, Errf("conflict", "php.ini sen düzenlerken değişmiş (başka bir sekme, form ya da sunucuda elle). Sayfayı yenileyip değişikliğini yeniden uygula.")
	}
	if sha(cur) == sha(content) {
		return map[string]any{"changed": false}, nil
	}
	if warn := testIni(ctx, v, content); warn != "" {
		return nil, Errf("php_startup", "kaydedilmedi, PHP bu dosyayla uyarı veriyor: %s", warn)
	}
	backup, err := writeIni(ctx, v, content)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"changed": true, "backup": backup, "sha256": sha(content)}, nil
}

func phpIniRawRestore(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Version string `json:"version"`
		Backup  string `json:"backup"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	v, e := decodeVersion(json.RawMessage(fmt.Sprintf(`{"version":%q}`, p.Version)))
	if e != nil {
		return nil, e
	}
	if !reIniBackup.MatchString(p.Backup) {
		return nil, Errf("invalid_params", "geçersiz yedek adı")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	content, err := os.ReadFile(filepath.Join(phpEtc(v), p.Backup))
	if err != nil {
		return nil, Errf("not_found", "yedek bulunamadı")
	}
	if warn := testIni(ctx, v, content); warn != "" {
		return nil, Errf("php_startup", "yedek bu PHP ile uyarı veriyor (eklenti değişmiş olabilir): %s", warn)
	}
	backup, err := writeIni(ctx, v, content)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"restored": p.Backup, "backup": backup, "sha256": sha(content)}, nil
}

// backupKey sıralama anahtarı: zaman damgası + iki haneli sıra (sırasız = 00)
func backupKey(name string) string {
	stamp := strings.TrimPrefix(name, "php.ini.nonepanel-")
	seq := "00"
	if len(stamp) > len(iniBackupStamp) {
		seq = fmt.Sprintf("%02s", stamp[len(iniBackupStamp)+1:])
	}
	return stamp[:len(iniBackupStamp)] + seq
}
