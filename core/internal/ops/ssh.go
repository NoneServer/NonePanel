package ops

// SSH ayarları (karar #76): port, root girişi, parola girişi. Kilitlenmeye karşı "uygula → onayla":
// yeni ayar hemen uygulanır, port değişiyorsa eski port da açık kalır; 3 dakika içinde onaylanmazsa
// (ya da NoneCore yeniden başlarken süre dolmuşsa) önceki ayara dönülür. Onaylanınca eski port kapanır.
// Ayarlar /etc/ssh/sshd_config.d/00-nonepanel.conf'ta: sshd ilk bulduğu değeri kullanır, 00 diğerlerinden önce okunur.
// Hesapların SFTP girişi bu ayardan etkilenmez (60-nonepanel.conf'taki Match bloğu parolayı açık tutar).

import (
	"context"
	"encoding/json"
	"fmt"
	"os"
	"os/user"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

var (
	sshConfFile    = "/etc/ssh/sshd_config.d/00-nonepanel.conf"
	sshStateFile   = "/etc/nonepanel/ssh.json"
	sshdBin        = "/usr/sbin/sshd"
	sshConfirmWait = 3 * time.Minute
	sshMu          sync.Mutex
	sshReservedTCP = map[int]bool{25: true, 53: true, 80: true, 110: true, 143: true, 443: true, 465: true, 587: true,
		993: true, 995: true, 3306: true, 5432: true, 7443: true, 8053: true, 14000: true, 15000: true}
)

type sshSettings struct {
	Port         int    `json:"port"`
	RootLogin    string `json:"root_login"` // yes | prohibit-password | no
	PasswordAuth bool   `json:"password_auth"`
}

type sshPending struct {
	Prev     sshSettings `json:"prev"`
	Next     sshSettings `json:"next"`
	Deadline time.Time   `json:"deadline"`
}

type sshState struct {
	Pending *sshPending `json:"pending,omitempty"`
}

func init() {
	register(Op{Name: "ssh.status", ReadOnly: true, Run: sshStatus})
	register(Op{Name: "ssh.set", Run: sshSet})
	register(Op{Name: "ssh.confirm", Run: sshConfirm})
	register(Op{Name: "ssh.revert", Run: sshRevertOp})
}

func loadSSHState() sshState {
	var s sshState
	if b, err := os.ReadFile(sshStateFile); err == nil {
		_ = json.Unmarshal(b, &s)
	}
	return s
}

func saveSSHState(s sshState) error {
	b, _ := json.MarshalIndent(s, "", "  ")
	return writeFileAtomic(sshStateFile, b, 0o600)
}

// sshEffective sshd -T çıktısı (etkin yapılandırma)
func sshEffective(ctx context.Context) map[string][]string {
	out := map[string][]string{}
	r, err := execx.Run(ctx, 10*time.Second, sshdBin, "-T")
	if err != nil || r.ExitCode != 0 {
		return out
	}
	for _, l := range strings.Split(r.Stdout, "\n") {
		k, v, ok := strings.Cut(strings.TrimSpace(l), " ")
		if ok {
			out[k] = append(out[k], v)
		}
	}
	return out
}

// sshPorts sshd'nin dinlediği portlar (bekleyen değişiklikte eski + yeni)
func sshPorts(ctx context.Context) []int {
	ports := []int{}
	for _, v := range sshEffective(ctx)["port"] {
		if n, err := strconv.Atoi(v); err == nil {
			ports = append(ports, n)
		}
	}
	if len(ports) == 0 {
		ports = []int{22}
	}
	return ports
}

func sshCurrent(ctx context.Context) sshSettings {
	e := sshEffective(ctx)
	s := sshSettings{Port: 22, RootLogin: "yes", PasswordAuth: true}
	if v := e["port"]; len(v) > 0 {
		s.Port, _ = strconv.Atoi(v[len(v)-1])
	}
	if v := e["permitrootlogin"]; len(v) > 0 {
		s.RootLogin = map[string]string{"without-password": "prohibit-password"}[v[0]]
		if s.RootLogin == "" {
			s.RootLogin = v[0]
		}
	}
	if v := e["passwordauthentication"]; len(v) > 0 {
		s.PasswordAuth = v[0] == "yes"
	}
	return s
}

func renderSSHConf(ports []int, s sshSettings) string {
	var b strings.Builder
	b.WriteString("# NonePanel — SSH ayarları (Güvenlik → SSH). Elle düzenlemeyin; panelden değiştirin.\n")
	b.WriteString("# sshd ilk bulduğu değeri kullanır; bu dosya diğerlerinden önce okunur.\n")
	for _, p := range ports {
		fmt.Fprintf(&b, "Port %d\n", p)
	}
	fmt.Fprintf(&b, "PermitRootLogin %s\n", s.RootLogin)
	pa := "no"
	if s.PasswordAuth {
		pa = "yes"
	}
	fmt.Fprintf(&b, "PasswordAuthentication %s\n", pa)
	b.WriteString("KbdInteractiveAuthentication no\nMaxAuthTries 4\nLoginGraceTime 30\nX11Forwarding no\n")
	return b.String()
}

func rootHasKey() bool {
	b, err := os.ReadFile("/root/.ssh/authorized_keys")
	if err != nil {
		return false
	}
	for _, l := range strings.Split(string(b), "\n") {
		l = strings.TrimSpace(l)
		if l != "" && !strings.HasPrefix(l, "#") {
			return true
		}
	}
	return false
}

func wheelMembers() []string {
	g, err := user.LookupGroup("wheel")
	if err != nil {
		return nil
	}
	b, _ := os.ReadFile("/etc/group")
	for _, l := range strings.Split(string(b), "\n") {
		f := strings.Split(l, ":")
		if len(f) == 4 && f[2] == g.Gid && f[3] != "" {
			return strings.Split(f[3], ",")
		}
	}
	return nil
}

func sshStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	st := loadSSHState()
	cur := sshCurrent(ctx)
	if st.Pending != nil {
		cur = st.Pending.Next
	}
	c := loadFw()
	return map[string]any{"settings": cur, "ports": sshPorts(ctx), "pending": st.Pending,
		"root_has_key": rootHasKey(), "wheel": wheelMembers(), "ssh_rate": c.SSHRate,
		"managed": fileExists(sshConfFile)}, nil
}

func fileExists(p string) bool { _, err := os.Stat(p); return err == nil }

// sshApply yapılandırmayı yazar, sshd -t ile dener, sshd'yi yeniden yükler; hata olursa eski dosyaya döner
func sshApply(ctx context.Context, ports []int, s sshSettings) error {
	old, oldErr := os.ReadFile(sshConfFile)
	restore := func() {
		if oldErr == nil {
			_ = writeFileAtomic(sshConfFile, old, 0o600)
		} else {
			_ = os.Remove(sshConfFile)
		}
	}
	if err := writeFileAtomic(sshConfFile, []byte(renderSSHConf(ports, s)), 0o600); err != nil {
		return err
	}
	_ = run(ctx, "/usr/sbin/restorecon", sshConfFile)
	if r, err := execx.Run(ctx, 15*time.Second, sshdBin, "-t"); err != nil || r.ExitCode != 0 {
		restore()
		return errf("sshd yapılandırması geçersiz: %s", strings.TrimSpace(r.Stderr))
	}
	if err := run(ctx, "/usr/bin/systemctl", "reload", "sshd"); err != nil {
		restore()
		_ = run(ctx, "/usr/bin/systemctl", "reload", "sshd")
		return err
	}
	return nil
}

func portListening(port int, wait time.Duration) bool {
	end := time.Now().Add(wait)
	for {
		for _, l := range listening() {
			if l.Port == port && !l.LocalOnly {
				return true
			}
		}
		if time.Now().After(end) {
			return false
		}
		time.Sleep(300 * time.Millisecond)
	}
}

// ensureSSHPortLabel yeni portu SELinux'ta ssh_port_t olarak işaretler
func ensureSSHPortLabel(ctx context.Context, port int) error {
	if port == 22 {
		return nil
	}
	r, err := execx.Run(ctx, 30*time.Second, "/usr/sbin/semanage", "port", "-l")
	if err == nil {
		for _, l := range strings.Split(r.Stdout, "\n") {
			f := strings.Fields(l)
			if len(f) >= 3 && f[1] == "tcp" {
				for _, x := range strings.Split(strings.Join(f[2:], ""), ",") {
					if x == strconv.Itoa(port) {
						if f[0] == "ssh_port_t" {
							return nil
						}
						return run(ctx, "/usr/sbin/semanage", "port", "-m", "-t", "ssh_port_t", "-p", "tcp", strconv.Itoa(port))
					}
				}
			}
		}
	}
	return run(ctx, "/usr/sbin/semanage", "port", "-a", "-t", "ssh_port_t", "-p", "tcp", strconv.Itoa(port))
}

func sshSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p sshSettings
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Port < 1 || p.Port > 65535 {
		return nil, Errf("invalid_params", "port 1–65535 arasında olmalı")
	}
	if p.RootLogin != "yes" && p.RootLogin != "prohibit-password" && p.RootLogin != "no" {
		return nil, Errf("invalid_params", "root girişi yes, prohibit-password ya da no olmalı")
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	sshMu.Lock()
	defer sshMu.Unlock()
	st := loadSSHState()
	if st.Pending != nil {
		return nil, Errf("pending", "bekleyen bir SSH değişikliği var; önce onayla ya da geri al")
	}
	cur := sshCurrent(ctx)
	if p == cur && fileExists(sshConfFile) {
		return nil, Errf("unchanged", "değişiklik yok")
	}
	// kilitlenme denetimleri
	if p.RootLogin == "prohibit-password" && !rootHasKey() {
		return nil, Errf("lockout", "root için kayıtlı SSH anahtarı yok (/root/.ssh/authorized_keys); önce anahtar ekle")
	}
	if p.RootLogin == "no" && len(wheelMembers()) == 0 {
		return nil, Errf("lockout", "root girişi kapatılırsa sunucuya girecek yönetici kalmaz: wheel grubunda kullanıcı yok")
	}
	if !p.PasswordAuth && p.RootLogin == "yes" && !rootHasKey() {
		return nil, Errf("lockout", "parola girişi kapatılırsa root anahtarsız kalır; önce /root/.ssh/authorized_keys'e anahtar ekle")
	}
	if p.Port != cur.Port {
		if p.Port == panelPort() || sshReservedTCP[p.Port] {
			return nil, Errf("invalid_params", "%d portu başka bir servis için ayrılmış", p.Port)
		}
		for _, l := range listening() {
			if l.Port == p.Port {
				return nil, Errf("in_use", "%d portu başka bir program tarafından kullanılıyor", p.Port)
			}
		}
		if err := ensureSSHPortLabel(ctx, p.Port); err != nil {
			return nil, Errf("failed", "SELinux port etiketi verilemedi: %v", err)
		}
		if fwActive(ctx) {
			// yalnızca çalışan yapılandırmaya: onaylanmazsa yeniden başlatmada da kendiliğinden kapanır
			_ = run(ctx, fwBin, "--add-port="+strconv.Itoa(p.Port)+"/tcp")
		}
	}
	ports := []int{cur.Port}
	if p.Port != cur.Port {
		ports = append(ports, p.Port)
	}
	if err := sshApply(ctx, ports, p); err != nil {
		if p.Port != cur.Port && fwActive(ctx) {
			_ = run(ctx, fwBin, "--remove-port="+strconv.Itoa(p.Port)+"/tcp")
		}
		return nil, Errf("failed", "%v", err)
	}
	if p.Port != cur.Port && !portListening(p.Port, 5*time.Second) {
		_ = sshApply(ctx, []int{cur.Port}, cur)
		_ = run(ctx, fwBin, "--remove-port="+strconv.Itoa(p.Port)+"/tcp")
		return nil, Errf("failed", "sshd %d portunda dinlemeye başlamadı; eski ayara dönüldü", p.Port)
	}
	st.Pending = &sshPending{Prev: cur, Next: p, Deadline: time.Now().Add(sshConfirmWait).UTC()}
	if err := saveSSHState(st); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	fwMu.Lock()
	_ = applyGuard(ctx, loadFw())
	fwMu.Unlock()
	return map[string]any{"pending": st.Pending}, nil
}

func sshConfirm(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	sshMu.Lock()
	defer sshMu.Unlock()
	st := loadSSHState()
	if st.Pending == nil {
		return nil, Errf("not_found", "onay bekleyen SSH değişikliği yok")
	}
	pd := *st.Pending
	if err := sshApply(ctx, []int{pd.Next.Port}, pd.Next); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if pd.Next.Port != pd.Prev.Port && fwActive(ctx) {
		np, op := strconv.Itoa(pd.Next.Port)+"/tcp", strconv.Itoa(pd.Prev.Port)
		_ = run(ctx, fwBin, "--permanent", "--add-port="+np)
		if pd.Prev.Port == 22 {
			_ = fwRun(ctx, "--remove-service=ssh")
		}
		_ = fwRun(ctx, "--remove-port="+op+"/tcp")
	}
	st.Pending = nil
	if err := saveSSHState(st); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	fwMu.Lock()
	_ = applyGuard(ctx, loadFw())
	fwMu.Unlock()
	return map[string]any{"settings": pd.Next}, nil
}

func sshRevertOp(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	sshMu.Lock()
	defer sshMu.Unlock()
	if err := sshRevertLocked(ctx); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"reverted": true}, nil
}

func sshRevertLocked(ctx context.Context) error {
	st := loadSSHState()
	if st.Pending == nil {
		return errf("onay bekleyen SSH değişikliği yok")
	}
	pd := *st.Pending
	if err := sshApply(ctx, []int{pd.Prev.Port}, pd.Prev); err != nil {
		return err
	}
	if pd.Next.Port != pd.Prev.Port && fwActive(ctx) {
		_ = run(ctx, fwBin, "--remove-port="+strconv.Itoa(pd.Next.Port)+"/tcp")
	}
	st.Pending = nil
	if err := saveSSHState(st); err != nil {
		return err
	}
	fwMu.Lock()
	_ = applyGuard(ctx, loadFw())
	fwMu.Unlock()
	return nil
}

// sshCheckPending onay süresi dolan değişikliği geri alır (açılışta ve periyodik)
func sshCheckPending(ctx context.Context) {
	if _, err := os.Stat(sshStateFile); err != nil {
		return
	}
	sshMu.Lock()
	defer sshMu.Unlock()
	st := loadSSHState()
	if st.Pending != nil && time.Now().After(st.Pending.Deadline) {
		_ = sshRevertLocked(ctx)
	}
}
