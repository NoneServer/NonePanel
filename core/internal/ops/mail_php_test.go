package ops

import "testing"

func TestPHPMailOwned(t *testing.T) {
	s := AccountState{Username: "u", Domain: "ornek.com"}
	if !phpMailOwned(s, "info@ornek.com") || !phpMailOwned(s, "x@WWW.ornek.com") || phpMailOwned(s, "a@baska.com") || phpMailOwned(s, "a@kotu-ornek.com") {
		t.Fatal("sahiplik denetimi hatalı")
	}
	if phpMailLimit(s) != phpMailDefault {
		t.Fatal("varsayılan sınır")
	}
	z := 0
	s.PHPMailHour = &z
	if phpMailLimit(s) != 0 {
		t.Fatal("kapalı")
	}
}
