package ops

import (
	"strings"
	"testing"
	"time"
)

func TestVhostListenGrace(t *testing.T) {
	s := AccountState{IP: "203.0.113.8", DedicatedIP: true}
	if got := vhostListen(s, "443"); got != "    listen 203.0.113.8:443 ssl;\n" {
		t.Fatalf("özel IP: %q", got)
	}
	until := time.Now().Add(time.Hour)
	s.OldIPUntil = &until // eski adres paylaşımlı (ana IP): geçişte tüm adresler
	if got := vhostListen(s, "443"); !strings.Contains(got, "listen 203.0.113.8:443 ssl;") || !strings.Contains(got, "listen 443 ssl;") {
		t.Fatalf("paylaşımlıdan geçiş: %q", got)
	}
	s.OldIP, s.OldDedicated = "203.0.113.7", true // eski adres başka bir özel IP
	if got := vhostListen(s, "80"); got != "    listen 203.0.113.8:80;\n    listen 203.0.113.7:80;\n" {
		t.Fatalf("özelden geçiş: %q", got)
	}
	past := time.Now().Add(-time.Minute)
	s.OldIPUntil = &past
	if got := vhostListen(s, "80"); got != "    listen 203.0.113.8:80;\n" {
		t.Fatalf("süre bitti: %q", got)
	}
	s.DedicatedIP = false // paylaşımlıya dönüş: zaten tüm adresler
	if got := vhostListen(s, "80"); got != "    listen 80;\n    listen [::]:80;\n" {
		t.Fatalf("paylaşımlı: %q", got)
	}
}
