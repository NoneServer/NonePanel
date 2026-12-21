package ops

// PHP mail() desteği (karar #144). Hesap PHP-FPM'leri kafeste ve NoNewPrivileges ile çalıştığı için Postfix'in
// setgid postdrop'u orada çalışmaz, yerel 25 portu da hesaplara kapalı (S1). Bunun yerine havuzda
// sendmail_path = "/usr/bin/nonecore sendmail -t -i": bu küçük istemci iletiyi /run/nonepanel-sendmail/sendmail.sock'a
// verir. NoneCore gönderen süreci çekirdekten (SO_PEERCRED) öğrenir — hesap kendini başka biri gibi gösteremez —,
// sonra:
//   - askıdaki hesap ve kapalı özellik (php_mail_hour = 0) reddedilir;
//   - saatlik alıcı sınırı (paket özelliği, varsayılan 100) uygulanır, ileti başına en fazla 50 alıcı, 25 MB;
//   - From hesabın alan adlarından birindeyse olduğu gibi kalır (zarf göndereni de o olur); değilse From
//     noreply@<ana alan adı> yapılır, asıl adres Reply-To'ya taşınır (sahte gönderen ve DMARC hatası olmaz);
//   - Bcc başlığı kaldırılır, X-NonePanel-Account eklenir (kötüye kullanımda kaynak bulunur);
//   - ileti root olarak /usr/sbin/sendmail ile Postfix'e bırakılır (Rspamd DKIM ile imzalar);
//   - her gönderim /var/log/nonepanel/php-mail.log'a yazılır; müşteri kendi kayıtlarını panelde görür.

import (
	"bufio"
	"bytes"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"log"
	"net"
	"net/mail"
	"os"
	"path/filepath"
	"slices"
	"strings"
	"sync"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

const (
	phpMailDir     = "/run/nonepanel-sendmail"
	phpMailSock    = phpMailDir + "/sendmail.sock"
	phpMailLog     = "/var/log/nonepanel/php-mail.log"
	phpMailMaxSize = 25 << 20
	phpMailMaxRcpt = 50
	phpMailDefault = 100
)

var (
	phpMailMu   sync.Mutex
	phpMailSent = map[string][]phpMailHit{} // hesap → son bir saatin gönderimleri
)

type phpMailHit struct {
	At   time.Time
	Rcpt int
}

type phpMailReq struct {
	Args []string `json:"args"`
}

type phpMailResp struct {
	OK    bool   `json:"ok"`
	Error string `json:"error,omitempty"`
}

// SendmailClient "nonecore sendmail" (PHP'nin sendmail_path'i): iletiyi stdin'den okur, NoneCore'a verir
func SendmailClient(args []string) int {
	msg, err := io.ReadAll(io.LimitReader(os.Stdin, phpMailMaxSize+1))
	if err != nil {
		fmt.Fprintln(os.Stderr, "sendmail:", err)
		return 74
	}
	if len(msg) > phpMailMaxSize {
		fmt.Fprintln(os.Stderr, "sendmail: ileti 25 MB'tan büyük")
		return 73
	}
	c, err := net.DialTimeout("unix", phpMailSock, 5*time.Second)
	if err != nil {
		fmt.Fprintln(os.Stderr, "sendmail: e-posta servisine bağlanılamadı (sunucuda e-posta kurulu mu?):", err)
		return 75
	}
	defer c.Close()
	_ = c.SetDeadline(time.Now().Add(2 * time.Minute))
	hdr, _ := json.Marshal(phpMailReq{Args: args})
	w := bufio.NewWriter(c)
	_, _ = w.Write(hdr)
	_ = w.WriteByte('\n')
	_, _ = w.Write(msg)
	if err := w.Flush(); err != nil {
		fmt.Fprintln(os.Stderr, "sendmail:", err)
		return 75
	}
	_ = c.(*net.UnixConn).CloseWrite()
	var r phpMailResp
	if err := json.NewDecoder(c).Decode(&r); err != nil {
		fmt.Fprintln(os.Stderr, "sendmail: yanıt alınamadı:", err)
		return 75
	}
	if !r.OK {
		fmt.Fprintln(os.Stderr, "sendmail:", r.Error)
		return 1
	}
	return 0
}

// phpMailListen soketi açar (StartMailPolicy, e-posta bileşeni kuruluyken)
func phpMailListen(ctx context.Context) {
	_ = os.MkdirAll(phpMailDir, 0o755)
	_ = os.Chmod(phpMailDir, 0o755)
	// SELinux: hesap PHP-FPM'leri httpd_t; sokete bağlanabilmeleri için klasör httpd_var_run_t (bir kez kaydedilir)
	if out, err := execx.Run(ctx, time.Minute, "/usr/sbin/semanage", "fcontext", "-l", "-C"); err == nil && !strings.Contains(out.Stdout, phpMailDir) {
		_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/semanage", "fcontext", "-a", "-t", "httpd_var_run_t", phpMailDir+"(/.*)?")
	}
	_ = run(ctx, "/usr/sbin/restorecon", "-R", phpMailDir)
	_ = os.Remove(phpMailSock)
	ln, err := net.Listen("unix", phpMailSock)
	if err != nil {
		log.Printf("php mail soketi açılamadı: %v", err)
		return
	}
	_ = os.Chmod(phpMailSock, 0o666) // kim olduğu SO_PEERCRED ile denetlenir
	_ = run(ctx, "/usr/sbin/restorecon", phpMailDir, phpMailSock)
	go func() {
		<-ctx.Done()
		ln.Close()
	}()
	go func() {
		for {
			c, err := ln.Accept()
			if err != nil {
				if ctx.Err() == nil {
					log.Printf("php mail: %v", err)
					_ = os.Remove(phpMailSock) // StartMailPolicy yeniden açar
				}
				return
			}
			go phpMailServe(ctx, c.(*net.UnixConn))
		}
	}()
}

func peerUID(c *net.UnixConn) (int, error) {
	raw, err := c.SyscallConn()
	if err != nil {
		return -1, err
	}
	var cred *syscall.Ucred
	var cerr error
	_ = raw.Control(func(fd uintptr) {
		cred, cerr = syscall.GetsockoptUcred(int(fd), syscall.SOL_SOCKET, syscall.SO_PEERCRED)
	})
	if cerr != nil {
		return -1, cerr
	}
	return int(cred.Uid), nil
}

func phpMailServe(ctx context.Context, c *net.UnixConn) {
	defer c.Close()
	_ = c.SetDeadline(time.Now().Add(2 * time.Minute))
	reply := func(err error) {
		r := phpMailResp{OK: err == nil}
		if err != nil {
			r.Error = err.Error()
		}
		_ = json.NewEncoder(c).Encode(r)
	}
	uid, err := peerUID(c)
	if err != nil {
		reply(err)
		return
	}
	s, ok := stateByUID(uid)
	if !ok {
		reply(errf("bu kullanıcı bir NonePanel hesabı değil"))
		return
	}
	br := bufio.NewReaderSize(io.LimitReader(c, phpMailMaxSize+64<<10), 64<<10)
	line, err := br.ReadBytes('\n')
	if err != nil {
		reply(err)
		return
	}
	var req phpMailReq
	if json.Unmarshal(line, &req) != nil || len(req.Args) > 64 {
		reply(errf("geçersiz istek"))
		return
	}
	msg, err := io.ReadAll(io.LimitReader(br, phpMailMaxSize+1))
	if err != nil || len(msg) > phpMailMaxSize {
		reply(errf("ileti 25 MB'tan büyük"))
		return
	}
	info, err := phpMailSend(ctx, s, req.Args, msg)
	phpMailLogLine(s.Username, info, err)
	reply(err)
}

func stateByUID(uid int) (AccountState, bool) {
	if uid <= 0 {
		return AccountState{}, false
	}
	states, err := allStates()
	if err != nil {
		return AccountState{}, false
	}
	for _, s := range states {
		if s.UID == uid {
			return s, true
		}
	}
	return AccountState{}, false
}

func phpMailLimit(s AccountState) int {
	if s.PHPMailHour == nil {
		return phpMailDefault
	}
	return *s.PHPMailHour
}

// phpMailOwned hesabın alan adlarından birinde mi (alt alan adları dahil)
func phpMailOwned(s AccountState, addr string) bool {
	_, dom, ok := strings.Cut(strings.ToLower(addr), "@")
	if !ok {
		return false
	}
	for _, st := range s.sites() {
		h := strings.ToLower(st.Host)
		if dom == h || dom == "www."+h {
			return true
		}
	}
	return dom == strings.ToLower(s.Domain)
}

type phpMailInfo struct {
	From  string `json:"from"`
	To    int    `json:"to"`
	Subj  string `json:"subject"`
	Moved bool   `json:"rewritten"`
}

func phpMailSend(ctx context.Context, s AccountState, args []string, raw []byte) (phpMailInfo, error) {
	info := phpMailInfo{}
	if s.Status != "active" {
		return info, errf("hesap askıda; e-posta gönderilemez")
	}
	limit := phpMailLimit(s)
	if limit == 0 {
		return info, errf("bu hesapta PHP mail() kapalı; hizmet sağlayıcınla görüş")
	}
	if !mailInstalled() {
		return info, errf("sunucuda e-posta bileşeni kurulu değil")
	}
	// komut satırı: -t (alıcılar başlıktan), -i, -f gönderen, kalanlar alıcı
	readHdr, envFrom := false, ""
	var rcpt []string
	for i := 0; i < len(args); i++ {
		a := args[i]
		switch {
		case a == "-t":
			readHdr = true
		case a == "-i" || a == "-oi" || strings.HasPrefix(a, "-o") || a == "--":
		case a == "-f" && i+1 < len(args):
			envFrom = args[i+1]
			i++
		case strings.HasPrefix(a, "-f"):
			envFrom = a[2:]
		case strings.HasPrefix(a, "-"):
		default:
			rcpt = append(rcpt, a)
		}
	}
	m, err := mail.ReadMessage(bytes.NewReader(raw))
	if err != nil {
		return info, errf("ileti okunamadı: %v", err)
	}
	h := m.Header
	if readHdr {
		for _, k := range []string{"To", "Cc", "Bcc"} {
			if list, err := h.AddressList(k); err == nil {
				for _, a := range list {
					rcpt = append(rcpt, a.Address)
				}
			}
		}
	}
	clean := []string{}
	for _, r := range rcpt {
		r = strings.TrimSpace(strings.Trim(r, "<>"))
		if a, err := mail.ParseAddress(r); err == nil && !slices.Contains(clean, strings.ToLower(a.Address)) {
			clean = append(clean, strings.ToLower(a.Address))
		}
	}
	if len(clean) == 0 {
		return info, errf("alıcı yok")
	}
	if len(clean) > phpMailMaxRcpt {
		return info, errf("bir iletide en fazla %d alıcı olabilir", phpMailMaxRcpt)
	}
	info.To = len(clean)
	info.Subj = h.Get("Subject")
	if len(info.Subj) > 120 {
		info.Subj = info.Subj[:120]
	}
	// saatlik sınır
	phpMailMu.Lock()
	now := time.Now()
	hits := slices.DeleteFunc(phpMailSent[s.Username], func(x phpMailHit) bool { return now.Sub(x.At) > time.Hour })
	used := 0
	for _, x := range hits {
		used += x.Rcpt
	}
	if limit > 0 && used+len(clean) > limit {
		phpMailSent[s.Username] = hits
		phpMailMu.Unlock()
		return info, errf("saatlik gönderim sınırı doldu (%d alıcı/saat)", limit)
	}
	phpMailSent[s.Username] = append(hits, phpMailHit{At: now, Rcpt: len(clean)})
	phpMailMu.Unlock()

	// gönderen
	fromAddr := ""
	fromName := ""
	if list, err := h.AddressList("From"); err == nil && len(list) > 0 {
		fromAddr, fromName = list[0].Address, list[0].Name
	}
	defaultFrom := "noreply@" + strings.ToLower(s.Domain)
	newFrom, replyTo := "", ""
	switch {
	case fromAddr != "" && phpMailOwned(s, fromAddr):
		envFrom = fromAddr
	default:
		if fromAddr != "" && h.Get("Reply-To") == "" {
			replyTo = (&mail.Address{Name: fromName, Address: fromAddr}).String()
		}
		name := fromName
		if name == "" {
			name = s.Domain
		}
		newFrom = (&mail.Address{Name: name, Address: defaultFrom}).String()
		envFrom = defaultFrom
		info.Moved = fromAddr != ""
	}
	if envFrom == "" || !phpMailOwned(s, envFrom) {
		envFrom = defaultFrom
	}
	info.From = envFrom

	// başlıkları yeniden yaz: From (gerekirse), Bcc kaldır, hesap etiketi
	var out bytes.Buffer
	hdrEnd := bytes.Index(raw, []byte("\r\n\r\n"))
	sep := 4
	if i := bytes.Index(raw, []byte("\n\n")); hdrEnd < 0 || (i >= 0 && i < hdrEnd) {
		hdrEnd, sep = i, 2
	}
	if hdrEnd < 0 {
		return info, errf("ileti başlığı okunamadı")
	}
	skip := false
	for _, l := range strings.Split(strings.ReplaceAll(string(raw[:hdrEnd]), "\r\n", "\n"), "\n") {
		if len(l) > 0 && (l[0] == ' ' || l[0] == '\t') { // devam satırı
			if !skip {
				out.WriteString(l + "\n")
			}
			continue
		}
		k, _, _ := strings.Cut(l, ":")
		k = strings.ToLower(strings.TrimSpace(k))
		skip = k == "bcc" || k == "x-nonepanel-account" || (newFrom != "" && k == "from")
		if !skip {
			out.WriteString(l + "\n")
		}
	}
	if newFrom != "" {
		out.WriteString("From: " + newFrom + "\n")
		if replyTo != "" {
			out.WriteString("Reply-To: " + replyTo + "\n")
		}
	}
	out.WriteString("X-NonePanel-Account: " + s.Username + "\n\n")
	out.Write(raw[hdrEnd+sep:])

	sargs := append([]string{"-i", "-f", envFrom, "--"}, clean...)
	r, err := execx.RunIO(ctx, time.Minute, execx.IO{Stdin: &out}, "/usr/sbin/sendmail", sargs...)
	if err != nil || r.ExitCode != 0 {
		return info, errf("Postfix iletiyi almadı: %s", strings.TrimSpace(r.Stderr))
	}
	return info, nil
}

func phpMailLogLine(user string, info phpMailInfo, err error) {
	rec := map[string]any{"at": time.Now().UTC(), "account": user, "from": info.From, "to": info.To, "subject": info.Subj, "rewritten": info.Moved, "ok": err == nil}
	if err != nil {
		rec["error"] = err.Error()
	}
	b, _ := json.Marshal(rec)
	_ = os.MkdirAll(filepath.Dir(phpMailLog), 0o750)
	if fi, e := os.Stat(phpMailLog); e == nil && fi.Size() > 8<<20 { // basit döndürme: bir önceki dosya saklanır
		_ = os.Rename(phpMailLog, phpMailLog+".1")
	}
	f, e := os.OpenFile(phpMailLog, os.O_CREATE|os.O_APPEND|os.O_WRONLY, 0o640)
	if e != nil {
		return
	}
	defer f.Close()
	_, _ = f.Write(append(b, '\n'))
}

func init() {
	register(Op{Name: "php.mail.status", ReadOnly: true, Run: phpMailStatus})
}

// phpMailStatus hesabın sınırı, son bir saatteki kullanımı ve son gönderimleri
func phpMailStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	phpMailMu.Lock()
	used := 0
	for _, x := range phpMailSent[s.Username] {
		if time.Since(x.At) <= time.Hour {
			used += x.Rcpt
		}
	}
	phpMailMu.Unlock()
	recent := []map[string]any{}
	if b, err := os.ReadFile(phpMailLog); err == nil {
		lines := strings.Split(strings.TrimSpace(string(b)), "\n")
		for i := len(lines) - 1; i >= 0 && len(recent) < 20; i-- {
			var r map[string]any
			if json.Unmarshal([]byte(lines[i]), &r) == nil && r["account"] == s.Username {
				recent = append(recent, r)
			}
		}
	}
	_, err := os.Stat(phpMailSock)
	return map[string]any{"limit": phpMailLimit(s), "used_hour": used, "recent": recent, "ready": err == nil && mailInstalled(), "default_from": "noreply@" + s.Domain}, nil
}
