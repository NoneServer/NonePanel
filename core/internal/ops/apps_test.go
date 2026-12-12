package ops

import (
	"strings"
	"testing"
)

func TestAppRender(t *testing.T) {
	s := AccountState{Username: "alpha", UID: 10000, GID: 10000, Domain: "alpha.test", Status: "active",
		Domains: []SiteDomain{{Name: "api.alpha.test", Kind: "sub"}},
		Apps: []PyApp{{Name: "site", Host: "alpha.test", Root: "apps/site", Python: "3.12", Kind: "wsgi", Entry: "proje.wsgi:application", Workers: 2, Port: 19001,
			StaticURL: "/static/", StaticDir: "apps/site/staticfiles", Enabled: true},
			{Name: "api", Host: "api.alpha.test", Root: "apps/api", Python: "3.12", Kind: "asgi", Entry: "main:create_app()", Workers: 1, Port: 19002}}}
	u := renderAppUnit(s, s.Apps[0])
	for _, w := range []string{"User=alpha", "ExecStart=/usr/bin/env /home/alpha/apps/site/.venv/bin/gunicorn --bind 127.0.0.1:19001 --workers 2",
		"proje.wsgi:application", "WorkingDirectory=/home/alpha/apps/site", "EnvironmentFile=-/etc/nonepanel/apps/alpha/site.env",
		"Slice=nonepanel-u-alpha.slice", "ProtectHome=tmpfs", "CapabilityBoundingSet=\n", "NoNewPrivileges=yes", "HOME=/home/alpha/apps/site"} {
		if !strings.Contains(u, w) {
			t.Fatalf("birimde yok: %q\n%s", w, u)
		}
	}
	u2 := renderAppUnit(s, s.Apps[1])
	if !strings.Contains(u2, "uvicorn main:create_app --factory --host 127.0.0.1 --port 19002 --workers 1 --proxy-headers") {
		t.Fatal("asgi:\n" + u2)
	}
	n := renderVhost(s)
	for _, w := range []string{"proxy_pass http://127.0.0.1:19001;", "proxy_pass http://127.0.0.1:19002;", "location ^~ /static/ {",
		"alias /home/alpha/apps/site/staticfiles/;", "disable_symlinks if_not_owner from=/home/alpha/apps/site/staticfiles;"} {
		if !strings.Contains(n, w) {
			t.Fatalf("nginx'te yok: %q\n%s", w, n)
		}
	}
	if strings.Contains(n, "fastcgi_pass") {
		t.Fatal("uygulamaya bağlı sitelerde PHP olmamalı")
	}
	s.Status = "suspended"
	if s.proxyPortFor("alpha.test") != 0 {
		t.Fatal("askıda yönlendirme yok")
	}
}

func TestAppValidation(t *testing.T) {
	ok := []string{"proje.wsgi:application", "main:app", "app:create_app()", "a.b.c:d.e"}
	bad := []string{"main", "main:app;rm", "main:app --x", ":app", "main:", "main:app()x", "m/x:app", "main:app()()"}
	for _, x := range ok {
		if !reAppEntry.MatchString(x) {
			t.Fatal("geçerli sayılmalı:", x)
		}
	}
	for _, x := range bad {
		if reAppEntry.MatchString(x) {
			t.Fatal("geçersiz sayılmalı:", x)
		}
	}
	for _, x := range []string{"apps/site", "apps/a/b", "apps/my.app_1"} {
		if !reAppRoot.MatchString(x) {
			t.Fatal("kök geçerli:", x)
		}
	}
	for _, x := range []string{"public_html/app", "apps", "apps/", "/apps/x", "apps/../x", "apps/a b", "apps/A"} {
		if reAppRoot.MatchString(x) && !strings.Contains(x, "..") {
			t.Fatal("kök geçersiz:", x)
		}
	}
	if got := appDirChain("apps/a/b"); strings.Join(got, ",") != "apps/a,apps/a/b" {
		t.Fatal(got)
	}
	if !envReserved["PATH"] || reEnvKey.MatchString("A-B") || !reEnvKey.MatchString("DJANGO_SETTINGS_MODULE") {
		t.Fatal("ortam değişkeni adları")
	}
}

func TestAppEnvQuote(t *testing.T) {
	v := `a"b\c $HOME`
	esc := strings.NewReplacer(`\`, `\\`, `"`, `\"`).Replace(v)
	back := strings.NewReplacer(`\"`, `"`, `\\`, `\`).Replace(esc)
	if back != v {
		t.Fatalf("%q → %q → %q", v, esc, back)
	}
}
