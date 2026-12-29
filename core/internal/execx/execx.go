// Package execx dış komutları GÜVENLİ çalıştırır:
//   - yalnızca beyaz listedeki tam yollar
//   - shell yok, argüman dizisi
//   - temizlenmiş ortam, zaman aşımı, çıktı sınırı
package execx

import (
	"bytes"
	"context"
	"errors"
	"fmt"
	"io"
	"noneserver.com/nonecore/internal/msg"
	"os/exec"
	"regexp"
	"strings"
	"syscall"
	"time"
)

var allowed = map[string]bool{
	"/usr/bin/systemctl":           true,
	"/usr/bin/rpm":                 true,
	"/usr/bin/nmcli":               true,
	"/usr/sbin/ip":                 true,
	"/usr/sbin/arping":             true,
	"/usr/sbin/useradd":            true,
	"/usr/sbin/userdel":            true,
	"/usr/sbin/nginx":              true,
	"/usr/sbin/xfs_quota":          true,
	"/usr/sbin/nft":                true,
	"/usr/bin/systemd-detect-virt": true,
	"/usr/bin/systemd-run":         true,
	"/usr/bin/firewall-cmd":        true,
	"/usr/bin/mariadb":             true,
	"/usr/bin/mariadb-dump":        true,
	"/usr/bin/dnf":                 true,
	// hesap yönetimi (Faz 1)
	"/usr/sbin/usermod":         true,
	"/usr/sbin/chpasswd":        true,
	"/usr/sbin/semanage":        true,
	"/usr/sbin/restorecon":      true,
	"/usr/bin/postgresql-setup": true, // PostgreSQL bileşeninin ilk kurulumu (karar #113)
	"/usr/bin/openssl":          true, // klasör koruması parola özeti (passwd -6, #106)
	"/usr/sbin/httpd":           true, // Apache uyumluluk modu yapılandırma testi (-t, #109)
	"/usr/bin/setfacl":          true,
	"/usr/bin/getfacl":          true,
	"/usr/bin/pkill":            true,
	// sunucu işlemleri
	"/usr/sbin/shutdown":   true,
	"/usr/bin/timedatectl": true,
	"/usr/bin/chronyc":     true,
	"/usr/bin/hostnamectl": true,
	"/usr/bin/journalctl":  true,
	"/usr/bin/ps":          true, // genel bakış ve sunucu araçları: süreç listesi (salt okunur)
	"/usr/bin/crontab":     true,
	"/usr/bin/gpasswd":     true,
	"/usr/sbin/sshd":       true,
	// yedekleme (karar #86)
	"/usr/bin/tar":     true,
	"/usr/bin/setpriv": true,
	"/usr/bin/sqlite3": true,
	"/usr/bin/restic":  true,
	"/usr/bin/rclone":  true,
	// FTP (karar #99)
	"/usr/bin/pure-pw": true,
	// eski sunucudan taşıma (karar #122): geçici anahtarla SSH
	"/usr/bin/ssh":        true,
	"/usr/bin/ssh-keygen": true,
	// e-posta (karar #124)
	"/usr/sbin/postmap":   true,
	"/usr/sbin/postconf":  true, // eski kurulumların Postfix ayarlarını güncelleme (saldırı testi 2)
	"/usr/sbin/sendmail":  true, // PHP mail() iletilerini Postfix'e bırakma (karar #144)
	"/usr/sbin/postqueue": true,
	"/usr/sbin/postsuper": true,
	"/usr/bin/doveadm":    true,
	"/usr/sbin/setsebool": true,
}

const maxOutput = 1 << 20 // 1 MiB

// Remi PHP CLI ikilileri (sürüm sayısı değişken): yalnızca bu tam desen
var reRemiPHP = regexp.MustCompile(`^/opt/remi/php[5-9][0-9]/root/usr/bin/php$`)

type Result struct {
	Stdout   string
	Stderr   string
	ExitCode int
}

// Run komutu çalıştırır. Sıfırdan farklı çıkış kodu hata DEĞİLDİR; Result.ExitCode'a bakılır.
func Run(ctx context.Context, timeout time.Duration, bin string, args ...string) (Result, error) {
	return RunInput(ctx, timeout, "", bin, args...)
}

// RunInput Run ile aynıdır; stdin'e verilen metni yazar (ör. chpasswd). Gizli veriyi
// argüman olarak geçirmemek için kullanılır: argümanlar /proc/<pid>/cmdline'da görünür.
func RunInput(ctx context.Context, timeout time.Duration, stdin string, bin string, args ...string) (Result, error) {
	if !allowed[bin] && !reRemiPHP.MatchString(bin) {
		return Result{ExitCode: -1}, fmt.Errorf("izin verilmeyen komut: %s", bin)
	}
	ctx, cancel := context.WithTimeout(ctx, timeout)
	defer cancel()

	cmd := exec.CommandContext(ctx, bin, args...)
	cmd.Env = []string{"PATH=/usr/sbin:/usr/bin", "LANG=C", "LC_ALL=C"}
	cmd.Dir = "/"
	if stdin != "" {
		cmd.Stdin = strings.NewReader(stdin)
	}
	out := &limitedBuffer{max: maxOutput}
	errb := &limitedBuffer{max: maxOutput}
	cmd.Stdout, cmd.Stderr = out, errb

	err := cmd.Run()
	r := Result{Stdout: out.String(), Stderr: errb.String(), ExitCode: -1}
	if cmd.ProcessState != nil {
		r.ExitCode = cmd.ProcessState.ExitCode()
	}
	if errors.Is(ctx.Err(), context.DeadlineExceeded) {
		return r, msg.Errorf("zaman aşımı (%s): %s", timeout, bin)
	}
	var ee *exec.ExitError
	if errors.As(err, &ee) {
		return r, nil
	}
	return r, err
}

type limitedBuffer struct {
	bytes.Buffer
	max int
}

func (b *limitedBuffer) Write(p []byte) (int, error) {
	if room := b.max - b.Len(); room > 0 {
		if len(p) > room {
			b.Buffer.Write(p[:room])
		} else {
			b.Buffer.Write(p)
		}
	}
	return len(p), nil
}

// RunToWriter çıktıyı belleğe almadan w'ya akıtır (büyük veritabanı dökümleri için). stderr sınırlıdır.
func RunToWriter(ctx context.Context, timeout time.Duration, w io.Writer, bin string, args ...string) (Result, error) {
	if !allowed[bin] {
		return Result{ExitCode: -1}, fmt.Errorf("izin verilmeyen komut: %s", bin)
	}
	ctx, cancel := context.WithTimeout(ctx, timeout)
	defer cancel()
	cmd := exec.CommandContext(ctx, bin, args...)
	cmd.Env = []string{"PATH=/usr/sbin:/usr/bin", "LANG=C", "LC_ALL=C"}
	cmd.Dir = "/"
	errb := &limitedBuffer{max: maxOutput}
	cmd.Stdout, cmd.Stderr = w, errb
	err := cmd.Run()
	r := Result{Stderr: errb.String(), ExitCode: -1}
	if cmd.ProcessState != nil {
		r.ExitCode = cmd.ProcessState.ExitCode()
	}
	if errors.Is(ctx.Err(), context.DeadlineExceeded) {
		return r, msg.Errorf("zaman aşımı (%s): %s", timeout, bin)
	}
	var ee *exec.ExitError
	if errors.As(err, &ee) {
		return r, nil
	}
	return r, err
}

// IO RunIO seçenekleri: büyük akışlar için stdin/stdout doğrudan bağlanır.
type IO struct {
	Stdin  io.Reader
	Stdout io.Writer
	Env    []string // temel ortama eklenir (ör. RESTIC_PASSWORD_FILE=…)
	Low    bool     // düşük CPU (nice 19) ve G/Ç (idle) önceliği
}

// RunIO stdin/stdout akışlı çalıştırır; stderr sınırlıdır. Sıfırdan farklı çıkış hata değildir.
func RunIO(ctx context.Context, timeout time.Duration, o IO, bin string, args ...string) (Result, error) {
	if !allowed[bin] && !reRemiPHP.MatchString(bin) {
		return Result{ExitCode: -1}, fmt.Errorf("izin verilmeyen komut: %s", bin)
	}
	ctx, cancel := context.WithTimeout(ctx, timeout)
	defer cancel()
	cmd := exec.CommandContext(ctx, bin, args...)
	cmd.Env = append([]string{"PATH=/usr/sbin:/usr/bin", "LANG=C", "LC_ALL=C"}, o.Env...)
	cmd.Dir = "/"
	cmd.Stdin = o.Stdin
	out := &limitedBuffer{max: maxOutput}
	errb := &limitedBuffer{max: maxOutput}
	cmd.Stdout, cmd.Stderr = out, errb
	if o.Stdout != nil {
		cmd.Stdout = o.Stdout
	}
	if err := cmd.Start(); err != nil {
		return Result{ExitCode: -1}, err
	}
	if o.Low {
		LowPriority(cmd.Process.Pid)
	}
	err := cmd.Wait()
	r := Result{Stdout: out.String(), Stderr: errb.String(), ExitCode: -1}
	if cmd.ProcessState != nil {
		r.ExitCode = cmd.ProcessState.ExitCode()
	}
	if errors.Is(ctx.Err(), context.DeadlineExceeded) {
		return r, msg.Errorf("zaman aşımı (%s): %s", timeout, bin)
	}
	var ee *exec.ExitError
	if errors.As(err, &ee) {
		return r, nil
	}
	return r, err
}

// LowPriority süreci (ya da iş parçacığını) nice 19 ve idle G/Ç sınıfına alır; hatalar yok sayılır.
func LowPriority(pid int) {
	_ = syscall.Setpriority(syscall.PRIO_PROCESS, pid, 19)
	const ioprioWhoProcess, ioprioClassIdle = 1, 3
	_, _, _ = syscall.Syscall(syscall.SYS_IOPRIO_SET, ioprioWhoProcess, uintptr(pid), uintptr(ioprioClassIdle<<13))
}
