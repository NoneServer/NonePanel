package ops

// FTP (karar #35, #99): Pure-FTPd, yalnızca sanal kullanıcılar (PureDB), sistem/PAM girişi kapalı.
// Mod: yalnızca FTPS (varsayılan; kontrol ve veri kanalı şifreli) ya da FTP + FTPS (düz FTP'ye izin,
// panelde uyarıyla). Her FTP hesabı bir NonePanel hesabının UID/GID'iyle, o hesabın ana klasörünün
// içindeki bir klasöre kapalı (chroot) çalışır; disk kotası ve izinler hesabınkidir. Parolalar yalnızca
// Pure-FTPd'nin karma dosyasında tutulur. Hesap askıya alınınca, silinince ya da paket özelliği "ftp"
// kapatılınca FTP hesapları da kapanır.

import (
	"context"
	"encoding/json"
	"os"
	"path"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/fm"
	"noneserver.com/nonecore/internal/validate"
)

var (
	ftpConf      = "/etc/pure-ftpd/pure-ftpd.conf"
	ftpPasswd    = "/etc/pure-ftpd/pureftpd.passwd"
	ftpPDB       = "/etc/pure-ftpd/pureftpd.pdb"
	ftpCert      = "/etc/pki/pure-ftpd/pure-ftpd.pem"
	ftpSettings  = "/etc/nonepanel/ftp.json"
	ftpStateDir  = "/var/lib/nonepanel/ftp"
	ftpPassive   = "30000-30100"
	rePureLogin  = regexp.MustCompile(`^[a-z0-9][a-z0-9._-]{0,31}$`)
	ftpMaxPerAcc = 100
)

type ftpCfg struct {
	Mode string `json:"mode"` // ftps | both
}

type FTPUser struct {
	Login   string    `json:"login"`
	Dir     string    `json:"dir"` // ana klasöre göre ("" = ana klasörün tamamı)
	Created time.Time `json:"created"`
}

func init() {
	register(Op{Name: "ftp.status", ReadOnly: true, Run: ftpStatusOp})
	register(Op{Name: "ftp.settings.set", Run: ftpSettingsSet})
	register(Op{Name: "ftp.user.list", ReadOnly: true, Run: ftpUserList})
	register(Op{Name: "ftp.user.add", Run: ftpUserAdd})
	register(Op{Name: "ftp.user.update", Run: ftpUserUpdate})
	register(Op{Name: "ftp.user.remove", Run: ftpUserRemove})
	register(Op{Name: "ftp.access", Run: ftpAccess})
}

func loadFtpCfg() ftpCfg {
	c := ftpCfg{Mode: "ftps"}
	if b, err := os.ReadFile(ftpSettings); err == nil {
		_ = json.Unmarshal(b, &c)
	}
	if c.Mode != "both" {
		c.Mode = "ftps"
	}
	return c
}

func ftpInstalled() bool {
	_, err := os.Stat("/usr/sbin/pure-ftpd")
	return err == nil
}

func ftpStatus(ctx context.Context) map[string]any {
	props := showProps(ctx, "pure-ftpd.service", "ActiveState")
	n := 0
	files, _ := filepath.Glob(filepath.Join(ftpStateDir, "*.json"))
	for _, f := range files {
		var l []FTPUser
		if b, err := os.ReadFile(f); err == nil && json.Unmarshal(b, &l) == nil {
			n += len(l)
		}
	}
	return map[string]any{"installed": ftpInstalled(), "active": props["ActiveState"] == "active", "mode": loadFtpCfg().Mode,
		"port": 21, "passive": ftpPassive, "users": n}
}

func ftpStatusOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	return ftpStatus(ctx), nil
}

// ftpWriteConf Pure-FTPd yapılandırmasını ve sertifikasını yazar
func ftpWriteConf(c ftpCfg) error {
	tls := "3" // yalnızca TLS: kontrol + veri kanalı
	if c.Mode == "both" {
		tls = "1"
	}
	lo, hi, _ := strings.Cut(ftpPassive, "-")
	extCert := ""
	if ftpCertdAvailable() {
		if err := ftpWriteCertd(); err == nil {
			extCert = "ExtCert                     " + ftpCertdSock + "\n"
		}
	}
	conf := `# NonePanel tarafından üretildi (karar #99). Elle değişiklik panelden yapılan ilk ayar değişikliğinde kaybolur.
ChrootEveryone              yes
BrokenClientsCompatibility  no
MaxClientsNumber            50
Daemonize                   yes
MaxClientsPerIP             8
VerboseLog                  no
DisplayDotFiles             yes
AnonymousOnly               no
NoAnonymous                 yes
SyslogFacility              ftp
DontResolve                 yes
MaxIdleTime                 15
PureDB                      ` + ftpPDB + `
UnixAuthentication          no
PAMAuthentication           no
LimitRecursion              10000 8
AnonymousCanCreateDirs      no
MaxLoad                     8
PassivePortRange            ` + lo + ` ` + hi + `
AntiWarez                   no
Umask                       133:022
MinUID                      1000
AllowUserFXP                no
AllowAnonymousFXP           no
ProhibitDotFilesWrite       no
ProhibitDotFilesRead        no
AutoRename                  no
AnonymousCantUpload         yes
CreateHomeDir               no
MaxDiskUsage                99
CustomerProof               yes
TLS                         ` + tls + `
TLSCipherSuite              HIGH:!aNULL:!MD5:!RC4
CertFile                    ` + ftpCert + `
` + extCert + `PIDFile                     /run/pure-ftpd.pid
`
	if _, err := os.Stat(ftpConf + ".rpm-orig"); os.IsNotExist(err) {
		if b, err := os.ReadFile(ftpConf); err == nil {
			_ = os.WriteFile(ftpConf+".rpm-orig", b, 0o644)
		}
	}
	if err := writeFileAtomic(ftpConf, []byte(conf), 0o644); err != nil {
		return err
	}
	return ftpWriteCert()
}

// ftpWriteCert panelin sertifikasını Pure-FTPd'nin beklediği tek dosyaya (anahtar + sertifika) yazar
func ftpWriteCert() error {
	k, err := os.ReadFile("/etc/nonepanel/panel/web.key")
	if err != nil {
		return err
	}
	c, err := os.ReadFile("/etc/nonepanel/panel/web.crt")
	if err != nil {
		return err
	}
	if err := os.MkdirAll(filepath.Dir(ftpCert), 0o700); err != nil {
		return err
	}
	return writeFileAtomic(ftpCert, append(append(k, '\n'), c...), 0o600)
}

func ftpSetup(ctx context.Context) error {
	if err := os.MkdirAll(ftpStateDir, 0o700); err != nil {
		return err
	}
	if _, err := os.Stat(ftpPasswd); os.IsNotExist(err) {
		if err := os.WriteFile(ftpPasswd, nil, 0o600); err != nil {
			return err
		}
	}
	if err := ftpWriteConf(loadFtpCfg()); err != nil {
		return err
	}
	if err := ftpMkdb(ctx); err != nil {
		return err
	}
	// SELinux: sanal kullanıcılar hesap klasörlerine yazabilsin
	_, _ = execx.Run(ctx, 2*time.Minute, "/usr/sbin/setsebool", "-P", "ftpd_full_access", "on")
	for _, port := range []string{"21", ftpPassive} {
		raw, _ := json.Marshal(map[string]string{"port": port, "proto": "tcp", "note": "FTP (NonePanel)"})
		_, _ = fwPortAdd(ctx, raw)
	}
	if ftpCertdAvailable() {
		ftpStartCertd(ctx)
	}
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "enable", "--now", "pure-ftpd.service")
	_, err := execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "restart", "pure-ftpd.service")
	return err
}

func ftpTeardown(ctx context.Context) error {
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "disable", "--now", "pure-ftpd.service")
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "disable", "--now", "nonepanel-ftp-certd.service")
	for _, port := range []string{"21", ftpPassive} {
		raw, _ := json.Marshal(map[string]string{"port": port, "proto": "tcp"})
		_, _ = fwPortRemove(ctx, raw)
	}
	// hesap kayıtları ve parola dosyası kalır: yeniden kurulunca FTP hesapları geri gelir
	return nil
}

func ftpMkdb(ctx context.Context) error {
	r, err := execx.Run(ctx, time.Minute, "/usr/bin/pure-pw", "mkdb", ftpPDB, "-f", ftpPasswd)
	if err != nil {
		return err
	}
	if r.ExitCode != 0 {
		return errf("pure-pw: %s", firstLine(r.Stderr))
	}
	return nil
}

func ftpSettingsSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p ftpCfg
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Mode != "ftps" && p.Mode != "both" {
		return nil, Errf("invalid_params", "geçersiz FTP modu")
	}
	if !ftpInstalled() {
		return nil, Errf("not_installed", "FTP sunucusu kurulu değil (Servisler → Bileşenler)")
	}
	b, _ := json.Marshal(p)
	if err := writeFileAtomic(ftpSettings, b, 0o600); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := ftpWriteConf(p); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "try-restart", "pure-ftpd.service")
	return ftpStatus(ctx), nil
}

// ------------------------------------------------------------------ hesaplar

func ftpLoad(u string) []FTPUser {
	out := []FTPUser{}
	if b, err := os.ReadFile(filepath.Join(ftpStateDir, u+".json")); err == nil {
		_ = json.Unmarshal(b, &out)
	}
	return out
}

func ftpSave(u string, l []FTPUser) error {
	if err := os.MkdirAll(ftpStateDir, 0o700); err != nil {
		return err
	}
	sort.Slice(l, func(i, j int) bool { return l[i].Login < l[j].Login })
	b, _ := json.MarshalIndent(l, "", "  ")
	return writeFileAtomic(filepath.Join(ftpStateDir, u+".json"), b, 0o600)
}

// ftpAccountParams ortak doğrulama
func ftpAccountParams(raw json.RawMessage, p any) (AccountState, *Error) {
	if e := decodeParams(raw, p); e != nil {
		return AccountState{}, e
	}
	var u struct {
		Username string `json:"username"`
	}
	_ = json.Unmarshal(raw, &u)
	if err := validate.Username(u.Username); err != nil {
		return AccountState{}, Errf("invalid_params", "%v", err)
	}
	if e := ownAccount(u.Username); e != nil {
		return AccountState{}, e
	}
	if !ftpInstalled() {
		return AccountState{}, Errf("not_installed", "FTP sunucusu kurulu değil (Servisler → Bileşenler)")
	}
	return loadState(u.Username)
}

func ftpPw(ctx context.Context, password string, args ...string) error {
	in := ""
	if password != "" {
		in = password + "\n" + password + "\n"
	}
	r, err := execx.RunInput(ctx, time.Minute, in, "/usr/bin/pure-pw", append(args, "-f", ftpPasswd, "-m")...)
	if err != nil {
		return err
	}
	if r.ExitCode != 0 {
		return errf("pure-pw: %s", firstLine(r.Stderr+r.Stdout))
	}
	return nil
}

func ftpValidPassword(pw string) *Error {
	if len(pw) < 10 || len(pw) > 128 || strings.ContainsAny(pw, "\r\n\x00") {
		return Errf("invalid_params", "parola 10–128 karakter olmalı ve satır sonu içermemeli")
	}
	return nil
}

// ftpDir klasörün hesabın ana klasörü içinde, gerçek bir klasör olduğunu hesap kullanıcısı olarak doğrular
func ftpDir(ctx context.Context, st AccountState, dir string) (string, *Error) {
	rel, f := fm.Clean(dir)
	if f != nil {
		return "", Errf("invalid_params", "geçersiz klasör")
	}
	if rel != "" {
		res, e := runFM(ctx, st, fm.Request{Op: "stat", Path: rel}, nil, nil, 30*time.Second)
		if e != nil {
			return "", e
		}
		var ent fm.Entry
		_ = json.Unmarshal(res, &ent)
		if ent.Type != "dir" {
			return "", Errf("invalid_params", "klasör değil: %s", rel)
		}
	}
	return rel, nil
}

func ftpUserList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	st, e := ftpAccountParams(raw, &p)
	if e != nil {
		return nil, e
	}
	// müşteri kendi alan adıyla bağlanır (CWP'deki gibi); sunucunun adı sertifika uyarısız ikinci seçenek
	server, _ := os.Hostname()
	return map[string]any{"users": ftpLoad(st.Username), "host": st.Domain, "server": server, "mode": loadFtpCfg().Mode, "passive": ftpPassive, "max": ftpMaxPerAcc}, nil
}

func ftpUserAdd(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Dir      string `json:"dir"`
		Password string `json:"password"`
	}
	st, e := ftpAccountParams(raw, &p)
	if e != nil {
		return nil, e
	}
	p.Name = strings.ToLower(strings.TrimSpace(p.Name))
	if !rePureLogin.MatchString(p.Name) {
		return nil, Errf("invalid_params", "ad küçük harf, rakam, nokta, tire ya da alt çizgi olmalı (en fazla 32)")
	}
	if e := ftpValidPassword(p.Password); e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	rel, e := ftpDir(ctx, st, p.Dir)
	if e != nil {
		return nil, e
	}
	login := p.Name + "@" + st.Domain
	acctMu.Lock()
	defer acctMu.Unlock()
	l := ftpLoad(st.Username)
	if len(l) >= ftpMaxPerAcc {
		return nil, Errf("limit", "en fazla %d FTP hesabı açılabilir", ftpMaxPerAcc)
	}
	for _, x := range l {
		if x.Login == login {
			return nil, Errf("conflict", "bu FTP hesabı zaten var: %s", login)
		}
	}
	home := filepath.Join(homeRoot, st.Username, rel)
	if err := ftpPw(ctx, p.Password, "useradd", login, "-u", strconv.Itoa(st.UID), "-g", strconv.Itoa(st.GID), "-d", home); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if st.Status == "suspended" || ftpBlocked(st.Username) {
		_ = ftpPw(ctx, "", "usermod", login, "-R", "0.0.0.0/0")
	}
	u := FTPUser{Login: login, Dir: rel, Created: time.Now().UTC()}
	l = append(l, u)
	if err := ftpSave(st.Username, l); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return u, nil
}

func ftpUserUpdate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string  `json:"username"`
		Login    string  `json:"login"`
		Password string  `json:"password"`
		Dir      *string `json:"dir"`
	}
	st, e := ftpAccountParams(raw, &p)
	if e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	acctMu.Lock()
	defer acctMu.Unlock()
	l := ftpLoad(st.Username)
	for i := range l {
		if l[i].Login != p.Login {
			continue
		}
		if p.Password != "" {
			if e := ftpValidPassword(p.Password); e != nil {
				return nil, e
			}
			if err := ftpPw(ctx, p.Password, "passwd", p.Login); err != nil {
				return nil, Errf("failed", "%v", err)
			}
		}
		if p.Dir != nil {
			rel, e := ftpDir(ctx, st, *p.Dir)
			if e != nil {
				return nil, e
			}
			if err := ftpPw(ctx, "", "usermod", p.Login, "-d", path.Join(homeRoot, st.Username, rel)); err != nil {
				return nil, Errf("failed", "%v", err)
			}
			l[i].Dir = rel
		}
		if err := ftpSave(st.Username, l); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		return l[i], nil
	}
	return nil, Errf("not_found", "FTP hesabı bulunamadı: %s", p.Login)
}

func ftpUserRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Login    string `json:"login"`
	}
	st, e := ftpAccountParams(raw, &p)
	if e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	acctMu.Lock()
	defer acctMu.Unlock()
	l := ftpLoad(st.Username)
	out := l[:0]
	found := false
	for _, x := range l {
		if x.Login == p.Login {
			found = true
			continue
		}
		out = append(out, x)
	}
	if !found {
		return nil, Errf("not_found", "FTP hesabı bulunamadı: %s", p.Login)
	}
	if err := ftpPw(ctx, "", "userdel", p.Login); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if err := ftpSave(st.Username, out); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"removed": p.Login}, nil
}

// ------------------------------------------------------------------ askıya alma / özellik

func ftpBlockedPath(u string) string { return filepath.Join(ftpStateDir, u+".blocked") }
func ftpBlocked(u string) bool {
	_, err := os.Stat(ftpBlockedPath(u))
	return err == nil
}

// ftpApply hesabın FTP hesaplarını açar ya da kapatır (askı, paket özelliği): kapalıyken her bağlantı reddedilir
func ftpApply(ctx context.Context, u string) {
	if !ftpInstalled() {
		return
	}
	st, e := loadState(u)
	if e != nil {
		return
	}
	deny := st.Status == "suspended" || ftpBlocked(u)
	for _, x := range ftpLoad(u) {
		if deny {
			_ = ftpPw(ctx, "", "usermod", x.Login, "-R", "0.0.0.0/0")
		} else {
			_ = ftpPw(ctx, "", "usermod", x.Login, "-R", "")
		}
	}
}

// ftpPurge hesap silinince tüm FTP hesaplarını kaldırır
func ftpPurge(ctx context.Context, u string) {
	if ftpInstalled() {
		for _, x := range ftpLoad(u) {
			_ = ftpPw(ctx, "", "userdel", x.Login)
		}
	}
	_ = os.Remove(filepath.Join(ftpStateDir, u+".json"))
	_ = os.Remove(ftpBlockedPath(u))
}

// ftpAccess paket özelliği "ftp" değişince panel çağırır
func ftpAccess(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Allowed  bool   `json:"allowed"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validate.Username(p.Username); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if _, e := loadState(p.Username); e != nil {
		return nil, e
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	acctMu.Lock()
	defer acctMu.Unlock()
	_ = os.MkdirAll(ftpStateDir, 0o700)
	if p.Allowed {
		_ = os.Remove(ftpBlockedPath(p.Username))
	} else {
		_ = os.WriteFile(ftpBlockedPath(p.Username), nil, 0o600)
	}
	ftpApply(ctx, p.Username)
	return map[string]any{"allowed": p.Allowed}, nil
}
