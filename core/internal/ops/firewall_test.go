package ops

import (
	"strings"
	"testing"
	"time"
)

func TestParseNet(t *testing.T) {
	ok := map[string]string{"1.2.3.4": "1.2.3.4", "10.1.2.3/8": "10.0.0.0/8", "203.0.113.9/24": "203.0.113.0/24",
		"2001:db8::1": "2001:db8::1", "2001:db8:abcd::/48": "2001:db8:abcd::/48", " 198.51.100.7 ": "198.51.100.7", "::ffff:1.2.3.4": "1.2.3.4"}
	for in, want := range ok {
		p, err := parseNet(in)
		if err != nil || netString(p) != want {
			t.Errorf("%q → %v %v, beklenen %s", in, netString(p), err, want)
		}
	}
	for _, bad := range []string{"", "1.2.3", "1.2.3.4/7", "0.0.0.0/0", "::/0", "2001:db8::/31", "127.0.0.1", "0.0.0.0", "224.0.0.1", "fe80::1%eth0", "1.2.3.4; drop", "a.b.c.d"} {
		if _, err := parseNet(bad); err == nil {
			t.Errorf("%q kabul edilmemeliydi", bad)
		}
	}
}

func TestParsePort(t *testing.T) {
	for _, s := range []string{"80", "8000-8100", "65535", "1"} {
		if _, _, err := parsePort(s); err != nil {
			t.Errorf("%s: %v", s, err)
		}
	}
	for _, s := range []string{"0", "65536", "9000-8000", "1-2000", "80/tcp", "80,81", "-1", "x"} {
		if _, _, err := parsePort(s); err == nil {
			t.Errorf("%s kabul edilmemeliydi", s)
		}
	}
}

func TestRenderGuard(t *testing.T) {
	c := fwConfig{SSHRate: 10, Allow: []fwEntry{{Net: "192.0.2.10", Added: time.Now()}, {Net: "2001:db8::/48"}}, Block: []fwEntry{{Net: "203.0.113.0/24"}}}
	g := renderGuard(c, []int{22, 2222}, true)
	for _, want := range []string{"elements = { 192.0.2.10/32 }", "elements = { 2001:db8::/48 }", "elements = { 22, 2222 }", "elements = { 203.0.113.0/24 }", "ip saddr @block4 counter drop", "tcp dport 3306 ct state new update @db_rate4", "limit rate over 10/minute burst 10 packets", "iif \"lo\" accept"} {
		if !strings.Contains(g, want) {
			t.Errorf("guard'da yok: %s\n%s", want, g)
		}
	}
	c.SSHRate = 0
	if g := renderGuard(c, []int{22}, false); strings.Contains(g, "sshports") {
		t.Errorf("sınır kapalıyken SSH kuralı olmamalı")
	}
}

func TestRenderSSHConf(t *testing.T) {
	s := renderSSHConf([]int{22, 2222}, sshSettings{Port: 2222, RootLogin: "prohibit-password", PasswordAuth: false})
	for _, want := range []string{"Port 22\nPort 2222\n", "PermitRootLogin prohibit-password\n", "PasswordAuthentication no\n", "X11Forwarding no\n"} {
		if !strings.Contains(s, want) {
			t.Errorf("yok: %q", want)
		}
	}
}

func TestRichRule(t *testing.T) {
	r := richRule(fwPort{Port: "8080", Proto: "tcp", Source: "2001:db8::/48"})
	if !strings.Contains(r, `family="ipv6"`) {
		t.Error(r)
	}
}
