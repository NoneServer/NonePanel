package ops

// Webmail (Roundcube) ile NoneCore arasındaki dar kanal (karar #125): /run/nonepanel-mail/rc.sock, yalnızca apache
// grubunun erişebildiği bir unix soketi. İki istek kabul edilir:
//   - passwd: kutunun kendi parolasını değiştirmesi (eski parola doğrulanır, deneme sınırlı)
//   - sso:    paneldeki "Webmail" düğmesinin tek kullanımlık, 60 saniyelik kodunu oturum parolasına çevirmesi
// Panelden tek tıkla girişte Dovecot'a yalnızca o kutu için, 8 saat geçerli rastgele bir oturum parolası yazılır
// (/etc/dovecot/np-sso, ikinci passdb); asıl parola panelde hiç bilinmez.

import (
	"bufio"
	"context"
	"crypto/subtle"
	"encoding/json"
	"log"
	"net"
	"os"
	"os/user"
	"path/filepath"
	"sort"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	"golang.org/x/crypto/bcrypt"

	"noneserver.com/nonecore/internal/execx"
)

const (
	mailRCDir  = "/run/nonepanel-mail"
	mailRCSock = mailRCDir + "/rc.sock"
	mailSSO    = "/etc/dovecot/np-sso"
)

type ssoCode struct {
	Addr string
	Exp  time.Time
}

var (
	ssoMu     sync.Mutex
	ssoCodes  = map[string]ssoCode{}   // kod → kutu (60 sn, tek kullanım)
	ssoTokens = map[string][2]string{} // kutu → [jeton, bitiş unix]
	pwTries   = map[string][]time.Time{}
)

func init() {
	register(Op{Name: "mail.sso", Run: mailSSOOp})
}

// mailSSOOp paneldeki "Webmail" düğmesi: tek kullanımlık giriş kodu ve adres
func mailSSOOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Address  string `json:"address"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := needMail(); e != nil {
		return nil, e
	}
	s := loadMail()
	b, d, e := s.findBox(p.Username, p.Address)
	if e != nil {
		return nil, e
	}
	st, _ := loadState(d.Account)
	if b.Disabled || !s.limits(d.Account).Enabled || st.Status == "suspended" {
		return nil, Errf("forbidden", "kutu kapalı; webmail'e girilemez")
	}
	code := randToken(16)
	ssoMu.Lock()
	ssoCodes[code] = ssoCode{Addr: strings.ToLower(p.Address), Exp: time.Now().Add(60 * time.Second)}
	ssoMu.Unlock()
	return map[string]any{"url": "https://mail." + d.Name + "/?_task=login&_np=" + code}, nil
}

func mailRCListen(ctx context.Context) {
	g, err := user.LookupGroup("apache")
	if err != nil {
		return
	}
	gid, _ := strconv.Atoi(g.Gid)
	_ = os.MkdirAll(mailRCDir, 0o750)
	_ = os.Chown(mailRCDir, 0, gid)
	_ = os.Chmod(mailRCDir, 0o750)
	// SELinux: klasör httpd_var_run_t (web sunucusu sokete yazabilsin); soket bu etiketi devralır
	_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/semanage", "fcontext", "-a", "-t", "httpd_var_run_t", mailRCDir+"(/.*)?")
	_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/restorecon", "-R", mailRCDir)
	_ = os.Remove(mailRCSock)
	old := syscall.Umask(0o117)
	ln, err := net.Listen("unix", mailRCSock)
	syscall.Umask(old)
	if err != nil {
		log.Printf("webmail soketi açılamadı: %v", err)
		return
	}
	_ = os.Chown(mailRCSock, 0, gid)
	_ = ssoWrite() // önceki oturum parolaları geçersiz (NoneCore yeniden başladı)
	go func() { <-ctx.Done(); ln.Close() }()
	go func() {
		t := time.NewTicker(5 * time.Minute)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-t.C:
				ssoMu.Lock()
				_ = ssoWriteLocked()
				ssoMu.Unlock()
			}
		}
	}()
	go func() {
		for {
			c, err := ln.Accept()
			if err != nil {
				return
			}
			go rcConn(c)
		}
	}()
}

func rcConn(c net.Conn) {
	defer c.Close()
	_ = c.SetDeadline(time.Now().Add(20 * time.Second))
	line, err := bufio.NewReader(c).ReadString('\n')
	if err != nil && line == "" {
		return
	}
	var req struct {
		Op   string `json:"op"`
		User string `json:"user"`
		Old  string `json:"old"`
		New  string `json:"new"`
		Code string `json:"code"`
	}
	out := map[string]any{"ok": false}
	if json.Unmarshal([]byte(line), &req) == nil {
		switch req.Op {
		case "sso":
			if addr, tok, ok := ssoConsume(req.Code); ok {
				out = map[string]any{"ok": true, "user": addr, "token": tok}
			}
		case "passwd":
			if msg := rcPasswd(strings.ToLower(strings.TrimSpace(req.User)), req.Old, req.New); msg == "" {
				out = map[string]any{"ok": true}
			} else {
				out["error"] = msg
			}
		}
	}
	b, _ := json.Marshal(out)
	_, _ = c.Write(append(b, '\n'))
}

func ssoConsume(code string) (string, string, bool) {
	ssoMu.Lock()
	defer ssoMu.Unlock()
	sc, ok := ssoCodes[code]
	delete(ssoCodes, code)
	for k, v := range ssoCodes {
		if time.Now().After(v.Exp) {
			delete(ssoCodes, k)
		}
	}
	if !ok || code == "" || time.Now().After(sc.Exp) {
		return "", "", false
	}
	tok := randToken(24)
	ssoTokens[sc.Addr] = [2]string{tok, strconv.FormatInt(time.Now().Add(8*time.Hour).Unix(), 10)}
	if ssoWriteLocked() != nil {
		return "", "", false
	}
	_, _ = execx.Run(context.Background(), 10*time.Second, "/usr/bin/doveadm", "auth", "cache", "flush", sc.Addr)
	return sc.Addr, tok, true
}

func ssoWrite() error {
	ssoMu.Lock()
	defer ssoMu.Unlock()
	return ssoWriteLocked()
}

// ssoWriteLocked süresi geçmemiş oturum parolalarını Dovecot dosyasına yazar (kapalı kutular hariç)
func ssoWriteLocked() error {
	s := loadMail()
	now := time.Now().Unix()
	addrs := []string{}
	for a, v := range ssoTokens {
		exp, _ := strconv.ParseInt(v[1], 10, 64)
		at := strings.LastIndex(a, "@")
		ok := exp > now && at > 0
		if ok {
			d := s.Domains[a[at+1:]]
			ok = d != nil && d.Boxes[a[:at]] != nil && !d.Boxes[a[:at]].Disabled && s.limits(d.Account).Enabled
		}
		if !ok {
			delete(ssoTokens, a)
			continue
		}
		addrs = append(addrs, a)
	}
	sort.Strings(addrs)
	var b strings.Builder
	for _, a := range addrs {
		b.WriteString(a + ":{PLAIN}" + ssoTokens[a][0] + "\n")
	}
	if old, err := os.ReadFile(mailSSO); err != nil || string(old) != b.String() {
		if err := writeFileAtomic(mailSSO, []byte(b.String()), 0o640); err != nil {
			return err
		}
	}
	// Dovecot'un kimlik doğrulama süreci (dovecot kullanıcısı) okuyabilsin
	_ = os.Chmod(mailSSO, 0o640)
	if g, err := user.LookupGroup("dovecot"); err == nil {
		gid, _ := strconv.Atoi(g.Gid)
		_ = os.Chown(mailSSO, 0, gid)
	}
	return nil
}

// rcPasswd webmail'den parola değiştirme; boş dönüş = başarılı
func rcPasswd(addr, old, nw string) string {
	ssoMu.Lock()
	cut := time.Now().Add(-15 * time.Minute)
	keep := []time.Time{}
	for _, t := range pwTries[addr] {
		if t.After(cut) {
			keep = append(keep, t)
		}
	}
	if len(keep) >= 5 {
		pwTries[addr] = keep
		ssoMu.Unlock()
		return "Çok fazla deneme; 15 dakika sonra yeniden dene."
	}
	pwTries[addr] = append(keep, time.Now())
	ssoMu.Unlock()
	at := strings.LastIndex(addr, "@")
	if at <= 0 {
		return "Geçersiz kullanıcı."
	}
	local := addr[:at]
	if len(nw) < 10 || len(nw) > 128 || strings.ContainsAny(nw, "\n\r\x00:") {
		return "Yeni parola 10–128 karakter olmalı."
	}
	if strings.Contains(strings.ToLower(nw), local) {
		return "Yeni parola e-posta adını içeremez."
	}
	hasL, hasD := false, false
	for _, r := range nw {
		switch {
		case r >= '0' && r <= '9':
			hasD = true
		case (r >= 'a' && r <= 'z') || (r >= 'A' && r <= 'Z'):
			hasL = true
		}
	}
	if !hasL || !hasD {
		return "Yeni parola harf ve rakam içermeli."
	}
	mailMu.Lock()
	s := loadMail()
	d := s.Domains[addr[at+1:]]
	var b *MailBox
	if d != nil {
		b = d.Boxes[local]
	}
	var hash string
	if b != nil {
		hash = b.Hash
	}
	mailMu.Unlock()
	if b == nil || b.Disabled {
		return "Kutu bulunamadı."
	}
	// eski parola: kutunun parolası ya da panelden tek tıkla girişte verilen geçerli oturum parolası
	ssoMu.Lock()
	tok, hasTok := ssoTokens[addr]
	ssoMu.Unlock()
	tokOK := false
	if hasTok && old != "" && len(old) == len(tok[0]) {
		exp, _ := strconv.ParseInt(tok[1], 10, 64)
		tokOK = subtleEq(old, tok[0]) && time.Now().Unix() < exp
	}
	if !tokOK && !verifyMailHash(hash, old) {
		return "Mevcut parola yanlış."
	}
	if old == nw {
		return "Yeni parola eskisiyle aynı olamaz."
	}
	h, e := cryptPassword(context.Background(), nw)
	if e != nil {
		return "Parola işlenemedi."
	}
	mailMu.Lock()
	s = loadMail()
	if d := s.Domains[addr[at+1:]]; d != nil && d.Boxes[local] != nil {
		d.Boxes[local].Hash = h
		_ = s.save()
	}
	mailMu.Unlock()
	if e := mailSync(context.Background()); e != nil {
		return "Parola kaydedilemedi."
	}
	ssoMu.Lock()
	delete(pwTries, addr)
	ssoMu.Unlock()
	log.Printf("posta: %s webmail'den parolasını değiştirdi", addr)
	return ""
}

// verifyMailHash kutunun saklanan özetini doğrular: SHA512/SHA256/MD5-CRYPT (openssl, parola stdin'den) ve bcrypt
func verifyMailHash(stored, pw string) bool {
	h := stored
	for _, p := range []string{"{SHA512-CRYPT}", "{SHA256-CRYPT}", "{MD5-CRYPT}", "{CRYPT}", "{BLF-CRYPT}"} {
		h = strings.TrimPrefix(h, p)
	}
	switch {
	case strings.HasPrefix(h, "$2"):
		return bcrypt.CompareHashAndPassword([]byte(h), []byte(pw)) == nil
	case strings.HasPrefix(h, "$6$"), strings.HasPrefix(h, "$5$"), strings.HasPrefix(h, "$1$"):
		f := strings.Split(h, "$") // "", id, salt, hash
		if len(f) != 4 || strings.HasPrefix(f[2], "rounds=") || strings.ContainsAny(pw, "\n\r") {
			return false
		}
		r, err := execx.RunInput(context.Background(), 20*time.Second, pw+"\n", "/usr/bin/openssl", "passwd", "-"+f[1], "-salt", f[2], "-stdin")
		return err == nil && r.ExitCode == 0 && strings.TrimSpace(r.Stdout) == h
	}
	return false
}

// mailEnsureFiles NoneCore açılışında: Roundcube eklentileri ve yapılandırması güncel (sürüm güncellemesiyle gelenler)
func mailEnsureFiles(ctx context.Context) {
	if !mailInstalled() {
		return
	}
	changed := false
	for p, c := range rcPluginFiles() {
		if old, _ := os.ReadFile(p); string(old) != c {
			_ = os.MkdirAll(filepath.Dir(p), 0o755)
			_ = writeFileAtomic(p, []byte(c), 0o644)
			changed = true
		}
		// NoneCore'un umask'ı 077: web sunucusu (apache) okuyabilsin
		_ = os.Chmod(filepath.Dir(p), 0o755)
		_ = os.Chmod(p, 0o644)
	}
	if b, _ := os.ReadFile(mailRCConf); !strings.Contains(string(b), "'nonepanel'") || strings.Contains(string(b), "password_confirm_current'] = true") || !strings.Contains(string(b), "'syslog'") {
		_ = mailWriteRoundcube(ctx)
		changed = true
	}
	if b, _ := os.ReadFile("/etc/dovecot/dovecot.conf"); !strings.Contains(string(b), mailSSO) || !strings.Contains(string(b), ".np.sieve") {
		_ = mailWriteDovecot()
		_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "reload", "dovecot.service")
		go func() { _ = mailSync(context.Background()) }() // kutuların .np.sieve betikleri (#129)
	}
	// karar #129: var olan posta alan adlarına e-posta programı otomatik ayar kayıtları (bir kez)
	if _, err := os.Stat("/etc/nonepanel/mail/.client-dns"); err != nil {
		go func() {
			s := loadMail()
			for n := range s.Domains {
				mailDNSRecords(context.Background(), n, s.Domains[n].DKIM)
			}
			_ = os.WriteFile("/etc/nonepanel/mail/.client-dns", nil, 0o600)
		}()
	}
	// saldırı testi 2. tur (W1): eski webmail yapılandırması yalnızca index.php'yi çalıştıracak şekilde yeniden üretilir
	if b, err := os.ReadFile(mailWebConf); err == nil && !strings.Contains(string(b), "location = /index.php") {
		go func() { _ = mailSync(context.Background()) }()
	}
	// saldırı testi 2. tur (S1/M1/M3): eski kurulumların Postfix ayarları
	if r, err := execx.Run(ctx, 20*time.Second, "/usr/sbin/postconf", "-h", "mynetworks", "smtpd_relay_restrictions", "smtpd_etrn_restrictions"); err == nil &&
		(strings.Contains(r.Stdout, "defer_unauth_destination") || !strings.Contains(r.Stdout, "127.0.0.0/8 [::1]/128") || !strings.Contains(r.Stdout, "\nreject")) {
		_, _ = execx.Run(ctx, 20*time.Second, "/usr/sbin/postconf", "-e", "mynetworks = 127.0.0.0/8 [::1]/128", "smtpd_etrn_restrictions = reject",
			"smtpd_relay_restrictions = permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination")
		_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "reload", "postfix.service")
	}
	if changed {
		_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/restorecon", "-R", "/usr/share/roundcubemail/plugins")
		_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "reload", "php84-php-fpm.service")
	}
}

func rcPluginFiles() map[string]string {
	call := `    static function call(array $req)
    {
        $s = @stream_socket_client('unix://` + mailRCSock + `', $en, $es, 5);
        if (!$s) {
            return null;
        }
        stream_set_timeout($s, 20);
        fwrite($s, json_encode($req) . "\n");
        $line = fgets($s);
        fclose($s);
        $r = json_decode((string) $line, true);
        return is_array($r) ? $r : null;
    }
`
	return map[string]string{
		"/usr/share/roundcubemail/plugins/nonepanel/nonepanel.php": `<?php
// NonePanel (karar #125): panelden tek tıkla webmail girişi. Kod 60 saniye geçerli ve tek kullanımlıktır;
// NoneCore onu yalnızca o kutu için geçici bir oturum parolasına çevirir. Bu dosya NoneCore tarafından üretilir.
class nonepanel extends rcube_plugin
{
    function init()
    {
        $this->add_hook('startup', [$this, 'startup']);
        $this->add_hook('authenticate', [$this, 'authenticate']);
    }

    function startup($args)
    {
        if (!empty($_GET['_np']) && empty($_SESSION['user_id'])) {
            $args['action'] = 'login';
        }
        return $args;
    }

    function authenticate($args)
    {
        $code = preg_replace('/[^a-f0-9]/', '', (string) ($_GET['_np'] ?? ''));
        if ($code === '') {
            return $args;
        }
        $r = self::call(['op' => 'sso', 'code' => $code]);
        if (!empty($r['ok'])) {
            $args['user'] = $r['user'];
            $args['pass'] = $r['token'];
            $args['cookiecheck'] = false;
            $args['valid'] = true;
        }
        return $args;
    }

` + call + `}
`,
		"/usr/share/roundcubemail/plugins/password/drivers/nonepanel.php": `<?php
// NonePanel (karar #125): webmail'den parola değiştirme NoneCore üzerinden (eski parola doğrulanır).
// Bu dosya NoneCore tarafından üretilir.
class rcube_nonepanel_password
{
    function save($curpass, $passwd, $username)
    {
        $r = self::call(['op' => 'passwd', 'user' => $username, 'old' => $curpass, 'new' => $passwd]);
        if ($r === null) {
            return PASSWORD_CONNECT_ERROR;
        }
        if (!empty($r['ok'])) {
            return PASSWORD_SUCCESS;
        }
        return ['code' => PASSWORD_ERROR, 'message' => $r['error'] ?? null];
    }

` + call + `}
`,
	}
}

func subtleEq(a, b string) bool { return subtle.ConstantTimeCompare([]byte(a), []byte(b)) == 1 }
