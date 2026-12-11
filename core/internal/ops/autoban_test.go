package ops

import "testing"

func TestSSHFailRegex(t *testing.T) {
	cases := map[string][2]string{
		"1796985100.123456 node1 sshd-session[1]: Failed password for root from 203.0.113.9 port 39538 ssh2":                                   {"root", "203.0.113.9"},
		"1796985100.1 node1 sshd-session[1]: Failed password for invalid user kimseyok from 203.0.113.9 port 39548 ssh2":                       {"kimseyok", "203.0.113.9"},
		"1796985100.1 node1 sshd-session[1]: Invalid user admin from 2001:db8::5 port 22 ":                                                     {"admin", "2001:db8::5"},
		"1796985100.1 node1 sshd-session[1]: error: maximum authentication attempts exceeded for root from 198.51.100.4 port 5 ssh2 [preauth]": {"root", "198.51.100.4"},
	}
	for line, want := range cases {
		m := reSSHFail.FindStringSubmatch(line)
		if m == nil || m[1]+m[2]+m[3] != want[0] || m[4] != want[1] {
			t.Errorf("%q → %v", line, m)
		}
	}
	for _, line := range []string{
		"Accepted publickey for root from 192.0.2.1 port 1 ssh2",
		"Connection closed by authenticating user root 192.0.2.1 port 1 [preauth]",
		"pam_unix(sshd:auth): authentication failure; logname= uid=0 rhost=192.0.2.1 user=root",
	} {
		if reSSHFail.MatchString(line) {
			t.Errorf("sayılmamalıydı: %q", line)
		}
	}
}
