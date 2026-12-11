package audit

import (
	"strings"
	"testing"
)

func TestMask(t *testing.T) {
	in := `{"username":"volkan01","password":"gizli","db":{"DB_Password":"x","name":"site"},"list":[{"api_token":"t"}]}`
	out := string(Mask([]byte(in)))
	for _, leak := range []string{"gizli", `"x"`, `"t"`} {
		if strings.Contains(out, leak) {
			t.Fatalf("gizli değer sızdı (%s): %s", leak, out)
		}
	}
	if !strings.Contains(out, "volkan01") || !strings.Contains(out, "site") {
		t.Fatalf("normal değerler kaybolmamalı: %s", out)
	}
}
