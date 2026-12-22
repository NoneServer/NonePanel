package ops

import "testing"

func TestZoneRRSetsNameserverGlue(t *testing.T) {
	s := DNSSettings{Nameservers: []NameServer{{Name: "ns1.ornek.com", IP: "203.0.113.5"}, {Name: "ns2.baska.net", IP: "203.0.113.6"}}, DefaultTTL: 3600,
		Template: []TplRecord{{Name: "@", Type: "A", Content: "{ip}"}}}
	sets, err := zoneRRSets("ornek.com", "203.0.113.5", s)
	if err != nil {
		t.Fatal(err)
	}
	got := map[string]string{}
	for _, x := range sets {
		got[x.Name+"|"+x.Type] = x.Records[0].Content
	}
	if got["ns1.ornek.com.|A"] != "203.0.113.5" {
		t.Fatalf("ns1 A kaydı yok: %v", got)
	}
	if _, ok := got["ns2.baska.net.|A"]; ok {
		t.Fatalf("bölge dışı nameserver eklenmemeli")
	}
}
