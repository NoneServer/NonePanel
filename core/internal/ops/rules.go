package ops

// Web sunucusu kuralları (karar #71): alan adı başına hazır seçenekler ve root için özel nginx parçası.

import (
	"context"
	"encoding/json"
	"fmt"
	"net/netip"
	"regexp"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/validate"
)

type SiteRules struct {
	StaticCache     bool     `json:"static_cache"`     // resim/css/js için tarayıcı önbelleği (30 gün)
	SecurityHeaders bool     `json:"security_headers"` // nosniff, SAMEORIGIN, Referrer-Policy
	BlockXMLRPC     bool     `json:"block_xmlrpc"`     // WordPress xmlrpc.php kapalı
	UploadMB        int      `json:"upload_mb"`        // 0 = 64
	DenyIPs         []string `json:"deny_ips"`         // engellenen IP / ağ
	Custom          string   `json:"custom"`           // özel nginx yönergeleri (server bloğu içine)
	// karar #130: sitenin kendi hata sayfaları (kod → sitedeki yol, ör. "404": "/hata/404.html")
	ErrorPages map[string]string `json:"error_pages,omitempty"`
}

var (
	errorPageCodes = []string{"403", "404", "500", "502", "503"}
	reErrorPage    = regexp.MustCompile(`^/[A-Za-z0-9._/-]{1,200}\.html?$`)
)

func init() {
	register(Op{Name: "domain.rules.set", Run: domainRulesSet})
	register(Op{Name: "domain.rules.patch", Run: domainRulesPatch})
}

func (r SiteRules) empty() bool {
	return !r.StaticCache && !r.SecurityHeaders && !r.BlockXMLRPC && r.UploadMB == 0 && len(r.DenyIPs) == 0 && strings.TrimSpace(r.Custom) == "" && len(r.ErrorPages) == 0
}

// headRules server düzeyindeki yönergeler
func (r SiteRules) headRules() string {
	var b strings.Builder
	for _, ip := range r.DenyIPs {
		fmt.Fprintf(&b, "    deny %s;\n", ip)
	}
	if r.SecurityHeaders {
		b.WriteString(`    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "SAMEORIGIN" always;
    add_header Referrer-Policy "strict-origin-when-cross-origin" always;
`)
	}
	if c := strings.TrimSpace(r.Custom); c != "" {
		b.WriteString("    # --- özel kurallar (panel) ---\n")
		for _, l := range strings.Split(c, "\n") {
			b.WriteString("    " + strings.TrimRight(l, " \t\r") + "\n")
		}
		b.WriteString("    # --- özel kurallar sonu ---\n")
	}
	return b.String()
}

// locationRules gizli dosya engelinden sonra, site konumlarından önce
func (r SiteRules) locationRules() string { return r.locationRulesMode(0) }

// locationRulesMode apachePort > 0: statik dosyalar da hesabın Apache'sinden (önbellek başlığı nginx'te, #109)
func (r SiteRules) locationRulesMode(apachePort int) string {
	var b strings.Builder
	if r.BlockXMLRPC {
		b.WriteString("    location = /xmlrpc.php { deny all; }\n")
	}
	if r.StaticCache && apachePort > 0 {
		b.WriteString("    location ~* \\.(?:css|js|mjs|jpe?g|png|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot|mp4|webm)$ {\n        expires 30d; add_header Cache-Control \"public\";\n" + apacheProxy(apachePort, "        ") + "    }\n")
	} else if r.StaticCache {
		b.WriteString("    location ~* \\.(?:css|js|mjs|jpe?g|png|gif|webp|avif|svg|ico|woff2?|ttf|otf|eot|mp4|webm)$ { expires 30d; add_header Cache-Control \"public\"; try_files $uri =404; }\n")
	}
	return b.String()
}

var (
	// özel parçada izin verilmeyen yönergeler: dosya sistemi, başka hesabın soketi, sunucu tanımı, modül yükleme
	reCustomDeny = regexp.MustCompile(`(?m)(?:^|[;{}])\s*(include|load_module|root|alias|server|listen|server_name|http|stream|mail|ssl_[a-z_]+|access_log|error_log|[a-z_]*_temp_path|fastcgi_pass|uwsgi_pass|scgi_pass|grpc_pass|memcached_pass|proxy_pass|perl[a-z_]*|js_[a-z_]+|[a-z_]*lua[a-z_]*|set_real_ip_from|real_ip_header|auth_basic_user_file|auth_request|internal|open_file_cache|resolver|user|worker_[a-z_]+|daemon|pid|env)\b`)
	reCustomBad  = regexp.MustCompile("[`\\\\\\x00]|unix:|\\$\\{")
)

func cleanCustom(c string) (string, error) {
	c = strings.ReplaceAll(strings.TrimSpace(c), "\r\n", "\n")
	if c == "" {
		return "", nil
	}
	if len(c) > 8192 {
		return "", errf("özel kurallar en fazla 8 KB olabilir")
	}
	// yorumları ayıkla, sonra denetle
	var code strings.Builder
	for _, l := range strings.Split(c, "\n") {
		if i := strings.Index(l, "#"); i >= 0 {
			l = l[:i]
		}
		code.WriteString(l + "\n")
	}
	s := code.String()
	if m := reCustomDeny.FindStringSubmatch(s); m != nil {
		return "", errf("özel kurallarda %q yönergesi kullanılamaz", m[1])
	}
	if reCustomBad.MatchString(s) {
		return "", errf("özel kurallarda unix soketleri, ters bölü ve ` kullanılamaz")
	}
	depth := 0
	for _, ch := range s {
		switch ch {
		case '{':
			depth++
		case '}':
			depth--
			if depth < 0 {
				return "", errf("süslü parantezler dengesiz")
			}
		}
	}
	if depth != 0 {
		return "", errf("süslü parantezler dengesiz")
	}
	return c, nil
}

func cleanRules(r SiteRules) (SiteRules, error) {
	if r.UploadMB < 0 || r.UploadMB > 2048 {
		return r, errf("yükleme sınırı 1–2048 MB olmalı")
	}
	if len(r.DenyIPs) > 200 {
		return r, errf("en fazla 200 IP engellenebilir")
	}
	ips := []string{}
	seen := map[string]bool{}
	for _, x := range r.DenyIPs {
		x = strings.TrimSpace(x)
		if x == "" {
			continue
		}
		var norm string
		if pf, err := netip.ParsePrefix(x); err == nil {
			norm = pf.Masked().String()
		} else if a, err := netip.ParseAddr(x); err == nil {
			norm = a.String()
		} else {
			return r, errf("geçersiz IP ya da ağ: %q", x)
		}
		if !seen[norm] {
			seen[norm] = true
			ips = append(ips, norm)
		}
	}
	r.DenyIPs = ips
	ep := map[string]string{}
	for code, path := range r.ErrorPages {
		path = strings.TrimSpace(path)
		if path == "" {
			continue
		}
		if !slicesContains(errorPageCodes, code) {
			return r, errf("hata sayfası kodu 403, 404, 500, 502 ya da 503 olmalı")
		}
		if !reErrorPage.MatchString(path) || strings.Contains(path, "..") {
			return r, errf("hata sayfası sitedeki bir .html dosyası olmalı (ör. /hata/404.html): %s", path)
		}
		ep[code] = path
	}
	if len(ep) == 0 {
		ep = nil
	}
	r.ErrorPages = ep
	c, err := cleanCustom(r.Custom)
	if err != nil {
		return r, err
	}
	r.Custom = c
	return r, nil
}

func domainRulesSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string    `json:"username"`
		Host     string    `json:"host"`
		Rules    SiteRules `json:"rules"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	return rulesApply(rctx, p.Username, p.Host, func(SiteRules) SiteRules { return p.Rules })
}

// domainRulesPatch yalnızca IP engelleri ve hata sayfaları (müşteri paneli, karar #130); diğer kurallara dokunmaz
func domainRulesPatch(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username   string             `json:"username"`
		Host       string             `json:"host"`
		DenyIPs    *[]string          `json:"deny_ips"`
		ErrorPages *map[string]string `json:"error_pages"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	return rulesApply(rctx, p.Username, p.Host, func(r SiteRules) SiteRules {
		if p.DenyIPs != nil {
			r.DenyIPs = *p.DenyIPs
		}
		if p.ErrorPages != nil {
			r.ErrorPages = *p.ErrorPages
		}
		return r
	})
}

func rulesApply(rctx context.Context, username, host string, change func(SiteRules) SiteRules) (any, *Error) {
	host = cleanDomain(host)
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := detached(rctx)
	defer cancel()
	s, e := loadState(username)
	if e != nil {
		return nil, e
	}
	if !s.hasHost(host) {
		return nil, Errf("not_found", "%s bu hesapta yok", host)
	}
	r, err := cleanRules(change(s.Rules[host]))
	if err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	p := struct{ Host string }{host}
	rules := map[string]SiteRules{}
	for k, v := range s.Rules {
		rules[k] = v
	}
	if r.empty() {
		delete(rules, p.Host)
	} else {
		rules[p.Host] = r
	}
	if len(rules) == 0 {
		rules = nil
	}
	s.Rules = rules
	if err := writeVhostReload(ctx, s); err != nil {
		return nil, Errf("failed", "nginx bu kuralları kabul etmedi, eski hale dönüldü: %v", err)
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"username": s.Username, "host": p.Host, "rules": r}, nil
}
