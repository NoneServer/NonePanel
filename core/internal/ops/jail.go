package ops

// Hesap kafesi (karar #94, #96): web terminali ve müşteri zamanlanmış görevleri aynı kafeste çalışır.
// Kaynak sınırları için systemd kapsamı (scope; süreç çağıranın çocuğu olarak kalır, birime terminal ya da
// dosya tanıtıcısı aktarılmaz), kafes için bubblewrap (ayrı süreç/IPC ad alanı, kök dosya sistemi salt okunur,
// diğer ana klasörler, /root ve /tmp görünmez, yeni /proc ve /dev), kimlik için setpriv (hesap UID/GID,
// ek grup yok, yetenek yok, no_new_privs).

import (
	"path/filepath"
	"strconv"
)

// jailArgs systemd-run argümanlarını kurar: systemd-run <args...>
func jailArgs(st AccountState, unit, slice string, props []string, extraEnv []string, cmd ...string) []string {
	home := filepath.Join(homeRoot, st.Username)
	args := []string{"--scope", "--quiet", "--unit=" + unit, "--slice=" + slice}
	for _, p := range props {
		args = append(args, "-p", p)
	}
	args = append(args, "--", termBwrap, "--die-with-parent", "--unshare-pid", "--unshare-ipc", "--unshare-uts", "--unshare-cgroup-try",
		"--ro-bind", "/", "/", "--dev", "/dev", "--proc", "/proc",
		// /tmp, /var/tmp, /dev/shm herkese yazılabilir (yapışkan bit); yoksa bwrap root'a ait 0755 kurar
		"--perms", "1777", "--tmpfs", "/tmp", "--perms", "1777", "--tmpfs", "/var/tmp", "--perms", "1777", "--tmpfs", "/dev/shm",
		"--tmpfs", "/root", "--tmpfs", "/home",
		"--bind", home, home, "--chdir", home,
		"--clearenv", "--setenv", "HOME", home, "--setenv", "USER", st.Username, "--setenv", "LOGNAME", st.Username,
		"--setenv", "SHELL", termShell, "--setenv", "LANG", "C.UTF-8", "--setenv", "PATH", "/usr/local/bin:/usr/bin")
	for i := 0; i+1 < len(extraEnv); i += 2 {
		args = append(args, "--setenv", extraEnv[i], extraEnv[i+1])
	}
	args = append(args, "--", "/usr/bin/setpriv", "--reuid="+strconv.Itoa(st.UID), "--regid="+strconv.Itoa(st.GID), "--clear-groups",
		"--inh-caps=-all", "--bounding-set=-all", "--no-new-privs", "--")
	return append(args, cmd...)
}
