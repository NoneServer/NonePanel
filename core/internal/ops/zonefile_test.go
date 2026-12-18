package ops

import (
	"strings"
	"testing"
)

func TestParseZone(t *testing.T) {
	z := `$TTL 14400
; CWP
ornek.com.	86400	IN	SOA	ns1.host.com.	admin.ornek.com.	(
						2026121801 ;Serial
						3600 )
ornek.com. 86400 IN NS ns1.host.com.
ornek.com. IN A 203.0.113.5
@ 3600 IN MX 10 mail
mail	IN	A	203.0.113.5
www	CNAME	ornek.com.
	IN	TXT	"v=spf1 ip4:203.0.113.5 a mx ~all"
_sip._tcp 300 IN SRV 10 5 5060 sip
default._domainkey 1h IN TXT ( "v=DKIM1; k=rsa; "
   "p=MIIB" )
blog.alt IN A 198.51.100.7
`
	rr := parseZone(z, "ornek.com")
	got := map[string]string{}
	for _, r := range rr {
		got[r.Name+" "+r.Type] = strings.Join(r.Values, "|")
	}
	want := map[string]string{
		"ornek.com. MX":                     "10 mail.ornek.com.",
		"www.ornek.com. CNAME":              "ornek.com.",
		"www.ornek.com. TXT":                `"v=spf1 ip4:203.0.113.5 a mx ~all"`,
		"_sip._tcp.ornek.com. SRV":          "10 5 5060 sip.ornek.com.",
		"default._domainkey.ornek.com. TXT": `"v=DKIM1; k=rsa; " "p=MIIB"`,
		"blog.alt.ornek.com. A":             "198.51.100.7",
		"mail.ornek.com. A":                 "203.0.113.5",
	}
	for k, v := range want {
		if got[k] != v {
			t.Errorf("%s = %q, beklenen %q (hepsi: %v)", k, got[k], v, got)
		}
	}
	for _, r := range rr {
		if r.Name == "default._domainkey.ornek.com." && r.TTL != 3600 {
			t.Errorf("TTL 1h = %d", r.TTL)
		}
		if r.Type == "A" && r.Name == "mail.ornek.com." && r.TTL != 14400 {
			t.Errorf("varsayılan TTL = %d", r.TTL)
		}
	}
}

func TestMigSQLFilter(t *testing.T) {
	in := "USE `baska`;\nCREATE DATABASE x;\n/*!50013 DEFINER=`root`@`localhost` SQL SECURITY DEFINER */\nCREATE DEFINER = 'root'@'%' TRIGGER t\nINSERT INTO a VALUES ('DEFINER=`x`@`y`');\n"
	b := new(strings.Builder)
	buf := make([]byte, 1024)
	r := migSQLFilter(strings.NewReader(in), "ali_wp")
	for {
		n, err := r.Read(buf)
		b.Write(buf[:n])
		if err != nil {
			break
		}
	}
	out := b.String()
	if strings.Contains(out, "USE `baska`") || strings.Contains(out, "CREATE DATABASE") {
		t.Errorf("USE/CREATE DATABASE kaldı: %s", out)
	}
	if strings.Contains(out, "root") {
		t.Errorf("root DEFINER kaldı: %s", out)
	}
	if !strings.Contains(out, "DEFINER=`x`@`y`") {
		t.Errorf("INSERT verisi değişti: %s", out)
	}
	if strings.Count(out, "DEFINER=`ali_wp`@`localhost`") != 2 {
		t.Errorf("DEFINER çevrilmedi: %s", out)
	}
}

func TestCronRest(t *testing.T) {
	if g := cronRest("*/5 * * * * php /home/a/x.php >/dev/null 2>&1", 5); g != "php /home/a/x.php >/dev/null 2>&1" {
		t.Errorf("%q", g)
	}
	if g := cronRest("@daily  cd /x && ./y", 1); g != "cd /x && ./y" {
		t.Errorf("%q", g)
	}
}

func TestMigBuildArchive(t *testing.T) {
	s := &MigSession{Path: "/backup/ali.tar.gz"}
	e := func(m string, dir bool) migEntry { return migEntry{File: s.Path, Member: m, Dir: dir} }
	ents := []migEntry{e("home/ali", true), e("home/ali/public_html", true), e("home/ali/public_html/index.php", false),
		e("home/ali/public_html/eski.com", true), e("home/ali/ikinci.net", true), e("home/ali/ikinci.net/public_html", true),
		e("mysql/ali_wp.sql.gz", false), e("ali/homedir/x", false), e("dns/ornek.com.db", false), e("cron/ali", false)}
	ents[len(ents)-1].Size = 10
	a := migBuildArchive(s, ents)
	if len(a) != 1 || a[0].Username != "ali" || a[0].Home.Member != "home/ali" || a[0].Strip != 2 {
		t.Fatalf("%+v", a)
	}
	if a[0].Domain != "ornek.com" || len(a[0].DBs) != 1 || a[0].DBs[0].Name != "ali_wp" || a[0].CronSrc == nil {
		t.Fatalf("%+v", a[0])
	}
	names := map[string]string{}
	for _, d := range a[0].Domains {
		names[d.Name] = d.DocRoot
	}
	if names["eski.com"] != "public_html/eski.com" || names["ikinci.net"] != "ikinci.net/public_html" {
		t.Fatalf("alan adları: %v", names)
	}
}
