package ops

// Bellek tükenince öncelik (0.1.4, güvenlik testi): sunucunun tamamında bellek biterse çekirdek bir süreci
// öldürür. Hesapların kendi sınırları (cgroup) aşılınca yalnızca o hesap etkilenir; ama hesapların toplam sınırı
// RAM'den büyükse (paylaşımlı barındırmada olağan) çekirdek en büyük süreci — çoğunlukla MariaDB'yi — seçer.
// Burada temel servislere düşük, hesap süreçlerine yüksek oom_score_adj verilir: önce hesap süreci ölür,
// SSH, NoneCore, veritabanı ve web sunucusu ayakta kalır.

import (
	"context"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

const accountOOMAdj = 300

// servis → oom_score_adj (yalnızca kuruluysa uygulanır)
var oomCritical = map[string]int{
	"sshd": -900, "nonecore": -900, "firewalld": -800, "nginx": -600, "mariadb": -600, "postgresql": -500,
	"pdns": -500, "php84-php-fpm": -400, "dovecot": -300, "postfix": -300, "rspamd": -200, "valkey": -200,
}

// EnsureOOMPolicy açılışta: temel servislere kalıcı drop-in yazar ve çalışan süreçlere hemen uygular
func EnsureOOMPolicy(ctx context.Context) {
	changed := false
	for svc, adj := range oomCritical {
		if _, err := os.Stat("/usr/lib/systemd/system/" + svc + ".service"); err != nil {
			if _, err := os.Stat("/etc/systemd/system/" + svc + ".service"); err != nil {
				continue
			}
		}
		dir := "/etc/systemd/system/" + svc + ".service.d"
		f := filepath.Join(dir, "nonepanel-oom.conf")
		want := "# NonePanel: bellek tükenirse bu servis en son seçilsin\n[Service]\nOOMScoreAdjust=" + strconv.Itoa(adj) + "\n"
		if b, err := os.ReadFile(f); err != nil || string(b) != want {
			_ = os.MkdirAll(dir, 0o755)
			if writeFileAtomic(f, []byte(want), 0o644) == nil {
				changed = true
			}
		}
		oomSetCgroup("/sys/fs/cgroup/system.slice/"+svc+".service", adj, false)
	}
	if changed {
		_, _ = execx.Run(ctx, 30*time.Second, "/usr/bin/systemctl", "daemon-reload")
	}
	oomAccounts()
}

// oomAccounts hesap kafeslerindeki (PHP, cron, terminal, uygulamalar) süreçlere hesap önceliğini verir
func oomAccounts() {
	_ = filepath.WalkDir("/sys/fs/cgroup/nonepanel.slice/nonepanel-u.slice", func(p string, d os.DirEntry, err error) error {
		if err == nil && d.IsDir() {
			oomSetCgroup(p, accountOOMAdj, true)
		}
		return nil
	})
}

// oomSetCgroup cgroup'taki süreçlere değeri yazar; onlyRaise: yalnızca daha düşükse yükselt (hesap kendi değerini
// zaten artırdıysa dokunma)
func oomSetCgroup(dir string, adj int, onlyRaise bool) {
	b, err := os.ReadFile(filepath.Join(dir, "cgroup.procs"))
	if err != nil {
		return
	}
	for _, pid := range strings.Fields(string(b)) {
		f := "/proc/" + pid + "/oom_score_adj"
		if onlyRaise {
			cur, err := os.ReadFile(f)
			if err != nil {
				continue
			}
			if v, err := strconv.Atoi(strings.TrimSpace(string(cur))); err == nil && v >= adj {
				continue
			}
		}
		_ = os.WriteFile(f, []byte(strconv.Itoa(adj)), 0o644)
	}
}
