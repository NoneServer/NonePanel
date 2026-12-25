package ops

// Dış SMTP ile gönderim (karar #156): PTR kaydı alınamayan ya da IP itibarı zayıf sunucularda e-posta,
// doğrudan değil, seçilen bir servis (Gmail/Google Workspace, Microsoft 365, Brevo, Amazon SES, Mailgun,
// SendGrid, Zoho ya da özel SMTP) üzerinden çıkar. Kapsam: tüm gönderim ya da yalnızca seçili alan adları.
// Postfix'te ayrı bir taşıma (nprelay / 465 için nprelays) kullanılır: kimlik doğrulama ve sertifika
// denetimi (secure) yalnızca bu taşımada açıktır, doğrudan gönderim olduğu gibi kalır. Parola yalnızca
// /etc/nonepanel/mail/relay.json (0600) ve Postfix'in root-yalnız haritasında durur; panele dönmez.

import (
	"bufio"
	"context"
	"crypto/tls"
	"encoding/base64"
	"encoding/json"
	"errors"
	"fmt"
	"net"
	"net/smtp"
	"net/textproto"
	"os"
	"path/filepath"
	"regexp"
	"slices"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

type mailRelayCfg struct {
	Enabled   bool      `json:"enabled"`
	Provider  string    `json:"provider"`
	Host      string    `json:"host"`
	Port      int       `json:"port"`
	Username  string    `json:"username"`
	Password  string    `json:"password"`
	Scope     string    `json:"scope"` // all | domains
	Domains   []string  `json:"domains,omitempty"`
	UpdatedAt time.Time `json:"updated_at"`
}

var (
	relayFile    = filepath.Join(mailEtc, "relay.json")
	relaySASL    = filepath.Join(mailPfDir, "relay_sasl")
	relaySenders = filepath.Join(mailPfDir, "relay_senders")
	relayHostRe  = regexp.MustCompile(`^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+$`)
)

func init() {
	register(Op{Name: "mail.relay.get", ReadOnly: true, Run: mailRelayGet})
	register(Op{Name: "mail.relay.set", Run: mailRelaySet})
	register(Op{Name: "mail.relay.test", Run: mailRelayTest})
}

func loadRelay() mailRelayCfg {
	c := mailRelayCfg{Scope: "all", Port: 587}
	if b, err := os.ReadFile(relayFile); err == nil {
		_ = json.Unmarshal(b, &c)
	}
	return c
}

// relayActive e-postanın tamamı dış servisten mi çıkıyor (PTR uyarısı bu durumda gereksiz)
func relayActive() (all bool, on bool) {
	c := loadRelay()
	return c.Enabled && c.Scope == "all", c.Enabled
}

func (c mailRelayCfg) public() map[string]any {
	return map[string]any{"enabled": c.Enabled, "provider": c.Provider, "host": c.Host, "port": c.Port, "username": c.Username,
		"has_password": c.Password != "", "scope": c.Scope, "domains": c.Domains, "updated_at": c.UpdatedAt}
}

func mailRelayGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if !mailInstalled() {
		return nil, Errf("not_installed", "e-posta bileşeni kurulu değil")
	}
	out := loadRelay().public()
	doms := []string{}
	for _, d := range loadMail().Domains {
		doms = append(doms, d.Name)
	}
	slices.Sort(doms)
	out["mail_domains"] = doms
	return out, nil
}

func mailRelaySet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Enabled  bool     `json:"enabled"`
		Provider string   `json:"provider"`
		Host     string   `json:"host"`
		Port     int      `json:"port"`
		Username string   `json:"username"`
		Password string   `json:"password"` // boş = kayıtlı parola kalsın
		Scope    string   `json:"scope"`
		Domains  []string `json:"domains"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if !mailInstalled() {
		return nil, Errf("not_installed", "e-posta bileşeni kurulu değil")
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	mailMu.Lock()
	defer mailMu.Unlock()
	old := loadRelay()
	c := mailRelayCfg{Enabled: p.Enabled, Provider: strings.TrimSpace(p.Provider), Host: strings.ToLower(strings.TrimSpace(p.Host)), Port: p.Port,
		Username: strings.TrimSpace(p.Username), Password: p.Password, Scope: p.Scope, UpdatedAt: time.Now().UTC()}
	if c.Password == "" && c.Host == old.Host && c.Username == old.Username {
		c.Password = old.Password
	}
	if !c.Enabled && c.Host == "" { // kapatma: önceki ayarlar korunur, yalnızca devre dışı
		c = old
		c.Enabled, c.UpdatedAt = false, time.Now().UTC()
	} else if e := c.check(p.Domains); e != nil {
		return nil, e
	}
	if c.Enabled {
		// kaydetmeden önce sunucuya bağlanıp kullanıcı adı/parolayı doğrula (yanlış ayar tüm e-postayı kuyrukta bırakır)
		if err := relayAuthCheck(ctx, c); err != nil {
			return nil, Errf("failed", "%s: %v", c.Host, err)
		}
		if err := relayEnsureSASLPlugin(ctx); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	}
	b, _ := json.MarshalIndent(c, "", "  ")
	if err := writeFileAtomic(relayFile, append(b, '\n'), 0o600); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	if err := relayApply(ctx, c); err != nil {
		_ = relayApply(ctx, old)
		ob, _ := json.MarshalIndent(old, "", "  ")
		_ = writeFileAtomic(relayFile, append(ob, '\n'), 0o600)
		return nil, Errf("failed", "%v", err)
	}
	return c.public(), nil
}

func (c *mailRelayCfg) check(domains []string) *Error {
	if !relayHostRe.MatchString(c.Host) || len(c.Host) > 253 {
		return Errf("invalid_params", "geçersiz SMTP sunucusu adı")
	}
	if c.Port == 0 {
		c.Port = 587
	}
	if c.Port != 587 && c.Port != 465 && c.Port != 2525 && c.Port != 25 {
		return Errf("invalid_params", "port 587, 465, 2525 ya da 25 olmalı")
	}
	if c.Username == "" || len(c.Username) > 254 || strings.ContainsAny(c.Username, " \t\r\n:") {
		return Errf("invalid_params", "geçersiz kullanıcı adı")
	}
	if c.Password == "" {
		return Errf("invalid_params", "parola gerekli")
	}
	if len(c.Password) > 512 || strings.ContainsAny(c.Password, " \t\r\n") {
		return Errf("invalid_params", "parola boşluk ya da satır sonu içeremez")
	}
	switch c.Scope {
	case "", "all":
		c.Scope, c.Domains = "all", nil
	case "domains":
		known := map[string]bool{}
		for _, d := range loadMail().Domains {
			known[d.Name] = true
		}
		for _, d := range domains {
			d = strings.ToLower(strings.TrimSpace(d))
			if d == "" || slices.Contains(c.Domains, d) {
				continue
			}
			if !known[d] {
				return Errf("invalid_params", "%s bu sunucuda e-posta alan adı değil", d)
			}
			c.Domains = append(c.Domains, d)
		}
		if len(c.Domains) == 0 {
			return Errf("invalid_params", "en az bir alan adı seç")
		}
		slices.Sort(c.Domains)
	default:
		return Errf("invalid_params", "kapsam all ya da domains olmalı")
	}
	return nil
}

func (c mailRelayCfg) nexthop() string { return "[" + c.Host + "]:" + strconv.Itoa(c.Port) }

func (c mailRelayCfg) transport() string {
	if c.Port == 465 {
		return "nprelays:" + c.nexthop()
	}
	return "nprelay:" + c.nexthop()
}

// relayApply Postfix'i ayara göre yapılandırır (ayar kapalıysa doğrudan gönderime döner).
func relayApply(ctx context.Context, c mailRelayCfg) error {
	for _, f := range []string{relaySASL, relaySenders} { // master.cf'teki haritalar her zaman var olmalı
		if _, err := os.Stat(f + ".lmdb"); os.IsNotExist(err) {
			_ = writeFileAtomic(f, nil, 0o600)
			_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/postmap", "lmdb:"+f)
		}
	}
	b, err := os.ReadFile("/etc/postfix/master.cf")
	if err != nil {
		return err
	}
	if !strings.Contains(string(b), "\nnprelay ") {
		if err := mailWritePostfix(ctx); err != nil { // eski kurulum: taşımalar master.cf'e eklenir
			return err
		}
	}
	sasl, senders := "", ""
	if c.Enabled {
		sasl = c.nexthop() + " " + c.Username + ":" + c.Password + "\n"
		for _, d := range c.Domains {
			senders += "@" + d + " " + c.transport() + "\n"
		}
	}
	for f, body := range map[string]string{relaySASL: sasl, relaySenders: senders} {
		if err := writeFileAtomic(f, []byte(body), 0o600); err != nil {
			return err
		}
		if r, err := execx.Run(ctx, time.Minute, "/usr/sbin/postmap", "lmdb:"+f); err != nil || r.ExitCode != 0 {
			return fmt.Errorf("postmap %s: %s", filepath.Base(f), firstLine(r.Stderr))
		}
		_ = os.Chmod(f+".lmdb", 0o600)
	}
	pc := func(a ...string) error {
		r, err := execx.Run(ctx, 30*time.Second, "/usr/sbin/postconf", a...)
		if err != nil || r.ExitCode != 0 {
			return fmt.Errorf("postconf: %s", firstLine(r.Stderr))
		}
		return nil
	}
	switch {
	case c.Enabled && c.Scope == "all":
		if err := pc("-e", "default_transport = "+c.transport()); err != nil {
			return err
		}
		_ = pc("-X", "sender_dependent_default_transport_maps")
	case c.Enabled:
		if err := pc("-e", "default_transport = smtp", "sender_dependent_default_transport_maps = lmdb:"+relaySenders); err != nil {
			return err
		}
	default:
		if err := pc("-e", "default_transport = smtp"); err != nil {
			return err
		}
		_ = pc("-X", "sender_dependent_default_transport_maps")
	}
	if r, err := execx.Run(ctx, 30*time.Second, "/usr/bin/systemctl", "reload", "postfix.service"); err != nil || r.ExitCode != 0 {
		return fmt.Errorf("postfix yenilenemedi: %s", firstLine(r.Stderr))
	}
	return nil
}

// relayEnsureSASLPlugin Postfix'in istemci tarafında PLAIN/LOGIN için Cyrus SASL eklentisi gerekir.
func relayEnsureSASLPlugin(ctx context.Context) error {
	if m, _ := filepath.Glob("/usr/lib64/sasl2/libplain.so*"); len(m) > 0 {
		return nil
	}
	if r, err := execx.Run(ctx, 5*time.Minute, "/usr/bin/dnf", "-y", "-q", "install", "cyrus-sasl-plain"); err != nil || r.ExitCode != 0 {
		return fmt.Errorf("cyrus-sasl-plain kurulamadı: %s", firstLine(r.Stderr))
	}
	return nil
}

// relayDial servise bağlanır, TLS'i (sertifika doğrulamalı) açar ve kimlik doğrular.
func relayDial(ctx context.Context, c mailRelayCfg) (*smtp.Client, error) {
	d := net.Dialer{Timeout: 15 * time.Second}
	addr := net.JoinHostPort(c.Host, strconv.Itoa(c.Port))
	tcfg := &tls.Config{ServerName: c.Host, MinVersion: tls.VersionTLS12}
	var conn net.Conn
	var err error
	if c.Port == 465 {
		conn, err = tls.DialWithDialer(&d, "tcp", addr, tcfg)
	} else {
		conn, err = d.DialContext(ctx, "tcp", addr)
	}
	if err != nil {
		return nil, relayNetErr(ctx, err)
	}
	_ = conn.SetDeadline(time.Now().Add(40 * time.Second))
	cl, err := smtp.NewClient(conn, c.Host)
	if err != nil {
		conn.Close()
		return nil, err
	}
	if err := cl.Hello(hostname()); err != nil {
		cl.Close()
		return nil, err
	}
	if c.Port != 465 {
		if ok, _ := cl.Extension("STARTTLS"); !ok {
			cl.Close()
			return nil, errors.New(T(ctx, "sunucu şifreli bağlantıyı (STARTTLS) desteklemiyor"))
		}
		if err := cl.StartTLS(tcfg); err != nil {
			cl.Close()
			return nil, err
		}
	}
	ok, mechs := cl.Extension("AUTH")
	if !ok {
		cl.Close()
		return nil, errors.New(T(ctx, "sunucu kimlik doğrulama sunmuyor"))
	}
	var a smtp.Auth
	switch {
	case strings.Contains(" "+strings.ToUpper(mechs)+" ", " PLAIN "):
		a = smtp.PlainAuth("", c.Username, c.Password, c.Host)
	case strings.Contains(" "+strings.ToUpper(mechs)+" ", " LOGIN "):
		a = loginAuth{c.Username, c.Password}
	default:
		cl.Close()
		return nil, errors.New(T(ctx, "sunucu parola ile girişi desteklemiyor (%s)", mechs))
	}
	if err := cl.Auth(a); err != nil {
		cl.Close()
		msg := err.Error()
		var te *textproto.Error
		if errors.As(err, &te) {
			msg = fmt.Sprintf("%d %s", te.Code, strings.Join(strings.Fields(te.Msg), " "))
		}
		return nil, errors.New(T(ctx, "kullanıcı adı ya da parola kabul edilmedi: %v", msg))
	}
	return cl, nil
}

func relayAuthCheck(ctx context.Context, c mailRelayCfg) error {
	cl, err := relayDial(ctx, c)
	if err != nil {
		return err
	}
	_ = cl.Quit()
	return nil
}

func relayNetErr(ctx context.Context, err error) error {
	var ne net.Error
	if errors.As(err, &ne) && ne.Timeout() {
		return errors.New(T(ctx, "bağlantı zaman aşımına uğradı (sağlayıcı bu portu engelliyor olabilir; 587 yerine 465 ya da 2525 dene)"))
	}
	return err
}

type loginAuth struct{ user, pass string }

func (a loginAuth) Start(s *smtp.ServerInfo) (string, []byte, error) {
	if !s.TLS {
		return "", nil, errors.New("şifresiz bağlantıda parola gönderilmez")
	}
	return "LOGIN", nil, nil
}

func (a loginAuth) Next(from []byte, more bool) ([]byte, error) {
	if !more {
		return nil, nil
	}
	switch strings.ToLower(strings.TrimSpace(string(from))) {
	case "username:":
		return []byte(a.user), nil
	case "password:":
		return []byte(a.pass), nil
	}
	return nil, fmt.Errorf("beklenmeyen istek: %q", from)
}

// mailRelayTest: bağlantı ve kimlik doğrulama denemesi; "to" verilirse Postfix üzerinden (yani
// gerçek yoldan) bir deneme iletisi gönderir ve günlükten sonucunu bekler.
func mailRelayTest(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		To string `json:"to"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	c := loadRelay()
	if !c.Enabled {
		return nil, Errf("invalid_params", "önce dış SMTP ayarını aç")
	}
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 90*time.Second)
	defer cancel()
	if err := relayAuthCheck(ctx, c); err != nil {
		return nil, Errf("failed", "%s: %v", c.Host, err)
	}
	out := map[string]any{"auth": true}
	to := strings.TrimSpace(p.To)
	if to == "" {
		return out, nil
	}
	if len(to) > 254 || strings.ContainsAny(to, " \t\r\n<>,;\"") || strings.Count(to, "@") != 1 {
		return nil, Errf("invalid_params", "geçersiz alıcı adresi")
	}
	from := "postmaster@" + hostname()
	if c.Scope == "domains" {
		from = "postmaster@" + c.Domains[0]
	}
	if strings.Contains(c.Username, "@") && (c.Provider == "gmail" || c.Provider == "m365" || c.Provider == "zoho") {
		from = c.Username // bu servisler yalnızca hesabın kendi adresinden gönderir
	}
	qid, err := relayLocalSubmit(ctx, from, to, T(ctx, "NonePanel dış SMTP denemesi"),
		T(ctx, "Bu ileti NonePanel'in dış SMTP ayarını denemek için %s sunucusundan, %s üzerinden gönderildi.", hostname(), c.Host))
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	out["queue_id"], out["from"] = qid, from
	// Postfix günlüğünden sonucu bekle (en fazla ~40 sn)
	re := regexp.MustCompile(`\b` + regexp.QuoteMeta(qid) + `: to=<[^>]*>,.*status=(sent|deferred|bounced) \((.*)\)$`)
	for i := 0; i < 20; i++ {
		time.Sleep(2 * time.Second)
		r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/journalctl", "-t", "postfix/nprelay/smtp", "-t", "postfix/nprelays/smtp", "-t", "postfix/smtp",
			"--since", "-5min", "--no-pager", "-o", "cat")
		if err != nil {
			continue
		}
		sc := bufio.NewScanner(strings.NewReader(r.Stdout))
		for sc.Scan() {
			if m := re.FindStringSubmatch(sc.Text()); m != nil {
				out["status"], out["detail"] = m[1], m[2]
				return out, nil
			}
		}
	}
	out["status"] = "pending"
	return out, nil
}

// relayLocalSubmit iletiyi yerel Postfix'e (127.0.0.1:25) verir ve kuyruk kimliğini döndürür.
func relayLocalSubmit(ctx context.Context, from, to, subject, body string) (string, error) {
	d := net.Dialer{Timeout: 10 * time.Second}
	conn, err := d.DialContext(ctx, "tcp", "127.0.0.1:25")
	if err != nil {
		return "", err
	}
	defer conn.Close()
	_ = conn.SetDeadline(time.Now().Add(30 * time.Second))
	r := bufio.NewReader(conn)
	read := func(want string) (string, error) {
		var last string
		for {
			l, err := r.ReadString('\n')
			if err != nil {
				return "", err
			}
			last = strings.TrimRight(l, "\r\n")
			if len(last) < 4 || last[3] != '-' {
				break
			}
		}
		if !strings.HasPrefix(last, want) {
			return "", errors.New(last)
		}
		return last, nil
	}
	cmd := func(s, want string) (string, error) {
		if _, err := conn.Write([]byte(s + "\r\n")); err != nil {
			return "", err
		}
		return read(want)
	}
	if _, err := read("220"); err != nil {
		return "", err
	}
	for _, s := range [][2]string{{"EHLO localhost", "250"}, {"MAIL FROM:<" + from + ">", "250"}, {"RCPT TO:<" + to + ">", "250"}, {"DATA", "354"}} {
		if _, err := cmd(s[0], s[1]); err != nil {
			return "", err
		}
	}
	msg := "From: NonePanel <" + from + ">\r\nTo: <" + to + ">\r\nSubject: " + mimeWord(subject) + "\r\nDate: " + time.Now().Format(time.RFC1123Z) +
		"\r\nMIME-Version: 1.0\r\nContent-Type: text/plain; charset=utf-8\r\nContent-Transfer-Encoding: 8bit\r\n\r\n" + body + "\r\n."
	last, err := cmd(msg, "250")
	if err != nil {
		return "", err
	}
	_, _ = cmd("QUIT", "221")
	if i := strings.Index(last, "queued as "); i >= 0 {
		return strings.TrimSpace(last[i+len("queued as "):]), nil
	}
	return "", errors.New(last)
}

func base64Std(s string) string { return base64.StdEncoding.EncodeToString([]byte(s)) }

func mimeWord(s string) string {
	for _, r := range s {
		if r > 127 {
			return "=?utf-8?b?" + base64Std(s) + "?="
		}
	}
	return s
}
