package ops

import (
	"os"
	"strings"
	"testing"
)

func TestDomainsVhost(t *testing.T) {
	old := sslDir
	sslDir = t.TempDir()
	defer func() { sslDir = old }()
	s := AccountState{Username: "ali", Domain: "ali.test", Status: "active",
		Domains: []SiteDomain{{Name: "veli.test", Kind: "addon", WWW: true}, {Name: "blog.ali.test", Kind: "sub"}}}
	v := renderVhost(s)
	for _, want := range []string{
		"server_name ali.test www.ali.test;", "root /home/ali/public_html;",
		"server_name veli.test www.veli.test;", "root /home/ali/veli.test/public_html;",
		"server_name blog.ali.test;", "root /home/ali/blog.ali.test/public_html;",
	} {
		if !strings.Contains(v, want) {
			t.Fatalf("yok: %s\n%s", want, v)
		}
	}
	if strings.Count(v, "fastcgi_pass unix:/run/nonepanel-fpm/ali/php.sock") != 3 || strings.Count(v, "location ^~ /.well-known/acme-challenge/") != 3 {
		t.Fatal("her alan adı aynı PHP havuzunu ve ACME konumunu kullanmalı\n" + v)
	}
	// yalnızca ek alan adının sertifikası var
	s.Domains[0].SSL = &SSLState{Type: "acme", ForceHTTPS: true}
	dir, c, k := certPaths("ali", "veli.test")
	_ = os.MkdirAll(dir, 0o700)
	_ = os.WriteFile(c, []byte("x"), 0o600)
	_ = os.WriteFile(k, []byte("x"), 0o600)
	v = renderVhost(s)
	if strings.Count(v, "listen 443 ssl;") != 1 || !strings.Contains(v, "ssl_certificate "+c) {
		t.Fatal("yalnızca veli.test için 443 bloğu olmalı\n" + v)
	}
	// yönlendirmeler
	s.Redirects = []Redirect{
		{ID: "a", Host: "blog.ali.test", Path: "/", To: "https://ali.test/blog", Code: 301, KeepPath: true},
		{ID: "b", Host: "ali.test", Path: "/eski", To: "/yeni", Code: 302},
	}
	v = renderVhost(s)
	if !strings.Contains(v, "location / { return 301 https://ali.test/blog$request_uri; }") || !strings.Contains(v, "location = /eski { return 302 /yeni; }") {
		t.Fatal("yönlendirme yok\n" + v)
	}
	// site gövdesi: ali.test:80 ve veli.test:443 (veli.test:80 https'e yönlenir, blog tümden yönlendirildi)
	if n := strings.Count(v, "fastcgi_pass"); n != 2 {
		t.Fatalf("site gövdesi sayısı %d\n%s", n, v)
	}
	s.Status = "suspended"
	if v := renderVhost(s); strings.Contains(v, "fastcgi_pass") || strings.Contains(v, "location = /eski") {
		t.Fatal("askıda yönlendirme ve PHP olmamalı\n" + v)
	}
}

func TestDomainOwner(t *testing.T) {
	st := []AccountState{{Username: "ali", Domain: "ali.test", Domains: []SiteDomain{{Name: "veli.test", WWW: true}, {Name: "blog.ali.test"}}}}
	for n, want := range map[string]string{"ali.test": "ali", "www.ali.test": "ali", "veli.test": "ali", "www.veli.test": "ali", "blog.ali.test": "ali", "www.blog.ali.test": "ali", "x.ali.test": "", "deli.test": ""} {
		if got := domainOwner(st, n); got != want {
			t.Errorf("%s: %q, beklenen %q", n, got, want)
		}
	}
}

func TestRedirectTarget(t *testing.T) {
	for _, ok := range []string{"https://a.test/b", "http://a.test", "/yeni", "/a/b?x=1"} {
		if validTarget(ok) != nil {
			t.Errorf("geçerli sayılmalı: %s", ok)
		}
	}
	for _, bad := range []string{"", "ftp://a.test", "a.test", "https://a.test/;return", "https://a.test/$host", "/a b", "https://a.test/{x}", "javascript:alert(1)", "https:///x"} {
		if validTarget(bad) == nil {
			t.Errorf("reddedilmeli: %q", bad)
		}
	}
	for _, ok := range []string{"/", "/eski", "/a/b.html", "/%C3%BC"} {
		if !reRedirPath.MatchString(ok) {
			t.Errorf("yol geçerli sayılmalı: %s", ok)
		}
	}
	for _, bad := range []string{"eski", "/a b", "/a;b", "/a{b}", "/a$b"} {
		if reRedirPath.MatchString(bad) {
			t.Errorf("yol reddedilmeli: %q", bad)
		}
	}
}

func TestDocRoot(t *testing.T) {
	for in, want := range map[string]string{"public_html/blog": "public_html/blog", "/public_html/blog/": "public_html/blog", "public_html": "public_html", "eski-site.com/web": "eski-site.com/web", "veli.test": "veli.test"} {
		if got, err := cleanDocRoot(in); err != nil || got != want {
			t.Errorf("%q: %q %v", in, got, err)
		}
	}
	for _, bad := range []string{"", "/home/ali/public_html", "tmp", "logs/x", ".ssh", "public_html/../tmp", "public_html/.git", "a b", "web", "public_html//x/..", "x;y"} {
		if _, err := cleanDocRoot(bad); err == nil {
			t.Errorf("reddedilmeli: %q", bad)
		}
	}
	s := AccountState{Domains: []SiteDomain{{Name: "veli.test"}, {Name: "blog.ali.test", DocRoot: "public_html/blog"}}}
	if docRootInUse(s, "public_html") == "" || docRootInUse(s, "public_html/blog") == "" || docRootInUse(s, "veli.test") == "" {
		t.Error("kullanılan klasörler korunmalı")
	}
	if docRootInUse(s, "public_html/eski") != "" || docRootInUse(s, "deli.test") != "" {
		t.Error("boştaki klasör taşınabilmeli")
	}
}
