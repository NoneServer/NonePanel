package ops

// Alan adının e-postası dışarıda (karar #157): müşteri kutularını Google Workspace, Microsoft 365 ya da
// başka bir sağlayıcıda tutar. Tek işlemle: DNS'te MX sağlayıcıya çevrilir, SPF'e sağlayıcı eklenir
// (sunucunun kendi gönderimi için 'a' kalır), Microsoft'ta autodiscover CNAME'i; sunucunun e-posta
// programı kayıtları (autoconfig, SRV) kaldırılır. Alan adı "dışarıda" işaretlenir: burada kutu,
// yönlendirme ya da catch-all açılmaz; sunucudaki sitelerin gönderdiği e-postalar MX'e, yani sağlayıcıya
// gider. Geri almak kayıtları sunucunun e-postasına döndürür. DNS başka yerdeyse eklenecek kayıtlar listelenir.

import (
	"context"
	"encoding/json"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/validate"
)

type mailExternal struct {
	Account  string    `json:"account"`
	Provider string    `json:"provider"` // google | microsoft | other
	MX       []string  `json:"mx"`
	SPF      string    `json:"spf,omitempty"` // eklenen include: (geri alırken çıkarılır)
	SPF2     string    `json:"-"`             // sağlayıcı değişirken çıkarılacak eski eklenti
	DNSLocal bool      `json:"dns_local"`
	At       time.Time `json:"at"`
}

var (
	mailExtFile = filepath.Join(mailEtc, "external.json")
	reMXLine    = regexp.MustCompile(`^([0-9]{1,5})\s+([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?(\.[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?)+)\.?$`)
	reSPFInc    = regexp.MustCompile(`^include:[a-z0-9._-]{3,200}$`)
)

func init() {
	register(Op{Name: "mail.external.set", Run: mailExternalSet})
}

func loadMailExternal() map[string]mailExternal {
	m := map[string]mailExternal{}
	if b, err := os.ReadFile(mailExtFile); err == nil {
		_ = json.Unmarshal(b, &m)
	}
	return m
}

func saveMailExternal(m map[string]mailExternal) error {
	if err := os.MkdirAll(mailEtc, 0o700); err != nil {
		return err
	}
	b, _ := json.MarshalIndent(m, "", "  ")
	return writeFileAtomic(mailExtFile, append(b, '\n'), 0o600)
}

// mailExternalBlock alan adının e-postası dışarıdaysa burada kutu/yönlendirme açılmasını engeller.
func mailExternalBlock(ctx context.Context, dom string) *Error {
	if x, ok := loadMailExternal()[dom]; ok {
		return Errf("conflict", "%s alan adının e-postası dışarıda (%s); burada kutu ya da yönlendirme açmak için önce E-posta sayfasından \"Sunucunun e-postasını kullan\"ı seç", dom, mailProviderName(ctx, x.Provider))
	}
	return nil
}

func mailProviderName(ctx context.Context, p string) string {
	switch p {
	case "google":
		return "Google Workspace"
	case "microsoft":
		return "Microsoft 365"
	}
	return T(ctx, "dış sağlayıcı")
}

// mailExternalFor hesabın dışarıdaki alan adları (mail.list için)
func mailExternalFor(username string) map[string]mailExternal {
	out := map[string]mailExternal{}
	for d, x := range loadMailExternal() {
		if username == "" || x.Account == username {
			out[d] = x
		}
	}
	return out
}

func mailExternalSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string   `json:"username"`
		Domain   string   `json:"domain"`
		Provider string   `json:"provider"` // google | microsoft | other | none (sunucunun e-postası)
		MX       []string `json:"mx"`       // microsoft (kiracıya özel hedef) ve other için
		SPF      string   `json:"spf"`      // other: include:… (isteğe bağlı)
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	dom := cleanDomain(p.Domain)
	st, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	owned := false
	for _, s := range st.sites() {
		if s.Host == dom {
			owned = true
		}
	}
	if !owned {
		return nil, Errf("not_found", "%s bu hesabın alan adı değil", dom)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	mailMu.Lock()
	defer mailMu.Unlock()
	ext := loadMailExternal()
	old, had := ext[dom]
	if p.Provider == "none" {
		if !had {
			return map[string]any{"domain": dom, "provider": "none"}, nil
		}
		zone := mailZoneFor(ctx, dom)
		if zone != "" {
			mailExtDNSRevert(ctx, zone, dom, old)
		}
		delete(ext, dom)
		if err := saveMailExternal(ext); err != nil {
			return nil, Errf("internal", "%v", err)
		}
		return map[string]any{"domain": dom, "provider": "none", "dns_local": zone != "", "records": mailExtRevertRecords(dom)}, nil
	}
	// burada posta açıksa önce kapatılmalı (kutular ve iletiler kullanıcının; kendiliğinden silinmez)
	if d, ok := loadMail().Domains[dom]; ok && (len(d.Boxes) > 0 || len(d.Aliases) > 0 || d.CatchAll != "") {
		return nil, Errf("conflict", "%s alan adında bu sunucuda e-posta kutusu ya da yönlendirme var; önce onları taşı ve sil (E-posta sayfasında \"E-postayı kapat\")", dom)
	}
	x := mailExternal{Account: p.Username, Provider: p.Provider, At: time.Now().UTC()}
	switch p.Provider {
	case "google":
		x.MX, x.SPF = []string{"1 smtp.google.com."}, "include:_spf.google.com"
	case "microsoft":
		x.SPF = "include:spf.protection.outlook.com"
		x.MX = []string{"0 " + strings.ReplaceAll(dom, ".", "-") + ".mail.protection.outlook.com."}
		if len(p.MX) > 0 {
			x.MX = nil
		}
	case "other":
		x.SPF = strings.ToLower(strings.TrimSpace(p.SPF))
		if x.SPF != "" && !reSPFInc.MatchString(x.SPF) {
			return nil, Errf("invalid_params", "SPF eklentisi include:alan.adi biçiminde olmalı")
		}
		if len(p.MX) == 0 {
			return nil, Errf("invalid_params", "en az bir MX kaydı gir (ör. 10 mx.saglayici.com)")
		}
	default:
		return nil, Errf("invalid_params", "sağlayıcı google, microsoft, other ya da none olmalı")
	}
	if x.MX == nil {
		for _, l := range p.MX {
			l = strings.ToLower(strings.Join(strings.Fields(l), " "))
			if l == "" {
				continue
			}
			if p.Provider == "microsoft" && !strings.Contains(l, " ") {
				l = "0 " + l
			}
			m := reMXLine.FindStringSubmatch(l)
			if m == nil {
				return nil, Errf("invalid_params", "geçersiz MX kaydı: %s (öncelik ve sunucu adı, ör. 10 mx.ornek.com)", l)
			}
			x.MX = append(x.MX, m[1]+" "+strings.TrimSuffix(m[2], ".")+".")
		}
		if len(x.MX) == 0 || len(x.MX) > 10 {
			return nil, Errf("invalid_params", "1–10 MX kaydı gir")
		}
	}
	if had && old.SPF != "" && old.SPF != x.SPF {
		x.SPF2 = old.SPF // eski sağlayıcının eklentisi SPF'ten çıkarılsın
	}
	zone := mailZoneFor(ctx, dom)
	x.DNSLocal = zone != ""
	if zone != "" {
		if err := mailExtDNSApply(ctx, zone, dom, x); err != nil {
			return nil, err
		}
	}
	x.SPF2 = ""
	ext[dom] = x
	if err := saveMailExternal(ext); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"domain": dom, "provider": x.Provider, "mx": x.MX, "spf": x.SPF, "dns_local": x.DNSLocal, "records": mailExtRecords(dom, x)}, nil
}

// mailZoneFor alan adının bu sunucudaki DNS bölgesi (alt alan adıysa üst bölge); yoksa ""
func mailZoneFor(ctx context.Context, dom string) string {
	if _, e := callOp(ctx, "dns.zone.get", map[string]any{"zone": dom}); e == nil {
		return dom
	}
	if i := strings.Index(dom, "."); i > 0 {
		if _, e := callOp(ctx, "dns.zone.get", map[string]any{"zone": dom[i+1:]}); e == nil {
			return dom[i+1:]
		}
	}
	return ""
}

type extRR struct {
	FQDN    string   `json:"fqdn"`
	Type    string   `json:"type"`
	Records []string `json:"records"`
}

func zoneRRs(ctx context.Context, zone string) []extRR {
	res, e := callOp(ctx, "dns.zone.get", map[string]any{"zone": zone})
	if e != nil {
		return nil
	}
	b, _ := json.Marshal(res)
	var z struct {
		RRSets []extRR `json:"rrsets"`
	}
	_ = json.Unmarshal(b, &z)
	return z.RRSets
}

func rrFind(rrs []extRR, fqdn, typ string) *extRR {
	for i := range rrs {
		if strings.EqualFold(rrs[i].FQDN, fqdn) && rrs[i].Type == typ {
			return &rrs[i]
		}
	}
	return nil
}

// spfWith SPF kaydına eklentiyi ekler / çıkarır (diğer parçalara dokunmaz)
func spfWith(rec, add, remove string) string {
	f := strings.Fields(rec)
	if len(f) == 0 || !strings.EqualFold(f[0], "v=spf1") {
		f = []string{"v=spf1", "a", "mx", "~all"}
	}
	out := []string{}
	for _, t := range f {
		if (remove != "" && strings.EqualFold(t, remove)) || (add != "" && strings.EqualFold(t, add)) {
			continue
		}
		out = append(out, t)
	}
	if add != "" {
		i := len(out)
		for j, t := range out {
			if strings.HasSuffix(t, "all") || strings.HasPrefix(t, "redirect=") {
				i = j
				break
			}
		}
		out = append(out[:i], append([]string{add}, out[i:]...)...)
	}
	return strings.Join(out, " ")
}

func mailExtSPF(ctx context.Context, zone, dom, add, remove string) {
	rrs := zoneRRs(ctx, zone)
	recs := []string{}
	spf := ""
	if r := rrFind(rrs, dom, "TXT"); r != nil {
		for _, t := range r.Records {
			if strings.HasPrefix(strings.ToLower(strings.TrimSpace(t)), "v=spf1") {
				spf = t
				continue
			}
			recs = append(recs, t)
		}
	}
	recs = append(recs, spfWith(spf, add, remove))
	_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": dom + ".", "type": "TXT", "records": recs})
}

func mailExtDNSApply(ctx context.Context, zone, dom string, x mailExternal) *Error {
	if _, e := callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": dom + ".", "type": "MX", "records": x.MX}); e != nil {
		return e
	}
	mailExtSPF(ctx, zone, dom, x.SPF, x.SPF2)
	// sunucunun e-posta programı kayıtları (mail.<alan adı>'nı gösterenler) kaldırılır: Outlook/telefon sağlayıcıyı bulsun
	m := "mail." + dom + "."
	rrs := zoneRRs(ctx, zone)
	for _, c := range [][2]string{{"autoconfig." + dom, "CNAME"}, {"autodiscover." + dom, "CNAME"}, {"_imaps._tcp." + dom, "SRV"}, {"_pop3s._tcp." + dom, "SRV"},
		{"_submissions._tcp." + dom, "SRV"}, {"_submission._tcp." + dom, "SRV"}, {"_autodiscover._tcp." + dom, "SRV"}} {
		r := rrFind(rrs, c[0], c[1])
		if r == nil {
			continue
		}
		ours := true
		for _, v := range r.Records {
			if !strings.HasSuffix(strings.TrimSuffix(v, ".")+".", m) {
				ours = false
			}
		}
		if ours {
			_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": c[0] + ".", "type": c[1], "records": []string{}})
		}
	}
	if r := rrFind(zoneRRs(ctx, zone), "autodiscover."+dom, "CNAME"); x.Provider != "microsoft" && r != nil && len(r.Records) == 1 && strings.TrimSuffix(r.Records[0], ".") == "autodiscover.outlook.com" {
		_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": "autodiscover." + dom + ".", "type": "CNAME", "records": []string{}})
	}
	if x.Provider == "microsoft" && rrFind(zoneRRs(ctx, zone), "autodiscover."+dom, "CNAME") == nil && rrFind(zoneRRs(ctx, zone), "autodiscover."+dom, "A") == nil {
		_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": "autodiscover." + dom + ".", "type": "CNAME", "records": []string{"autodiscover.outlook.com."}})
	}
	return nil
}

func mailExtDNSRevert(ctx context.Context, zone, dom string, x mailExternal) {
	_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": dom + ".", "type": "MX", "records": []string{"10 mail." + dom + "."}})
	mailExtSPF(ctx, zone, dom, "", x.SPF)
	if r := rrFind(zoneRRs(ctx, zone), "autodiscover."+dom, "CNAME"); r != nil && len(r.Records) == 1 && strings.TrimSuffix(r.Records[0], ".") == "autodiscover.outlook.com" {
		_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": "autodiscover." + dom + ".", "type": "CNAME", "records": []string{}})
	}
	rrs := zoneRRs(ctx, zone)
	have := map[string]bool{}
	for _, r := range rrs {
		have[strings.ToLower(r.FQDN)+" "+r.Type] = true
	}
	if !have["mail."+dom+" A"] && !have["mail."+dom+" CNAME"] {
		_, _ = callOp(ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": "mail." + dom + ".", "type": "A", "records": []string{primaryIP()}})
	}
	mailClientDNS(ctx, zone, dom, have)
}

// mailExtRecords DNS başka yerdeyse eklenecek kayıtlar (panelde gösterilir)
func mailExtRecords(dom string, x mailExternal) []map[string]string {
	out := []map[string]string{}
	for _, m := range x.MX {
		out = append(out, map[string]string{"name": dom, "type": "MX", "value": m})
	}
	out = append(out, map[string]string{"name": dom, "type": "TXT", "value": spfWith("v=spf1 a mx ~all", x.SPF, "")})
	if x.Provider == "microsoft" {
		out = append(out, map[string]string{"name": "autodiscover." + dom, "type": "CNAME", "value": "autodiscover.outlook.com."})
	}
	return out
}

func mailExtRevertRecords(dom string) []map[string]string {
	return []map[string]string{{"name": dom, "type": "MX", "value": "10 mail." + dom + "."}, {"name": dom, "type": "TXT", "value": "v=spf1 a mx ~all"},
		{"name": "mail." + dom, "type": "A", "value": primaryIP()}}
}

// mailExternalList hesabın alan adları için durum (mail.list "external")
func mailExternalList(username string) []map[string]any {
	m := mailExternalFor(username)
	names := make([]string, 0, len(m))
	for d := range m {
		names = append(names, d)
	}
	sort.Strings(names)
	out := []map[string]any{}
	for _, d := range names {
		x := m[d]
		out = append(out, map[string]any{"domain": d, "provider": x.Provider, "mx": x.MX, "spf": x.SPF, "dns_local": x.DNSLocal, "records": mailExtRecords(d, x)})
	}
	return out
}

// mailExternalForget hesap ya da alan adı silinince kaydı düşürür (domain "" = hesabın tümü)
func mailExternalForget(account, domain string) {
	mailMu.Lock()
	defer mailMu.Unlock()
	m := loadMailExternal()
	ch := false
	for d, x := range m {
		if x.Account == account && (domain == "" || d == domain) {
			delete(m, d)
			ch = true
		}
	}
	if ch {
		_ = saveMailExternal(m)
	}
}
