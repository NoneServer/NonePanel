package ops

import "testing"

func TestSvcFailure(t *testing.T) {
	cases := []struct {
		line, src, ip, user string
		n                   int
	}{
		{"1797684000.1 node1 dovecot[2907]: pop3-login: Disconnected: Connection closed (auth failed, 1 attempts in 7 secs): user=<yok@alpha.test>, method=PLAIN, rip=192.168.2.2, lip=192.168.2.70, TLS: Connection closed, session=<x>", "mail", "192.168.2.2", "yok@alpha.test", 1},
		{"1797684000.1 node1 dovecot[2907]: imap-login: Disconnected (auth failed, 3 attempts in 12 secs): user=<a@b.c>, method=PLAIN, rip=2001:db8::5, lip=::1, TLS, session=<x>", "mail", "2001:db8::5", "a@b.c", 3},
		{"1797684000.1 node1 postfix/smtps/smtpd[19095]: warning: unknown[192.168.2.2]: SASL PLAIN authentication failed: (reason unavailable), sasl_username=yok@alpha.test", "mail", "192.168.2.2", "yok@alpha.test", 1},
		{"1797684000.1 node1 postfix/submission/smtpd[1]: warning: unknown[198.51.100.7]: SASL LOGIN authentication failed: UGFzc3dvcmQ6", "mail", "198.51.100.7", "", 1},
		{"1797684000.1 node1 pure-ftpd[19364]: (?@192.168.2.2) [WARNING] Authentication failed for user [alpha]", "ftp", "192.168.2.2", "alpha", 1},
		{"1797684000.1 node1 roundcube[5]: <de88135d> IMAP Error: Login failed for info@alpha.test against localhost from 203.0.113.9. AUTHENTICATE PLAIN: Authentication failed. in /usr/share/roundcubemail/program/lib/Roundcube/rcube_imap.php on line 211", "webmail", "203.0.113.9", "info@alpha.test", 1},
		{"1797684000.1 node1 dovecot[1]: imap-login: Login: user=<a@b.c>, method=PLAIN, rip=192.0.2.1", "", "", "", 0},
	}
	for _, c := range cases {
		src, ip, user, n := svcFailure(c.line)
		if src != c.src || ip != c.ip || user != c.user || n != c.n {
			t.Errorf("%q → %s %s %s %d", c.line[:60], src, ip, user, n)
		}
	}
}
