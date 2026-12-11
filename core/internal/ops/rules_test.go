package ops

import (
	"strings"
	"testing"
)

func TestRulesRender(t *testing.T) {
	s := AccountState{Username: "ali", Domain: "ali.test", Status: "active",
		Rules: map[string]SiteRules{"ali.test": {StaticCache: true, SecurityHeaders: true, BlockXMLRPC: true, UploadMB: 256, DenyIPs: []string{"192.0.2.0/24"}, Custom: "location /api { return 403; }"}}}
	v := renderVhost(s)
	for _, want := range []string{"client_max_body_size 256m;", "deny 192.0.2.0/24;", `X-Frame-Options "SAMEORIGIN"`, "location = /xmlrpc.php { deny all; }", "expires 30d;", "location /api { return 403; }", `location ~ /\.(?!well-known/) { deny all; }`, `location ~ \.php$ {`, "disable_symlinks if_not_owner from=$document_root;"} {
		if !strings.Contains(v, want) {
			t.Fatalf("yok: %s\n%s", want, v)
		}
	}
	if strings.Index(v, "location ~ /\\.(?!well-known/)") > strings.Index(v, "expires 30d") {
		t.Fatal("gizli dosya engeli statik önbellekten önce olmalı")
	}
	if v2 := renderVhost(AccountState{Username: "ali", Domain: "ali.test", Status: "active"}); !strings.Contains(v2, "client_max_body_size 64m;") || strings.Contains(v2, "expires") {
		t.Fatal("kuralsız site varsayılanla üretilmeli\n" + v2)
	}
}

func TestCustomRules(t *testing.T) {
	for _, ok := range []string{"", "location /api { return 403; }", "add_header X-Test 1;\n# yorum include /etc/passwd\ngzip on;", "location ~ ^/admin { allow 192.0.2.1; deny all; }", "rewrite ^/eski$ /yeni permanent;"} {
		if _, err := cleanCustom(ok); err != nil {
			t.Errorf("geçerli sayılmalı: %q: %v", ok, err)
		}
	}
	for _, bad := range []string{"include /etc/passwd;", "root /home/veli/public_html;", "location /x { alias /etc/; }", "}", "location / {", "server { listen 81; }", "fastcgi_pass unix:/run/nonepanel-fpm/veli/php.sock;", "location /x { proxy_pass http://127.0.0.1:7443; }", "access_log /home/ali/x.log;", "client_body_temp_path /tmp;", "content_by_lua_block { }", "set $a `id`;", "error_page 404 /x; ssl_certificate /x;"} {
		if _, err := cleanCustom(bad); err == nil {
			t.Errorf("reddedilmeli: %q", bad)
		}
	}
	if _, err := cleanRules(SiteRules{DenyIPs: []string{"1.2.3.4", "1.2.3.0/24", "2001:db8::/32", "x"}}); err == nil {
		t.Error("geçersiz IP reddedilmeli")
	}
	r, _ := cleanRules(SiteRules{DenyIPs: []string{" 1.2.3.4 ", "1.2.3.4", "10.0.0.5/8"}})
	if strings.Join(r.DenyIPs, ",") != "1.2.3.4,10.0.0.0/8" {
		t.Errorf("IP'ler normalleşmeli: %v", r.DenyIPs)
	}
}
