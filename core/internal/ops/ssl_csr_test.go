package ops

import (
	"crypto/x509"
	"encoding/pem"
	"testing"
)

func TestMakeCSR(t *testing.T) {
	k, c, e := makeCSR(csrParams{Country: "tr", State: "İstanbul", Org: "Örnek A.Ş."}, []string{"ornek.com", "www.ornek.com"})
	if e != nil {
		t.Fatal(e)
	}
	b, _ := pem.Decode(c)
	req, err := x509.ParseCertificateRequest(b.Bytes)
	if err != nil || req.CheckSignature() != nil {
		t.Fatal("CSR okunamadı", err)
	}
	if req.Subject.CommonName != "ornek.com" || len(req.DNSNames) != 2 || req.Subject.Country[0] != "TR" || req.Subject.Organization[0] != "Örnek A.Ş." {
		t.Fatalf("%+v", req.Subject)
	}
	if kb, _ := pem.Decode(k); kb == nil || kb.Type != "PRIVATE KEY" {
		t.Fatal("anahtar yok")
	}
	if _, _, e := makeCSR(csrParams{Country: "TUR"}, []string{"a.com"}); e == nil {
		t.Fatal("geçersiz ülke kabul edildi")
	}
	if _, _, e := makeCSR(csrParams{Org: "a\nb"}, []string{"a.com"}); e == nil {
		t.Fatal("satır sonu kabul edildi")
	}
}
