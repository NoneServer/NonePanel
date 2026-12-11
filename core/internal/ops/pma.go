package ops

// phpMyAdmin tek tıkla giriş (karar #72): hesap için geçici MariaDB kullanıcısı (np_pma_<hex>@localhost),
// yalnızca o hesabın veritabanlarında (<hesap>\_%) yetkili, 2 saat sonra silinir. Bilgiler 60 saniyelik,
// tek kullanımlık bir token dosyasıyla phpMyAdmin'e geçer (packaging/phpmyadmin/np-signon.php).

import (
	"context"
	"crypto/rand"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"os"
	"os/user"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/validate"
)

var (
	pmaTokenDir    = "/var/lib/nonepanel-pma/tokens"
	pmaSessionFile = "/var/lib/nonepanel/pma-sessions.json"
	pmaTTL         = 2 * time.Hour
	pmaRootTTL     = time.Hour
	pmaMu          sync.Mutex
	rePmaUser      = regexp.MustCompile(`^np_pma_[a-f0-9]{12}$`)
)

type pmaSession struct {
	User    string    `json:"user"`
	Account string    `json:"account"`
	Actor   string    `json:"actor,omitempty"`
	Expires time.Time `json:"expires"`
}

func init() {
	register(Op{Name: "mysql.pma.token", Run: pmaToken})
	register(Op{Name: "mysql.pma.status", ReadOnly: true, Run: pmaStatus})
}

func loadPmaSessions() []pmaSession {
	out := []pmaSession{}
	if b, err := os.ReadFile(pmaSessionFile); err == nil {
		_ = json.Unmarshal(b, &out)
	}
	return out
}

func pmaToken(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		All      bool   `json:"all"` // sunucu yöneticisi: tüm veritabanları (karar #75)
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.All == (p.Username != "") {
		return nil, Errf("invalid_params", "username ya da all gerekli (ikisi birden değil)")
	}
	if !p.All {
		if err := validate.Username(p.Username); err != nil {
			return nil, Errf("invalid_params", "%v", err)
		}
		if e := ownAccount(p.Username); e != nil {
			return nil, e
		}
	}
	if _, err := os.Stat("/usr/share/phpMyAdmin/index.php"); err != nil {
		return nil, Errf("not_installed", "phpMyAdmin kurulu değil")
	}
	g, err := user.LookupGroup("nonepanel-pma")
	if err != nil {
		return nil, Errf("not_installed", "phpMyAdmin kurulumu eksik (nonepanel-pma grubu yok)")
	}
	gid, _ := strconv.Atoi(g.Gid)
	ctx, cancel := detached(rctx)
	defer cancel()
	pmaMu.Lock()
	defer pmaMu.Unlock()
	pmaCleanup(ctx)

	rb := make([]byte, 6)
	pb := make([]byte, 24)
	tb := make([]byte, 32)
	for _, b := range [][]byte{rb, pb, tb} {
		if _, err := rand.Read(b); err != nil {
			return nil, Errf("internal", "%v", err)
		}
	}
	name := "np_pma_" + hex.EncodeToString(rb)
	pass := hex.EncodeToString(pb)
	token := hex.EncodeToString(tb)
	privs := []string{}
	for _, d := range dbPrivs {
		privs = append(privs, d.SQL)
	}
	q := fmt.Sprintf("CREATE USER %s@'localhost' IDENTIFIED BY %s WITH MAX_USER_CONNECTIONS 10;\nGRANT %s ON %s.* TO %s@'localhost';\n",
		sqlStr(name), sqlStr(pass), strings.Join(privs, ", "), sqlIdent(strings.ReplaceAll(p.Username, "_", `\_`)+`\_%`), sqlStr(name))
	ttl, acct := pmaTTL, p.Username
	if p.All {
		// Yönetici girişi: tüm veritabanları ve kullanıcı yönetimi; GRANT OPTION yok, süre daha kısa
		q = fmt.Sprintf("CREATE USER %s@'localhost' IDENTIFIED BY %s WITH MAX_USER_CONNECTIONS 10;\nGRANT ALL PRIVILEGES ON *.* TO %s@'localhost';\n",
			sqlStr(name), sqlStr(pass), sqlStr(name))
		ttl, acct = pmaRootTTL, "*"
	}
	if _, err := sql(ctx, q); err != nil {
		_, _ = sql(ctx, "DROP USER IF EXISTS "+sqlStr(name)+"@'localhost'")
		return nil, Errf("failed", "%v", err)
	}
	exp := time.Now().Add(ttl).UTC()
	body, _ := json.Marshal(map[string]any{"user": name, "password": pass, "admin": p.All, "expires": time.Now().Add(60 * time.Second).Unix()})
	tf := filepath.Join(pmaTokenDir, token)
	if err := os.WriteFile(tf, body, 0o640); err != nil {
		_, _ = sql(ctx, "DROP USER IF EXISTS "+sqlStr(name)+"@'localhost'")
		return nil, Errf("failed", "token yazılamadı: %v", err)
	}
	_ = os.Chown(tf, 0, gid)
	_ = os.Chmod(tf, 0o640)
	ss := append(loadPmaSessions(), pmaSession{User: name, Account: acct, Expires: exp})
	b, _ := json.MarshalIndent(ss, "", "  ")
	_ = writeFileAtomic(pmaSessionFile, b, 0o600)
	return map[string]any{"token": token, "user": name, "expires": exp}, nil
}

// pmaCleanup süresi dolan geçici kullanıcıları ve kullanılmamış token dosyalarını siler.
// Kayıtta olmayan np_pma_ kullanıcıları da (yarım kalmış işlem) silinir.
func pmaCleanup(ctx context.Context) {
	ss := loadPmaSessions()
	keep := []pmaSession{}
	live := map[string]bool{}
	for _, s := range ss {
		if time.Now().Before(s.Expires) {
			keep = append(keep, s)
			live[s.User] = true
		}
	}
	if out, err := sql(ctx, "SELECT User FROM mysql.user WHERE User LIKE 'np\\_pma\\_%'"); err == nil {
		for _, u := range strings.Fields(out) {
			if rePmaUser.MatchString(u) && !live[u] {
				_, _ = sql(ctx, "DROP USER IF EXISTS "+sqlStr(u)+"@'localhost'")
				killUser(ctx, u)
			}
		}
	}
	if len(keep) != len(ss) {
		b, _ := json.MarshalIndent(keep, "", "  ")
		_ = writeFileAtomic(pmaSessionFile, b, 0o600)
	}
	if ents, err := os.ReadDir(pmaTokenDir); err == nil {
		for _, e := range ents {
			if fi, err := e.Info(); err == nil && time.Since(fi.ModTime()) > 2*time.Minute {
				_ = os.Remove(filepath.Join(pmaTokenDir, e.Name()))
			}
		}
	}
}

func killUser(ctx context.Context, u string) {
	out, err := sql(ctx, "SELECT ID FROM information_schema.PROCESSLIST WHERE USER="+sqlStr(u))
	if err != nil {
		return
	}
	for _, id := range strings.Fields(out) {
		if n, err := strconv.Atoi(id); err == nil {
			_, _ = sql(ctx, fmt.Sprintf("KILL CONNECTION %d", n))
		}
	}
}

// StartPmaCleaner 10 dakikada bir geçici phpMyAdmin kullanıcılarını temizler
func StartPmaCleaner(ctx context.Context) {
	go func() {
		t := time.NewTicker(10 * time.Minute)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
			if _, err := os.Stat(pmaSessionFile); err != nil {
				continue
			}
			pmaMu.Lock()
			c, cancel := context.WithTimeout(ctx, time.Minute)
			pmaCleanup(c)
			cancel()
			pmaMu.Unlock()
		}
	}()
}

func pmaStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	_, err := os.Stat("/usr/share/phpMyAdmin/index.php")
	_, gerr := user.LookupGroup("nonepanel-pma")
	active := map[string]int{}
	for _, s := range loadPmaSessions() {
		if time.Now().Before(s.Expires) {
			active[s.Account]++
		}
	}
	return map[string]any{"installed": err == nil && gerr == nil, "active": active}, nil
}
