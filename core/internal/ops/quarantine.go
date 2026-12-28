package ops

// Karantina (karar #65): silinen hesap klasörleri, silinmeden önce alınan veritabanı yedekleri ve tutarlılık
// denetiminin kaldırdığı dosyalar /home/.nonepanel-quarantine altında tutulur. Saklama süresi dolanlar günde
// bir kez silinir (varsayılan 14 gün; 0 = hiç silme). Elle silme de buradan.

import (
	"context"
	"encoding/json"
	"io/fs"
	"log"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"syscall"
	"time"
)

const quarantineConf = "/etc/nonepanel/quarantine.json"

var reQTime = regexp.MustCompile(`(\d{8}T\d{6}Z)`)

type QItem struct {
	ID      string    `json:"id"`   // karantina köküne göre yol (ör. databases/alpha_wp-…sql.gz)
	Kind    string    `json:"kind"` // account | database | file | domain
	Name    string    `json:"name"`
	Bytes   int64     `json:"bytes"`
	Created time.Time `json:"created"`
	Expires time.Time `json:"expires,omitempty"`
}

func init() {
	register(Op{Name: "quarantine.list", ReadOnly: true, Run: quarantineList})
	register(Op{Name: "quarantine.purge", Run: quarantinePurge})
	register(Op{Name: "quarantine.config.set", Run: quarantineConfigSet})
}

func retentionDays() int {
	c := struct {
		Days *int `json:"retention_days"`
	}{}
	if b, err := os.ReadFile(quarantineConf); err == nil {
		_ = json.Unmarshal(b, &c)
	}
	if c.Days == nil {
		return 14
	}
	return *c.Days
}

func dirSize(p string) int64 {
	var n int64
	_ = filepath.WalkDir(p, func(_ string, d fs.DirEntry, err error) error {
		if err == nil && !d.IsDir() {
			if i, err := d.Info(); err == nil {
				n += i.Size()
			}
		}
		return nil
	})
	return n
}

func qCreated(name string, fi os.FileInfo) time.Time {
	if m := reQTime.FindString(name); m != "" {
		if t, err := time.Parse("20060102T150405Z", m); err == nil {
			return t
		}
	}
	return fi.ModTime().UTC()
}

func listQuarantine() []QItem {
	days := retentionDays()
	out := []QItem{}
	add := func(rel, kind string, fi os.FileInfo, size int64) {
		name := filepath.Base(rel)
		it := QItem{ID: rel, Kind: kind, Name: name, Bytes: size, Created: qCreated(name, fi)}
		if days > 0 {
			it.Expires = it.Created.Add(time.Duration(days) * 24 * time.Hour)
		}
		out = append(out, it)
	}
	entries, _ := os.ReadDir(quarantineDir)
	for _, e := range entries {
		fi, err := e.Info()
		if err != nil {
			continue
		}
		switch {
		case e.IsDir() && e.Name() == "domains":
			sub, _ := os.ReadDir(filepath.Join(quarantineDir, e.Name()))
			for _, f := range sub {
				if fi2, err := f.Info(); err == nil && f.IsDir() {
					add("domains/"+f.Name(), "domain", fi2, dirSize(filepath.Join(quarantineDir, "domains", f.Name())))
				}
			}
		case e.IsDir() && (e.Name() == "databases" || e.Name() == "files"):
			sub, _ := os.ReadDir(filepath.Join(quarantineDir, e.Name()))
			for _, f := range sub {
				if fi2, err := f.Info(); err == nil && !f.IsDir() {
					kind := "file"
					if e.Name() == "databases" {
						kind = "database"
					}
					add(e.Name()+"/"+f.Name(), kind, fi2, fi2.Size())
				}
			}
		case e.IsDir():
			add(e.Name(), "account", fi, dirSize(filepath.Join(quarantineDir, e.Name())))
		}
	}
	sort.Slice(out, func(i, j int) bool { return out[i].Created.After(out[j].Created) })
	return out
}

// qPath karantina içinde kalan güvenli yol
func qPath(id string) (string, bool) {
	clean := filepath.Clean("/" + id)
	if clean == "/" || strings.Contains(id, "\x00") {
		return "", false
	}
	p := filepath.Join(quarantineDir, clean)
	if !strings.HasPrefix(p, quarantineDir+"/") || p == filepath.Join(quarantineDir, "databases") || p == filepath.Join(quarantineDir, "files") || p == filepath.Join(quarantineDir, "domains") {
		return "", false
	}
	return p, true
}

func quarantineList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	items := listQuarantine()
	var total int64
	for _, i := range items {
		total += i.Bytes
	}
	return map[string]any{"items": items, "retention_days": retentionDays(), "total_bytes": total}, nil
}

func quarantinePurge(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		IDs     []string `json:"ids"`
		Expired bool     `json:"expired"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if len(p.IDs) == 0 && !p.Expired {
		return nil, Errf("invalid_params", "ids ya da expired gerekli")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	deleted, failed := purge(ctx, p.IDs, p.Expired)
	return map[string]any{"deleted": deleted, "failed": failed}, nil
}

func purge(ctx context.Context, ids []string, expired bool) (deleted []string, failed map[string]string) {
	deleted, failed = []string{}, map[string]string{}
	want := map[string]bool{}
	for _, id := range ids {
		want[id] = true
	}
	now := time.Now()
	for _, it := range listQuarantine() {
		if !want[it.ID] && !(expired && !it.Expires.IsZero() && now.After(it.Expires)) {
			continue
		}
		path, ok := qPath(it.ID)
		if !ok {
			failed[it.ID] = T(ctx, "geçersiz yol")
			continue
		}
		if err := os.RemoveAll(path); err != nil {
			failed[it.ID] = err.Error()
			continue
		}
		deleted = append(deleted, it.ID)
	}
	for id := range want { // listede olmayan kimlikler
		found := false
		for _, d := range deleted {
			found = found || d == id
		}
		if _, f := failed[id]; !found && !f {
			failed[id] = T(ctx, "bulunamadı")
		}
	}
	return
}

func quarantineConfigSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Days *int `json:"retention_days"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Days == nil || *p.Days < 0 || *p.Days > 365 {
		return nil, Errf("invalid_params", "retention_days 0–365 olmalı (0 = otomatik silme yok)")
	}
	b, _ := json.Marshal(map[string]int{"retention_days": *p.Days})
	if err := writeFileAtomic(quarantineConf, append(b, '\n'), 0o600); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"retention_days": *p.Days}, nil
}

// StartHousekeeping günde bir kez süresi dolan karantina öğelerini siler (ilk tur açılıştan 5 dk sonra).
func StartHousekeeping(ctx context.Context) {
	go func() {
		t := time.NewTimer(5 * time.Minute)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
			acctMu.Lock()
			if n := qDisownAll(); n > 0 {
				log.Printf("karantina: %d öğenin sahipliği root'a çevrildi (hesap kotasından düşmesin)", n)
			}
			acctMu.Unlock()
			if retentionDays() > 0 {
				acctMu.Lock()
				d, f := purge(ctx, nil, true)
				acctMu.Unlock()
				if len(d) > 0 || len(f) > 0 {
					log.Printf("karantina temizliği: %d silindi, %d hata %v", len(d), len(f), f)
				}
			}
			t.Reset(24 * time.Hour)
		}
	}()
}

// moveDirToQuarantine bir alan adı klasörünü karantinaya taşır (/home içinde: rename).
func moveDirToQuarantine(path, name string) (string, error) {
	dir := filepath.Join(quarantineDir, "domains")
	if err := os.MkdirAll(dir, 0o700); err != nil {
		return "", err
	}
	_ = os.Chmod(quarantineDir, 0o700)
	dst := filepath.Join(dir, name+"-"+time.Now().UTC().Format("20060102T150405Z"))
	if err := os.Rename(path, dst); err != nil {
		return "", err
	}
	qDisown(dst)
	return dst, nil
}

// qDisown karantinadaki öğenin sahipliğini root'a çevirir: dosyalar hesabın disk ve dosya sayısı kotasından düşmez
// (müşteri karantinayı temizleyemez), uid ileride başka hesaba verilirse eski dosyalara erişilemez. Geri
// yüklemede (restoreQDir) sahiplik yeniden hesaba verilir.
func qDisown(path string) {
	_ = filepath.WalkDir(path, func(p string, d fs.DirEntry, err error) error {
		if err == nil {
			_ = os.Lchown(p, 0, 0)
		}
		return nil
	})
}

// qDisownAll eski sürümlerin hesaba ait bıraktığı karantina öğelerini root'a çevirir (yalnızca kökü root olmayanlar)
func qDisownAll() int {
	n := 0
	var walk func(dir string, depth int)
	walk = func(dir string, depth int) {
		entries, _ := os.ReadDir(dir)
		for _, e := range entries {
			p := filepath.Join(dir, e.Name())
			if depth == 0 && e.IsDir() && (e.Name() == "domains" || e.Name() == "files") {
				walk(p, 1)
				continue
			}
			fi, err := os.Lstat(p)
			if err != nil {
				continue
			}
			if st, ok := fi.Sys().(*syscall.Stat_t); ok && (st.Uid != 0 || st.Gid != 0) {
				qDisown(p)
				n++
			}
		}
	}
	walk(quarantineDir, 0)
	return n
}
