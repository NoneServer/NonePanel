package audit

import (
	"encoding/json"
	"strings"
	"testing"
)

func TestMask(t *testing.T) {
	in := `{"username":"ahmet01","password":"gizli","db":{"DB_Password":"x","name":"site"},"list":[{"api_token":"t"}]}`
	out := string(Mask([]byte(in)))
	for _, leak := range []string{"gizli", `"x"`, `"t"`} {
		if strings.Contains(out, leak) {
			t.Fatalf("gizli değer sızdı (%s): %s", leak, out)
		}
	}
	if !strings.Contains(out, "ahmet01") || !strings.Contains(out, "site") {
		t.Fatalf("normal değerler kaybolmamalı: %s", out)
	}
}

func TestMaskComponentKeyAndPass(t *testing.T) {
	got := string(Mask(json.RawMessage(`{"key":"mail","admin_pass":"Gizli123456x","api":{"key":"AIzaSyD-uzunGizliAnahtar_123"}}`)))
	if !strings.Contains(got, `"key":"mail"`) || strings.Contains(got, "Gizli123456x") || strings.Contains(got, "AIzaSy") {
		t.Fatalf("maskeleme yanlış: %s", got)
	}
}
