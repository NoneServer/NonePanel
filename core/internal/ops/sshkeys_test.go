package ops

import (
	"crypto/ed25519"
	"crypto/rand"
	"strings"
	"testing"

	"golang.org/x/crypto/ssh"
)

func TestConvertSSH2PublicKey(t *testing.T) {
	in := "---- BEGIN SSH2 PUBLIC KEY ----\r\nComment: \"test key\"\r\nAAAAC3NzaC1lZDI1NTE5AAAAIKBF+ailDUilOCVD9EJo8RcmQ0dKnSUQILXL9L9B\r\nEood\r\n---- END SSH2 PUBLIC KEY ----\r\n"
	want := "ssh-ed25519 AAAAC3NzaC1lZDI1NTE5AAAAIKBF+ailDUilOCVD9EJo8RcmQ0dKnSUQILXL9L9BEood test key"
	if got := convertSSH2PublicKey(in); got != want {
		t.Fatalf("\n%s\n%s", got, want)
	}
}

func TestPPKFormat(t *testing.T) {
	pub, priv, _ := ed25519.GenerateKey(rand.Reader)
	p := ppkEd25519(pub, priv, "deneme")
	for _, w := range []string{"PuTTY-User-Key-File-3: ssh-ed25519\n", "Encryption: none\n", "Comment: deneme\n", "Public-Lines: 2\n", "Private-Lines: 1\n", "Private-MAC: "} {
		if !strings.Contains(p, w) {
			t.Errorf("yok: %q\n%s", w, p)
		}
	}
}

func TestKeyChecks(t *testing.T) {
	pub, _, _ := ed25519.GenerateKey(rand.Reader)
	pk, _ := ssh.NewPublicKey(pub)
	if e := checkKeyStrength(pk); e != nil {
		t.Error(e)
	}
	if _, e := cleanComment("ofis bilgisayarı (Volkan)"); e != nil {
		t.Error(e)
	}
	for _, bad := range []string{"a\nb", "x;rm -rf", strings.Repeat("a", 65), "a\"b"} {
		if _, e := cleanComment(bad); e == nil {
			t.Errorf("%q kabul edilmemeliydi", bad)
		}
	}
}
