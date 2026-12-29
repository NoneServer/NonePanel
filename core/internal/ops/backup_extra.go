package ops

// Yedek ek işlemleri (karar #97): arşiv indirme, silinmiş hesabın yedekteki kaydını okuma (yeniden oluşturma
// için), dış hedefin şifre anahtarını yeniden gösterme.

import (
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"path/filepath"
	"strings"
	"syscall"
	"time"

	"golang.org/x/sys/unix"

	"noneserver.com/nonecore/internal/validate"
)

func init() {
	register(Op{Name: "backup.download", Run: backupDownload})
	register(Op{Name: "backup.meta", ReadOnly: true, Run: backupMeta})
	register(Op{Name: "backup.dest.key", Run: destKey})
}

// spoolDownload kaynağı panelin tek kullanımlık indirme klasörüne kopyalar (XFS'te reflink: anında, yer kaplamaz)
func spoolDownload(src *os.File, customer bool) (string, int64, *Error) {
	sp0, e := spoolFor(customer)
	if e != nil {
		return "", 0, e
	}
	puid, pgid := sp0.uid, sp0.gid
	down := filepath.Join(sp0.dir, "down")
	if !customer {
		if err := os.MkdirAll(down, 0o700); err != nil {
			return "", 0, Errf("failed", "%v", err)
		}
		_ = os.Chown(spoolDir, puid, pgid)
		_ = os.Chown(down, puid, pgid)
	}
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
		return "", 0, Errf("failed", "%v", err)
	}
	fi, _ := src.Stat()
	if unix.IoctlFileClone(int(f.Fd()), int(src.Fd())) != nil {
		// reflink yok (farklı dosya sistemi): boş alan yetiyorsa kopyala
		var sfs unix.Statfs_t
		if unix.Fstatfs(int(f.Fd()), &sfs) == nil && int64(sfs.Bavail)*int64(sfs.Bsize) < fi.Size()+(512<<20) {
			f.Close()
			_ = os.Remove(dst)
			return "", 0, Errf("no_space", "indirme için geçici alan yetersiz (%s gerekiyor)", humanSize(fi.Size()))
		}
		if _, err := io.Copy(f, src); err != nil {
			f.Close()
			_ = os.Remove(dst)
			return "", 0, Errf("failed", "%v", err)
		}
	}
	if err := f.Close(); err != nil {
		_ = os.Remove(dst)
		return "", 0, Errf("failed", "%v", err)
	}
	_ = os.Lchown(dst, puid, pgid)
	return token, fi.Size(), nil
}

func humanSize(n int64) string {
	switch {
	case n >= 1<<30:
		return fmt.Sprintf("%.1f GB", float64(n)/(1<<30))
	case n >= 1<<20:
		return fmt.Sprintf("%.1f MB", float64(n)/(1<<20))
	}
	return fmt.Sprintf("%d KB", n/1024+1)
}

// backupDownload hesabın yedek arşivini indirmeye hazırlar
func backupDownload(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Run     string `json:"run"`
		Account string `json:"account"`
		CSpool  bool   `json:"cspool"` // müşteri paneli süreci (karar #158)
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Account); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	s := loadBackup()
	ap, _, e := archivePath(s.Dir, p.Run, p.Account)
	if e != nil {
		return nil, e
	}
	f, err := os.OpenFile(ap, os.O_RDONLY|syscall.O_NOFOLLOW, 0)
	if err != nil {
		return nil, Errf("not_found", "yedek bulunamadı: %s", p.Run)
	}
	defer f.Close()
	token, size, e := spoolDownload(f, p.CSpool)
	if e != nil {
		return nil, e
	}
	return map[string]any{"token": token, "name": p.Account + "-" + p.Run + ".tar.gz", "size": size}, nil
}

// backupMeta yedekteki hesap kaydını döndürür (silinmiş hesabı yeniden oluşturmak için)
func backupMeta(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Run     string `json:"run"`
		Account string `json:"account"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Account); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	s := loadBackup()
	ap, m, e := archivePath(s.Dir, p.Run, p.Account)
	if e != nil {
		return nil, e
	}
	var st AccountState
	err := extractEntry(ap, "meta/account.json", func(r io.Reader) error {
		return json.NewDecoder(io.LimitReader(r, 4<<20)).Decode(&st)
	})
	if err != nil || st.Username != p.Account {
		return nil, Errf("failed", "yedekte hesap kaydı okunamadı")
	}
	_, exists := loadState(p.Account)
	domains := []map[string]any{}
	for _, d := range st.Domains {
		domains = append(domains, map[string]any{"name": d.Name, "kind": d.Kind, "www": d.WWW, "docroot": d.DocRoot})
	}
	_, phpErr := os.Stat(phpFPMBinary(st.PHP))
	return map[string]any{"username": st.Username, "domain": st.Domain, "php": st.PHP, "php_installed": phpErr == nil,
		"limits": st.Limits, "domains": domains, "dbs": m.Accounts[p.Account].DBs, "exists": exists == nil}, nil
}

// destKey dış hedefin şifre anahtarını döndürür (panel önce 2FA ya da parola ister)
func destKey(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID    string  `json:"id"`
		Owner *string `json:"owner"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	d, e := ownedDest(p.ID, p.Owner)
	if e != nil {
		return nil, e
	}
	if d.Plain {
		return nil, Errf("invalid_params", "bu hedef şifresiz; şifre anahtarı yok")
	}
	b, err := os.ReadFile(destPass(d.ID))
	if err != nil {
		return nil, Errf("not_found", "şifre anahtarı bulunamadı")
	}
	return map[string]any{"key": strings.TrimSpace(string(b)), "folder": d.Folder, "provider": d.Provider, "login": d.Login}, nil
}
