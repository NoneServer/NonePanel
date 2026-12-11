package ops

import (
	"net/netip"
	"strings"
	"testing"
)

func TestMergeRanges(t *testing.T) {
	a := netip.MustParseAddr
	r := mergeRanges([]geoRange{
		{a("1.0.1.0"), a("1.0.3.255")},
		{a("1.0.0.0"), a("1.0.0.255")}, // bitişik → birleşir
		{a("1.0.2.0"), a("1.0.2.10")},  // içinde
		{a("2.0.0.0"), a("2.0.0.0")},   // ayrı
		{a("255.255.255.0"), a("255.255.255.255")},
		{a("255.255.255.255"), a("255.255.255.255")},
	})
	if len(r) != 3 || r[0].lo != a("1.0.0.0") || r[0].hi != a("1.0.3.255") || r[1].lo != a("2.0.0.0") || r[2].hi != a("255.255.255.255") {
		t.Fatalf("birleştirme yanlış: %v", r)
	}
}

func TestRenderGeo(t *testing.T) {
	a := netip.MustParseAddr
	v4 := []geoRange{{a("1.0.0.0"), a("1.0.0.255")}, {a("5.5.5.5"), a("5.5.5.5")}}
	v6 := []geoRange{{a("2001:db8::"), a("2001:db8::ffff")}}
	off := renderGeo(GeoSettings{Mode: "off"}, nil, nil, nil, nil, nil)
	if strings.Contains(off, "table inet nonepanel_geo {") {
		t.Fatal("kapalıyken tablo olmamalı")
	}
	s := renderGeo(GeoSettings{Mode: "allow", Scope: "admin", Countries: []string{"TR"}}, v4, v6, []int{22, 4643}, []string{"173.245.48.0/20"}, nil)
	for _, w := range []string{"ip saddr != @geo4 meta l4proto { tcp, udp } th dport @ports counter drop", "elements = { 22, 4643 }",
		"meta mark & " + geoAllowMark, "add element inet nonepanel_geo geo4 { 1.0.0.0-1.0.0.255, 5.5.5.5 }", "2001:db8::-2001:db8::ffff", "ct state established,related accept", "ip saddr { 173.245.48.0/20 } tcp dport { 80, 443 } accept"} {
		if !strings.Contains(s, w) {
			t.Fatalf("eksik: %q\n%s", w, s)
		}
	}
	d := renderGeo(GeoSettings{Mode: "deny", Scope: "all", Countries: []string{"CN"}}, v4, nil, nil, nil, nil)
	if !strings.Contains(d, "ip saddr @geo4 counter drop") || strings.Contains(d, "@ports") {
		t.Fatalf("deny/all yanlış:\n%s", d)
	}
}
