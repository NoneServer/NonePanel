package ops

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestWelcomeTemplate(t *testing.T) {
	old := pageOverrideDir
	pageOverrideDir = t.TempDir()
	defer func() { pageOverrideDir = old }()

	d := welcomeFor("ornek.com")
	if !strings.Contains(d, "ornek.com") || !isWelcome([]byte(d)) || strings.Contains(d, welcomeVar) {
		t.Fatal("varsayılan karşılama sayfası hatalı")
	}
	_ = os.WriteFile(filepath.Join(pageOverrideDir, "welcome.html"), []byte("<p>{{alan_adi}} & yakında</p>"), 0o644)
	w := welcomeFor("a<b.com")
	if !strings.Contains(w, "a&lt;b.com & yakında") || !isWelcome([]byte(w)) {
		t.Fatalf("özel şablon: %q", w)
	}
	if pageCurrent("404") != pageDefault("404") {
		t.Fatal("değiştirilmemiş sayfa varsayılan olmalı")
	}
	_ = os.WriteFile(filepath.Join(pageOverrideDir, "404.html"), []byte("x"), 0o644)
	if pageCurrent("404") != "x" {
		t.Fatal("özel 404 okunmadı")
	}
	for _, n := range pageNames {
		if pageDefault(n) == "" {
			t.Fatalf("%s varsayılanı yok", n)
		}
	}
}
