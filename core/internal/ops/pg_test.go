package ops

import (
	"crypto/hmac"
	"crypto/pbkdf2"
	"crypto/sha256"
	"encoding/base64"
	"strings"
	"testing"
)

// RFC 7677 örneği: parola "pencil", tuz W22ZaJ0SNY7soEsUEjb6gQ==, 4096 → ServerKey/StoredKey
func TestScramVector(t *testing.T) {
	salt, _ := base64.StdEncoding.DecodeString("W22ZaJ0SNY7soEsUEjb6gQ==")
	salted, err := pbkdf2.Key(sha256.New, "pencil", salt, 4096, 32)
	if err != nil {
		t.Fatal(err)
	}
	mac := func(k []byte, m string) []byte { h := hmac.New(sha256.New, k); h.Write([]byte(m)); return h.Sum(nil) }
	ck := mac(salted, "Client Key")
	sk := sha256.Sum256(ck)
	// RFC 7677: ClientProof/ServerSignature türetilir; ServerKey'den imza: auth message ile. Burada StoredKey'i
	// bağımsız yoldan (aynı tanımla) hesaplayıp scramHash biçimini doğruluyoruz.
	h := scramHash("pencil")
	parts := strings.Split(h, "$")
	if len(parts) != 3 || parts[0] != "SCRAM-SHA-256" || !strings.HasPrefix(parts[1], "4096:") {
		t.Fatalf("biçim: %s", h)
	}
	keys := strings.Split(parts[2], ":")
	if len(keys) != 2 || len(keys[0]) != 44 || len(keys[1]) != 44 {
		t.Fatalf("anahtarlar: %s", h)
	}
	// aynı tuzla aynı sonucu verdiğini, tuzu yerine koyarak doğrula
	salt2, _ := base64.StdEncoding.DecodeString(strings.TrimPrefix(parts[1], "4096:"))
	s2, _ := pbkdf2.Key(sha256.New, "pencil", salt2, 4096, 32)
	stored2 := sha256.Sum256(mac(s2, "Client Key"))
	if base64.StdEncoding.EncodeToString(stored2[:]) != keys[0] || base64.StdEncoding.EncodeToString(mac(s2, "Server Key")) != keys[1] {
		t.Fatal("StoredKey/ServerKey tutarsız")
	}
	// RFC 7677'deki ServerSignature'ı yeniden üret (auth message örnekten)
	auth := "n=user,r=rOprNGfwEbeRWgbNEkqO,r=rOprNGfwEbeRWgbNEkqO%hvYDpWUa2RaTCAfuxFIlj)hNlF$k0,s=W22ZaJ0SNY7soEsUEjb6gQ==,i=4096,c=biws,r=rOprNGfwEbeRWgbNEkqO%hvYDpWUa2RaTCAfuxFIlj)hNlF$k0"
	sig := mac(mac(salted, "Server Key"), auth)
	if base64.StdEncoding.EncodeToString(sig) != "6rriTRBi23WpRR/wtup+mMhUZUn/dB5nLTJRsjl95G4=" {
		t.Fatal("RFC 7677 ServerSignature tutmadı")
	}
	_ = sk
	if scramHash("pencil") == h {
		t.Fatal("her özet farklı tuz kullanmalı")
	}
}

func TestPgQuote(t *testing.T) {
	if pgIdent(`a"b`) != `"a""b"` || pgLit(`it's`) != `'it''s'` {
		t.Fatal("tırnaklama")
	}
	if pgOwner("alpha_x") != "nonepanel_o_alpha_x" {
		t.Fatal("sahip rolü")
	}
	if e := pgOwnName("alpha", "beta_x"); e == nil {
		t.Fatal("başka hesabın adı reddedilmeli")
	}
	if e := pgOwnName("alpha", "alpha_x"); e != nil {
		t.Fatal(e)
	}
	if e := pgOwnName("alpha", "alpha_X;drop"); e == nil {
		t.Fatal("geçersiz ad reddedilmeli")
	}
}

func TestPgBackupNames(t *testing.T) {
	u, d := dbEntryPaths("pg:alpha_app")
	if u != "meta/pg-roles.json" || d != "db/pg-alpha_app.dump" {
		t.Fatal(u, d)
	}
	u, d = dbEntryPaths("alpha_wp")
	if u != "meta/db-users.sql" || d != "db/alpha_wp.sql" {
		t.Fatal(u, d)
	}
	for in, want := range map[string]string{"pg-alpha_app.dump": "pg:alpha_app", "alpha_wp.sql": "alpha_wp", "nonepanel.sql": "", "x.txt": ""} {
		if got := dbNameFromEntry(in); got != want {
			t.Fatal(in, got)
		}
	}
	if !reScram.MatchString(scramHash("x")) || reScram.MatchString("md5abc") || reScram.MatchString(scramHash("x")+"'") {
		t.Fatal("SCRAM biçim denetimi")
	}
}
