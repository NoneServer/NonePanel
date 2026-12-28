package ops

// E-posta bileşeni (karar #124): Postfix (SMTP), Dovecot (IMAP/POP3/LMTP/ManageSieve, kota), Rspamd (spam, DKIM),
// Valkey (yalnızca Rspamd için, yalnızca unix soketi), Roundcube (webmail, mail.<alan adı>).
// Kutular sanal kullanıcıdır ama dosyaları hesabın kendi kimliğiyle /home/<hesap>/mail/<alan>/<kutu> altında durur:
// hesabın disk kotasından düşer, yedeğe girer; başka hesap ve siteler (SELinux mail_home_rw_t) okuyamaz.

import (
	"context"
	"crypto/rand"
	"encoding/hex"
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

const (
	mailEtc      = "/etc/nonepanel/mail"
	mailPfDir    = "/etc/postfix/np"
	mailDoveUser = "/etc/dovecot/np-users"
	mailDoveSNI  = "/etc/dovecot/np-sni.conf"
	mailCertDir  = "/etc/pki/nonepanel/mail" // cert_t: postfix, dovecot ve nginx okuyabilir
	mailDKIMDir  = "/var/lib/rspamd/dkim"
	mailWebConf  = "/etc/nginx/conf.d/nonepanel-webmail.conf"
	mailPolicy   = "/var/spool/postfix/private/nonepanel-policy"
	mailRCConf   = "/etc/roundcubemail/config.inc.php"
	mailFpmConf  = "/etc/opt/remi/php84/php-fpm.d/nonepanel-webmail.conf"
	mailFpmSock  = "/run/nonepanel-fpm/webmail.sock"
	// installer/steps/40-accounts.sh de aynı dosyayı yazar
	fpmTmpfiles     = "/etc/tmpfiles.d/nonepanel-fpm.conf"
	fpmTmpfilesLine = "d /run/nonepanel-fpm 0755 root root -\n"
	mailSelector    = "np"
)

func mailInstalled() bool {
	_, e1 := os.Stat("/usr/sbin/postfix")
	_, e2 := os.Stat("/usr/sbin/dovecot")
	_, e3 := os.Stat(filepath.Join(mailEtc, "installed"))
	return e1 == nil && e2 == nil && e3 == nil
}

func sh(ctx context.Context, name string, a ...string) error {
	cmd := exec.CommandContext(ctx, name, a...)
	cmd.Stdout, cmd.Stderr = os.Stdout, os.Stderr
	return cmd.Run()
}

func mailSetup(ctx context.Context) error {
	// Rspamd: resmi depo (AlmaLinux/EPEL'de yok)
	repo := "[rspamd]\nname=Rspamd stable repository\nbaseurl=https://rspamd.com/rpm-stable/centos-10/$basearch\nenabled=1\ngpgcheck=1\nrepo_gpgcheck=1\ngpgkey=https://rspamd.com/rpm/rspamd.asc\n"
	if err := writeFileAtomic("/etc/yum.repos.d/rspamd.repo", []byte(repo), 0o644); err != nil {
		return err
	}
	if err := sh(ctx, "/usr/bin/dnf", "-y", "-q", "install", "rspamd", "cyrus-sasl-plain"); err != nil { // cyrus-sasl-plain: dış SMTP (#156)
		return fmt.Errorf("rspamd kurulamadı: %v", err)
	}
	for _, d := range []string{mailEtc, mailPfDir, mailCertDir, mailDKIMDir} {
		if err := os.MkdirAll(d, 0o750); err != nil {
			return err
		}
	}
	_ = os.Chmod(mailEtc, 0o700)
	_ = os.Chmod(mailPfDir, 0o755)
	_ = os.Chmod(mailCertDir, 0o755)
	_ = sh(ctx, "/usr/bin/chown", "_rspamd:_rspamd", mailDKIMDir)
	_ = os.Chmod(mailDKIMDir, 0o750)

	// paket yapılandırmaları: dağıtımın örnek web yapılandırmaları devre dışı (yalnızca mail.<alan adı> sunar)
	for _, f := range []string{"/etc/nginx/default.d/roundcubemail.conf", "/etc/httpd/conf.d/roundcubemail.conf"} {
		if _, err := os.Stat(f); err == nil {
			_ = os.WriteFile(f, []byte("# NonePanel: webmail yalnızca mail.<alan adı> üzerinden (/etc/nginx/conf.d/nonepanel-webmail.conf)\n"), 0o644)
		}
	}

	if err := mailWriteValkey(); err != nil {
		return err
	}
	if err := mailWriteRspamd(); err != nil {
		return err
	}
	if err := mailWritePostfix(ctx); err != nil {
		return err
	}
	if err := mailWriteDovecot(); err != nil {
		return err
	}
	if err := mailWriteRoundcube(ctx); err != nil {
		return err
	}
	// SELinux: kutular mail_home_rw_t (Dovecot yazar, siteler/PHP okuyamaz)
	_ = sh(ctx, "/usr/sbin/semanage", "fcontext", "-a", "-t", "mail_home_rw_t", `/home/[^/]+/mail(/.*)?`)
	_ = sh(ctx, "/usr/sbin/setsebool", "-P", "httpd_can_sendmail", "on")
	// güvenlik duvarı: SMTP 25/465/587, IMAP 143/993, POP3 110/995
	for _, svc := range []string{"smtp", "smtps", "smtp-submission", "imap", "imaps", "pop3", "pop3s"} {
		_ = sh(ctx, "/usr/bin/firewall-cmd", "--permanent", "--add-service="+svc)
		_ = sh(ctx, "/usr/bin/firewall-cmd", "--add-service="+svc)
	}
	if err := writeFileAtomic(filepath.Join(mailEtc, "installed"), []byte(time.Now().UTC().Format(time.RFC3339)+"\n"), 0o600); err != nil {
		return err
	}
	if e := mailSync(ctx); e != nil {
		return e
	}
	for _, u := range []string{"valkey", "rspamd", "dovecot", "postfix", "php84-php-fpm"} {
		_ = sh(ctx, "/usr/bin/systemctl", "enable", u+".service")
		_ = sh(ctx, "/usr/bin/systemctl", "restart", u+".service")
	}
	_ = sh(ctx, "/usr/bin/systemctl", "reload", "nginx.service")
	return nil
}

func mailTeardown(ctx context.Context) error {
	for _, u := range []string{"postfix", "dovecot", "rspamd", "valkey"} {
		_ = sh(ctx, "/usr/bin/systemctl", "disable", "--now", u+".service")
	}
	for _, svc := range []string{"smtp", "smtps", "smtp-submission", "imap", "imaps", "pop3", "pop3s"} {
		_ = sh(ctx, "/usr/bin/firewall-cmd", "--permanent", "--remove-service="+svc)
		_ = sh(ctx, "/usr/bin/firewall-cmd", "--remove-service="+svc)
	}
	_ = os.Remove(mailWebConf)
	_ = os.Remove(mailFpmConf)
	_ = os.Remove(filepath.Join(mailEtc, "installed"))
	_ = sh(ctx, "/usr/bin/systemctl", "reload", "nginx.service")
	_ = sh(ctx, "/usr/bin/systemctl", "reload", "php84-php-fpm.service")
	return nil // kutular ve kayıtlar yerinde kalır (yeniden kurulunca geri gelir)
}

func mailWriteValkey() error {
	// yalnızca unix soketi (TCP yok): hesaplar bağlanamaz
	conf := `# NonePanel: yalnızca Rspamd için (karar #124)
bind 127.0.0.1 -::1
port 0
unixsocket /run/valkey/valkey.sock
unixsocketperm 770
protected-mode yes
daemonize no
supervised systemd
dir /var/lib/valkey
maxmemory 256mb
maxmemory-policy volatile-lru
save 3600 1
`
	if err := writeFileAtomic("/etc/valkey/valkey.conf", []byte(conf), 0o640); err != nil {
		return err
	}
	_ = exec.Command("/usr/bin/chown", "root:valkey", "/etc/valkey/valkey.conf").Run()
	_ = exec.Command("/usr/sbin/usermod", "-aG", "valkey", "_rspamd").Run()
	return nil
}

func mailWriteRspamd() error {
	files := map[string]string{
		"local.d/redis.conf":            "servers = \"/run/valkey/valkey.sock\";\n",
		"local.d/worker-proxy.inc":      "bind_socket = \"127.0.0.1:11332\";\nmilter = yes;\ntimeout = 120s;\nupstream \"local\" {\n  default = yes;\n  self_scan = yes;\n}\n",
		"local.d/worker-normal.inc":     "enabled = false;\n",
		"local.d/worker-controller.inc": "bind_socket = \"/run/rspamd/controller.sock mode=0600\";\n",
		"local.d/actions.conf":          "reject = 15;\nadd_header = 6;\ngreylist = null;\n",
		"local.d/greylist.conf":         "enabled = false;\n",
		"local.d/milter_headers.conf":   "use = [\"x-spamd-bar\", \"x-spam-level\", \"authentication-results\"];\nextended_spam_headers = true;\n",
		"local.d/dkim_signing.conf": "enabled = true;\npath = \"" + mailDKIMDir + "/$domain.$selector.key\";\nselector = \"" + mailSelector + "\";\n" +
			"allow_username_mismatch = true;\nsign_authenticated = true;\nsign_local = true;\nuse_domain = \"header\";\nuse_esld = false;\nallow_hdrfrom_mismatch = false;\n",
		"local.d/arc.conf":      "enabled = false;\n",
		"local.d/phishing.conf": "openphish_enabled = false;\n",
	}
	if _, err := os.Stat("/run/clamd.scan/clamd.sock"); err == nil {
		files["local.d/antivirus.conf"] = "clamav {\n  action = \"reject\";\n  scan_mime_parts = true;\n  type = \"clamav\";\n  servers = \"/run/clamd.scan/clamd.sock\";\n  symbol = \"CLAM_VIRUS\";\n}\n"
	}
	for f, c := range files {
		if err := writeFileAtomic(filepath.Join("/etc/rspamd", f), []byte("# NonePanel (karar #124)\n"+c), 0o644); err != nil {
			return err
		}
	}
	return nil
}

func mailWritePostfix(ctx context.Context) error {
	host, _ := os.Hostname()
	pc := func(kv ...string) error {
		return sh(ctx, "/usr/sbin/postconf", append([]string{"-e"}, kv...)...)
	}
	for _, f := range []string{"domains", "mailboxes", "aliases", "senders", "sni"} {
		p := filepath.Join(mailPfDir, f)
		if _, err := os.Stat(p); os.IsNotExist(err) {
			_ = os.WriteFile(p, nil, 0o600)
		}
	}
	for _, f := range []string{relaySASL, relaySenders} { // dış SMTP haritaları (#156): master.cf'teki taşıma bunları açar
		if _, err := os.Stat(f + ".lmdb"); os.IsNotExist(err) {
			_ = os.WriteFile(f, nil, 0o600)
			_ = sh(ctx, "/usr/sbin/postmap", "lmdb:"+f)
			_ = os.Chmod(f+".lmdb", 0o600)
		}
	}
	if err := pc(
		"myhostname = "+host,
		"mydestination = localhost.$mydomain, localhost",
		"inet_interfaces = all",
		"inet_protocols = all",
		"mynetworks_style = host",
		// yalnızca sunucunun kendi süreçleri kimliksiz gönderebilir; hesaplar yerel 25'e zaten bağlanamaz (S1)
		"mynetworks = 127.0.0.0/8 [::1]/128",
		"smtpd_etrn_restrictions = reject",
		"smtpd_banner = $myhostname ESMTP",
		"biff = no",
		"disable_vrfy_command = yes",
		"smtpd_helo_required = yes",
		"message_size_limit = 52428800",
		"mailbox_size_limit = 0",
		"recipient_delimiter = +",
		"virtual_mailbox_domains = lmdb:"+mailPfDir+"/domains",
		"virtual_mailbox_maps = lmdb:"+mailPfDir+"/mailboxes",
		"virtual_alias_maps = lmdb:"+mailPfDir+"/aliases",
		"virtual_transport = lmtp:unix:private/dovecot-lmtp",
		"smtpd_sender_login_maps = lmdb:"+mailPfDir+"/senders",
		"smtpd_sasl_type = dovecot",
		"smtpd_sasl_path = private/auth",
		"smtpd_sasl_auth_enable = no",
		"smtpd_tls_cert_file = "+mailCertDir+"/default/fullchain.pem",
		"smtpd_tls_key_file = "+mailCertDir+"/default/privkey.pem",
		"smtpd_tls_security_level = may",
		"smtpd_tls_mandatory_protocols = >=TLSv1.2",
		"smtpd_tls_protocols = >=TLSv1.2",
		"smtpd_tls_loglevel = 1",
		"smtp_tls_security_level = may",
		"smtp_tls_loglevel = 1",
		"tls_server_sni_maps = lmdb:"+mailPfDir+"/sni",
		"smtpd_relay_restrictions = permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination",
		"smtpd_recipient_restrictions = permit_mynetworks, permit_sasl_authenticated, reject_unauth_destination, reject_unknown_recipient_domain",
		"smtpd_helo_restrictions = permit_mynetworks, permit_sasl_authenticated, reject_invalid_helo_hostname, reject_non_fqdn_helo_hostname",
		"smtpd_sender_restrictions = permit_mynetworks, reject_non_fqdn_sender, reject_unknown_sender_domain",
		"smtpd_milters = inet:127.0.0.1:11332",
		"non_smtpd_milters = inet:127.0.0.1:11332",
		"milter_default_action = accept",
		"milter_protocol = 6",
		"np_submission_sender = reject_sender_login_mismatch, permit_sasl_authenticated, reject",
		"np_submission_eod = check_policy_service unix:private/nonepanel-policy",
	); err != nil {
		return err
	}
	// gönderim portları: 587 (STARTTLS zorunlu) ve 465 (TLS); yalnızca kimlik doğrulamış kutular, kendi adreslerinden
	sub := []string{"-o", "syslog_name=postfix/%s", "-o", "smtpd_sasl_auth_enable=yes", "-o", "smtpd_tls_auth_only=yes",
		"-o", "smtpd_client_restrictions=permit_sasl_authenticated,reject", "-o", "smtpd_sender_restrictions=$np_submission_sender",
		"-o", "smtpd_recipient_restrictions=permit_sasl_authenticated,reject", "-o", "smtpd_relay_restrictions=permit_sasl_authenticated,reject",
		"-o", "smtpd_end_of_data_restrictions=$np_submission_eod", "-o", "milter_macro_daemon_name=ORIGINATING"}
	master := func(name, extra string) string {
		s := name + " inet n - n - - smtpd"
		s += "\n  " + extra
		for i := 0; i < len(sub); i += 2 {
			s += "\n  " + sub[i] + " " + strings.ReplaceAll(sub[i+1], "%s", strings.Fields(name)[0])
		}
		return s
	}
	b, err := os.ReadFile("/etc/postfix/master.cf")
	if err != nil {
		return err
	}
	mc := string(b)
	if i := strings.Index(mc, "\n# --- NonePanel"); i >= 0 {
		mc = mc[:i+1]
	}
	// dış SMTP taşımaları (#156): kimlik doğrulama ve sertifika denetimi yalnızca bunlarda; kullanılmadıkça etkisiz
	relay := func(name string, extra ...string) string {
		s := name + " unix - - n - - smtp\n  -o syslog_name=postfix/" + name +
			"\n  -o smtp_sasl_auth_enable=yes\n  -o smtp_sasl_password_maps=lmdb:" + relaySASL +
			"\n  -o smtp_sasl_security_options=noanonymous\n  -o smtp_sasl_tls_security_options=noanonymous" +
			"\n  -o smtp_tls_security_level=secure\n  -o smtp_tls_CAfile=/etc/pki/tls/certs/ca-bundle.crt\n  -o smtp_tls_secure_cert_match=nexthop"
		for _, e := range extra {
			s += "\n  " + e
		}
		return s
	}
	mc = strings.TrimRight(mc, "\n") + "\n# --- NonePanel (karar #124): gönderim portları — bu satırdan sonrası üretilir\n" +
		master("submission", "-o smtpd_tls_security_level=encrypt") + "\n" +
		master("smtps", "-o smtpd_tls_wrappermode=yes") + "\n" +
		relay("nprelay") + "\n" + relay("nprelays", "-o smtp_tls_wrappermode=yes") + "\n"
	return writeFileAtomic("/etc/postfix/master.cf", []byte(mc), 0o644)
}

func mailWriteDovecot() error {
	conf := `# NonePanel (karar #124) — bu dosya NoneCore tarafından üretilir
protocols = imap pop3 lmtp sieve
listen = *, ::
log_path = syslog
mail_location = maildir:~/Maildir
first_valid_uid = 1000
mail_access_groups =
auth_mechanisms = plain login
disable_plaintext_auth = yes
auth_cache_size = 1M
auth_cache_ttl = 5 mins
auth_failure_delay = 3 secs
login_trusted_networks =
ssl = required
ssl_cert = <` + mailCertDir + `/default/fullchain.pem
ssl_key = <` + mailCertDir + `/default/privkey.pem
ssl_min_protocol = TLSv1.2
ssl_prefer_server_ciphers = yes

passdb {
  driver = passwd-file
  args = scheme=SHA512-CRYPT username_format=%Lu ` + mailDoveUser + `
}
# panelden tek tıkla webmail girişi: kutuya özel geçici oturum parolaları (karar #125)
passdb {
  driver = passwd-file
  args = scheme=PLAIN username_format=%Lu ` + mailSSO + `
}
userdb {
  driver = passwd-file
  args = username_format=%Lu ` + mailDoveUser + `
}

namespace inbox {
  inbox = yes
  separator = /
  mailbox Drafts {
    special_use = \Drafts
    auto = subscribe
  }
  mailbox Junk {
    special_use = \Junk
    auto = subscribe
    autoexpunge = 30d
  }
  mailbox Trash {
    special_use = \Trash
    auto = subscribe
  }
  mailbox Sent {
    special_use = \Sent
    auto = subscribe
  }
  mailbox Archive {
    special_use = \Archive
    auto = create
  }
}

mail_plugins = $mail_plugins quota
protocol imap {
  mail_plugins = $mail_plugins imap_quota
  mail_max_userip_connections = 20
}
protocol pop3 {
  pop3_uidl_format = %08Xu%08Xv
}
protocol lmtp {
  mail_plugins = $mail_plugins sieve
  postmaster_address = postmaster@%d
}
plugin {
  quota = count:Kota
  quota_vsizes = yes
  quota_rule = *:storage=0
  quota_grace = 5%%
  sieve = file:~/sieve;active=~/.dovecot.sieve
  # kutu başına NonePanel betiği: izin/engel listeleri, spam işlemi, otomatik yanıt (karar #129)
  sieve_before = ~/.np.sieve
  sieve_max_redirects = 4
}

service imap-login {
  inet_listener imap {
    port = 143
  }
  inet_listener imaps {
    port = 993
    ssl = yes
  }
}
service pop3-login {
  inet_listener pop3 {
    port = 110
  }
  inet_listener pop3s {
    port = 995
    ssl = yes
  }
}
service managesieve-login {
  inet_listener sieve {
    address = 127.0.0.1
    port = 4190
  }
}
service lmtp {
  unix_listener /var/spool/postfix/private/dovecot-lmtp {
    mode = 0600
    user = postfix
    group = postfix
  }
}
service auth {
  unix_listener /var/spool/postfix/private/auth {
    mode = 0660
    user = postfix
    group = postfix
  }
}
!include_try ` + mailDoveSNI + `
`
	if err := writeFileAtomic("/etc/dovecot/dovecot.conf", []byte(conf), 0o644); err != nil {
		return err
	}
	_ = os.Chmod("/etc/dovecot/dovecot.conf", 0o644)
	if err := os.MkdirAll("/etc/dovecot/sieve", 0o755); err != nil {
		return err
	}
	spam := "require [\"fileinto\", \"mailbox\"];\nif anyof (header :contains \"X-Spam\" \"Yes\", header :contains \"X-Spam-Flag\" \"YES\") {\n  fileinto :create \"Junk\";\n  stop;\n}\n"
	if err := writeFileAtomic("/etc/dovecot/sieve/spam.sieve", []byte(spam), 0o644); err != nil {
		return err
	}
	_ = exec.Command("/usr/bin/sievec", "/etc/dovecot/sieve/spam.sieve").Run()
	if _, err := os.Stat(mailDoveUser); os.IsNotExist(err) {
		_ = os.WriteFile(mailDoveUser, nil, 0o640)
	}
	_ = exec.Command("/usr/bin/chown", "root:dovecot", mailDoveUser).Run()
	if _, err := os.Stat(mailSSO); os.IsNotExist(err) {
		_ = os.WriteFile(mailSSO, nil, 0o640)
		_ = exec.Command("/usr/bin/chown", "root:dovecot", mailSSO).Run()
	}
	if _, err := os.Stat(mailDoveSNI); os.IsNotExist(err) {
		_ = os.WriteFile(mailDoveSNI, []byte("# NonePanel: mail.<alan adı> sertifikaları\n"), 0o644)
	}
	return nil
}

func randToken(n int) string {
	b := make([]byte, n)
	_, _ = rand.Read(b)
	return hex.EncodeToString(b)
}

func mailWriteRoundcube(ctx context.Context) error {
	// veritabanı ve kullanıcısı (yalnızca ilk kurulumda; parola yapılandırmada saklanır)
	pwFile := filepath.Join(mailEtc, "roundcube.db")
	pw := ""
	if b, err := os.ReadFile(pwFile); err == nil {
		pw = strings.TrimSpace(string(b))
	}
	if pw == "" {
		pw = randToken(18)
		q := "CREATE DATABASE IF NOT EXISTS roundcubemail CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n" +
			"CREATE USER IF NOT EXISTS 'roundcube'@'localhost' IDENTIFIED BY " + sqlStr(pw) + ";\n" +
			"ALTER USER 'roundcube'@'localhost' IDENTIFIED BY " + sqlStr(pw) + ";\n" +
			"GRANT ALL PRIVILEGES ON roundcubemail.* TO 'roundcube'@'localhost';\n"
		if _, err := sql(ctx, q); err != nil {
			return fmt.Errorf("roundcube veritabanı: %v", err)
		}
		if out, _ := sql(ctx, "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='roundcubemail'"); strings.TrimSpace(out) == "0" {
			b, err := os.ReadFile("/usr/share/roundcubemail/SQL/mysql.initial.sql")
			if err != nil {
				return err
			}
			if r, err := execx.RunInput(ctx, 2*time.Minute, string(b), "/usr/bin/mariadb", "roundcubemail"); err != nil || r.ExitCode != 0 {
				return fmt.Errorf("roundcube tabloları: %s", firstLine(r.Stderr))
			}
		}
		if err := writeFileAtomic(pwFile, []byte(pw+"\n"), 0o600); err != nil {
			return err
		}
	}
	desKey := randToken(12)[:24]
	if b, err := os.ReadFile(mailRCConf); err == nil {
		if i := strings.Index(string(b), "des_key'] = '"); i >= 0 {
			rest := string(b)[i+len("des_key'] = '"):]
			if j := strings.Index(rest, "'"); j == 24 {
				desKey = rest[:j]
			}
		}
	}
	rc := `<?php
// NonePanel (karar #124) — bu dosya NoneCore tarafından üretilir
$config = [];
$config['db_dsnw'] = 'mysql://roundcube:` + pw + `@localhost/roundcubemail';
$config['imap_host'] = 'localhost:143';
$config['smtp_host'] = 'tls://localhost:587';
$config['smtp_user'] = '%u';
$config['smtp_pass'] = '%p';
$config['smtp_conn_options'] = ['ssl' => ['verify_peer' => false, 'verify_peer_name' => false]];
$config['username_domain'] = '%t';
$config['login_lc'] = 2;
$config['des_key'] = '` + desKey + `';
$config['product_name'] = 'Webmail';
$config['skin'] = 'elastic';
$config['language'] = null;
$config['plugins'] = ['archive', 'zipdownload', 'managesieve', 'markasjunk', 'newmail_notifier', 'password', 'nonepanel'];
$config['password_driver'] = 'nonepanel';
$config['password_confirm_current'] = false; // oturum zaten doğrulanmış; NoneCore oturum parolasını (ya da panel girişinin geçici parolasını) denetler
$config['password_minimum_length'] = 10;
$config['password_require_nonalpha'] = true;
$config['password_force_save'] = false;
$config['password_log'] = false;
$config['managesieve_host'] = 'localhost:4190';
$config['managesieve_vacation'] = 1;
$config['enable_installer'] = false;
$config['ip_check'] = true;
$config['session_lifetime'] = 30;
$config['login_rate_limit'] = 3;
$config['useragent'] = 'Webmail';
$config['support_url'] = '';
$config['temp_dir'] = '/var/lib/roundcubemail/temp/';
$config['log_driver'] = 'syslog';
$config['syslog_id'] = 'roundcube';
$config['log_dir'] = '/var/log/roundcubemail/';
$config['draft_autosave'] = 60;
$config['mime_types'] = '/etc/mime.types';
$config['max_message_size'] = '40M';
$config['identities_level'] = 3;
`
	for p, c := range rcPluginFiles() {
		_ = os.MkdirAll(filepath.Dir(p), 0o755)
		if err := writeFileAtomic(p, []byte(c), 0o644); err != nil {
			return err
		}
		_ = os.Chmod(filepath.Dir(p), 0o755)
		_ = os.Chmod(p, 0o644)
	}
	if err := writeFileAtomic(mailRCConf, []byte(rc), 0o640); err != nil {
		return err
	}
	_ = os.Chmod(mailRCConf, 0o640)
	_ = exec.Command("/usr/bin/chown", "root:apache", mailRCConf).Run()
	// Roundcube'un kendi PHP havuzu (apache kullanıcısı; yalnızca kendi klasörleri)
	fpm := `; NonePanel (karar #124): webmail
[nonepanel-webmail]
user = apache
group = apache
listen = ` + mailFpmSock + `
listen.owner = nginx
listen.group = nginx
listen.mode = 0600
pm = ondemand
pm.max_children = 20
pm.process_idle_timeout = 30s
php_admin_value[open_basedir] = /usr/share/roundcubemail:/etc/roundcubemail:/var/lib/roundcubemail:/var/log/roundcubemail:/usr/share/php:/usr/share/pear:/etc/mime.types:/tmp
php_admin_value[upload_max_filesize] = 40M
php_admin_value[post_max_size] = 42M
php_admin_value[memory_limit] = 256M
php_admin_value[session.save_path] = /var/lib/roundcubemail/temp
php_admin_flag[log_errors] = on
php_admin_value[error_log] = /var/log/roundcubemail/php.log
php_admin_value[disable_functions] = exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec
`
	// /run her açılışta boşalır; klasör olmazsa webmail havuzu açılamaz ve panelin bütün PHP servisi (php84-php-fpm)
	// başlamaz (hesabı olmayan sunucuda klasörü hesap birimleri de açmaz). tmpfiles.d her açılışta yeniden açar.
	_ = os.WriteFile(fpmTmpfiles, []byte(fpmTmpfilesLine), 0o644)
	_ = os.MkdirAll(filepath.Dir(mailFpmSock), 0o755)
	return writeFileAtomic(mailFpmConf, []byte(fpm), 0o644)
}
