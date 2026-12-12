package ops

import (
	"strings"
	"testing"
)

func TestAnalyzeHtaccess(t *testing.T) {
	in := `Options +FollowSymlinks -Indexes
<IfModule mod_php7.c>
php_value memory_limit 512M
</IfModule>
php_value upload_max_filesize 64M
php_flag display_errors on
php_admin_value open_basedir none
AddHandler application/x-httpd-ea-php74 .php
AddType application/x-httpd-php .php
suPHP_ConfigPath /home/x
<IfModule !mod_php.c>
php_value max_execution_time "120"
</IfModule>
SetHandler proxy:unix:/run/x.sock|fcgi://x
RewriteEngine On
# php_value yorum
`
	is, fixed, ini := analyzeHtaccess(".htaccess", in)
	kinds := map[string]int{}
	for _, i := range is {
		kinds[i.Kind]++
	}
	if kinds["symlinks"] != 0 || kinds["php_setting"] != 4 || kinds["php_handler"] != 2 || kinds["unsupported"] != 1 {
		t.Fatalf("türler: %v\n%+v", kinds, is)
	}
	if !strings.HasPrefix(fixed, "Options +FollowSymlinks -Indexes\n") {
		t.Fatal("FollowSymLinks hesabın kendi Apache'sinde izinli; dokunulmamalı:", fixed)
	}
	if !strings.Contains(fixed, "<IfModule mod_php7.c>\nphp_value memory_limit 512M") {
		t.Fatal("mod_php bloğu korunmalı")
	}
	if strings.Contains(fixed, "\nAddType application/x-httpd-php .php") == false {
		t.Fatal("AddType dokunulmamalı")
	}
	for _, l := range strings.Split(fixed, "\n") {
		x := strings.TrimSpace(l)
		if strings.HasPrefix(x, "AddHandler") || strings.HasPrefix(x, "suPHP") {
			t.Fatal("yorum satırına alınmalı:", l)
		}
	}
	want := []string{"upload_max_filesize = 64M", "display_errors = On", "max_execution_time = 120"}
	if strings.Join(ini, "|") != strings.Join(want, "|") {
		t.Fatalf("ini: %q", ini)
	}
	if !strings.Contains(fixed, "\nSetHandler proxy:unix:/run/x.sock|fcgi://x\n") {
		t.Fatal("PHP dışı SetHandler kendiliğinden değiştirilmez (raporlanır)")
	}
	// ikinci geçiş: düzeltilmiş dosyada yalnızca elle bakılacak satır kalır
	if is2, f2, _ := analyzeHtaccess(".htaccess", fixed); len(is2) != 1 || is2[0].Kind != "unsupported" || f2 != fixed {
		t.Fatalf("düzeltme kararlı değil: %+v", is2)
	}
}

func TestAnalyzeUnsupported(t *testing.T) {
	is, fixed, _ := analyzeHtaccess("a/.htaccess", "SecFilterEngine Off\nProxyPass / http://x/\n")
	if len(is) != 2 || is[0].Kind != "unsupported" || fixed != "SecFilterEngine Off\nProxyPass / http://x/\n" {
		t.Fatalf("%+v %q", is, fixed)
	}
	is, _, _ = analyzeHtaccess("a/.htaccess", "<IfModule mod_security.c>\nSecFilterEngine Off\n</IfModule>\n")
	if len(is) != 0 {
		t.Fatalf("modül bloğu içi yok sayılmalı: %+v", is)
	}
}

func TestMergeUserIni(t *testing.T) {
	out, ch := mergeUserIni("memory_limit = 256M", []string{"memory_limit = 512M", "post_max_size = 64M"})
	if !ch || strings.Count(out, "memory_limit") != 1 || !strings.Contains(out, "post_max_size = 64M\n") || !strings.HasPrefix(out, "memory_limit = 256M\n;") {
		t.Fatalf("%q", out)
	}
	if _, ch := mergeUserIni("a = 1\n", []string{"A = 2"}); ch {
		t.Fatal("aynı anahtar eklenmemeli")
	}
}

func TestApacheRender(t *testing.T) {
	s := AccountState{Username: "alpha", UID: 10000, GID: 10000, Domain: "alpha.test", Status: "active", Apache: []string{"alpha.test"}, ApachePort: 18201,
		Domains: []SiteDomain{{Name: "blog.alpha.test", Kind: "sub"}}}
	if !s.usesApache() || s.apachePortFor("alpha.test") != 18201 || s.apachePortFor("blog.alpha.test") != 0 {
		t.Fatal("apachePortFor")
	}
	v := renderApacheConf(s)
	for _, w := range []string{"Listen 127.0.0.1:18201", "ServerName nonepanel-apache.invalid", "ServerName alpha.test", "ServerAlias www.alpha.test",
		"Options SymLinksIfOwnerMatch", "AllowOverrideList Rewrite", "PidFile /run/nonepanel-httpd/alpha/httpd.pid",
		`ErrorLog "/home/alpha/logs/apache-error.log"`, `SetHandler "proxy:unix:/run/nonepanel-fpm/alpha/php.sock|fcgi://np-alpha"`} {
		if !strings.Contains(v, w) {
			t.Fatalf("yapılandırmada yok: %s\n%s", w, v)
		}
	}
	if strings.Index(v, "nonepanel-apache.invalid") > strings.Index(v, "ServerName alpha.test") {
		t.Fatal("ilk sanal sunucu reddeden varsayılan olmalı")
	}
	if strings.Contains(v, "blog.alpha.test") || strings.Contains(v, "FileInfo") || strings.Contains(v, "\nUser ") {
		t.Fatal("yalnızca Apache'li site, FileInfo yok, User yok (hesabın kullanıcısıyla çalışır):\n" + v)
	}
	for _, bad := range []string{"SetHandler", "AddHandler", "Action", "ProxyFCGISetEnvIf", "PassEnv", "ProxyPass"} {
		for _, x := range apacheOverrideList {
			if x == bad {
				t.Fatal("izin listesinde olmamalı:", bad)
			}
		}
	}
	if !strings.Contains(apacheModulesConf, `ProxyFCGISetEnvIf "true" !PHP_ADMIN_VALUE`) || strings.Contains(apacheModulesConf, "Listen") {
		t.Fatal("ortak ayarlar")
	}
	for _, w := range []string{"User=%i", "ProtectHome=tmpfs", "BindPaths=/home/%i", "CapabilityBoundingSet=\n", "NoNewPrivileges=yes", "Slice=nonepanel-u-%i.slice"} {
		if !strings.Contains(apacheUnitText, w) {
			t.Fatal("birim:", w)
		}
	}
	if strings.Contains(renderFPMConf(s), "acl_users") {
		t.Fatal("FPM soketine ek erişim gerekmez")
	}
	n := renderVhost(s)
	if !strings.Contains(n, "proxy_pass http://127.0.0.1:18201;") || !strings.Contains(n, "fastcgi_pass unix:/run/nonepanel-fpm/alpha/php.sock") {
		t.Fatal("nginx: ana site proxy, alt site FPM olmalı\n" + n)
	}
	if !strings.Contains(n, "proxy_set_header X-Real-IP $remote_addr;") || !strings.Contains(n, "location ~ /\\.(?!well-known/) { deny all; }") {
		t.Fatal("nginx proxy başlıkları / gizli dosya engeli")
	}
	s.ApachePort = 0
	if strings.Contains(renderVhost(s), "proxy_pass") {
		t.Fatal("port yoksa nginx doğrudan sunar")
	}
}
