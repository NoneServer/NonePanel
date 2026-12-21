package ops

// Dosya sistemi izinleri (karar #120). Hesap kullanıcıları (Python uygulamaları, Git yayını, kafes) kök dosya
// sistemini görebildiği yerlerde diğer hesapların site yapılandırmalarını, veritabanı adlarını ya da panelin
// dosyalarını listeleyememeli. NoneCore her açılışta bu izinleri düzeltir (kurulum ya da paket güncellemesi
// geri açtıysa).

import (
	"context"
	"log"
	"os"
	"os/user"
	"path/filepath"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

type permRule struct {
	path  string
	mode  os.FileMode
	group string // boş = dokunma
}

var permRules = []permRule{
	{"/etc/nginx/nonepanel", 0o700, ""}, // hesapların vhost'ları (alan adları, klasörler); yalnızca nginx ana süreci (root) okur
	{"/var/lib/mysql", 0o711, ""},       // veritabanı adları listelenmesin; soket yolu açık kalır
	{"/opt/nonepanel", 0o711, ""},       // panel kodu listelenmesin
	{"/opt/nonepanel/panel", 0o751, "nonepanel"},
	{"/var/lib/nonepanel", 0o711, ""}, // panel verisi; nginx yalnızca acme-challenge'a geçer
	{"/etc/nonepanel", 0o711, ""},     // içindekiler zaten root'a özel; listelenmesin
}

// EnsurePathPerms izinleri kurallara getirir; nginx'in conf.d altındaki NonePanel dosyaları yalnızca root'a açık olur.
func EnsurePathPerms() {
	for _, r := range permRules {
		fi, err := os.Stat(r.path)
		if err != nil || !fi.IsDir() {
			continue
		}
		// yalnızca daraltılır (kurulum daha sıkı bir izin verdiyse genişletilmez). İstisna: /var/lib/nonepanel'de
		// herkesin geçiş (x) izni gerekir, yoksa nginx acme-challenge'a ulaşamaz ve Let's Encrypt doğrulaması 403 alır
		// (kurulumun 0750'si daraltılınca 0710 kalıyordu).
		m := fi.Mode().Perm() & r.mode
		if r.path == "/var/lib/nonepanel" {
			m |= 0o001
		}
		if m != fi.Mode().Perm() {
			if err := os.Chmod(r.path, m); err != nil {
				log.Printf("izin %s: %v", r.path, err)
			}
		}
		if r.group != "" {
			if g, err := user.LookupGroup(r.group); err == nil {
				if gid, err := strconv.Atoi(g.Gid); err == nil {
					_ = os.Chown(r.path, 0, gid)
				}
			}
		}
	}
	if fs, err := filepath.Glob("/etc/nginx/conf.d/*nonepanel*.conf"); err == nil {
		for _, f := range fs {
			if fi, err := os.Lstat(f); err == nil && fi.Mode().IsRegular() && fi.Mode().Perm() != 0o600 {
				_ = os.Chmod(f, 0o600)
			}
		}
	}
}

// EnsureWebUp açılıştan kısa süre sonra nginx başlayamamışsa (ör. sanal makine askıdan dönerken zaman sıçraması,
// geçici kilit) bir kez yeniden başlatmayı dener; siteler ve panel kendiliğinden geri gelir.
func EnsureWebUp(ctx context.Context) {
	go func() {
		select {
		case <-ctx.Done():
			return
		case <-time.After(45 * time.Second):
		}
		r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemctl", "is-active", "nginx")
		if err != nil || strings.TrimSpace(r.Stdout) == "active" {
			return
		}
		log.Printf("nginx çalışmıyor (%s); yeniden başlatılıyor", strings.TrimSpace(r.Stdout))
		if err := systemctl(ctx, "start", "nginx"); err != nil {
			log.Printf("nginx başlatılamadı: %v", err)
		}
	}()
}
