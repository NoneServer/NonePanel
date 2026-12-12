package ops

import "testing"

func TestGitValidation(t *testing.T) {
	okURL := []string{"https://github.com/kullanici/depo.git", "https://gitlab.com/grup/alt/depo", "git@github.com:kullanici/depo.git",
		"ssh://git@gitea.ornek.com:2222/kullanici/depo.git", "https://git.ornek.com:8443/a/b"}
	badURL := []string{"ext::sh -c touch% /tmp/x", "file:///etc", "/home/beta/depo", "--upload-pack=x", "http://github.com/a/b",
		"https://github.com/a/../b", "git@github.com:a b", "https://github.com/a/b;id", "-oProxyCommand=x@h:a"}
	for _, u := range okURL {
		if !validGitURL(u) {
			t.Fatal("geçerli sayılmalı:", u)
		}
	}
	for _, u := range badURL {
		if validGitURL(u) {
			t.Fatal("geçersiz sayılmalı:", u)
		}
	}
	for _, p := range []string{"public_html", "public_html/site", "apps/uygulama", "veli.test/public_html"} {
		if !validGitPath(p) {
			t.Fatal("yol geçerli:", p)
		}
	}
	for _, p := range []string{".ssh", "logs/x", "tmp", "public_html/.git", "apps/x/.venv", "../beta", "/etc", "", ".config/x"} {
		if validGitPath(p) {
			t.Fatal("yol geçersiz:", p)
		}
	}
	if !gitIsSSH("git@github.com:a/b") || gitIsSSH("https://github.com/a/b") {
		t.Fatal("gitIsSSH")
	}
	if len(randHex(24)) != 48 {
		t.Fatal("anahtar uzunluğu")
	}
}
