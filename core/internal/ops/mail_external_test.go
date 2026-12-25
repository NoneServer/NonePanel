package ops

import "testing"

func TestSPFWith(t *testing.T) {
	cases := []struct{ in, add, rm, want string }{
		{"v=spf1 a mx ~all", "include:_spf.google.com", "", "v=spf1 a mx include:_spf.google.com ~all"},
		{"v=spf1 a mx include:_spf.google.com ~all", "include:_spf.google.com", "", "v=spf1 a mx include:_spf.google.com ~all"},
		{"v=spf1 a mx include:_spf.google.com ~all", "include:spf.protection.outlook.com", "include:_spf.google.com", "v=spf1 a mx include:spf.protection.outlook.com ~all"},
		{"v=spf1 a mx include:_spf.google.com ~all", "", "include:_spf.google.com", "v=spf1 a mx ~all"},
		{"", "include:x.example", "", "v=spf1 a mx include:x.example ~all"},
		{"v=spf1 ip4:203.0.113.7 -all", "include:x.example", "", "v=spf1 ip4:203.0.113.7 include:x.example -all"},
	}
	for _, c := range cases {
		if got := spfWith(c.in, c.add, c.rm); got != c.want {
			t.Errorf("spfWith(%q,%q,%q) = %q, istenen %q", c.in, c.add, c.rm, got, c.want)
		}
	}
	for _, l := range []string{"1 smtp.google.com", "0 ornek-com.mail.protection.outlook.com.", "10 mx.yandex.net"} {
		if !reMXLine.MatchString(l) {
			t.Errorf("geçerli MX reddedildi: %s", l)
		}
	}
	for _, l := range []string{"smtp.google.com", "10 mx", "10 -bad.com", "999999 a.com"} {
		if reMXLine.MatchString(l) {
			t.Errorf("geçersiz MX kabul edildi: %s", l)
		}
	}
}
