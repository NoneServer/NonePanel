package ops

// Erişim koruması (karar #106): klasör parola koruması (nginx auth_basic) ve hotlink koruması (valid_referers),
// site bazında. Root ve müşteri (kendi siteleri) yönetir; root'un özel nginx parçası (#71) müşteriye açılmaz.
// Korunan klasör "location ^~" ile yazılır ve PHP işleyicisi onun içine konur: aksi hâlde sunucu düzeyindeki
// "\.php$" konumu öncelik alır ve korunan klasördeki PHP dosyaları parola sorulmadan çalışırdı.
// Parola özetleri (SHA-512 crypt, openssl passwd -6) hesap kaydında; nginx'in okuduğu dosyalar
// /etc/nginx/nonepanel/htpasswd/<hesap>/ altında (root:nginx 0640), her vhost yazımında kayıttan yeniden üretilir.

import (
	"bytes"
	"context"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

var (
	htpasswdRoot  = "/etc/nginx/nonepanel/htpasswd"
	reProtPath    = regexp.MustCompile(`^/[A-Za-z0-9._~\-/]{0,199}$`)
	reProtUser    = regexp.MustCompile(`^[A-Za-z0-9._-]{1,32}$`)
	reAllowHost   = regexp.MustCompile(`^(\*\.)?([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$`)
	reCryptSHA512 = regexp.MustCompile(`^\$6\$[./A-Za-z0-9]{1,16}\$[./A-Za-z0-9]{86}$`)
	hotlinkExt    = `jpe?g|png|gif|webp|avif|bmp|svg|ico|mp4|webm|mp3|ogg|wav|pdf`
	searchRefs    = []string{`~\.google\.`, `~\.bing\.`, `~\.yandex\.`, `~\.duckduckgo\.`, `~\.yahoo\.`, `~\.facebook\.`, `~\.x\.com`, `~\.twitter\.`, `~\.linkedin\.`, `~\.pinterest\.`}
)

type ProtUser struct {
	Name string `json:"name"`
	Hash string `json:"hash"`
}

type ProtDir struct {
	Path  string     `json:"path"`
	Realm string     `json:"realm"`
	Users []ProtUser `json:"users"`
}

type Hotlink struct {
	Enabled bool     `json:"enabled"`
	Search  bool     `json:"search"` // arama motorları ve sosyal ağlar
	Allow   []string `json:"allow,omitempty"`
}

type SiteAccess struct {
	Hotlink Hotlink   `json:"hotlink"`
	Protect []ProtDir `json:"protect,omitempty"`
}

func (a SiteAccess) empty() bool {
	return !a.Hotlink.Enabled && len(a.Hotlink.Allow) == 0 && len(a.Protect) == 0
}

func init() {
	register(Op{Name: "domain.access.get", ReadOnly: true, Run: accessGet})
	register(Op{Name: "domain.hotlink.set", Run: hotlinkSet})
	register(Op{Name: "domain.protect.set", Run: protectSet})
}

func protFile(u, host, path string) string {
	h := sha256.Sum256([]byte(host + "\x00" + path))
	return filepath.Join(htpasswdRoot, u, hex.EncodeToString(h[:8]))
}

// phpLocation hesabın PHP-FPM havuzuna giden konum (sunucu düzeyinde ve korunan klasörün içinde)
func phpLocation(u, indent string) string {
	l := fmt.Sprintf(`location ~ \.php$ {
    try_files $uri =404;
    fastcgi_split_path_info ^(.+\.php)(/.+)$;
    fastcgi_pass unix:/run/nonepanel-fpm/%[1]s/php.sock;
    fastcgi_index index.php;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME $document_root$fastcgi_script_name;
    fastcgi_param DOCUMENT_ROOT $document_root;
    fastcgi_param HTTPS $https if_not_empty;
    fastcgi_read_timeout 300;
}
`, u)
	var b strings.Builder
	for _, line := range strings.Split(strings.TrimRight(l, "\n"), "\n") {
		b.WriteString(indent + line + "\n")
	}
	return b.String()
}

// accessRules site gövdesine eklenecek yönergeler (gizli dosya engelinden sonra, diğer konumlardan önce)
func accessRules(s AccountState, host string, r SiteRules) string {
	a, ok := s.Access[host]
	if !ok {
		return ""
	}
	var b strings.Builder
	if a.Hotlink.Enabled {
		// hesabın tüm siteleri ve alt alan adları; nginx aynı adın iki kez yazılmasını kabul etmez
		refs := []string{"none", "blocked"}
		seen := map[string]bool{}
		add := func(x string) {
			if !seen[x] {
				seen[x] = true
				refs = append(refs, x)
			}
		}
		for _, st := range s.sites() {
			add(st.Host)
			add("*." + st.Host)
		}
		for _, x := range a.Hotlink.Allow {
			add(x)
		}
		if a.Hotlink.Search {
			for _, x := range searchRefs {
				add(x)
			}
		}
		fmt.Fprintf(&b, "    location ~* \\.(?:%s)$ {\n        valid_referers %s;\n        if ($invalid_referer) { return 403; }\n", hotlinkExt, strings.Join(refs, " "))
		if r.StaticCache {
			b.WriteString("        expires 30d; add_header Cache-Control \"public\"; access_log off;\n")
		}
		if port := s.apachePortFor(host); port > 0 {
			b.WriteString(apacheProxy(port, "        ") + "    }\n")
		} else {
			b.WriteString("        try_files $uri =404;\n    }\n")
		}
	}
	for _, p := range a.Protect {
		realm := strings.ReplaceAll(p.Realm, `"`, "")
		file := protFile(s.Username, host, p.Path)
		if p.Path == "/" {
			// tüm site: sunucu düzeyinde (ACME doğrulama konumu auth_basic off)
			fmt.Fprintf(&b, "    auth_basic \"%s\";\n    auth_basic_user_file %s;\n", realm, file)
			continue
		}
		fmt.Fprintf(&b, "    location = %s { return 301 %s/; }\n    location ^~ %s/ {\n        auth_basic \"%s\";\n        auth_basic_user_file %s;\n", p.Path, p.Path, p.Path, realm, file)
		b.WriteString("        location ~ /\\.(?!well-known/) { deny all; }\n")
		if port := s.apachePortFor(host); port > 0 {
			b.WriteString(apacheProxy(port, "        ") + "    }\n")
			continue
		}
		b.WriteString(phpLocation(s.Username, "        "))
		b.WriteString("        try_files $uri $uri/ /index.php?$args;\n    }\n")
	}
	return b.String()
}

// writeAccessFiles hesabın htpasswd dosyalarını kayıttan yeniden üretir (fazlaları siler)
func writeAccessFiles(s AccountState) error {
	dir := filepath.Join(htpasswdRoot, s.Username)
	want := map[string][]byte{}
	for host, a := range s.Access {
		for _, p := range a.Protect {
			var b bytes.Buffer
			for _, u := range p.Users {
				fmt.Fprintf(&b, "%s:%s\n", u.Name, u.Hash)
			}
			want[filepath.Base(protFile(s.Username, host, p.Path))] = b.Bytes()
		}
	}
	if len(want) == 0 {
		return os.RemoveAll(dir)
	}
	ng, err := userIDs("nginx")
	if err != nil {
		return err
	}
	if err := os.MkdirAll(dir, 0o750); err != nil {
		return err
	}
	_ = os.Chown(filepath.Dir(dir), 0, ng[1])
	_ = os.Chmod(filepath.Dir(dir), 0o750)
	_ = os.Chown(dir, 0, ng[1])
	_ = os.Chmod(dir, 0o750)
	if ents, err := os.ReadDir(dir); err == nil {
		for _, e := range ents {
			if _, ok := want[e.Name()]; !ok {
				_ = os.Remove(filepath.Join(dir, e.Name()))
			}
		}
	}
	for name, data := range want {
		p := filepath.Join(dir, name)
		if err := writeFileAtomic(p, data, 0o640); err != nil {
			return err
		}
		_ = os.Chown(p, 0, ng[1])
	}
	return nil
}

func accessPurge(u string) { _ = os.RemoveAll(filepath.Join(htpasswdRoot, u)) }

func hashBasic(ctx context.Context, pw string) (string, error) {
	r, err := execx.RunIO(ctx, 15*time.Second, execx.IO{Stdin: strings.NewReader(pw + "\n")}, "/usr/bin/openssl", "passwd", "-6", "-stdin")
	if err != nil || r.ExitCode != 0 {
		return "", fmt.Errorf("parola özeti üretilemedi")
	}
	h := strings.TrimSpace(r.Stdout)
	if !reCryptSHA512.MatchString(h) {
		return "", fmt.Errorf("parola özeti beklenen biçimde değil")
	}
	return h, nil
}

type accessParams struct {
	Username string `json:"username"`
	Host     string `json:"host"`
}

func accessLoad(raw json.RawMessage, p any, base *accessParams) (AccountState, *Error) {
	if e := decodeParams(raw, p); e != nil {
		return AccountState{}, e
	}
	if err := validate.Username(base.Username); err != nil {
		return AccountState{}, Errf("invalid_params", "%v", err)
	}
	base.Host = cleanDomain(base.Host)
	s, e := loadState(base.Username)
	if e != nil {
		return s, e
	}
	if !s.hasHost(base.Host) {
		return s, Errf("not_found", "%s bu hesapta yok", base.Host)
	}
	return s, nil
}

func accessView(s AccountState, host string) map[string]any {
	a := s.Access[host]
	prot := []map[string]any{}
	for _, p := range a.Protect {
		names := []string{}
		for _, u := range p.Users {
			names = append(names, u.Name)
		}
		prot = append(prot, map[string]any{"path": p.Path, "realm": p.Realm, "users": names})
	}
	if a.Hotlink.Allow == nil {
		a.Hotlink.Allow = []string{}
	}
	ssl := false
	for _, st := range s.sites() {
		if st.Host == host {
			ssl = sslActiveFor(s.Username, st.Key, st.SSL)
		}
	}
	return map[string]any{"host": host, "hotlink": a.Hotlink, "protect": prot, "ssl": ssl}
}

func accessGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p accessParams
	s, e := accessLoad(raw, &p, &p)
	if e != nil {
		return nil, e
	}
	return accessView(s, p.Host), nil
}

// accessSave kaydı yazar ve vhost'u yeniden yükler; nginx reddederse eskiye döner
func accessSave(rctx context.Context, s AccountState, host string, a SiteAccess) *Error {
	ctx, cancel := detached(rctx)
	defer cancel()
	old := s.Access
	m := map[string]SiteAccess{}
	for k, v := range s.Access {
		m[k] = v
	}
	if a.empty() {
		delete(m, host)
	} else {
		m[host] = a
	}
	if len(m) == 0 {
		m = nil
	}
	s.Access = m
	if err := writeAccessFiles(s); err != nil {
		return Errf("failed", "%v", err)
	}
	if err := writeVhostReload(ctx, s); err != nil {
		s.Access = old
		_ = writeAccessFiles(s)
		return Errf("failed", "nginx bu ayarı kabul etmedi, eski hale dönüldü: %v", err)
	}
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return Errf("internal", "%v", err)
	}
	return nil
}

func hotlinkSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		accessParams
		Enabled bool     `json:"enabled"`
		Search  bool     `json:"search"`
		Allow   []string `json:"allow"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := accessLoad(raw, &p, &p.accessParams)
	if e != nil {
		return nil, e
	}
	if len(p.Allow) > 50 {
		return nil, Errf("invalid_params", "en fazla 50 izinli site eklenebilir")
	}
	allow := []string{}
	seen := map[string]bool{}
	for _, h := range p.Allow {
		h = cleanDomain(h)
		if h == "" {
			continue
		}
		if !reAllowHost.MatchString(h) {
			return nil, Errf("invalid_params", "geçersiz alan adı: %s", h)
		}
		if !seen[h] {
			seen[h] = true
			allow = append(allow, h)
		}
	}
	sort.Strings(allow)
	a := s.Access[p.Host]
	a.Hotlink = Hotlink{Enabled: p.Enabled, Search: p.Search, Allow: allow}
	if e := accessSave(ctx, s, p.Host, a); e != nil {
		return nil, e
	}
	s, _ = loadState(p.Username)
	return accessView(s, p.Host), nil
}

func protectSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		accessParams
		Path   string `json:"path"`
		Realm  string `json:"realm"`
		Remove bool   `json:"remove"`
		Users  []struct {
			Name     string `json:"name"`
			Password string `json:"password"`
		} `json:"users"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := accessLoad(raw, &p, &p.accessParams)
	if e != nil {
		return nil, e
	}
	path := strings.TrimRight(strings.TrimSpace(p.Path), "/")
	if path == "" {
		path = "/"
	}
	if !reProtPath.MatchString(path) || strings.Contains(path, "..") || strings.Contains(path, "//") || strings.HasPrefix(path, "/.well-known") {
		return nil, Errf("invalid_params", "geçersiz klasör yolu (ör. /yonetim)")
	}
	a := s.Access[p.Host]
	idx := -1
	for i, d := range a.Protect {
		if d.Path == path {
			idx = i
		}
	}
	if p.Remove {
		if idx < 0 {
			return nil, Errf("not_found", "bu klasör korunmuyor")
		}
		a.Protect = append(a.Protect[:idx:idx], a.Protect[idx+1:]...)
	} else {
		if idx < 0 && len(a.Protect) >= 10 {
			return nil, Errf("invalid_params", "bir sitede en fazla 10 korunan klasör olabilir")
		}
		realm := strings.TrimSpace(p.Realm)
		if realm == "" {
			realm = "Korumalı alan"
		}
		if len([]rune(realm)) > 60 || strings.ContainsAny(realm, "\"\\;{}$\r\n`") {
			return nil, Errf("invalid_params", "başlık en fazla 60 karakter olabilir ve tırnak, ; { } $ içeremez")
		}
		if len(p.Users) == 0 || len(p.Users) > 20 {
			return nil, Errf("invalid_params", "1 ile 20 arasında kullanıcı olmalı")
		}
		old := map[string]string{}
		if idx >= 0 {
			for _, u := range a.Protect[idx].Users {
				old[u.Name] = u.Hash
			}
		}
		users := []ProtUser{}
		seen := map[string]bool{}
		for _, u := range p.Users {
			if !reProtUser.MatchString(u.Name) {
				return nil, Errf("invalid_params", "geçersiz kullanıcı adı: %s (harf, rakam, . _ -)", u.Name)
			}
			if seen[u.Name] {
				return nil, Errf("invalid_params", "kullanıcı adı iki kez yazılmış: %s", u.Name)
			}
			seen[u.Name] = true
			h := old[u.Name]
			if u.Password != "" {
				if len(u.Password) < 8 || len(u.Password) > 128 || strings.ContainsAny(u.Password, ":\r\n") {
					return nil, Errf("invalid_params", "parola 8–128 karakter olmalı ve iki nokta içeremez")
				}
				var err error
				if h, err = hashBasic(ctx, u.Password); err != nil {
					return nil, Errf("failed", "%v", err)
				}
			}
			if h == "" {
				return nil, Errf("invalid_params", "%s için parola gerekli", u.Name)
			}
			users = append(users, ProtUser{Name: u.Name, Hash: h})
		}
		d := ProtDir{Path: path, Realm: realm, Users: users}
		if idx >= 0 {
			a.Protect[idx] = d
		} else {
			a.Protect = append(a.Protect, d)
			sort.Slice(a.Protect, func(i, j int) bool { return a.Protect[i].Path < a.Protect[j].Path })
		}
	}
	if e := accessSave(ctx, s, p.Host, a); e != nil {
		return nil, e
	}
	s, _ = loadState(p.Username)
	return accessView(s, p.Host), nil
}
