package ops

// E-posta araçları (karar #129): panelden otomatik yanıt, gönderen izin/engel listeleri, spam işlemi
// (kutunun ~/.np.sieve betiği, Dovecot sieve_before), alan adı başına catch-all ve e-posta programlarının
// otomatik ayarı (autoconfig/autodiscover dosyaları + SRV/CNAME kayıtları).

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/fm"
)

var (
	mailSieveSums = "/etc/nonepanel/mail/sieve-sums.json"
	reMailDomain  = regexp.MustCompile(`^(?:[A-Za-z0-9-]{1,63}\.)+[A-Za-z]{2,63}$`)
	reDay         = regexp.MustCompile(`^\d{4}-\d{2}-\d{2}$`)
)

func init() {
	register(Op{Name: "mail.domain.set", Run: mailDomainSet})
}

func checkAutoReply(a *MailAutoReply) *Error {
	a.Subject = strings.TrimSpace(a.Subject)
	a.Body = strings.TrimSpace(strings.ReplaceAll(a.Body, "\r\n", "\n"))
	switch {
	case a.Enabled && a.Body == "":
		return Errf("invalid_params", "otomatik yanıt metni boş olamaz")
	case len([]rune(a.Subject)) > 200 || strings.ContainsAny(a.Subject, "\r\n"):
		return Errf("invalid_params", "konu en fazla 200 karakter, tek satır olmalı")
	case len([]rune(a.Body)) > 4000:
		return Errf("invalid_params", "otomatik yanıt metni en fazla 4000 karakter olabilir")
	case a.From != "" && !reDay.MatchString(a.From), a.Until != "" && !reDay.MatchString(a.Until):
		return Errf("invalid_params", "tarih YYYY-AA-GG biçiminde olmalı")
	case a.From != "" && a.Until != "" && a.Until < a.From:
		return Errf("invalid_params", "bitiş tarihi başlangıçtan önce olamaz")
	}
	if a.Days < 1 || a.Days > 30 {
		a.Days = 1
	}
	return nil
}

// cleanSenderList adres (ali@ornek.com) ya da alan adı (@ornek.com / ornek.com) listesi; en fazla 200
func cleanSenderList(in []string) ([]string, *Error) {
	out := []string{}
	for _, x := range in {
		x = strings.ToLower(strings.TrimSpace(x))
		if x == "" {
			continue
		}
		if !strings.Contains(x, "@") {
			x = "@" + x
		}
		ok := reMailAddr.MatchString(x) || (strings.HasPrefix(x, "@") && reMailDomain.MatchString(x[1:]))
		if !ok {
			return nil, Errf("invalid_params", "geçersiz adres ya da alan adı: %s", x)
		}
		if !slicesContains(out, x) {
			out = append(out, x)
		}
	}
	if len(out) > 200 {
		return nil, Errf("invalid_params", "bir listede en fazla 200 kayıt olabilir")
	}
	return out, nil
}

// sieveStr Sieve dizgesi (RFC 5228 tırnaklı: \ ve " kaçışlı)
func sieveStr(s string) string {
	return `"` + strings.NewReplacer(`\`, `\\`, `"`, `\"`).Replace(s) + `"`
}

func sieveList(l []string) string {
	q := make([]string, len(l))
	for i, x := range l {
		q[i] = sieveStr(x)
	}
	return "[" + strings.Join(q, ", ") + "]"
}

// sieveScript kutunun betiği: izinli göndericiler spam sayılmaz, engelliler silinir, spam işlemi, otomatik yanıt.
// Betik "stop" etmeden biter (izinli ve normal postalar için kullanıcının webmail filtreleri de çalışsın).
func sieveScript(addr string, b *MailBox) string {
	var w strings.Builder
	w.WriteString("# NonePanel tarafından üretilir (karar #129); panelden değiştir\n")
	w.WriteString(`require ["fileinto", "mailbox", "variables", "vacation", "date", "relational"];` + "\n")
	split := func(l []string) (addrs, doms []string) {
		for _, x := range l {
			if strings.HasPrefix(x, "@") {
				doms = append(doms, x[1:])
			} else {
				addrs = append(addrs, x)
			}
		}
		return
	}
	cond := func(l []string) string {
		a, d := split(l)
		parts := []string{}
		if len(a) > 0 {
			parts = append(parts, "address :is :all \"from\" "+sieveList(a))
		}
		if len(d) > 0 {
			parts = append(parts, "address :is :domain \"from\" "+sieveList(d))
		}
		if len(parts) == 1 {
			return parts[0]
		}
		return "anyof (" + strings.Join(parts, ", ") + ")"
	}
	if len(b.Block) > 0 {
		w.WriteString("if " + cond(b.Block) + " {\n  discard;\n  stop;\n}\n")
	}
	if len(b.Allow) > 0 {
		w.WriteString("if " + cond(b.Allow) + " {\n  set \"npallow\" \"1\";\n}\n")
	}
	spam := `anyof (header :contains "X-Spam" "Yes", header :contains "X-Spam-Flag" "YES")`
	switch b.SpamAction {
	case "inbox":
	case "delete":
		w.WriteString("if allof (not string :is \"${npallow}\" \"1\", " + spam + ") {\n  discard;\n  stop;\n}\n")
	default:
		w.WriteString("if allof (not string :is \"${npallow}\" \"1\", " + spam + ") {\n  fileinto :create \"Junk\";\n  stop;\n}\n")
	}
	if a := b.AutoReply; a != nil && a.Enabled && a.Body != "" {
		conds := []string{}
		if a.From != "" {
			conds = append(conds, "currentdate :value \"ge\" \"date\" "+sieveStr(a.From))
		}
		if a.Until != "" {
			conds = append(conds, "currentdate :value \"le\" \"date\" "+sieveStr(a.Until))
		}
		subj := a.Subject
		if subj == "" {
			subj = "Otomatik yanıt"
		}
		act := fmt.Sprintf("vacation :days %d :subject %s :from %s :addresses %s %s;", a.Days, sieveStr(subj), sieveStr(addr), sieveList([]string{addr}), sieveStr(a.Body))
		if len(conds) > 0 {
			w.WriteString("if allof (" + strings.Join(conds, ", ") + ") {\n  " + act + "\n}\n")
		} else {
			w.WriteString(act + "\n")
		}
	}
	return w.String()
}

// mailWriteSieve betiği kutunun klasörüne hesap kullanıcısı olarak yazar (kök yetkisiyle kullanıcı klasörüne
// yazılmaz: bağlantı/yol oyunlarına karşı dosya işçisi openat ile çalışır). Dönüş: özet değişti mi.
func mailWriteSieve(ctx context.Context, st AccountState, dom, local string, b *MailBox, sums map[string]string) bool {
	addr := local + "@" + dom
	c := sieveScript(addr, b)
	h := sha256.Sum256([]byte(c))
	sum := hex.EncodeToString(h[:8])
	home := filepath.Join(homeRoot, st.Username, "mail", dom, local)
	if sums[addr] == sum {
		if _, err := os.Lstat(filepath.Join(home, ".np.sieve")); err == nil {
			return false
		}
	}
	if _, err := os.Lstat(home); err != nil {
		if mailBoxDir(st, dom, local) != nil {
			return false
		}
	}
	rel := filepath.Join("mail", dom, local, ".np.sieve")
	if _, e := runFM(ctx, st, fm.Request{Op: "write", Path: rel, Content: &c}, nil, nil, 30*time.Second); e != nil {
		// dosya yoksa "yeni" olarak dene
		if _, e2 := runFM(ctx, st, fm.Request{Op: "write", Path: rel, Content: &c, New: true}, nil, nil, 30*time.Second); e2 != nil {
			return false
		}
	}
	sums[addr] = sum
	return true
}

// mailDomainSet alan adı ayarları: catch-all
func mailDomainSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string  `json:"username"`
		Domain   string  `json:"domain"`
		CatchAll *string `json:"catch_all"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := needMail(); e != nil {
		return nil, e
	}
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	dom := strings.ToLower(strings.TrimSpace(p.Domain))
	d, ok := s.Domains[dom]
	if !ok || d.Account != p.Username {
		return nil, Errf("not_found", "%s için posta açık değil", p.Domain)
	}
	if p.CatchAll != nil {
		t := strings.ToLower(strings.TrimSpace(*p.CatchAll))
		if t != "" {
			if !reMailAddr.MatchString(t) {
				return nil, Errf("invalid_params", "geçersiz hedef adres: %s", t)
			}
			if strings.HasSuffix(t, "@"+dom) && d.Boxes[strings.TrimSuffix(t, "@"+dom)] == nil {
				return nil, Errf("invalid_params", "catch-all hedefi bu alan adında var olan bir kutu olmalı")
			}
		}
		d.CatchAll = t
	}
	if err := s.save(); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if e := mailSync(ctx); e != nil {
		return nil, e
	}
	return map[string]any{"domain": dom, "catch_all": d.CatchAll}, nil
}

const mailAutoconfDir = "/usr/share/nonepanel/autoconfig"

// mailAutoconfLocs webmail sunucusunda (mail., autoconfig., autodiscover.) otomatik ayar adresleri
func mailAutoconfLocs(dom string) string {
	d := filepath.Join(mailAutoconfDir, dom)
	return fmt.Sprintf(`    # e-posta programlarının otomatik ayarı (karar #129): Thunderbird ve Outlook
    location = /mail/config-v1.1.xml { default_type application/xml; alias %[1]s/config-v1.1.xml; }
    location = /.well-known/autoconfig/mail/config-v1.1.xml { default_type application/xml; alias %[1]s/config-v1.1.xml; }
    location ~* ^/autodiscover/autodiscover\.xml$ { default_type application/xml; alias %[1]s/autodiscover.xml; error_page 405 =200 $uri; }
`, d)
}

// mailWriteAutoconf alan adının Thunderbird (autoconfig) ve Outlook (autodiscover) dosyaları
func mailWriteAutoconf(dom string) {
	d := filepath.Join(mailAutoconfDir, dom)
	_ = os.MkdirAll(d, 0o755)
	_ = os.Chmod(mailAutoconfDir, 0o755)
	_ = os.Chmod(d, 0o755)
	h := "mail." + dom
	tb := fmt.Sprintf(`<?xml version="1.0" encoding="UTF-8"?>
<clientConfig version="1.1">
  <emailProvider id="%[1]s">
    <domain>%[1]s</domain>
    <displayName>%[1]s</displayName>
    <displayShortName>%[1]s</displayShortName>
    <incomingServer type="imap">
      <hostname>%[2]s</hostname><port>993</port><socketType>SSL</socketType>
      <username>%%EMAILADDRESS%%</username><authentication>password-cleartext</authentication>
    </incomingServer>
    <incomingServer type="pop3">
      <hostname>%[2]s</hostname><port>995</port><socketType>SSL</socketType>
      <username>%%EMAILADDRESS%%</username><authentication>password-cleartext</authentication>
    </incomingServer>
    <outgoingServer type="smtp">
      <hostname>%[2]s</hostname><port>465</port><socketType>SSL</socketType>
      <username>%%EMAILADDRESS%%</username><authentication>password-cleartext</authentication>
    </outgoingServer>
    <outgoingServer type="smtp">
      <hostname>%[2]s</hostname><port>587</port><socketType>STARTTLS</socketType>
      <username>%%EMAILADDRESS%%</username><authentication>password-cleartext</authentication>
    </outgoingServer>
  </emailProvider>
</clientConfig>
`, dom, h)
	ad := fmt.Sprintf(`<?xml version="1.0" encoding="utf-8"?>
<Autodiscover xmlns="http://schemas.microsoft.com/exchange/autodiscover/responseschema/2006">
  <Response xmlns="http://schemas.microsoft.com/exchange/autodiscover/outlook/responseschema/2006a">
    <Account>
      <AccountType>email</AccountType>
      <Action>settings</Action>
      <Protocol><Type>IMAP</Type><Server>%[1]s</Server><Port>993</Port><DomainRequired>off</DomainRequired><SPA>off</SPA><SSL>on</SSL><AuthRequired>on</AuthRequired></Protocol>
      <Protocol><Type>SMTP</Type><Server>%[1]s</Server><Port>465</Port><DomainRequired>off</DomainRequired><SPA>off</SPA><SSL>on</SSL><AuthRequired>on</AuthRequired><UsePOPAuth>on</UsePOPAuth></Protocol>
    </Account>
  </Response>
</Autodiscover>
`, h)
	for f, c := range map[string]string{"config-v1.1.xml": tb, "autodiscover.xml": ad} {
		p := filepath.Join(d, f)
		if old, _ := os.ReadFile(p); string(old) != c {
			_ = writeFileAtomic(p, []byte(c), 0o644)
			_ = os.Chmod(p, 0o644)
		}
	}
}
