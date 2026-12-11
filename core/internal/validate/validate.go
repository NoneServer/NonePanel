// Package validate OpenAPI sözleşmesiyle AYNI kuralları uygular.
package validate

import (
	"noneserver.com/nonecore/internal/msg"
	"os/user"
	"regexp"
	"strings"
)

var (
	reUsername = regexp.MustCompile(`^[a-z][a-z0-9]{2,15}$`)
	reLabel    = regexp.MustCompile(`^[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$`)
	reTLD      = regexp.MustCompile(`^(xn--[a-z0-9-]{1,59}|[a-z]{2,63})$`)
	rePHP      = regexp.MustCompile(`^[5-9]\.[0-9]$`)
)

var reserved = map[string]bool{}

func init() {
	for _, n := range strings.Fields(`root admin administrator nonepanel nonecore nginx apache mysql mariadb
		postfix dovecot named pdns ftp mail www wwwdata nobody daemon bin sys sync operator games sshd
		chrony polkitd test demo backup support`) {
		reserved[n] = true
	}
}

func Username(s string) error {
	if !reUsername.MatchString(s) {
		return msg.Errorf("geçersiz kullanıcı adı: 3-16 karakter, küçük harfle başlar, yalnızca a-z 0-9")
	}
	if reserved[s] || strings.HasPrefix(s, "systemd") {
		return msg.Errorf("ayrılmış kullanıcı adı: %s", s)
	}
	return nil
}

// UsernameFree kullanıcı adının geçerli ve sistemde boşta olduğunu doğrular.
func UsernameFree(s string) error {
	if err := Username(s); err != nil {
		return err
	}
	if _, err := user.Lookup(s); err == nil {
		return msg.Errorf("kullanıcı zaten var: %s", s)
	}
	return nil
}

func Domain(s string) error {
	if len(s) == 0 || len(s) > 253 {
		return msg.Errorf("geçersiz domain uzunluğu")
	}
	parts := strings.Split(s, ".")
	if len(parts) < 2 {
		return msg.Errorf("geçersiz domain: %q", s)
	}
	for _, p := range parts[:len(parts)-1] {
		if !reLabel.MatchString(p) {
			return msg.Errorf("geçersiz domain etiketi: %q", p)
		}
	}
	if tld := parts[len(parts)-1]; !reTLD.MatchString(tld) {
		return msg.Errorf("geçersiz uzantı: %q", tld)
	}
	return nil
}

func PHPVersion(s string) error {
	if !rePHP.MatchString(s) {
		return msg.Errorf("geçersiz PHP sürümü: %q", s)
	}
	return nil
}
