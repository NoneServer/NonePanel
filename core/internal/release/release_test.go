package release

import (
	"crypto/ed25519"
	"crypto/rand"
	"encoding/json"
	"strings"
	"testing"
)

func TestCompare(t *testing.T) {
	cases := []struct {
		a, b string
		want int
	}{
		{"0.1.0", "0.2.0", -1},
		{"0.10.0", "0.9.9", 1},
		{"1.0.0-dev+1", "1.0.0", -1},
		{"1.0.0-beta.2", "1.0.0-beta.10", -1},
		{"1.0.0-rc.1", "1.0.0-beta.9", 1},
		{"0.1.0-dev+202612191133", "0.1.0-dev+202612201000", -1},
		{"2.0.0", "2.0.0", 0},
	}
	for _, c := range cases {
		if got := Compare(c.a, c.b); got != c.want {
			t.Errorf("Compare(%s,%s)=%d, beklenen %d", c.a, c.b, got, c.want)
		}
	}
}

func TestSignVerify(t *testing.T) {
	pub, priv, _ := ed25519.GenerateKey(rand.Reader)
	other, _, _ := ed25519.GenerateKey(rand.Reader)
	keys, err := ParseKeys("# yorum\n" + KeyLine(pub) + "\n")
	if err != nil || len(keys) != 1 {
		t.Fatalf("ParseKeys: %v %d", err, len(keys))
	}
	m := Manifest{Product: "nonepanel", Version: "0.2.0", URL: "https://example.com/p.tar.gz", File: "p.tar.gz", SHA256: strings.Repeat("a", 64), Size: 10}
	data, _ := json.Marshal(m)
	sig := Sign(priv, data)
	if got, _, err := Verify(data, sig, keys); err != nil || got.Version != "0.2.0" {
		t.Fatalf("Verify: %v", err)
	}
	// değiştirilmiş bildirim
	bad := []byte(strings.Replace(string(data), "0.2.0", "0.3.0", 1))
	if _, _, err := Verify(bad, sig, keys); err == nil {
		t.Fatal("değiştirilmiş bildirim kabul edildi")
	}
	// başka anahtar
	k2, _ := ParseKeys(KeyLine(other))
	if _, _, err := Verify(data, sig, k2); err == nil {
		t.Fatal("güvenilmeyen anahtar kabul edildi")
	}
	// http adres
	m.URL = "http://example.com/p.tar.gz"
	data, _ = json.Marshal(m)
	if _, _, err := Verify(data, Sign(priv, data), keys); err == nil {
		t.Fatal("http adres kabul edildi")
	}
}
