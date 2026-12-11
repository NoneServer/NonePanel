package ops

// Web terminali (karar #94). Panel term.open ile tek kullanımlık, 60 saniyelik bir anahtar alır; tarayıcı
// wss://<panel>/_np/term/<anahtar> adresine bağlanır, nginx bağlantıyı yalnızca 127.0.0.1:7444'e iletir.
//
//   - Hesap terminali: kabuk hesap kullanıcısı olarak kafeste çalışır (bubblewrap + setpriv, sınırlar için
//     systemd kapsamı): diğer ana klasörler ve /root görünmez, kök dosya sistemi salt okunur, /tmp özel,
//     diğer süreçler görünmez (ayrı PID ad alanı), yeni yetki kazanılamaz (no_new_privs, yetenek yok),
//     bellek/süreç/CPU sınırı, en fazla 4 saat. Hesabın disk kotası ve dışarı bağlantı kuralları
//     (UID'ye bağlı) aynen geçerlidir. Sözde terminali kafesin içinde "nonecore pty" açar.
//   - Sunucu (root) terminali: yalnızca root panelinden, panelde iki aşamalı doğrulama kodu yeniden
//     girildikten sonra.
//
// Anahtar, verildiği panelle (root | user) ve tarayıcı kaynağıyla (Origin = panel adresi) eşleşmelidir.
// Tuş vuruşları kaydedilmez; açılış (term.open) audit kaydına, oturum açılış/kapanışı sistem günlüğüne yazılır.

import (
	"context"
	"crypto/rand"
	"crypto/subtle"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"log"
	"net"
	"net/http"
	"net/url"
	"os"
	"os/exec"
	"path/filepath"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	"golang.org/x/net/websocket"

	"noneserver.com/nonecore/internal/ptyhost"
	"noneserver.com/nonecore/internal/validate"
)

var (
	termAddr        = "127.0.0.1:7444"
	termIdle        = 30 * time.Minute
	termMaxAccount  = 3
	termMaxTotal    = 20
	termMu          sync.Mutex
	termTokens      = map[string]*termTicket{}
	termLive        = map[string]*termTicket{} // açık oturumlar (anahtar → kayıt)
	termSystemdRun  = "/usr/bin/systemd-run"
	termSystemctl   = "/usr/bin/systemctl"
	termShell       = "/bin/bash"
	termBwrap       = "/usr/bin/bwrap"
	termMemoryMax   = "1G"
	termTasksMax    = "128"
	termCPUQuota    = "100%"
	termRuntimeMax  = "4h"
	termWriteTimout = 30 * time.Second
)

type termTicket struct {
	ID      string
	User    string // "" = root
	Panel   string // root | user
	Cols    uint16
	Rows    uint16
	Expires time.Time
	Started time.Time
}

func init() {
	register(Op{Name: "term.open", Run: termOpen})
	register(Op{Name: "term.status", ReadOnly: true, Run: termStatus})
}

func termOpen(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Root     bool   `json:"root"`
		Panel    string `json:"panel"`
		Cols     int    `json:"cols"`
		Rows     int    `json:"rows"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Root == (p.Username != "") {
		return nil, Errf("invalid_params", "username ya da root gerekli (ikisi birden değil)")
	}
	if p.Panel != "root" && p.Panel != "user" {
		return nil, Errf("invalid_params", "geçersiz panel")
	}
	if p.Root && p.Panel != "root" {
		return nil, Errf("forbidden", "sunucu terminali yalnızca yönetici panelinden açılır")
	}
	if !p.Root {
		if err := validate.Username(p.Username); err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		st, e := loadState(p.Username)
		if e != nil {
			return nil, e
		}
		if st.Status == "suspended" {
			return nil, Errf("forbidden", "hesap askıda; terminal açılamaz")
		}
		if st.UID < 1000 {
			return nil, Errf("failed", "hesabın kullanıcı kimliği geçersiz")
		}
	}
	clamp := func(v, lo, hi, def int) uint16 {
		if v < lo || v > hi {
			return uint16(def)
		}
		return uint16(v)
	}
	b := make([]byte, 32)
	if _, err := rand.Read(b); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	t := &termTicket{ID: hex.EncodeToString(b), User: p.Username, Panel: p.Panel,
		Cols: clamp(p.Cols, 20, 500, 120), Rows: clamp(p.Rows, 5, 200, 32), Expires: time.Now().Add(60 * time.Second)}
	termMu.Lock()
	defer termMu.Unlock()
	for k, v := range termTokens {
		if time.Now().After(v.Expires) {
			delete(termTokens, k)
		}
	}
	n := 0
	for _, v := range termLive {
		if v.User == p.Username {
			n++
		}
	}
	if len(termLive) >= termMaxTotal {
		return nil, Errf("busy", "sunucuda çok fazla açık terminal var; birini kapatıp yeniden dene")
	}
	if !p.Root && n >= termMaxAccount {
		return nil, Errf("busy", "bu hesapta en fazla %d terminal aynı anda açık olabilir", termMaxAccount)
	}
	termTokens[t.ID] = t
	return map[string]any{"token": t.ID, "expires": t.Expires}, nil
}

func termStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username *string `json:"username"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	termMu.Lock()
	defer termMu.Unlock()
	out := []map[string]any{}
	for _, t := range termLive {
		if p.Username != nil && t.User != *p.Username {
			continue
		}
		u := t.User
		if u == "" {
			u = "root"
		}
		out = append(out, map[string]any{"user": u, "started": t.Started, "panel": t.Panel})
	}
	return map[string]any{"sessions": out}, nil
}

func takeTicket(id, panel string) *termTicket {
	termMu.Lock()
	defer termMu.Unlock()
	for k, t := range termTokens {
		if subtle.ConstantTimeCompare([]byte(k), []byte(id)) == 1 {
			delete(termTokens, k)
			if time.Now().After(t.Expires) || t.Panel != panel {
				return nil
			}
			return t
		}
	}
	return nil
}

// termCommand oturumun komutunu kurar
func termCommand(t *termTicket) (*exec.Cmd, string, error) {
	env := []string{"TERM=xterm-256color", "LANG=C.UTF-8", "LC_ALL=C.UTF-8", "PATH=/usr/local/bin:/usr/bin:/usr/local/sbin:/usr/sbin"}
	size := []string{strconv.Itoa(int(t.Cols)), strconv.Itoa(int(t.Rows))}
	if t.User == "" {
		c := exec.Command(fmBin, append([]string{"pty"}, size...)...)
		c.Env = append(env, "HOME=/root", "USER=root", "LOGNAME=root", "SHELL="+termShell)
		c.Dir = "/root"
		return c, "", nil
	}
	st, e := loadState(t.User)
	if e != nil {
		return nil, "", e
	}
	home := filepath.Join(homeRoot, st.Username)
	unit := "np-term-" + t.ID[:16]
	// Kaynak sınırları: systemd kapsamı (scope) — süreç NoneCore'un çocuğu olarak kalır, birime terminal
	// ya da dosya tanıtıcısı aktarılmaz. Kafes: bubblewrap (ayrı süreç/IPC ad alanı, kök
	// dosya sistemi salt okunur, diğer ana klasörler, /root ve /tmp görünmez, yeni /proc ve /dev).
	// Kimlik: setpriv (hesap UID/GID, ek grup yok, yetenek yok, no_new_privs).
	args := []string{"--scope", "--quiet", "--unit=" + unit, "--slice=nonepanel-term.slice",
		"-p", "MemoryMax=" + termMemoryMax, "-p", "TasksMax=" + termTasksMax, "-p", "CPUQuota=" + termCPUQuota,
		"-p", "RuntimeMaxSec=" + termRuntimeMax,
		"--", termBwrap, "--die-with-parent", "--unshare-pid", "--unshare-ipc", "--unshare-uts", "--unshare-cgroup-try",
		"--ro-bind", "/", "/", "--dev", "/dev", "--proc", "/proc",
		"--tmpfs", "/tmp", "--tmpfs", "/var/tmp", "--tmpfs", "/dev/shm", "--tmpfs", "/root", "--tmpfs", "/home",
		"--bind", home, home, "--chdir", home,
		"--clearenv", "--setenv", "HOME", home, "--setenv", "USER", st.Username, "--setenv", "LOGNAME", st.Username,
		"--setenv", "SHELL", termShell, "--setenv", "TERM", "xterm-256color", "--setenv", "LANG", "C.UTF-8",
		"--setenv", "PATH", "/usr/local/bin:/usr/bin",
		"--", "/usr/bin/setpriv", "--reuid=" + strconv.Itoa(st.UID), "--regid=" + strconv.Itoa(st.GID), "--clear-groups",
		"--inh-caps=-all", "--bounding-set=-all", "--no-new-privs",
		"--", fmBin, "pty", size[0], size[1]}
	c := exec.Command(termSystemdRun, args...)
	c.Env = env
	c.Dir = "/"
	return c, unit, nil
}

// StartTerminal web terminali sunucusunu (yalnızca 127.0.0.1) başlatır
func StartTerminal(ctx context.Context) {
	srv := &http.Server{
		Addr:              termAddr,
		ReadHeaderTimeout: 10 * time.Second,
		Handler: http.HandlerFunc(func(w http.ResponseWriter, r *http.Request) {
			id, ok := strings.CutPrefix(r.URL.Path, "/_np/term/")
			panel := r.Header.Get("X-NP-Panel")
			host := r.Header.Get("X-NP-Host")
			if !ok || len(id) != 64 || (panel != "root" && panel != "user") || host == "" {
				http.Error(w, "not found", http.StatusNotFound)
				return
			}
			// tarayıcı kaynağı panelin kendi adresi olmalı (başka bir sitenin sayfası bağlanamaz)
			if o, err := url.Parse(r.Header.Get("Origin")); err != nil || o.Scheme != "https" || o.Host != host {
				http.Error(w, "forbidden", http.StatusForbidden)
				return
			}
			t := takeTicket(id, panel)
			if t == nil {
				http.Error(w, "forbidden", http.StatusForbidden)
				return
			}
			websocket.Server{
				Handshake: func(*websocket.Config, *http.Request) error { return nil },
				Handler:   func(ws *websocket.Conn) { termSession(ctx, ws, t) },
			}.ServeHTTP(w, r)
		}),
	}
	ln, err := net.Listen("tcp", termAddr)
	if err != nil {
		log.Printf("UYARI: terminal sunucusu başlatılamadı: %v", err)
		return
	}
	go func() {
		<-ctx.Done()
		_ = srv.Close()
	}()
	go func() { _ = srv.Serve(ln) }()
}

func termSession(ctx context.Context, ws *websocket.Conn, t *termTicket) {
	defer ws.Close()
	ws.PayloadType = websocket.BinaryFrame
	who := t.User
	if who == "" {
		who = "root"
	}
	fail := func(msg string) {
		_ = websocket.Message.Send(ws, "\r\n\x1b[31m"+msg+"\x1b[0m\r\n")
	}
	termMu.Lock()
	t.Started = time.Now()
	termLive[t.ID] = t
	termMu.Unlock()
	defer func() {
		termMu.Lock()
		delete(termLive, t.ID)
		termMu.Unlock()
	}()

	cmd, unit, err := termCommand(t)
	if err != nil {
		fail(fmt.Sprint(err))
		return
	}
	stdin, err := cmd.StdinPipe()
	if err != nil {
		fail(fmt.Sprint(err))
		return
	}
	pr, pw, err := os.Pipe()
	if err != nil {
		fail(fmt.Sprint(err))
		return
	}
	defer pr.Close()
	cmd.Stdout, cmd.Stderr = pw, pw
	cmd.SysProcAttr = &syscall.SysProcAttr{Setsid: true}
	if err := cmd.Start(); err != nil {
		pw.Close()
		fail(fmt.Sprint(err))
		return
	}
	pw.Close()
	var inMu sync.Mutex
	frame := func(typ byte, b []byte) error {
		inMu.Lock()
		defer inMu.Unlock()
		return ptyhost.WriteFrame(stdin, typ, b)
	}
	log.Printf("terminal açıldı: %s (%s paneli, %s)", who, t.Panel, t.ID[:8])

	done := make(chan struct{})
	var once sync.Once
	stop := func() {
		once.Do(func() {
			close(done)
			if cmd.Process != nil {
				_ = stdin.Close()
				_ = syscall.Kill(-cmd.Process.Pid, syscall.SIGHUP)
			}
			if unit != "" {
				_ = exec.Command(termSystemctl, "stop", "--no-block", unit+".scope").Run()
			}
		})
	}
	last := time.Now()
	var lastMu sync.Mutex
	touch := func() { lastMu.Lock(); last = time.Now(); lastMu.Unlock() }

	// kabuk → tarayıcı
	go func() {
		buf := make([]byte, 32<<10)
		for {
			n, err := pr.Read(buf)
			if n > 0 {
				_ = ws.SetWriteDeadline(time.Now().Add(termWriteTimout))
				if e := websocket.Message.Send(ws, buf[:n]); e != nil {
					break
				}
			}
			if err != nil {
				break
			}
		}
		stop()
	}()
	// tarayıcı → kabuk: "0"+veri ya da "1"+{"c":..,"r":..}
	go func() {
		for {
			var msg string
			if err := websocket.Message.Receive(ws, &msg); err != nil {
				break
			}
			if msg == "" {
				continue
			}
			touch()
			switch msg[0] {
			case '0':
				if err := frame(ptyhost.FrameData, []byte(msg[1:])); err != nil {
					stop()
					return
				}
			case '1':
				var sz struct {
					C int `json:"c"`
					R int `json:"r"`
				}
				if json.Unmarshal([]byte(msg[1:]), &sz) == nil && sz.C >= 20 && sz.C <= 500 && sz.R >= 5 && sz.R <= 200 {
					_ = frame(ptyhost.FrameResize, ptyhost.ResizeFrame(uint16(sz.C), uint16(sz.R)))
				}
			}
		}
		stop()
	}()
	// boşta kalma ve sunucu kapanışı
	go func() {
		tk := time.NewTicker(time.Minute)
		defer tk.Stop()
		for {
			select {
			case <-done:
				return
			case <-ctx.Done():
				stop()
				return
			case <-tk.C:
				lastMu.Lock()
				idle := time.Since(last)
				lastMu.Unlock()
				if idle > termIdle {
					fail("30 dakika işlem yapılmadığı için terminal kapatıldı.")
					stop()
					return
				}
			}
		}
	}()
	_ = cmd.Wait()
	stop()
	_ = websocket.Message.Send(ws, "\r\n\x1b[90m[oturum kapandı]\x1b[0m\r\n")
	log.Printf("terminal kapandı: %s (%s, %s)", who, t.ID[:8], time.Since(t.Started).Round(time.Second))
}
