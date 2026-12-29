package ops

// Hesap kafesi (karar #94, #96): web terminali ve müşteri zamanlanmış görevleri aynı kafeste çalışır.
// Kaynak sınırları için systemd kapsamı (scope; süreç çağıranın çocuğu olarak kalır, birime terminal ya da
// dosya tanıtıcısı aktarılmaz), kafes için bubblewrap (ayrı süreç/IPC ad alanı, kök dosya sistemi salt okunur,
// diğer ana klasörler, /root ve /tmp görünmez, yeni /proc ve /dev), kimlik için setpriv (hesap UID/GID,
// ek grup yok, yetenek yok, no_new_privs).

import (
	"fmt"
	"os"
	"path/filepath"
	"strconv"
)

// jailEtc kafeste görünen /etc girdileri (karar #120). Kafes yalnızca programların çalışması için gerekenleri
// görür: diğer hesapların site yapılandırmaları, PHP havuzları, panel ve NoneCore ayarları, günlükler hiç görünmez.
var jailEtc = []string{
	"ld.so.cache", "ld.so.conf", "ld.so.conf.d", "alternatives", "ssl", "pki", "crypto-policies",
	"resolv.conf", "hosts", "nsswitch.conf", "host.conf", "gai.conf", "localtime", "services", "protocols",
	"profile", "profile.d", "bashrc", "inputrc", "DIR_COLORS", "terminfo", "vimrc", "virc", "nanorc",
	"gitconfig", "mime.types", "magic", "os-release", "redhat-release", "system-release", "almalinux-release",
	"php.ini", "php.d", "clamd.d", "freshclam.conf", "pip.conf", "npmrc", "wgetrc", "environment-modules", "scl",
}

// jailDir hesabın kafes dosyaları (sahte passwd/group); root'a ait, yalnızca bağlama kaynağı
const jailDir = "/etc/nonepanel/jail"

// jailIdentity kafeste görünen /etc/passwd ve /etc/group: yalnızca root, hesabın kendisi ve nobody
// (gerçek dosyalar sunucudaki diğer hesapların adlarını gösterir)
func jailIdentity(st AccountState) (passwd, group string) {
	dir := filepath.Join(jailDir, st.Username)
	passwd, group = filepath.Join(dir, "passwd"), filepath.Join(dir, "group")
	home := filepath.Join(homeRoot, st.Username)
	p := fmt.Sprintf("root:x:0:0:root:/root:/bin/bash\n%s:x:%d:%d::%s:/bin/bash\nnobody:x:65534:65534:Kernel Overflow User:/:/sbin/nologin\n", st.Username, st.UID, st.GID, home)
	g := fmt.Sprintf("root:x:0:\n%s:x:%d:\nnobody:x:65534:\n", st.Username, st.GID)
	if b, err := os.ReadFile(passwd); err != nil || string(b) != p {
		_ = os.MkdirAll(dir, 0o711)
		_ = writeFileAtomic(passwd, []byte(p), 0o644)
		_ = writeFileAtomic(group, []byte(g), 0o644)
	}
	return passwd, group
}

// jailArgs systemd-run argümanlarını kurar: systemd-run <args...>
func jailArgs(st AccountState, unit, slice string, props []string, extraEnv []string, cmd ...string) []string {
	home := filepath.Join(homeRoot, st.Username)
	args := []string{"--scope", "--quiet", "--unit=" + unit, "--slice=" + slice}
	for _, p := range props {
		args = append(args, "-p", p)
	}
	passwd, group := jailIdentity(st)
	args = append(args, "--", termBwrap, "--die-with-parent", "--unshare-pid", "--unshare-ipc", "--unshare-uts", "--unshare-cgroup-try",
		// kök dosya sistemi: yalnızca /usr (programlar) ve Remi PHP; /etc'nin seçilmiş girdileri
		"--ro-bind", "/usr", "/usr",
		"--symlink", "usr/bin", "/bin", "--symlink", "usr/sbin", "/sbin", "--symlink", "usr/lib", "/lib", "--symlink", "usr/lib64", "/lib64",
		"--ro-bind-try", "/opt/remi", "/opt/remi",
		"--dev", "/dev", "--proc", "/proc", "--dir", "/etc")
	for _, e := range jailEtc {
		args = append(args, "--ro-bind-try", "/etc/"+e, "/etc/"+e)
	}
	// Remi PHP sürümlerinin php.ini ve eklentileri (havuz yapılandırmaları php-fpm.d görünmez)
	if vs, err := filepath.Glob("/etc/opt/remi/php*"); err == nil {
		for _, v := range vs {
			args = append(args, "--ro-bind-try", v+"/php.ini", v+"/php.ini", "--ro-bind-try", v+"/php.d", v+"/php.d")
		}
	}
	args = append(args, "--ro-bind", passwd, "/etc/passwd", "--ro-bind", group, "/etc/group",
		// /var: yalnızca veritabanı soketi ve virüs imzaları (MariaDB'nin veri klasörü listelenemez)
		"--dir", "/var/lib/mysql", "--bind-try", "/var/lib/mysql/mysql.sock", "/var/lib/mysql/mysql.sock",
		"--ro-bind-try", "/var/lib/clamav", "/var/lib/clamav",
		"--tmpfs", "/run",
		// /tmp, /var/tmp, /dev/shm herkese yazılabilir (yapışkan bit); yoksa bwrap root'a ait 0755 kurar
		"--perms", "1777", "--tmpfs", "/tmp", "--perms", "1777", "--tmpfs", "/var/tmp", "--perms", "1777", "--tmpfs", "/dev/shm",
		"--dir", "/root", "--dir", "/home",
		"--bind", home, home, "--chdir", home,
		"--clearenv", "--setenv", "HOME", home, "--setenv", "USER", st.Username, "--setenv", "LOGNAME", st.Username,
		"--setenv", "SHELL", termShell, "--setenv", "LANG", "C.UTF-8", "--setenv", "PATH", "/usr/local/bin:/usr/bin")
	for i := 0; i+1 < len(extraEnv); i += 2 {
		args = append(args, "--setenv", extraEnv[i], extraEnv[i+1])
	}
	// NoneCore'un düşük OOM önceliği (-900) kafese geçmesin: bellek tükenirse önce hesap süreci seçilsin
	args = append(args, "--", "/usr/bin/choom", "-n", strconv.Itoa(accountOOMAdj), "--", "/usr/bin/setpriv", "--reuid="+strconv.Itoa(st.UID), "--regid="+strconv.Itoa(st.GID), "--clear-groups",
		"--inh-caps=-all", "--bounding-set=-all", "--no-new-privs", "--")
	return append(args, cmd...)
}
