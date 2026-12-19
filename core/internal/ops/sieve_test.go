package ops

import (
	"strings"
	"testing"
)

func TestSieveScript(t *testing.T) {
	b := &MailBox{Allow: []string{"patron@ornek.com", "@iyi.com"}, Block: []string{"@spam.com"}, SpamAction: "delete",
		AutoReply: &MailAutoReply{Enabled: true, Subject: `Tatil "yaz"`, Body: "Merhaba\nDönünce yazarım \\ teşekkürler", From: "2026-12-20", Days: 3}}
	s := sieveScript("info@alpha.test", b)
	for _, want := range []string{
		`if address :is :domain "from" ["spam.com"] {`,
		`anyof (address :is :all "from" ["patron@ornek.com"], address :is :domain "from" ["iyi.com"])`,
		"discard;\n  stop;",
		`currentdate :value "ge" "date" "2026-12-20"`,
		`:subject "Tatil \"yaz\""`,
		`"Merhaba` + "\n" + `Dönünce yazarım \\ teşekkürler"`,
		`:days 3`,
	} {
		if !strings.Contains(s, want) {
			t.Errorf("betikte yok: %q\n%s", want, s)
		}
	}
	if d := sieveScript("a@b.co", &MailBox{}); !strings.Contains(d, `fileinto :create "Junk"`) || strings.Contains(d, "vacation ") {
		t.Errorf("varsayılan betik: %s", d)
	}
	if l, e := cleanSenderList([]string{" Ali@Ornek.com ", "ornek.org", "@x.com", "ornek.org"}); e != nil || len(l) != 3 || l[1] != "@ornek.org" {
		t.Errorf("liste: %v %v", l, e)
	}
	if _, e := cleanSenderList([]string{"bozuk adres"}); e == nil {
		t.Error("bozuk adres kabul edildi")
	}
}
