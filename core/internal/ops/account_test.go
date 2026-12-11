package ops

import (
	"os"
	"strings"
	"testing"
)

func TestRenderNft(t *testing.T) {
	s := renderNft([]AccountState{{Username: "ali", UID: 10001, OutboundDB: true}, {Username: "veli", UID: 10002, Status: "suspended"}}, []string{"1.1.1.1"}, nil)
	for _, want := range []string{"destroy table inet nonepanel", "elements = { 10001, 10002 }", "set suspended { type uid; elements = { 10002 } }", "set resolvers6 { type ipv6_addr; }", "tcp dport { 80, 443 } accept", `oif "lo" counter drop`, "set outbound_db { type uid; elements = { 10001 } }", "meta skuid @outbound_db tcp dport { 1433, 3306, 5432 } accept"} {
		if !strings.Contains(s, want) {
			t.Errorf("eksik: %q\n%s", want, s)
		}
	}
	if e := renderNft(nil, nil, nil); !strings.Contains(e, "set accounts { type uid; }") {
		t.Error("boş küme hatalı")
	}
}

func TestLimits(t *testing.T) {
	var l Limits
	l.defaults()
	if l.check() != nil || l.DiskMB != 1024 {
		t.Fatal("varsayılanlar geçersiz")
	}
	l.MemoryMB = 1
	if l.check() == nil {
		t.Fatal("küçük bellek kabul edildi")
	}
}

func TestVhostSuspended(t *testing.T) {
	s := AccountState{Username: "ali", Domain: "ali.test", Status: "suspended"}
	if v := renderVhost(s); strings.Contains(v, "fastcgi_pass") || !strings.Contains(v, "return 503") {
		t.Fatal("askıdaki vhost PHP'ye gitmemeli")
	}
	s.Status = "active"
	if v := renderVhost(s); !strings.Contains(v, "unix:/run/nonepanel-fpm/ali/php.sock") {
		t.Fatal("soket yolu yok")
	}
}

func TestDedicatedIP(t *testing.T) {
	s := AccountState{Username: "ali", UID: 10005, Domain: "ali.test", PHP: "8.4", Status: "active", IP: "192.0.2.10", DedicatedIP: true}
	v := renderVhost(s)
	if !strings.Contains(v, "listen 192.0.2.10:80;") || strings.Contains(v, "listen 80;") {
		t.Fatal(v)
	}
	s6 := s
	s6.IP = "2001:db8::10"
	if v := renderVhost(s6); !strings.Contains(v, "listen [2001:db8::10]:80;") {
		t.Fatal(v)
	}
	shared := s
	shared.DedicatedIP = false
	if v := renderVhost(shared); !strings.Contains(v, "listen 80;") || !strings.Contains(v, "listen [::]:80;") {
		t.Fatal(v)
	}
	n := renderNft([]AccountState{s, s6, shared}, nil, nil)
	for _, want := range []string{"meta skuid 10005 meta nfproto ipv4 counter snat ip to 192.0.2.10", "snat ip6 to 2001:db8::10", "type nat hook postrouting"} {
		if !strings.Contains(n, want) {
			t.Fatalf("yok: %s\n%s", want, n)
		}
	}
	if strings.Count(n, "counter snat ") != 2 {
		t.Fatal("paylaşımlı IP'li hesap için snat olmamalı")
	}
}

func TestVhostSSL(t *testing.T) {
	old := sslDir
	sslDir = t.TempDir()
	defer func() { sslDir = old }()
	s := AccountState{Username: "ali", UID: 10005, Domain: "ali.test", PHP: "8.4", Status: "active"}
	if v := renderVhost(s); strings.Contains(v, "443") || !strings.Contains(v, "acme-challenge") {
		t.Fatal("sertifikasız vhost:\n" + v)
	}
	s.SSL = &SSLState{Type: "acme", ForceHTTPS: true}
	if v := renderVhost(s); strings.Contains(v, "443") {
		t.Fatal("dosyalar yokken 443 üretilmemeli")
	}
	dir, c, k := certPaths("ali", "")
	_ = os.MkdirAll(dir, 0o700)
	_ = os.WriteFile(c, []byte("x"), 0o600)
	_ = os.WriteFile(k, []byte("x"), 0o600)
	v := renderVhost(s)
	for _, want := range []string{"listen 443 ssl;", "listen [::]:443 ssl;", "return 301 https://$host$request_uri", "ssl_certificate " + c, "Strict-Transport-Security", "fastcgi_pass unix:/run/nonepanel-fpm/ali/php.sock"} {
		if !strings.Contains(v, want) {
			t.Fatalf("yok: %s\n%s", want, v)
		}
	}
	// 80 bloğunda yönlendirme varken doğrulama dosyaları yine verilmeli: acme konumu yönlendirmeden önce
	if strings.Index(v, "acme-challenge") > strings.Index(v, "return 301") {
		t.Fatal("acme konumu 80 bloğunda olmalı")
	}
	s.SSL.ForceHTTPS = false
	if v := renderVhost(s); strings.Contains(v, "return 301") || strings.Count(v, "fastcgi_pass") != 2 {
		t.Fatal("yönlendirme kapalıyken iki blok da siteyi sunmalı\n" + v)
	}
	s.DedicatedIP, s.IP = true, "192.0.2.10"
	if v := renderVhost(s); !strings.Contains(v, "listen 192.0.2.10:443 ssl;") {
		t.Fatal(v)
	}
	s.Status = "suspended"
	if v := renderVhost(s); strings.Contains(v, "fastcgi_pass") || strings.Count(v, "return 503") != 2 {
		t.Fatal("askıda iki blok da 503 olmalı\n" + v)
	}
}
