package ops

import (
	"strings"
	"testing"
)

func TestFqdnIn(t *testing.T) {
	ok := map[string]string{"@": "ornek.com.", "": "ornek.com.", "www": "www.ornek.com.", "WWW.ornek.com": "www.ornek.com.", "ornek.com.": "ornek.com.",
		"_dmarc": "_dmarc.ornek.com.", "*": "*.ornek.com.", "a.b": "a.b.ornek.com.", "selector1._domainkey": "selector1._domainkey.ornek.com."}
	for in, want := range ok {
		if got, err := fqdnIn(in, "ornek.com"); err != nil || got != want {
			t.Errorf("%q → %q %v, beklenen %q", in, got, err, want)
		}
	}
	for _, bad := range []string{"a..b", "-a", "a b", "a;b", "x.*", "a/b", strings.Repeat("a", 64)} {
		if _, err := fqdnIn(bad, "ornek.com"); err == nil {
			t.Errorf("%q kabul edilmemeliydi", bad)
		}
	}
}

func TestNormalizeContent(t *testing.T) {
	ok := []struct{ typ, in, want string }{
		{"A", "203.0.113.10", "203.0.113.10"},
		{"AAAA", "2001:DB8::1", "2001:db8::1"},
		{"CNAME", "@", "ornek.com."},
		{"CNAME", "cdn", "cdn.ornek.com."},
		{"CNAME", "ghs.googlehosted.com", "ghs.googlehosted.com."},
		{"MX", "10 mail", "10 mail.ornek.com."},
		{"MX", "1 smtp.google.com.", "1 smtp.google.com."},
		{"MX", "0 .", "0 ."},
		{"SRV", "10 5 5060 sip.ornek.com", "10 5 5060 sip.ornek.com."},
		{"TXT", `v=spf1 include:_spf.google.com ~all`, `"v=spf1 include:_spf.google.com ~all"`},
		{"TXT", `a"b\c`, `"a\"b\\c"`},
		{"CAA", "0 issue letsencrypt.org", `0 issue "letsencrypt.org"`},
		{"NS", "ns1.baska.com", "ns1.baska.com."},
	}
	for _, c := range ok {
		if got, err := normalizeContent(c.typ, c.in, "ornek.com"); err != nil || got != c.want {
			t.Errorf("%s %q → %q %v, beklenen %q", c.typ, c.in, got, err, c.want)
		}
	}
	bad := []struct{ typ, in string }{{"A", "2001:db8::1"}, {"A", "1.2.3"}, {"AAAA", "1.2.3.4"}, {"MX", "mail"}, {"MX", "70000 mail"},
		{"CNAME", "a b"}, {"SRV", "1 2 3"}, {"CAA", "0 hack x"}, {"TXT", ""}, {"TXT", "a\nb"}, {"X", "y"}}
	for _, c := range bad {
		if _, err := normalizeContent(c.typ, c.in, "ornek.com"); err == nil {
			t.Errorf("%s %q kabul edilmemeliydi", c.typ, c.in)
		}
	}
	long := strings.Repeat("k", 600)
	q, _ := normalizeContent("TXT", long, "ornek.com")
	if strings.Count(q, `"`) != 6 || unquoteTXT(q) != long {
		t.Errorf("uzun TXT bölünmedi: %d tırnak", strings.Count(q, `"`))
	}
}

func TestZoneRRSets(t *testing.T) {
	s := DNSSettings{DefaultTTL: 3600, Nameservers: []NameServer{{Name: "ns1.host.com"}, {Name: "ns2.host.com"}}, Template: defaultTemplate()}
	sets, err := zoneRRSets("ornek.com", "203.0.113.10", s)
	if err != nil {
		t.Fatal(err)
	}
	got := map[string]string{}
	for _, r := range sets {
		got[r.Name+" "+r.Type] = r.Records[0].Content
	}
	for k, v := range map[string]string{"ornek.com. A": "203.0.113.10", "www.ornek.com. CNAME": "ornek.com.", "ornek.com. MX": "10 mail.ornek.com.",
		"ornek.com. NS": "ns1.host.com.", "_dmarc.ornek.com. TXT": `"v=DMARC1; p=none"`} {
		if got[k] != v {
			t.Errorf("%s = %q, beklenen %q", k, got[k], v)
		}
	}
	if !strings.HasPrefix(got["ornek.com. SOA"], "ns1.host.com. hostmaster.ornek.com. ") {
		t.Errorf("SOA: %s", got["ornek.com. SOA"])
	}
}
