package validate

import "testing"

func TestUsername(t *testing.T) {
	ok := []string{"volkan01", "abc", "a1234567890bcdef"}
	bad := []string{"", "ab", "1abc", "Volkan", "root", "admin", "systemdx", "abc-def", "abc;rm", "a12345678901234567", "../x"}
	for _, s := range ok {
		if err := Username(s); err != nil {
			t.Errorf("%q geçerli olmalıydı: %v", s, err)
		}
	}
	for _, s := range bad {
		if Username(s) == nil {
			t.Errorf("%q reddedilmeliydi", s)
		}
	}
}

func TestDomain(t *testing.T) {
	ok := []string{"ornek.com", "ornek.com.tr", "a.b.c.d.example.org", "xn--i-7ia.com", "sub-1.ornek.net", "x.xn--p1ai"}
	bad := []string{"", "localhost", "-a.com", "a-.com", "a..com", "Ornek.com", "a.c", "a.com.", "a b.com", "a.com;rm -rf", "*.a.com", "a/../b.com"}
	for _, s := range ok {
		if err := Domain(s); err != nil {
			t.Errorf("%q geçerli olmalıydı: %v", s, err)
		}
	}
	for _, s := range bad {
		if Domain(s) == nil {
			t.Errorf("%q reddedilmeliydi", s)
		}
	}
}

func TestPHPVersion(t *testing.T) {
	for _, s := range []string{"8.4", "7.4", "5.6"} {
		if PHPVersion(s) != nil {
			t.Errorf("%q geçerli olmalıydı", s)
		}
	}
	for _, s := range []string{"8", "8.10", "84", "8.4;id", "4.0", ""} {
		if PHPVersion(s) == nil {
			t.Errorf("%q reddedilmeliydi", s)
		}
	}
}
