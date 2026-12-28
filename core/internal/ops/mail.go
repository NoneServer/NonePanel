package ops

// E-posta işlemleri (karar #124). Kayıtlar /etc/nonepanel/mail/state.json'da; Postfix haritaları, Dovecot kullanıcı
// dosyası, SNI sertifikaları ve webmail nginx yapılandırması her değişiklikte buradan yeniden üretilir (mailSync).
// Bir alan adında posta ilk kutu ya da yönlendirme açılınca etkinleşir (DKIM anahtarı, DNS kaydı, mail.<alan>
// sertifikası). Sınırlar hesap başınadır (panel paketten/hesaptan iter): kutu sayısı, kutu başına en çok MB,
// yönlendirme sayısı, kutu başına saatlik gönderim; -1 sınırsız. NoneCore da denetler.

import (
	"bufio"
	"context"
	"crypto/rsa"
	"crypto/x509"
	"encoding/base64"
	"encoding/json"
	"encoding/pem"
	"fmt"
	"log"
	"net"
	"os"
	"os/user"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	crand "crypto/rand"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

type MailBox struct {
	Hash     string    `json:"hash"` // {SHA512-CRYPT}$6$…
	QuotaMB  int       `json:"quota_mb"`
	Disabled bool      `json:"disabled,omitempty"`
	Forward  []string  `json:"forward,omitempty"`   // gelen e-postaların kopyası/aktarımı
	KeepCopy bool      `json:"keep_copy,omitempty"` // yönlendirirken kutuda da kalsın
	Created  time.Time `json:"created"`
	// karar #129: panelden otomatik yanıt, gönderen listeleri ve spam işlemi (kutunun ~/.np.sieve betiği)
	AutoReply  *MailAutoReply `json:"auto_reply,omitempty"`
	Allow      []string       `json:"allow,omitempty"`       // her zaman gelen kutusuna (spam sayılmaz)
	Block      []string       `json:"block,omitempty"`       // sessizce silinir
	SpamAction string         `json:"spam_action,omitempty"` // "" (Junk klasörü) | inbox | delete
}

// MailAutoReply tatil / otomatik yanıt
type MailAutoReply struct {
	Enabled bool   `json:"enabled"`
	Subject string `json:"subject"`
	Body    string `json:"body"`
	From    string `json:"from,omitempty"`  // YYYY-AA-GG (boş: hemen)
	Until   string `json:"until,omitempty"` // YYYY-AA-GG (boş: kapatılana kadar)
	Days    int    `json:"days"`            // aynı göndericiye en fazla kaç günde bir
}

type MailCert struct {
	NotAfter    time.Time `json:"not_after,omitempty"`
	LastError   string    `json:"last_error,omitempty"`
	LastAttempt time.Time `json:"last_attempt,omitempty"`
}

type MailDomain struct {
	CatchAll string              `json:"catch_all,omitempty"` // karar #129: bilinmeyen adreslere gelenler bu adrese
	Name     string              `json:"name"`
	Account  string              `json:"account"`
	DKIM     string              `json:"dkim"` // DNS TXT değeri (p=…)
	Cert     MailCert            `json:"cert"`
	Boxes    map[string]*MailBox `json:"boxes"`
	Aliases  map[string][]string `json:"aliases"` // yerel ad → hedefler (tam adres)
	Created  time.Time           `json:"created"`
}

type MailLimits struct {
	Enabled  bool `json:"enabled"`
	Boxes    int  `json:"boxes"`
	BoxMB    int  `json:"box_mb"`
	Aliases  int  `json:"aliases"`
	SendHour int  `json:"send_hour"`
}

type mailState struct {
	Domains map[string]*MailDomain `json:"domains"`
	Limits  map[string]MailLimits  `json:"limits"`
}

var (
	mailMu     sync.Mutex
	reMailLP   = regexp.MustCompile(`^[a-z0-9]([a-z0-9._+-]{0,62}[a-z0-9])?$`)
	reMailAddr = regexp.MustCompile(`^[A-Za-z0-9._%+-]{1,64}@[A-Za-z0-9.-]{1,253}\.[A-Za-z]{2,63}$`)
	defMailLim = MailLimits{Enabled: true, Boxes: 10, BoxMB: 1024, Aliases: 10, SendHour: 300}
)

func init() {
	register(Op{Name: "mail.status", ReadOnly: true, Run: mailStatus})
	register(Op{Name: "mail.list", ReadOnly: true, Run: mailList})
	register(Op{Name: "mail.box.create", Run: mailBoxCreate})
	register(Op{Name: "mail.box.update", Run: mailBoxUpdate})
	register(Op{Name: "mail.box.delete", Run: mailBoxDelete})
	register(Op{Name: "mail.alias.set", Run: mailAliasSet})
	register(Op{Name: "mail.domain.disable", Run: mailDomainDisable})
	register(Op{Name: "mail.limits", Run: mailLimitsSet})
	register(Op{Name: "mail.cert.issue", Run: mailCertIssueOp})
	register(Op{Name: "mail.queue", ReadOnly: true, Run: mailQueue})
	register(Op{Name: "mail.queue.action", Run: mailQueueAction})
}

func loadMail() *mailState {
	s := &mailState{}
	_ = readJSON(filepath.Join(mailEtc, "state.json"), s)
	if s.Domains == nil {
		s.Domains = map[string]*MailDomain{}
	}
	if s.Limits == nil {
		s.Limits = map[string]MailLimits{}
	}
	for _, d := range s.Domains {
		if d.Boxes == nil {
			d.Boxes = map[string]*MailBox{}
		}
		if d.Aliases == nil {
			d.Aliases = map[string][]string{}
		}
	}
	return s
}

func (s *mailState) save() error {
	if err := os.MkdirAll(mailEtc, 0o700); err != nil {
		return err
	}
	return writeJSON(filepath.Join(mailEtc, "state.json"), s)
}

func (s *mailState) limits(acct string) MailLimits {
	if l, ok := s.Limits[acct]; ok {
		return l
	}
	return defMailLim
}

func (s *mailState) countBoxes(acct string) (n int) {
	for _, d := range s.Domains {
		if d.Account == acct {
			n += len(d.Boxes)
		}
	}
	return
}

func (s *mailState) countAliases(acct string) (n int) {
	for _, d := range s.Domains {
		if d.Account == acct {
			n += len(d.Aliases)
		}
	}
	return
}

func needMail() *Error {
	if !mailInstalled() {
		return Errf("not_installed", "e-posta bileşeni kurulu değil (Sunucu işlemleri → Bileşenler)")
	}
	return nil
}

// mailAcctDomain alan adının hesaba ait olduğunu denetler (ana, ek ya da alt alan adı)
func mailAcctDomain(acct, dom string) (AccountState, string, *Error) {
	if err := validate.Username(acct); err != nil {
		return AccountState{}, "", Errf("invalid_params", "%v", err)
	}
	st, e := loadState(acct)
	if e != nil {
		return st, "", e
	}
	dom = strings.ToLower(strings.TrimSuffix(strings.TrimSpace(dom), "."))
	if !st.hasDomain(dom) {
		return st, "", Errf("not_found", "%s bu hesabın alan adı değil", dom)
	}
	return st, dom, nil
}

// ---------------------------------------------------------------- işlemler

func mailStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	out := map[string]any{"installed": mailInstalled(), "hostname": hostname()}
	if !mailInstalled() {
		return out, nil
	}
	svc := map[string]string{}
	for _, u := range []string{"postfix", "dovecot", "rspamd", "valkey"} {
		a, _ := unitState(ctx, u+".service")
		svc[u] = a
	}
	out["services"] = svc
	s := loadMail()
	boxes, domains := 0, len(s.Domains)
	for _, d := range s.Domains {
		boxes += len(d.Boxes)
	}
	out["domains"], out["boxes"] = domains, boxes
	if rc := loadRelay(); rc.Enabled {
		out["relay"] = map[string]any{"host": rc.Host, "scope": rc.Scope, "domains": rc.Domains}
	}
	if r, err := execx.Run(ctx, 15*time.Second, "/usr/sbin/postqueue", "-j"); err == nil {
		out["queue"] = strings.Count(strings.TrimSpace(r.Stdout), "\n") + map[bool]int{true: 0, false: 1}[strings.TrimSpace(r.Stdout) == ""]
	}
	return out, nil
}

func hostname() string { h, _ := os.Hostname(); return h }

type mailBoxOut struct {
	Address  string   `json:"address"`
	Local    string   `json:"local"`
	QuotaMB  int      `json:"quota_mb"`
	UsedKB   int64    `json:"used_kb"`
	Messages int64    `json:"messages"`
	Disabled bool     `json:"disabled"`
	Forward  []string `json:"forward"`
	KeepCopy bool     `json:"keep_copy"`
	SentHour int      `json:"sent_hour"`
	Created  string   `json:"created"`
	// karar #129
	AutoReply  *MailAutoReply `json:"auto_reply"`
	Allow      []string       `json:"allow"`
	Block      []string       `json:"block"`
	SpamAction string         `json:"spam_action"`
}

// mailList bir hesabın (ya da username boşsa tümünün) posta alan adlarını, kutularını ve yönlendirmelerini döndürür
func mailList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Usage    bool   `json:"usage"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Username != "" {
		if err := validate.Username(p.Username); err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
	}
	s := loadMail()
	usage := map[string][2]int64{}
	if p.Usage && mailInstalled() {
		// doveadm quota get -A çıktısı: kullanıcı, kota adı, tür, değer, sınır, yüzde
		if r, err := execx.Run(ctx, 30*time.Second, "/usr/bin/doveadm", "-f", "tab", "quota", "get", "-A"); err == nil {
			for i, l := range strings.Split(r.Stdout, "\n") {
				f := strings.Split(l, "\t")
				if i == 0 || len(f) < 4 {
					continue
				}
				v, _ := strconv.ParseInt(f[3], 10, 64)
				u := usage[f[0]]
				if f[2] == "STORAGE" {
					u[0] = v
				} else if f[2] == "MESSAGE" {
					u[1] = v
				}
				usage[f[0]] = u
			}
		}
	}
	doms := []map[string]any{}
	names := []string{}
	for n, d := range s.Domains {
		if p.Username == "" || d.Account == p.Username {
			names = append(names, n)
		}
	}
	sort.Strings(names)
	for _, n := range names {
		d := s.Domains[n]
		boxes := []mailBoxOut{}
		locals := []string{}
		for l := range d.Boxes {
			locals = append(locals, l)
		}
		sort.Strings(locals)
		for _, l := range locals {
			b := d.Boxes[l]
			addr := l + "@" + n
			boxes = append(boxes, mailBoxOut{Address: addr, Local: l, QuotaMB: b.QuotaMB, UsedKB: usage[addr][0], Messages: usage[addr][1],
				Disabled: b.Disabled, Forward: nz(b.Forward), KeepCopy: b.KeepCopy, SentHour: policyCount(addr), Created: b.Created.Format(time.RFC3339),
				AutoReply: b.AutoReply, Allow: nz(b.Allow), Block: nz(b.Block), SpamAction: b.SpamAction})
		}
		aliases := []map[string]any{}
		al := []string{}
		for l := range d.Aliases {
			al = append(al, l)
		}
		sort.Strings(al)
		for _, l := range al {
			aliases = append(aliases, map[string]any{"address": l + "@" + n, "local": l, "to": d.Aliases[l]})
		}
		// genel DNS'te MX: başka sunucuyu gösteriyorsa e-postalar buraya gelmez (panelde uyarı)
		mx := []string{}
		if p.Usage {
			lctx, cancel := context.WithTimeout(ctx, 3*time.Second)
			if recs, err := net.DefaultResolver.LookupMX(lctx, n); err == nil {
				for _, r := range recs {
					mx = append(mx, strings.TrimSuffix(strings.ToLower(r.Host), "."))
				}
			}
			cancel()
		}
		mxOK := len(mx) == 0
		for _, h := range mx {
			if h == "mail."+n || h == hostname() {
				mxOK = true
			}
		}
		doms = append(doms, map[string]any{"name": n, "account": d.Account, "boxes": boxes, "aliases": aliases, "mx": mx, "mx_ok": mxOK, "catch_all": d.CatchAll,
			"dkim_record": map[string]string{"name": mailSelector + "._domainkey." + n, "value": d.DKIM},
			"cert":        map[string]any{"ok": !d.Cert.NotAfter.IsZero() && time.Now().Before(d.Cert.NotAfter), "not_after": d.Cert.NotAfter, "error": d.Cert.LastError},
			"webmail":     "https://mail." + n, "host": "mail." + n})
	}
	out := map[string]any{"installed": mailInstalled(), "domains": doms, "hostname": hostname()}
	out["external"] = mailExternalList(p.Username)
	if p.Username != "" {
		l := s.limits(p.Username)
		out["limits"] = l
		out["used"] = map[string]int{"boxes": s.countBoxes(p.Username), "aliases": s.countAliases(p.Username)}
	}
	return out, nil
}

func cryptPassword(ctx context.Context, pw string) (string, *Error) {
	if len(pw) < 8 || len(pw) > 128 || strings.ContainsAny(pw, "\n\r\x00:") {
		return "", Errf("invalid_params", "parola 8–128 karakter olmalı ve : içermemeli")
	}
	r, err := execx.RunInput(ctx, 20*time.Second, pw+"\n", "/usr/bin/openssl", "passwd", "-6", "-stdin")
	h := strings.TrimSpace(r.Stdout)
	if err != nil || r.ExitCode != 0 || !strings.HasPrefix(h, "$6$") {
		return "", Errf("failed", "parola işlenemedi")
	}
	return "{SHA512-CRYPT}" + h, nil
}

func mailBoxCreate(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Domain   string `json:"domain"`
		Local    string `json:"local"`
		Password string `json:"password"`
		QuotaMB  int    `json:"quota_mb"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := needMail(); e != nil {
		return nil, e
	}
	st, dom, e := mailAcctDomain(p.Username, p.Domain)
	if e != nil {
		return nil, e
	}
	if e := mailExternalBlock(ctx, dom); e != nil {
		return nil, e
	}
	local := strings.ToLower(strings.TrimSpace(p.Local))
	if !reMailLP.MatchString(local) || strings.Contains(local, "..") {
		return nil, Errf("invalid_params", "kutu adı küçük harf, rakam ve . _ + - olabilir (ör. info)")
	}
	hash, e := cryptPassword(ctx, p.Password)
	if e != nil {
		return nil, e
	}
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	lim := s.limits(st.Username)
	if !lim.Enabled {
		return nil, Errf("forbidden", "bu hesapta e-posta kapalı")
	}
	if lim.Boxes >= 0 && s.countBoxes(st.Username) >= lim.Boxes {
		return nil, Errf("limit", "paket sınırı: en fazla %d e-posta hesabı", lim.Boxes)
	}
	if e := mailCheckQuota(lim, p.QuotaMB); e != nil {
		return nil, e
	}
	d, e := s.domainFor(ctx, st, dom)
	if e != nil {
		return nil, e
	}
	if _, ok := d.Boxes[local]; ok {
		return nil, Errf("conflict", "%s@%s zaten var", local, dom)
	}
	if _, ok := d.Aliases[local]; ok {
		return nil, Errf("conflict", "%s@%s bir yönlendirme olarak kullanılıyor", local, dom)
	}
	d.Boxes[local] = &MailBox{Hash: hash, QuotaMB: p.QuotaMB, Created: time.Now().UTC()}
	if err := mailBoxDir(st, dom, local); err != nil {
		delete(d.Boxes, local)
		return nil, Errf("failed", "klasör açılamadı: %v", err)
	}
	if err := s.save(); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if e := mailSync(ctx); e != nil {
		return nil, e
	}
	return map[string]any{"address": local + "@" + dom}, nil
}

func mailCheckQuota(lim MailLimits, mb int) *Error {
	if mb < 0 || mb > 1024*1024 {
		return Errf("invalid_params", "geçersiz kota")
	}
	if lim.BoxMB >= 0 && (mb == 0 || mb > lim.BoxMB) {
		return Errf("limit", "paket sınırı: kutu başına en fazla %d MB", lim.BoxMB)
	}
	return nil
}

// domainFor alan adının posta kaydını döndürür; yoksa açar (DKIM anahtarı, DNS kaydı, sertifika)
func (s *mailState) domainFor(ctx context.Context, st AccountState, dom string) (*MailDomain, *Error) {
	if d, ok := s.Domains[dom]; ok {
		if d.Account != st.Username {
			return nil, Errf("conflict", "%s başka bir hesapta", dom)
		}
		return d, nil
	}
	pub, err := mailDKIMKey(dom)
	if err != nil {
		return nil, Errf("failed", "DKIM anahtarı üretilemedi: %v", err)
	}
	d := &MailDomain{Name: dom, Account: st.Username, DKIM: pub, Boxes: map[string]*MailBox{}, Aliases: map[string][]string{}, Created: time.Now().UTC()}
	s.Domains[dom] = d
	mailDNSRecords(ctx, dom, pub)
	go mailCertIssue(context.Background(), dom) // nginx yapılandırması mailSync'te yazılır; sertifika birkaç saniye sonra
	return d, nil
}

func mailBoxDir(st AccountState, dom, local string) error {
	base := filepath.Join(homeRoot, st.Username, "mail")
	for _, p := range []string{base, filepath.Join(base, dom), filepath.Join(base, dom, local)} {
		if err := os.Mkdir(p, 0o700); err != nil && !os.IsExist(err) {
			return err
		}
		fi, err := os.Lstat(p)
		if err != nil || !fi.IsDir() {
			return errf("geçersiz klasör: %s", p)
		}
		if err := os.Lchown(p, st.UID, st.GID); err != nil {
			return err
		}
	}
	_, _ = execx.Run(context.Background(), time.Minute, "/usr/sbin/restorecon", "-R", base)
	return nil
}

func mailBoxUpdate(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string         `json:"username"`
		Address  string         `json:"address"`
		Password *string        `json:"password"`
		QuotaMB  *int           `json:"quota_mb"`
		Disabled *bool          `json:"disabled"`
		Forward  *[]string      `json:"forward"`
		KeepCopy *bool          `json:"keep_copy"`
		Auto     *MailAutoReply `json:"auto_reply"`
		Allow    *[]string      `json:"allow"`
		Block    *[]string      `json:"block"`
		Spam     *string        `json:"spam_action"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := needMail(); e != nil {
		return nil, e
	}
	if p.Auto != nil {
		if e := checkAutoReply(p.Auto); e != nil {
			return nil, e
		}
	}
	var allow, block []string
	for _, x := range []struct {
		in  *[]string
		out *[]string
	}{{p.Allow, &allow}, {p.Block, &block}} {
		if x.in == nil {
			continue
		}
		l, e := cleanSenderList(*x.in)
		if e != nil {
			return nil, e
		}
		*x.out = l
	}
	if p.Spam != nil && *p.Spam != "" && *p.Spam != "inbox" && *p.Spam != "delete" && *p.Spam != "junk" {
		return nil, Errf("invalid_params", "spam işlemi junk, inbox ya da delete olmalı")
	}
	hash := ""
	if p.Password != nil {
		h, e := cryptPassword(ctx, *p.Password)
		if e != nil {
			return nil, e
		}
		hash = h
	}
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	b, _, e := s.findBox(p.Username, p.Address)
	if e != nil {
		return nil, e
	}
	if p.QuotaMB != nil {
		if e := mailCheckQuota(s.limits(p.Username), *p.QuotaMB); e != nil {
			return nil, e
		}
		b.QuotaMB = *p.QuotaMB
	}
	if hash != "" {
		b.Hash = hash
	}
	if p.Disabled != nil {
		b.Disabled = *p.Disabled
	}
	if p.Forward != nil {
		fw := []string{}
		self := strings.ToLower(strings.TrimSpace(p.Address))
		for _, t := range *p.Forward {
			t = strings.ToLower(strings.TrimSpace(t))
			if t == "" || t == self || slicesContains(fw, t) {
				continue
			}
			if !reMailAddr.MatchString(t) {
				return nil, Errf("invalid_params", "geçersiz hedef adres: %s", t)
			}
			fw = append(fw, t)
		}
		if len(fw) > 10 {
			return nil, Errf("invalid_params", "en fazla 10 adrese yönlendirilebilir")
		}
		b.Forward = fw
	}
	if p.KeepCopy != nil {
		b.KeepCopy = *p.KeepCopy
	}
	if p.Auto != nil {
		a := *p.Auto
		b.AutoReply = &a
	}
	if p.Allow != nil {
		b.Allow = allow
	}
	if p.Block != nil {
		b.Block = block
	}
	if p.Spam != nil {
		b.SpamAction = strings.TrimPrefix(*p.Spam, "junk")
	}
	if err := s.save(); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if e := mailSync(ctx); e != nil {
		return nil, e
	}
	if hash != "" {
		_, _ = execx.Run(ctx, 15*time.Second, "/usr/bin/doveadm", "auth", "cache", "flush")
		_, _ = execx.Run(ctx, 15*time.Second, "/usr/bin/doveadm", "kick", strings.ToLower(p.Address))
	}
	return map[string]any{"address": strings.ToLower(p.Address), "updated": true}, nil
}

func (s *mailState) findBox(acct, addr string) (*MailBox, *MailDomain, *Error) {
	addr = strings.ToLower(strings.TrimSpace(addr))
	i := strings.LastIndex(addr, "@")
	if i <= 0 {
		return nil, nil, Errf("invalid_params", "geçersiz adres")
	}
	d, ok := s.Domains[addr[i+1:]]
	if !ok || d.Account != acct {
		return nil, nil, Errf("not_found", "kutu yok: %s", addr)
	}
	b, ok := d.Boxes[addr[:i]]
	if !ok {
		return nil, nil, Errf("not_found", "kutu yok: %s", addr)
	}
	return b, d, nil
}

func mailBoxDelete(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Address  string `json:"address"`
		Confirm  string `json:"confirm"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := needMail(); e != nil {
		return nil, e
	}
	addr := strings.ToLower(strings.TrimSpace(p.Address))
	if p.Confirm != addr {
		return nil, Errf("invalid_params", "silme için confirm alanı adresle aynı olmalı")
	}
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	_, d, e := s.findBox(p.Username, addr)
	if e != nil {
		return nil, e
	}
	local := addr[:strings.LastIndex(addr, "@")]
	delete(d.Boxes, local)
	if err := s.save(); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if e := mailSync(ctx); e != nil {
		return nil, e
	}
	_, _ = execx.Run(ctx, 15*time.Second, "/usr/bin/doveadm", "kick", addr)
	// e-postalar karantinaya: geri alınabilir (karar #46'daki gibi 30 gün)
	st, _ := loadState(p.Username)
	dir := filepath.Join(homeRoot, st.Username, "mail", d.Name, local)
	if fi, err := os.Lstat(dir); err == nil && fi.IsDir() {
		q := filepath.Join(quarantineDir, fmt.Sprintf("%s-mail-%s-%s", st.Username, strings.ReplaceAll(addr, "@", "_at_"), time.Now().Format("20060102-150405")))
		if err := os.MkdirAll(quarantineDir, 0o700); err == nil {
			if os.Rename(dir, q) == nil {
				qDisown(q)
			}
		}
	}
	return map[string]any{"address": addr, "deleted": true}, nil
}

func mailAliasSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string   `json:"username"`
		Domain   string   `json:"domain"`
		Local    string   `json:"local"`
		To       []string `json:"to"` // boş = sil
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := needMail(); e != nil {
		return nil, e
	}
	st, dom, e := mailAcctDomain(p.Username, p.Domain)
	if e != nil {
		return nil, e
	}
	if e := mailExternalBlock(ctx, dom); e != nil {
		return nil, e
	}
	local := strings.ToLower(strings.TrimSpace(p.Local))
	if !reMailLP.MatchString(local) {
		return nil, Errf("invalid_params", "adres küçük harf, rakam ve . _ + - olabilir")
	}
	to := []string{}
	seen := map[string]bool{}
	for _, t := range p.To {
		t = strings.ToLower(strings.TrimSpace(t))
		if t == "" || seen[t] {
			continue
		}
		if !reMailAddr.MatchString(t) {
			return nil, Errf("invalid_params", "geçersiz hedef adres: %s", t)
		}
		if t == local+"@"+dom {
			return nil, Errf("invalid_params", "adres kendisine yönlendirilemez")
		}
		seen[t] = true
		to = append(to, t)
	}
	if len(to) > 20 {
		return nil, Errf("invalid_params", "bir yönlendirmede en fazla 20 hedef olabilir")
	}
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	lim := s.limits(st.Username)
	if len(to) == 0 {
		if d, ok := s.Domains[dom]; ok && d.Account == st.Username {
			delete(d.Aliases, local)
		}
	} else {
		if !lim.Enabled {
			return nil, Errf("forbidden", "bu hesapta e-posta kapalı")
		}
		d, e := s.domainFor(ctx, st, dom)
		if e != nil {
			return nil, e
		}
		if _, isBox := d.Boxes[local]; isBox {
			return nil, Errf("conflict", "%s@%s bir kutu; yönlendirme ayrı bir adres olmalı", local, dom)
		}
		if _, exists := d.Aliases[local]; !exists && lim.Aliases >= 0 && s.countAliases(st.Username) >= lim.Aliases {
			return nil, Errf("limit", "paket sınırı: en fazla %d yönlendirme", lim.Aliases)
		}
		d.Aliases[local] = to
	}
	if err := s.save(); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if e := mailSync(ctx); e != nil {
		return nil, e
	}
	return map[string]any{"address": local + "@" + dom, "to": to}, nil
}

// mailDomainDisable alan adında postayı kapatır (kutu ve yönlendirme kalmamışsa)
func mailDomainDisable(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Domain   string `json:"domain"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	dom := strings.ToLower(strings.TrimSpace(p.Domain))
	d, ok := s.Domains[dom]
	if !ok || d.Account != p.Username {
		return nil, Errf("not_found", "%s için posta açık değil", dom)
	}
	if len(d.Boxes)+len(d.Aliases) > 0 {
		return nil, Errf("conflict", "önce bu alan adındaki kutuları ve yönlendirmeleri sil")
	}
	mailForgetDomain(s, dom)
	if err := s.save(); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"domain": dom, "disabled": true}, mailSync(ctx)
}

func mailForgetDomain(s *mailState, dom string) {
	delete(s.Domains, dom)
	_ = os.Remove(filepath.Join(mailDKIMDir, dom+"."+mailSelector+".key"))
	_ = os.RemoveAll(filepath.Join(mailCertDir, dom))
	_ = os.RemoveAll(filepath.Join(mailAutoconfDir, dom))
}

// MailAccountGone hesap silinince ya da alan adı kaldırılınca çağrılır (kutuların dosyaları hesapla birlikte gider)
func MailAccountGone(ctx context.Context, acct, onlyDomain string) {
	if !mailInstalled() {
		return
	}
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	changed := false
	for n, d := range s.Domains {
		if d.Account == acct && (onlyDomain == "" || onlyDomain == n) {
			mailForgetDomain(s, n)
			changed = true
		}
	}
	if onlyDomain == "" {
		delete(s.Limits, acct)
	}
	if changed {
		_ = s.save()
		_ = mailSync(ctx)
	}
}

func mailLimitsSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string     `json:"username"`
		Limits   MailLimits `json:"limits"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	for _, v := range []int{p.Limits.Boxes, p.Limits.BoxMB, p.Limits.Aliases, p.Limits.SendHour} {
		if v < -1 || v > 1000000 {
			return nil, Errf("invalid_params", "geçersiz sınır")
		}
	}
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	old := s.limits(p.Username)
	s.Limits[p.Username] = p.Limits
	if err := s.save(); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if old.Enabled != p.Limits.Enabled && mailInstalled() {
		_ = mailSync(ctx) // kapatılınca kutular giriş yapamaz (posta almaya devam eder)
	}
	return map[string]any{"username": p.Username, "limits": p.Limits}, nil
}

// ---------------------------------------------------------------- DKIM ve DNS

func mailDKIMKey(dom string) (string, error) {
	path := filepath.Join(mailDKIMDir, dom+"."+mailSelector+".key")
	var key *rsa.PrivateKey
	if b, err := os.ReadFile(path); err == nil {
		if blk, _ := pem.Decode(b); blk != nil {
			if k, err := x509.ParsePKCS1PrivateKey(blk.Bytes); err == nil {
				key = k
			} else if k2, err := x509.ParsePKCS8PrivateKey(blk.Bytes); err == nil {
				key, _ = k2.(*rsa.PrivateKey)
			}
		}
	}
	if key == nil {
		k, err := rsa.GenerateKey(crand.Reader, 2048)
		if err != nil {
			return "", err
		}
		key = k
		der := pem.EncodeToMemory(&pem.Block{Type: "RSA PRIVATE KEY", Bytes: x509.MarshalPKCS1PrivateKey(key)})
		if err := writeFileAtomic(path, der, 0o640); err != nil {
			return "", err
		}
		if u, err := user.Lookup("_rspamd"); err == nil {
			uid, _ := strconv.Atoi(u.Uid)
			gid, _ := strconv.Atoi(u.Gid)
			_ = os.Chown(path, uid, gid)
		}
	}
	pub, err := x509.MarshalPKIXPublicKey(&key.PublicKey)
	if err != nil {
		return "", err
	}
	return "v=DKIM1; k=rsa; p=" + base64.StdEncoding.EncodeToString(pub), nil
}

// mailDNSRecords bu sunucudaki DNS bölgesine DKIM kaydını ekler; MX, mail A, SPF yoksa ekler (var olanlara dokunmaz)
func mailDNSRecords(ctx context.Context, dom, dkim string) {
	zone := dom
	res, e := callOp(ctx, "dns.zone.get", map[string]any{"zone": zone})
	if e != nil {
		// alt alan adı: üst bölgede ad olarak
		if i := strings.Index(dom, "."); i > 0 {
			zone = dom[i+1:]
			if res, e = callOp(ctx, "dns.zone.get", map[string]any{"zone": zone}); e != nil {
				return
			}
		} else {
			return
		}
	}
	have := map[string]bool{}
	if b, err := json.Marshal(res); err == nil {
		var z struct {
			RRSets []struct {
				FQDN string `json:"fqdn"`
				Type string `json:"type"`
			} `json:"rrsets"`
		}
		_ = json.Unmarshal(b, &z)
		for _, r := range z.RRSets {
			have[strings.ToLower(r.FQDN)+" "+r.Type] = true
		}
	}
	set := func(name, typ string, recs ...string) {
		if have[name+" "+typ] {
			return
		}
		_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": name + ".", "type": typ, "records": recs})
	}
	_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": mailSelector + "._domainkey." + dom + ".", "type": "TXT", "records": []string{dkim}})
	ip := primaryIP()
	if !have["mail."+dom+" CNAME"] {
		set("mail."+dom, "A", ip)
	}
	set(dom, "MX", "10 mail."+dom+".")
	set(dom, "TXT", "v=spf1 a mx ~all")
	set("_dmarc."+dom, "TXT", "v=DMARC1; p=none")
	mailClientDNS(ctx, zone, dom, have)
}

// mailClientDNS e-posta programlarının otomatik ayarı için kayıtlar (karar #129); var olanlara dokunmaz
func mailClientDNS(ctx context.Context, zone, dom string, have map[string]bool) {
	set := func(name, typ string, recs ...string) {
		if have[name+" "+typ] || have[name+" CNAME"] {
			return
		}
		_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": name + ".", "type": typ, "records": recs})
	}
	m := "mail." + dom + "."
	set("autoconfig."+dom, "CNAME", m)
	set("autodiscover."+dom, "CNAME", m)
	set("_imaps._tcp."+dom, "SRV", "0 1 993 "+m)
	set("_pop3s._tcp."+dom, "SRV", "10 1 995 "+m)
	set("_submissions._tcp."+dom, "SRV", "0 1 465 "+m)
	set("_submission._tcp."+dom, "SRV", "10 1 587 "+m)
	set("_autodiscover._tcp."+dom, "SRV", "0 0 443 "+m)
}

// ---------------------------------------------------------------- mail.<alan adı> sertifikası

func mailCertIssueOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Domain   string `json:"domain"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s := loadMail()
	d, ok := s.Domains[strings.ToLower(p.Domain)]
	if !ok || (p.Username != "" && d.Account != p.Username) {
		return nil, Errf("not_found", "%s için posta açık değil", p.Domain)
	}
	if err := mailCertIssue(ctx, d.Name); err != nil {
		return nil, Errf("failed", "mail.%s için sertifika alınamadı: %v", d.Name, err)
	}
	return map[string]any{"domain": d.Name, "issued": true}, nil
}

var mailCertMu sync.Mutex

func mailCertIssue(ctx context.Context, dom string) error {
	mailCertMu.Lock()
	defer mailCertMu.Unlock()
	ctx, cancel := context.WithTimeout(ctx, 6*time.Minute)
	defer cancel()
	time.Sleep(2 * time.Second) // nginx yeniden yüklensin (acme-challenge konumu)
	chain, key, err := acmeObtain(ctx, []string{"mail." + dom})
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	d, ok := s.Domains[dom]
	if !ok {
		return errf("alan adı kaldırıldı")
	}
	d.Cert.LastAttempt = time.Now().UTC()
	if err != nil {
		d.Cert.LastError = err.Error()
		_ = s.save()
		return err
	}
	dir := filepath.Join(mailCertDir, dom)
	if err := os.MkdirAll(dir, 0o755); err != nil {
		return err
	}
	if err := writeFileAtomic(filepath.Join(dir, "privkey.pem"), key, 0o600); err != nil {
		return err
	}
	if err := writeFileAtomic(filepath.Join(dir, "fullchain.pem"), chain, 0o644); err != nil {
		return err
	}
	if blk, _ := pem.Decode(chain); blk != nil {
		if c, err := x509.ParseCertificate(blk.Bytes); err == nil {
			d.Cert.NotAfter = c.NotAfter
		}
	}
	d.Cert.LastError = ""
	_ = s.save()
	_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/restorecon", "-R", mailCertDir)
	go func() { _ = mailSync(context.Background()) }()
	return nil
}

// mailCertRenewDue yenileyici (12 saatte bir): süresi yaklaşan ya da hiç alınamamış mail.<alan> sertifikaları
func mailCertRenewDue(ctx context.Context) {
	if !mailInstalled() {
		return
	}
	_ = mailSync(ctx) // panel sertifikası yenilendiyse varsayılan sertifika da güncellensin
	for n, d := range loadMail().Domains {
		if !d.Cert.NotAfter.IsZero() && time.Until(d.Cert.NotAfter) > renewBefore {
			continue
		}
		if d.Cert.LastError != "" && time.Since(d.Cert.LastAttempt) < 24*time.Hour {
			continue
		}
		if err := mailCertIssue(ctx, n); err != nil {
			log.Printf("mail.%s sertifikası alınamadı: %v", n, err)
		}
	}
}

// ---------------------------------------------------------------- yapılandırma üretimi

var mailSyncMu sync.Mutex

// mailSync tüm haritaları ve yapılandırmaları kayıtlardan yeniden üretir; değişen servisleri yeniden yükler
func mailSync(ctx context.Context) *Error {
	if !mailInstalled() {
		return nil
	}
	mailSyncMu.Lock()
	defer mailSyncMu.Unlock()
	s := loadMail()
	states := map[string]AccountState{}
	if all, err := allStates(); err == nil {
		for _, st := range all {
			states[st.Username] = st
		}
	}
	// varsayılan sertifika: panelinki (sunucu adı)
	defDir := filepath.Join(mailCertDir, "default")
	_ = os.MkdirAll(defDir, 0o755)
	if c, err := os.ReadFile(filepath.Join(panelCertDir, "web.crt")); err == nil {
		k, _ := os.ReadFile(filepath.Join(panelCertDir, "web.key"))
		changed := false
		if old, _ := os.ReadFile(filepath.Join(defDir, "fullchain.pem")); string(old) != string(c) {
			changed = true
		}
		_ = writeFileAtomic(filepath.Join(defDir, "fullchain.pem"), c, 0o644)
		_ = writeFileAtomic(filepath.Join(defDir, "privkey.pem"), k, 0o600)
		if changed {
			defer func() {
				_, _ = execx.Run(context.Background(), time.Minute, "/usr/sbin/restorecon", "-R", mailCertDir)
				_, _ = execx.Run(context.Background(), time.Minute, "/usr/bin/systemctl", "reload", "dovecot.service", "postfix.service")
			}()
		}
	}
	var domains, boxes, aliases, senders, sni, users, dsni strings.Builder
	sums := map[string]string{} // kutu → son yazılan betiğin özeti (gereksiz yazmayı önler)
	readJSON(mailSieveSums, &sums)
	oldSums := len(sums)
	sumsChanged := false
	defer func() {
		if sumsChanged || len(sums) != oldSums {
			_ = writeJSON(mailSieveSums, sums)
		}
	}()
	webDomains := []string{}
	names := []string{}
	for n := range s.Domains {
		names = append(names, n)
	}
	sort.Strings(names)
	for _, n := range names {
		d := s.Domains[n]
		st, ok := states[d.Account]
		if !ok {
			continue
		}
		lim := s.limits(d.Account)
		fmt.Fprintf(&domains, "%s OK\n", n)
		webDomains = append(webDomains, n)
		mailWriteAutoconf(n)
		locals := []string{}
		for l := range d.Boxes {
			locals = append(locals, l)
		}
		sort.Strings(locals)
		for _, l := range locals {
			b := d.Boxes[l]
			addr := l + "@" + n
			fmt.Fprintf(&boxes, "%s OK\n", addr)
			if len(b.Forward) > 0 {
				to := b.Forward
				if b.KeepCopy {
					to = append([]string{addr}, b.Forward...)
				}
				fmt.Fprintf(&aliases, "%s %s\n", addr, strings.Join(to, ","))
			} else if d.CatchAll != "" {
				// catch-all varken kutunun kendisi "@alan" satırına düşmesin
				fmt.Fprintf(&aliases, "%s %s\n", addr, addr)
			}
			if mailWriteSieve(ctx, st, n, l, b, sums) {
				sumsChanged = true
			}
			fmt.Fprintf(&senders, "%s %s\n", addr, addr)
			home := filepath.Join(homeRoot, st.Username, "mail", n, l)
			extra := "userdb_quota_rule=*:storage=" + strconv.Itoa(b.QuotaMB) + "M"
			if b.Disabled || !lim.Enabled || st.Status == "suspended" {
				extra += " nologin=y reason=Kutu_kapali"
			}
			fmt.Fprintf(&users, "%s:%s:%d:%d::%s::%s\n", addr, b.Hash, st.UID, st.GID, home, extra)
		}
		al := []string{}
		for l := range d.Aliases {
			al = append(al, l)
		}
		sort.Strings(al)
		if d.CatchAll != "" {
			fmt.Fprintf(&aliases, "@%s %s\n", n, d.CatchAll)
		}
		for _, l := range al {
			to := d.Aliases[l]
			fmt.Fprintf(&aliases, "%s@%s %s\n", l, n, strings.Join(to, ","))
			// yönlendirme adresiyle yalnızca hedefi bu sunucudaki kutular gönderebilir
			own := []string{}
			for _, t := range to {
				if i := strings.LastIndex(t, "@"); i > 0 {
					if td, ok := s.Domains[t[i+1:]]; ok && td.Boxes[t[:i]] != nil && td.Account == d.Account {
						own = append(own, t)
					}
				}
			}
			if len(own) > 0 {
				fmt.Fprintf(&senders, "%s@%s %s\n", l, n, strings.Join(own, ","))
			}
		}
		cd := filepath.Join(mailCertDir, n)
		if _, err := os.Stat(filepath.Join(cd, "fullchain.pem")); err == nil {
			fmt.Fprintf(&sni, "mail.%s %s %s\n", n, filepath.Join(cd, "privkey.pem"), filepath.Join(cd, "fullchain.pem"))
			fmt.Fprintf(&dsni, "local_name mail.%s {\n  ssl_cert = <%s\n  ssl_key = <%s\n}\n", n, filepath.Join(cd, "fullchain.pem"), filepath.Join(cd, "privkey.pem"))
		}
	}
	pfChanged := false
	for f, c := range map[string]string{"domains": domains.String(), "mailboxes": boxes.String(), "aliases": aliases.String(), "senders": senders.String(), "sni": sni.String()} {
		p := filepath.Join(mailPfDir, f)
		if old, err := os.ReadFile(p); err == nil && string(old) == c {
			if _, err := os.Stat(p + ".lmdb"); err == nil {
				continue
			}
		}
		if err := writeFileAtomic(p, []byte(c), 0o600); err != nil {
			return Errf("failed", "%v", err)
		}
		args := []string{"lmdb:" + p}
		if f == "sni" {
			args = []string{"-F", "lmdb:" + p}
		}
		if r, err := execx.Run(ctx, time.Minute, "/usr/sbin/postmap", args...); err != nil || r.ExitCode != 0 {
			return Errf("failed", "postmap %s: %s", f, firstLine(r.Stderr))
		}
		_ = os.Chmod(p+".lmdb", 0o640)
		if f == "sni" {
			_ = os.Chmod(p+".lmdb", 0o600)
		}
		pfChanged = true
	}
	if old, _ := os.ReadFile(mailDoveUser); string(old) != users.String() {
		if err := writeFileAtomic(mailDoveUser, []byte(users.String()), 0o640); err != nil {
			return Errf("failed", "%v", err)
		}
		_ = os.Chmod(mailDoveUser, 0o640)
		// silinen/kapatılan kutuların ya da askıdaki hesapların tek tıkla oturum parolaları da düşer
		_ = ssoWrite()
		if g, err := user.LookupGroup("dovecot"); err == nil {
			gid, _ := strconv.Atoi(g.Gid)
			_ = os.Chown(mailDoveUser, 0, gid)
		}
		_, _ = execx.Run(ctx, 15*time.Second, "/usr/bin/doveadm", "auth", "cache", "flush")
	}
	dsniS := "# NonePanel: mail.<alan adı> sertifikaları (üretilir)\n" + dsni.String()
	if old, _ := os.ReadFile(mailDoveSNI); string(old) != dsniS {
		_ = writeFileAtomic(mailDoveSNI, []byte(dsniS), 0o644)
		_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "reload", "dovecot.service")
	}
	if pfChanged {
		_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "reload", "postfix.service")
	}
	if e := mailWriteWebmail(ctx, webDomains); e != nil {
		return e
	}
	return nil
}

func mailWriteWebmail(ctx context.Context, doms []string) *Error {
	var b strings.Builder
	b.WriteString("# NonePanel: webmail (Roundcube) — mail.<alan adı> (karar #124). Üretilir.\n")
	for _, n := range doms {
		crt, key := filepath.Join(mailCertDir, "default", "fullchain.pem"), filepath.Join(mailCertDir, "default", "privkey.pem")
		if _, err := os.Stat(filepath.Join(mailCertDir, n, "fullchain.pem")); err == nil {
			crt, key = filepath.Join(mailCertDir, n, "fullchain.pem"), filepath.Join(mailCertDir, n, "privkey.pem")
		}
		fmt.Fprintf(&b, `server {
    listen 80;
    listen [::]:80;
    server_name mail.%[1]s autoconfig.%[1]s autodiscover.%[1]s;
    access_log off;
    location ^~ /.well-known/acme-challenge/ { default_type text/plain; alias /var/lib/nonepanel/acme-challenge/; }
%[5]s    location / { return 301 https://mail.%[1]s$request_uri; }
}
server {
    listen 443 ssl;
    listen [::]:443 ssl;
    http2 on;
    server_name mail.%[1]s autoconfig.%[1]s autodiscover.%[1]s;
    ssl_certificate %[2]s;
    ssl_certificate_key %[3]s;
    ssl_protocols TLSv1.2 TLSv1.3;
    add_header Strict-Transport-Security "max-age=15552000" always;
    add_header X-Frame-Options SAMEORIGIN always;
    add_header X-Content-Type-Options nosniff always;
    add_header Referrer-Policy same-origin always;
    access_log /var/log/nginx/webmail.access.log;
    root /usr/share/roundcubemail;
    index index.php;
    client_max_body_size 42m;
    location ~ ^/(config|temp|logs|bin|SQL|installer|vendor|program/(include|lib|localization|steps)|plugins/enigma/home)(/|$) { deny all; }
    location ~ /\. { deny all; }
    location ~ ^/(README|INSTALL|LICENSE|CHANGELOG|UPGRADING|composer)  { deny all; }
    # yalnızca Roundcube'un giriş noktası çalışır; eklenti/sürücü dosyaları doğrudan çağrılamaz (saldırı testi 2, W1)
    location = /index.php {
        fastcgi_pass unix:%[4]s;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME $document_root/index.php;
        fastcgi_param HTTPS on;
        fastcgi_read_timeout 120;
        fastcgi_hide_header X-Powered-By;
    }
    location ~ \.php$ { return 404; }
%[5]s}
`, n, crt, key, mailFpmSock, mailAutoconfLocs(n))
	}
	if old, _ := os.ReadFile(mailWebConf); string(old) == b.String() {
		return nil
	}
	if err := writeFileAtomic(mailWebConf, []byte(b.String()), 0o600); err != nil {
		return Errf("failed", "%v", err)
	}
	if r, err := execx.Run(ctx, 30*time.Second, "/usr/sbin/nginx", "-t"); err != nil || r.ExitCode != 0 {
		_ = os.Remove(mailWebConf)
		return Errf("failed", "webmail yapılandırması nginx testinden geçmedi: %s", firstLine(r.Stderr))
	}
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "reload", "nginx.service")
	return nil
}

// ---------------------------------------------------------------- gönderim sınırı (Postfix politika servisi)

var (
	polMu   sync.Mutex
	polSent = map[string][]time.Time{} // kutu → son bir saatteki gönderimler (alıcı başına bir)
)

func policyCount(addr string) int {
	polMu.Lock()
	defer polMu.Unlock()
	cut := time.Now().Add(-time.Hour)
	n := 0
	for _, t := range polSent[addr] {
		if t.After(cut) {
			n++
		}
	}
	return n
}

// StartMailPolicy Postfix'in "check_policy_service unix:private/nonepanel-policy" soketini dinler
func StartMailPolicy(ctx context.Context) {
	// bileşen sonradan kurulabilir: yarım dakikada bir bakılır, soket yoksa açılır
	go func() {
		ensured := false
		for {
			if mailInstalled() {
				if !ensured { // her açılışta bir kez: yapılandırma yükseltmeleri
					ensured = true
					mailEnsureFiles(ctx)
				}
				if _, err := os.Stat(mailPolicy); err != nil {
					mailPolicyListen(ctx)
				}
				if _, err := os.Stat(phpMailSock); err != nil {
					phpMailListen(ctx) // PHP mail() (#144)
				}
				if _, err := os.Stat(mailRCSock); err != nil {
					mailEnsureFiles(ctx)
					mailRCListen(ctx)
				}
			}
			select {
			case <-ctx.Done():
				return
			case <-time.After(30 * time.Second):
			}
		}
	}()
}

func mailPolicyListen(ctx context.Context) {
	_ = os.Remove(mailPolicy)
	old := syscall.Umask(0o117)
	ln, err := net.Listen("unix", mailPolicy)
	syscall.Umask(old)
	if err != nil {
		log.Printf("posta politika servisi açılamadı: %v", err)
		return
	}
	if u, err := user.Lookup("postfix"); err == nil {
		uid, _ := strconv.Atoi(u.Uid)
		gid, _ := strconv.Atoi(u.Gid)
		_ = os.Chown(mailPolicy, uid, gid)
	}
	go func() { <-ctx.Done(); ln.Close() }()
	go func() {
		for {
			c, err := ln.Accept()
			if err != nil {
				return
			}
			go policyConn(c)
		}
	}()
}

func policyConn(c net.Conn) {
	defer c.Close()
	rd := bufio.NewReader(c)
	for {
		_ = c.SetDeadline(time.Now().Add(5 * time.Minute))
		attrs := map[string]string{}
		for {
			line, err := rd.ReadString('\n')
			if err != nil {
				return
			}
			line = strings.TrimRight(line, "\r\n")
			if line == "" {
				break
			}
			if k, v, ok := strings.Cut(line, "="); ok {
				attrs[k] = v
			}
		}
		if _, err := c.Write([]byte("action=" + policyDecide(attrs) + "\n\n")); err != nil {
			return
		}
	}
}

func policyDecide(a map[string]string) string {
	user := strings.ToLower(a["sasl_username"])
	if user == "" {
		return "DUNNO"
	}
	n, _ := strconv.Atoi(a["recipient_count"])
	if n < 1 {
		n = 1
	}
	i := strings.LastIndex(user, "@")
	if i <= 0 {
		return "REJECT 5.7.1 Invalid user"
	}
	s := loadMail()
	d, ok := s.Domains[user[i+1:]]
	if !ok || d.Boxes[user[:i]] == nil {
		return "REJECT 5.7.1 Unknown mailbox"
	}
	lim := s.limits(d.Account)
	polMu.Lock()
	defer polMu.Unlock()
	cut := time.Now().Add(-time.Hour)
	keep := polSent[user][:0]
	for _, t := range polSent[user] {
		if t.After(cut) {
			keep = append(keep, t)
		}
	}
	if lim.SendHour >= 0 && len(keep)+n > lim.SendHour {
		polSent[user] = keep
		log.Printf("posta: %s saatlik gönderim sınırında (%d/%d)", user, len(keep), lim.SendHour)
		return fmt.Sprintf("DEFER_IF_PERMIT 4.7.1 Hourly sending limit (%d recipients) reached, try again later", lim.SendHour)
	}
	now := time.Now()
	for k := 0; k < n; k++ {
		keep = append(keep, now)
	}
	if len(keep) > 100000 {
		keep = keep[len(keep)-100000:]
	}
	polSent[user] = keep
	return "DUNNO"
}

// ---------------------------------------------------------------- kuyruk

func mailQueue(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := needMail(); e != nil {
		return nil, e
	}
	r, err := execx.Run(ctx, 30*time.Second, "/usr/sbin/postqueue", "-j")
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	items := []map[string]any{}
	for _, l := range strings.Split(strings.TrimSpace(r.Stdout), "\n") {
		if l == "" {
			continue
		}
		var q struct {
			ID         string `json:"queue_id"`
			Queue      string `json:"queue_name"`
			Arrival    int64  `json:"arrival_time"`
			Size       int64  `json:"message_size"`
			Sender     string `json:"sender"`
			Recipients []struct {
				Address string `json:"address"`
				Reason  string `json:"delay_reason"`
			} `json:"recipients"`
		}
		if json.Unmarshal([]byte(l), &q) != nil {
			continue
		}
		rc, reason := []string{}, ""
		for _, x := range q.Recipients {
			rc = append(rc, x.Address)
			if reason == "" {
				reason = x.Reason
			}
		}
		items = append(items, map[string]any{"id": q.ID, "queue": q.Queue, "arrival": time.Unix(q.Arrival, 0).UTC(), "size": q.Size,
			"sender": q.Sender, "recipients": rc, "reason": reason})
		if len(items) >= 500 {
			break
		}
	}
	return map[string]any{"items": items}, nil
}

var reQueueID = regexp.MustCompile(`^[0-9A-Za-z]{6,20}$`)

func mailQueueAction(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Action string   `json:"action"` // flush | delete | delete_all
		IDs    []string `json:"ids"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if e := needMail(); e != nil {
		return nil, e
	}
	switch p.Action {
	case "flush":
		_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/postqueue", "-f")
	case "delete":
		for _, id := range p.IDs {
			if !reQueueID.MatchString(id) {
				return nil, Errf("invalid_params", "geçersiz kuyruk kimliği")
			}
			_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/postsuper", "-d", id)
		}
	case "delete_all":
		_, _ = execx.Run(ctx, 5*time.Minute, "/usr/sbin/postsuper", "-d", "ALL")
	default:
		return nil, Errf("invalid_params", "işlem flush, delete ya da delete_all olmalı")
	}
	return map[string]any{"done": true}, nil
}

// mailImportBox taşımada kutu açar: parola özeti hazır gelir (boşsa kutu kapalı açılır)
func mailImportBox(ctx context.Context, st AccountState, dom, local, hash string, quotaMB int) *Error {
	if !reMailLP.MatchString(local) {
		return Errf("invalid_params", "kutu adı uygun değil: %s", local)
	}
	mailMu.Lock()
	defer mailMu.Unlock()
	s := loadMail()
	lim := s.limits(st.Username)
	if lim.Boxes >= 0 && s.countBoxes(st.Username) >= lim.Boxes {
		return Errf("limit", "paket sınırı: en fazla %d e-posta hesabı", lim.Boxes)
	}
	d, e := s.domainFor(ctx, st, dom)
	if e != nil {
		return e
	}
	if _, ok := d.Boxes[local]; ok {
		return Errf("conflict", "%s@%s zaten var", local, dom)
	}
	if quotaMB < 0 {
		quotaMB = 0
	}
	d.Boxes[local] = &MailBox{Hash: hash, QuotaMB: quotaMB, Disabled: hash == "", Created: time.Now().UTC()}
	if hash == "" {
		d.Boxes[local].Hash = "{SHA512-CRYPT}!"
	}
	if err := mailBoxDir(st, dom, local); err != nil {
		delete(d.Boxes, local)
		return Errf("failed", "klasör açılamadı: %v", err)
	}
	if err := s.save(); err != nil {
		return Errf("failed", "%v", err)
	}
	return mailSync(ctx)
}

func slicesContains(v []string, x string) bool {
	for _, s := range v {
		if s == x {
			return true
		}
	}
	return false
}
