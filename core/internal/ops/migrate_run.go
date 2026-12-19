package ops

// "nonecore migrate-run <id>": sıradaki taşıma işlerini tek tek yapar (karar #122). Ayrı bir systemd biriminde
// çalışır; NoneCore yeniden başlasa da süren aktarım kesilmez.

import (
	"archive/tar"
	"bufio"
	"compress/gzip"
	"context"
	"crypto/rand"
	"encoding/json"
	"fmt"
	"io"
	"io/fs"
	"math/big"
	"os"
	"path"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

var reTarDenied = regexp.MustCompile(`^\S*tar: (.+?): Cannot (?:mkdir|open|create symlink to|create hard link to|utime|change mode)[^:]*: (Permission denied|No such file or directory)`)

var reTarRoot = regexp.MustCompile(`^\S*tar: \.?/?: Cannot (?:utime|change mode|change ownership)`)

// ana dizinden taşınmayanlar: e-posta (ayrı), SSH anahtarları (güvenlik), günlükler, geçici ve panel klasörleri
var migExclude = []string{"mail", ".ssh", "logs", "tmp", ".cache", ".trash", ".cpanel", "etc", ".conf", ".bash_history",
	"backup", "backups", ".cl.selector", ".cagefs", "access-logs", "ssl", ".npm", ".composer/cache", "apps"}

// migLock oturum dosyası için süreçler arası kilit (panel isteği ve çalışan iş aynı dosyayı yazar)
func migLock(id string) func() {
	f, err := os.OpenFile(migPath(id, ".lock"), os.O_CREATE|os.O_RDWR|syscall.O_NOFOLLOW, 0o600)
	if err != nil {
		return func() {}
	}
	_ = syscall.Flock(int(f.Fd()), syscall.LOCK_EX)
	return func() { _ = syscall.Flock(int(f.Fd()), syscall.LOCK_UN); f.Close() }
}

func migUpdate(id string, fn func(*MigSession)) {
	unlock := migLock(id)
	defer unlock()
	var s MigSession
	if !readJSON(migPath(id, "session.json"), &s) {
		return
	}
	fn(&s)
	_ = writeJSON(migPath(id, "session.json"), &s)
}

func MigrateRun(args []string) int {
	if os.Geteuid() != 0 || len(args) != 1 || !reMigID.MatchString(args[0]) {
		fmt.Fprintln(os.Stderr, "kullanım: nonecore migrate-run <taşıma>")
		return 2
	}
	id := args[0]
	lf, err := os.OpenFile(migPath(id, ".run"), os.O_CREATE|os.O_RDWR|syscall.O_NOFOLLOW, 0o600)
	if err != nil {
		return 1
	}
	defer lf.Close()
	if syscall.Flock(int(lf.Fd()), syscall.LOCK_EX|syscall.LOCK_NB) != nil {
		return 0 // başka bir çalıştırıcı sırayı işliyor
	}
	ctx := context.Background()
	for {
		idx := -1
		var it MigItem
		var acct MigAccount
		var sess MigSession
		migUpdate(id, func(s *MigSession) {
			for i := range s.Items {
				if s.Items[i].State == "queued" {
					idx = i
					s.Items[i].State, s.Items[i].Started = "running", time.Now().UTC()
					it = s.Items[i]
					break
				}
			}
			if idx >= 0 {
				for _, a := range s.Accounts {
					if a.Username == it.Source {
						acct = a
					}
				}
			}
			sess = *s
		})
		if idx < 0 {
			return 0
		}
		r := &migRunner{ctx: ctx, s: &sess, idx: idx, it: it, a: acct}
		state := r.run()
		migUpdate(id, func(s *MigSession) {
			if idx < len(s.Items) {
				s.Items[idx].State, s.Items[idx].Finished = state, time.Now().UTC()
				s.Items[idx].Created = r.created
			}
		})
	}
}

type migRunner struct {
	ctx       context.Context
	s         *MigSession
	idx       int
	it        MigItem
	a         MigAccount
	st        AccountState
	created   []string
	creds     map[string][2]string // eski veritabanı adı → kullanıcı, parola (yapılandırma dosyalarından)
	configs   []string             // bulunan yapılandırma dosyaları
	dbMap     map[string]string    // eski ad → yeni ad (veritabanı ve kullanıcı)
	filesWarn bool
}

func (r *migRunner) step(key, state string, detail ...MigMsg) {
	migUpdate(r.s.ID, func(s *MigSession) {
		if r.idx >= len(s.Items) {
			return
		}
		for i := range s.Items[r.idx].Steps {
			if s.Items[r.idx].Steps[i].Key == key {
				s.Items[r.idx].Steps[i].State = state
				if detail != nil {
					s.Items[r.idx].Steps[i].Detail = append(s.Items[r.idx].Steps[i].Detail, detail...)
				}
			}
		}
	})
}

func (r *migRunner) run() string {
	st, e := loadState(r.it.Target)
	if e != nil {
		r.step("files", "failed", mmsg("hesap yok: %s", r.it.Target))
		return "failed"
	}
	r.st = st
	r.dbMap = map[string]string{}
	failed := false
	if r.it.What.Files && (r.a.Home.Remote != "" || r.a.Home.File != "") {
		r.step("files", "running")
		if err := r.files(); err != nil {
			r.step("files", "failed", mmsg("%s", err.Error()))
			failed = true
		} else if r.filesWarn {
			r.step("files", "warn")
		} else {
			r.step("files", "done")
		}
	} else {
		r.step("files", "skipped")
	}
	r.findConfigs()
	if r.it.What.DBs && len(r.a.DBs) > 0 {
		r.step("dbs", "running")
		state := "done"
		for _, d := range r.a.DBs {
			if err := r.db(d); err != nil {
				r.step("dbs", "running", mmsg("%s: %s", d.Name, err.Error()))
				state = "warn"
			}
		}
		r.rewriteConfigs()
		r.step("dbs", state)
	} else {
		r.step("dbs", "skipped")
	}
	if r.it.What.DNS && len(r.a.Zones) > 0 {
		r.step("dns", "running")
		r.step("dns", r.dns())
	} else {
		r.step("dns", "skipped")
	}
	if r.it.What.Cron && r.a.CronSrc != nil {
		r.step("cron", "running")
		r.step("cron", r.cron())
	} else {
		r.step("cron", "skipped")
	}
	switch {
	case r.it.What.Mail && len(r.a.MailBox)+len(r.a.MailAl) > 0 && mailInstalled():
		r.step("mail", "running")
		r.step("mail", r.mail())
	case len(r.a.Mail) > 0 && !mailInstalled():
		r.step("mail", "warn", mmsg("bu sunucuda e-posta bileşeni kurulu değil; %s kutu taşınmadı", strconv.Itoa(len(r.a.Mail))))
	case len(r.a.Mail) > 0 && len(r.a.MailBox) == 0:
		r.step("mail", "warn", mmsg("e-posta kutuları yedekten taşınamaz (%s kutu: %s); SSH ile taşı ya da kutuları yeniden aç", strconv.Itoa(len(r.a.Mail)), strings.Join(firstN(r.a.Mail, 5), ", ")))
	default:
		r.step("mail", "skipped")
	}
	if failed {
		return "failed"
	}
	return "done"
}

func firstN(v []string, n int) []string {
	if len(v) > n {
		return append(append([]string{}, v[:n]...), "…")
	}
	return v
}

// ---------------------------------------------------------------- dosyalar

type countReader struct {
	r io.Reader
	n int64
}

func (c *countReader) Read(p []byte) (int, error) {
	n, err := c.r.Read(p)
	c.n += int64(n)
	return n, err
}

func (r *migRunner) home() string { return filepath.Join(homeRoot, r.st.Username) }

// userTar akıştaki tar'ı hesabın kendi kimliğiyle ana dizine açar: arşivdeki bağlantılar ya da yollar
// hesabın dışına yazamaz, dosyalar zaten hesaba ait olur
func (r *migRunner) userTar(in io.Reader, extra ...string) error {
	return r.userTarTo(in, r.home(), extra...)
}

func (r *migRunner) userTarTo(in io.Reader, dir string, extra ...string) error {
	args := []string{"--reuid=" + strconv.Itoa(r.st.UID), "--regid=" + strconv.Itoa(r.st.GID), "--clear-groups", "--inh-caps=-all", "--",
		"/usr/bin/tar", "--extract", "--file=-", "--directory=" + dir, "--no-same-owner", "--preserve-permissions",
		"--overwrite", "--warning=no-timestamp", "--warning=no-unknown-keyword"}
	args = append(args, extra...)
	res, err := execx.RunIO(r.ctx, 48*time.Hour, execx.IO{Stdin: in, Low: true}, "/usr/bin/setpriv", args...)
	if err != nil {
		return err
	}
	if res.ExitCode != 0 {
		// ana dizinin kökü root'a ait (hesap orada klasör açamaz): kökteki bilinmeyen klasör ve dosyalar atlanır,
		// gerisi açılır. Yalnızca bu tür hatalar varsa uyarıdır.
		skipped := map[string]bool{}
		fatal := ""
		for _, l := range strings.Split(res.Stderr, "\n") {
			l = strings.TrimSpace(l)
			switch {
			case l == "", strings.Contains(l, "Exiting with failure status due to previous errors"), strings.Contains(l, "Not found in archive"),
				reTarRoot.MatchString(l): // ana dizinin kendisinin saati/izni (root'a ait) değiştirilemez: önemsiz
			case reTarDenied.MatchString(l):
				m := reTarDenied.FindStringSubmatch(l)
				name := strings.TrimPrefix(m[1], "./")
				if i := strings.Index(name, "/"); i > 0 {
					name = name[:i]
				}
				if m[2] == "Permission denied" || skipped[name] {
					skipped[name] = true // alt öğeler: üst klasör açılamadığı için
				} else if fatal == "" {
					fatal = l
				}
			default:
				if fatal == "" {
					fatal = l
				}
			}
		}
		if fatal != "" {
			return errf("tar: %s", fatal)
		}
		if len(skipped) > 0 {
			names := []string{}
			for n := range skipped {
				names = append(names, n)
			}
			sort.Strings(names)
			r.step("files", "running", mmsg("ana dizinin kökündeki şu öğeler alınmadı (hesap oraya yazamaz; gerekirse dosya yöneticisiyle public_html altına taşı): %s", strings.Join(firstN(names, 15), ", ")))
			r.filesWarn = true
		}
	}
	return nil
}

func (r *migRunner) files() error {
	// hesap açılırken konan karşılama sayfaları eski sitenin index.php'sinin önüne geçmesin
	for _, site := range r.st.sites() {
		idx := filepath.Join(site.Root, "index.html")
		if b, err := os.ReadFile(idx); err == nil && string(b) == welcomeFor(site.Host) {
			_ = os.Remove(idx)
		}
	}
	var moved int64
	switch {
	case r.a.Home.Remote != "":
		excl := ""
		for _, x := range migExclude {
			excl += " --exclude=" + shq("./"+x)
		}
		cmd := "cd " + shq(r.a.Home.Remote) + " && tar -cf - --anchored" + excl + " . 2>/dev/null | gzip -1"
		pr, pw := io.Pipe()
		errc := make(chan error, 1)
		go func() {
			res, err := execx.RunIO(r.ctx, 48*time.Hour, execx.IO{Stdout: pw}, "/usr/bin/ssh", append(migSSHArgs(r.s), "--", cmd)...)
			if err == nil && res.ExitCode != 0 {
				err = errf("eski sunucu: %s", firstLine(res.Stderr))
			}
			pw.CloseWithError(err)
			errc <- err
		}()
		gz, err := gzip.NewReader(pr)
		if err != nil {
			pr.CloseWithError(err)
			if e2 := <-errc; e2 != nil {
				return e2
			}
			return errf("aktarım başlamadı: %v", err)
		}
		cr := &countReader{r: gz}
		terr := r.userTar(cr)
		pr.CloseWithError(io.EOF)
		serr := <-errc
		if terr != nil {
			return terr
		}
		if serr != nil {
			return serr
		}
		moved = cr.n
	case migIsDir(r.a.Home.File):
		// klasör: yerelde tar'la (root okur) hesabın kimliğiyle aç
		src := filepath.Join(r.a.Home.File, filepath.FromSlash(r.a.Home.Member))
		args := []string{"-C", src, "-cf", "-", "--anchored"}
		for _, x := range migExclude {
			args = append(args, "--exclude=./"+x)
		}
		args = append(args, ".")
		pr, pw := io.Pipe()
		errc := make(chan error, 1)
		go func() {
			res, err := execx.RunIO(r.ctx, 48*time.Hour, execx.IO{Stdout: pw, Low: true}, "/usr/bin/tar", args...)
			if err == nil && res.ExitCode > 1 {
				err = errf("tar: %s", firstLine(res.Stderr))
			}
			pw.CloseWithError(err)
			errc <- err
		}()
		cr := &countReader{r: pr}
		terr := r.userTar(cr)
		pr.CloseWithError(io.EOF)
		serr := <-errc
		if terr != nil {
			return terr
		}
		if serr != nil {
			return serr
		}
		moved = cr.n
	default:
		in, err := migOpenArchive(r.a.Home.File)
		if err != nil {
			return err
		}
		defer in.Close()
		cr := &countReader{r: in}
		// arşivdeki adlar "./home/ali/…" biçimindeyse "." de bir bileşen sayılır
		pre, strip := r.a.Home.Member, r.a.Strip
		dotp := ""
		if r.a.Dot {
			dotp = "./"
			if pre != "" {
				strip++
			}
		}
		extra := []string{"--anchored", "--wildcards", "--no-wildcards-match-slash"}
		if strip > 0 {
			extra = append(extra, "--strip-components="+strconv.Itoa(strip))
		}
		for _, x := range migExclude {
			if pre != "" {
				extra = append(extra, "--exclude="+dotp+pre+"/"+x)
			} else {
				extra = append(extra, "--exclude="+dotp+x)
			}
		}
		if pre != "" {
			extra = append(extra, dotp+pre)
		}
		if err := r.userTar(cr, extra...); err != nil {
			return err
		}
		moved = cr.n
	}
	// setuid/setgid ve herkese yazma izinleri kaldırılır; SELinux etiketleri yenilenir
	_ = filepath.WalkDir(r.home(), func(p string, d fs.DirEntry, err error) error {
		if err != nil || d.Type()&fs.ModeSymlink != 0 {
			return nil
		}
		if fi, err := d.Info(); err == nil {
			m := fi.Mode()
			if m&(fs.ModeSetuid|fs.ModeSetgid) != 0 || m.Perm()&0o002 != 0 {
				_ = os.Chmod(p, m.Perm()&^0o002)
			}
		}
		return nil
	})
	_, _ = execx.Run(r.ctx, 2*time.Hour, "/usr/sbin/restorecon", "-R", r.home())
	r.step("files", "running", mmsg("%s aktarıldı", migSize(moved)))
	return nil
}

// ---------------------------------------------------------------- yapılandırma dosyaları

var (
	reWPDefine = regexp.MustCompile(`define\(\s*['"](DB_NAME|DB_USER|DB_PASSWORD)['"]\s*,\s*['"]([^'"]*)['"]\s*\)`)
	reEnvLine  = regexp.MustCompile(`(?m)^\s*(DB_DATABASE|DB_USERNAME|DB_PASSWORD)\s*=\s*"?([^"\r\n]*)"?\s*$`)
	reJoomla   = regexp.MustCompile(`public\s+\$(db|user|password)\s*=\s*'([^']*)'`)
)

// findConfigs sitelerdeki bilinen yapılandırma dosyalarını bulur (WordPress, Laravel .env, Joomla)
func (r *migRunner) findConfigs() {
	r.creds = map[string][2]string{}
	names := map[string]bool{"wp-config.php": true, ".env": true, "configuration.php": true}
	_ = filepath.WalkDir(r.home(), func(p string, d fs.DirEntry, err error) error {
		if err != nil {
			return nil
		}
		rel, _ := filepath.Rel(r.home(), p)
		if d.IsDir() {
			if strings.Count(rel, string(os.PathSeparator)) >= 4 || d.Name() == "node_modules" || d.Name() == "vendor" || d.Name() == "wp-content" {
				return filepath.SkipDir
			}
			return nil
		}
		if !names[d.Name()] || !d.Type().IsRegular() {
			return nil
		}
		fi, err := d.Info()
		if err != nil || fi.Size() > 512<<10 {
			return nil
		}
		b, err := os.ReadFile(p)
		if err != nil {
			return nil
		}
		v := map[string]string{}
		for _, m := range reWPDefine.FindAllStringSubmatch(string(b), -1) {
			v[m[1]] = m[2]
		}
		for _, m := range reEnvLine.FindAllStringSubmatch(string(b), -1) {
			v[map[string]string{"DB_DATABASE": "DB_NAME", "DB_USERNAME": "DB_USER", "DB_PASSWORD": "DB_PASSWORD"}[m[1]]] = m[2]
		}
		for _, m := range reJoomla.FindAllStringSubmatch(string(b), -1) {
			v[map[string]string{"db": "DB_NAME", "user": "DB_USER", "password": "DB_PASSWORD"}[m[1]]] = m[2]
		}
		if v["DB_NAME"] != "" {
			r.configs = append(r.configs, p)
			if v["DB_USER"] != "" {
				r.creds[v["DB_NAME"]] = [2]string{v["DB_USER"], v["DB_PASSWORD"]}
			}
		}
		return nil
	})
}

// rewriteConfigs hesap adı değiştiyse yapılandırmalardaki eski veritabanı/kullanıcı adlarını ve /home yolunu günceller
func (r *migRunner) rewriteConfigs() {
	if r.it.Source == r.it.Target {
		return
	}
	pairs := []string{"/home/" + r.it.Source + "/", "/home/" + r.it.Target + "/"}
	for o, n := range r.dbMap {
		if o != n {
			pairs = append(pairs, "'"+o+"'", "'"+n+"'", `"`+o+`"`, `"`+n+`"`, "="+o+"\n", "="+n+"\n")
		}
	}
	rep := strings.NewReplacer(pairs...)
	changed := []string{}
	for _, p := range r.configs {
		fi, err := os.Lstat(p)
		if err != nil || !fi.Mode().IsRegular() {
			continue
		}
		b, err := os.ReadFile(p)
		if err != nil {
			continue
		}
		nb := rep.Replace(string(b))
		if nb != string(b) {
			if os.WriteFile(p, []byte(nb), fi.Mode().Perm()) == nil {
				rel, _ := filepath.Rel(r.home(), p)
				changed = append(changed, rel)
			}
		}
	}
	if len(changed) > 0 {
		r.step("dbs", "running", mmsg("yeni adlar şu yapılandırma dosyalarına yazıldı: %s", strings.Join(changed, ", ")))
	}
}

// ---------------------------------------------------------------- veritabanları

func migSuffix(old, source string) string {
	s := strings.ToLower(strings.TrimPrefix(old, source+"_"))
	var b strings.Builder
	for _, c := range s {
		if (c >= 'a' && c <= 'z') || (c >= '0' && c <= '9') || c == '_' {
			b.WriteRune(c)
		} else {
			b.WriteByte('_')
		}
	}
	out := strings.Trim(b.String(), "_")
	if out == "" {
		out = "db"
	}
	if len(out) > 32 {
		out = out[:32]
	}
	return out
}

func migPassword() string {
	const cs = "ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789"
	b := make([]byte, 20)
	for i := range b {
		n, _ := rand.Int(rand.Reader, big.NewInt(int64(len(cs))))
		b[i] = cs[n.Int64()]
	}
	return string(b)
}

func callOp(ctx context.Context, name string, params any) (any, *Error) {
	op, ok := Get(name)
	if !ok {
		return nil, Errf("internal", "işlem yok: %s", name)
	}
	raw, _ := json.Marshal(params)
	return op.Run(ctx, raw)
}

type migDBUser struct {
	old, user, hash, plain string
	existed                bool
}

func (r *migRunner) db(d MigDB) error {
	suffix := migSuffix(d.Name, r.it.Source)
	newDB, e := fullName(r.st.Username, suffix)
	if e != nil {
		return e
	}
	if _, e := callOp(r.ctx, "db.create", map[string]any{"username": r.st.Username, "name": suffix}); e != nil {
		return errf("%s oluşturulamadı: %s", newDB, e.Message)
	}
	r.dbMap[d.Name] = newDB
	// uygulama kullanıcıları: eski sunucudaki yetkiler (ssh) ya da sitenin yapılandırma dosyası
	users := []*migDBUser{}
	seen := map[string]bool{}
	for _, uh := range d.Users {
		i := strings.LastIndex(uh, "@")
		if i <= 0 {
			continue
		}
		u, h := uh[:i], uh[i+1:]
		if !reMigDBUsr.MatchString(u) || seen[u] {
			continue
		}
		seen[u] = true
		nu, e := fullName(r.st.Username, migSuffix(u, r.it.Source))
		if e != nil {
			continue
		}
		mu := &migDBUser{old: u, user: nu}
		if r.s.Mode == "ssh" && regexp.MustCompile(`^[A-Za-z0-9_.%:-]{1,255}$`).MatchString(h) {
			if res, err := migSSH(r.ctx, r.s, 30*time.Second, "mysql -N -B -e "+shq("SHOW CREATE USER "+sqlStr(u)+"@"+sqlStr(h))); err == nil {
				if m := reMigHash.FindStringSubmatch(res.Stdout); m != nil {
					mu.hash = strings.ToUpper(m[1])
				}
			}
		}
		users = append(users, mu)
	}
	if c, ok := r.creds[d.Name]; ok && reMigDBUsr.MatchString(c[0]) {
		found := false
		for _, mu := range users {
			if mu.old == c[0] {
				mu.plain, found = c[1], true
			}
		}
		if !found && !seen[c[0]] {
			if nu, e := fullName(r.st.Username, migSuffix(c[0], r.it.Source)); e == nil {
				users = append(users, &migDBUser{old: c[0], user: nu, plain: c[1]})
			}
		}
	}
	if len(users) == 0 {
		nu, _ := fullName(r.st.Username, suffix)
		users = append(users, &migDBUser{user: nu})
	}
	for _, mu := range users {
		if mu.old != "" {
			r.dbMap[mu.old] = mu.user
		}
		if out, _ := sql(r.ctx, "SELECT COUNT(*) FROM mysql.user WHERE User="+sqlStr(mu.user)); strings.TrimSpace(out) != "0" {
			mu.existed = true
		} else {
			auth := ""
			switch {
			case mu.plain != "":
				auth = "IDENTIFIED BY " + sqlStr(mu.plain)
			case mu.hash != "":
				auth = "IDENTIFIED BY PASSWORD " + sqlStr(mu.hash)
			default:
				mu.plain = migPassword()
				auth = "IDENTIFIED BY " + sqlStr(mu.plain)
				r.created = append(r.created, mu.user+" "+mu.plain)
			}
			var q strings.Builder
			for _, h := range dbHosts {
				fmt.Fprintf(&q, "CREATE USER %s@%s %s WITH MAX_USER_CONNECTIONS %d;\n", sqlStr(mu.user), sqlStr(h), auth, dbMaxUserConn)
			}
			if _, err := sql(r.ctx, q.String()); err != nil {
				return errf("kullanıcı %s açılamadı: %v", mu.user, err)
			}
		}
		if _, e := callOp(r.ctx, "db.grant", map[string]any{"username": r.st.Username, "db": newDB, "user": mu.user, "level": "all"}); e != nil {
			return errf("yetki verilemedi (%s): %s", mu.user, e.Message)
		}
	}
	// içe aktarma uygulama kullanıcısıyla yapılır (root değil): dökümdeki LOAD DATA/INTO OUTFILE, GRANT ya da başka
	// veritabanına yazma bu kullanıcının yetkisini aşamaz; DEFINER'lar da bu kullanıcıya çevrilir. Parolası bilinmiyorsa
	// (yalnızca özeti var) içe aktarma süresince geçici parola verilir, sonra özet geri yazılır.
	imp := users[0]
	pass := imp.plain
	if imp.existed || pass == "" {
		out, err := sql(r.ctx, "SELECT Password FROM mysql.user WHERE User="+sqlStr(imp.user)+" AND Host='localhost'")
		hash := strings.TrimSpace(out)
		if err != nil || !regexp.MustCompile(`^\*[0-9A-F]{40}$`).MatchString(hash) {
			return errf("kullanıcı %s için içe aktarma hazırlanamadı (parola özeti okunamadı)", imp.user)
		}
		pass = migPassword()
		var q strings.Builder
		for _, h := range dbHosts {
			fmt.Fprintf(&q, "ALTER USER %s@%s IDENTIFIED BY %s;\n", sqlStr(imp.user), sqlStr(h), sqlStr(pass))
		}
		if _, err := sql(r.ctx, q.String()); err != nil {
			return errf("içe aktarma hazırlanamadı: %v", err)
		}
		defer func(u, h string) {
			var q strings.Builder
			for _, host := range dbHosts {
				fmt.Fprintf(&q, "ALTER USER %s@%s IDENTIFIED BY PASSWORD %s;\n", sqlStr(u), sqlStr(host), sqlStr(h))
			}
			_, _ = sql(context.Background(), q.String())
		}(imp.user, hash)
	}
	src, closeSrc, err := r.dbSource(d)
	if err != nil {
		return err
	}
	defer closeSrc()
	t0 := time.Now()
	cr := &countReader{r: src}
	res, err := execx.RunIO(r.ctx, 48*time.Hour, execx.IO{Stdin: migSQLFilter(cr, imp.user), Env: []string{"MYSQL_PWD=" + pass}, Low: true},
		"/usr/bin/mariadb", "--user="+imp.user, "--host=localhost", "--binary-mode", "--max-allowed-packet=1073741824",
		"--default-character-set=utf8mb4", newDB)
	if err != nil {
		return err
	}
	if res.ExitCode != 0 {
		return errf("içe aktarılamadı: %s", firstLine(res.Stderr))
	}
	r.step("dbs", "running", mmsg("%s → %s (%s, %s sn)", d.Name, newDB, migSize(cr.n), strconv.Itoa(int(time.Since(t0).Seconds()))))
	return nil
}

// dbSource döküm akışı: ssh'de mysqldump, dosyada .sql/.sql.gz, arşivde üye
func (r *migRunner) dbSource(d MigDB) (io.Reader, func(), error) {
	switch {
	case d.Src.Remote != "":
		if !reMigDB.MatchString(d.Src.Remote) {
			return nil, nil, errf("geçersiz veritabanı adı")
		}
		cmd := "mysqldump --single-transaction --quick --routines --triggers --events --hex-blob --no-tablespaces --default-character-set=utf8mb4 " + shq(d.Src.Remote) + " | gzip -1"
		pr, pw := io.Pipe()
		go func() {
			res, err := execx.RunIO(r.ctx, 48*time.Hour, execx.IO{Stdout: pw}, "/usr/bin/ssh", append(migSSHArgs(r.s), "--", cmd)...)
			if err == nil && res.ExitCode != 0 {
				err = errf("mysqldump: %s", firstLine(res.Stderr))
			}
			pw.CloseWithError(err)
		}()
		gz, err := gzip.NewReader(pr)
		if err != nil {
			pr.Close()
			return nil, nil, errf("döküm alınamadı: %v", err)
		}
		return gz, func() { pr.Close() }, nil
	case d.Src.Member == "":
		f, err := os.Open(d.Src.File)
		if err != nil {
			return nil, nil, err
		}
		return migMaybeGz(f, d.Src.File), func() { f.Close() }, nil
	default:
		in, err := migOpenArchive(d.Src.File)
		if err != nil {
			return nil, nil, err
		}
		tr := tar.NewReader(in)
		for {
			h, err := tr.Next()
			if err != nil {
				in.Close()
				return nil, nil, errf("arşivde bulunamadı: %s", d.Src.Member)
			}
			if strings.TrimPrefix(path.Clean("/"+h.Name), "/") == d.Src.Member && h.Typeflag == tar.TypeReg {
				return migMaybeGz(tr, d.Src.Member), func() { in.Close() }, nil
			}
		}
	}
}

func migMaybeGz(rd io.Reader, name string) io.Reader {
	br := bufio.NewReaderSize(rd, 1<<20)
	if h, _ := br.Peek(2); len(h) == 2 && h[0] == 0x1f && h[1] == 0x8b {
		if gz, err := gzip.NewReader(br); err == nil {
			return gz
		}
	}
	return br
}

var reDefiner = regexp.MustCompile("(?i)DEFINER\\s*=\\s*(`[^`]*`|'[^']*'|\"[^\"]*\"|[A-Za-z0-9_.$-]+|CURRENT_USER(\\(\\))?)(\\s*@\\s*(`[^`]*`|'[^']*'|\"[^\"]*\"|[A-Za-z0-9_.%$-]+))?")

// migSQLFilter dökümden başka veritabanına geçişi (USE, CREATE DATABASE) atar ve DEFINER'ları içe aktaran
// kullanıcıya çevirir
func migSQLFilter(in io.Reader, user string) io.Reader {
	pr, pw := io.Pipe()
	def := "DEFINER=`" + strings.ReplaceAll(user, "`", "") + "`@`localhost`"
	go func() {
		br := bufio.NewReaderSize(in, 4<<20)
		bw := bufio.NewWriterSize(pw, 4<<20)
		for {
			line, err := br.ReadString('\n')
			if len(line) > 0 {
				t := strings.TrimLeft(line, " \t")
				up := strings.ToUpper(t[:min(len(t), 20)])
				switch {
				case strings.HasPrefix(up, "USE "), strings.HasPrefix(up, "CREATE DATABASE"), strings.HasPrefix(up, "/*!40000 CREATE DATABASE"),
					strings.HasPrefix(up, "DROP DATABASE"):
					line = "-- (NonePanel: atlandı)\n"
				case !strings.HasPrefix(up, "INSERT") && strings.Contains(strings.ToUpper(line), "DEFINER"):
					line = reDefiner.ReplaceAllString(line, def)
				}
				if _, werr := bw.WriteString(line); werr != nil {
					pw.CloseWithError(werr)
					return
				}
			}
			if err != nil {
				if err == io.EOF {
					err = bw.Flush()
				}
				pw.CloseWithError(err)
				return
			}
		}
	}()
	return pr
}

// ---------------------------------------------------------------- DNS

func (r *migRunner) readSmall(src MigSrc) (string, error) {
	switch {
	case src.Remote != "":
		if !strings.HasPrefix(src.Remote, "/") || strings.Contains(src.Remote, "..") {
			return "", errf("geçersiz yol")
		}
		res, err := migSSH(r.ctx, r.s, 30*time.Second, "head -c 1048576 "+shq(src.Remote))
		if err != nil {
			return "", err
		}
		if res.ExitCode != 0 {
			return "", errf("%s", firstLine(res.Stderr))
		}
		return res.Stdout, nil
	case src.Member == "":
		f, err := os.Open(src.File)
		if err != nil {
			return "", err
		}
		defer f.Close()
		b, err := io.ReadAll(io.LimitReader(f, 1<<20))
		return string(b), err
	default:
		var out string
		in, err := migOpenArchive(src.File)
		if err != nil {
			return "", err
		}
		defer in.Close()
		tr := tar.NewReader(in)
		for {
			h, err := tr.Next()
			if err != nil {
				return "", errf("arşivde bulunamadı: %s", src.Member)
			}
			if strings.TrimPrefix(path.Clean("/"+h.Name), "/") == src.Member {
				b, err := io.ReadAll(io.LimitReader(tr, 1<<20))
				out = string(b)
				return out, err
			}
		}
	}
}

func (r *migRunner) dns() string {
	newIP := r.st.IP
	if newIP == "" {
		newIP = primaryIP()
	}
	state := "done"
	for zone, src := range r.a.Zones {
		if !r.st.hasDomain(zone) {
			continue
		}
		zres, e := callOp(r.ctx, "dns.zone.get", map[string]any{"zone": zone})
		if e != nil {
			r.step("dns", "running", mmsg("%s: bu sunucuda DNS bölgesi yok, kayıtlar alınmadı", zone))
			state = "warn"
			continue
		}
		text, err := r.readSmall(src)
		if err != nil {
			r.step("dns", "running", mmsg("%s: bölge okunamadı: %s", zone, err.Error()))
			state = "warn"
			continue
		}
		// bu sunucudaki bölgede olanlar: www'nin CNAME'i gibi varsayılanlar korunur, aynısı yeniden yazılmaz
		cur := map[string]map[string]string{} // tam ad → tür → değerler
		if b, err := json.Marshal(zres); err == nil {
			var z struct {
				RRSets []struct {
					FQDN    string   `json:"fqdn"`
					Type    string   `json:"type"`
					Records []string `json:"records"`
					Raw     []string `json:"raw"`
				} `json:"rrsets"`
			}
			_ = json.Unmarshal(b, &z)
			for _, x := range z.RRSets {
				n := strings.ToLower(x.FQDN) + "."
				if cur[n] == nil {
					cur[n] = map[string]string{}
				}
				v := append([]string{}, x.Raw...)
				sort.Strings(v)
				cur[n][x.Type] = strings.Join(v, "|")
			}
		}
		recs := parseZone(text, zone)
		old := map[string]bool{}
		for _, ip := range r.s.SrcIPs {
			old[ip] = true
		}
		for _, rr := range recs {
			if rr.Type == "A" && (rr.Name == zone+"." || rr.Name == "www."+zone+".") {
				for _, v := range rr.Values {
					old[v] = true
				}
			}
		}
		sets := map[[2]string]*zoneRR{}
		keys := [][2]string{}
		for _, rr := range recs {
			if rr.Type == "SOA" || (rr.Type == "NS" && rr.Name == zone+".") {
				continue
			}
			vals := []string{}
			for _, v := range rr.Values {
				switch rr.Type {
				case "A":
					if old[v] {
						v = newIP
					}
				case "AAAA":
					if old[v] {
						continue // eski sunucunun IPv6'sı: bu sunucuda karşılığı yok
					}
				case "TXT":
					for ip := range old {
						v = strings.ReplaceAll(v, "ip4:"+ip, "ip4:"+newIP)
					}
				}
				vals = append(vals, v)
			}
			if len(vals) == 0 {
				continue
			}
			k := [2]string{rr.Name, rr.Type}
			if sets[k] == nil {
				sets[k] = &zoneRR{Name: rr.Name, Type: rr.Type, TTL: rr.TTL}
				keys = append(keys, k)
			}
			sets[k].Values = append(sets[k].Values, vals...)
		}
		ok, bad := 0, 0
		for _, k := range keys {
			rs := sets[k]
			if c := cur[rs.Name]; c != nil {
				if _, hasCNAME := c["CNAME"]; hasCNAME && rs.Type != "CNAME" && migAllEqual(rs.Values, newIP) {
					continue // ör. www: bu sunucuda zaten aynı yere CNAME
				}
				if rs.Type == "CNAME" && (c["A"] != "" || c["AAAA"] != "") {
					// eski sunucuda CNAME, burada A: eskisi geçerli (adres değil, yönlendirme)
					_, _ = callOp(r.ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": rs.Name, "type": "A", "records": []string{}})
					_, _ = callOp(r.ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": rs.Name, "type": "AAAA", "records": []string{}})
				}
			}
			ttl := rs.TTL
			if ttl < 60 || ttl > 604800 {
				ttl = 0
			}
			if _, e := callOp(r.ctx, "dns.rrset.set", map[string]any{"zone": zone, "name": rs.Name, "type": rs.Type, "ttl": ttl, "records": rs.Values}); e != nil {
				bad++
				r.step("dns", "running", mmsg("%s %s %s: %s", zone, strings.TrimSuffix(rs.Name, "."), rs.Type, e.Message))
				continue
			}
			ok++
		}
		r.step("dns", "running", mmsg("%s: %s kayıt kümesi alındı (eski sunucunun IP'si %s ile değiştirildi)", zone, strconv.Itoa(ok), newIP))
		if bad > 0 {
			state = "warn"
		}
	}
	return state
}

func (s AccountState) hasDomain(d string) bool {
	if s.Domain == d {
		return true
	}
	for _, x := range s.Domains {
		if x.Name == d {
			return true
		}
	}
	return false
}

// ---------------------------------------------------------------- zamanlanmış görevler

func (r *migRunner) cron() string {
	text, err := r.readSmall(*r.a.CronSrc)
	if err != nil {
		r.step("cron", "running", mmsg("okunamadı: %s", err.Error()))
		return "warn"
	}
	added, bad := 0, 0
	state := "done"
	rep := strings.NewReplacer("/home/"+r.it.Source+"/", "/home/"+r.it.Target+"/")
	for _, line := range strings.Split(text, "\n") {
		l := strings.TrimSpace(line)
		if l == "" || strings.HasPrefix(l, "#") || regexp.MustCompile(`^[A-Za-z_][A-Za-z0-9_]*\s*=`).MatchString(l) {
			continue
		}
		f := strings.Fields(l)
		var sched, cmd string
		if strings.HasPrefix(f[0], "@") {
			if f[0] == "@reboot" {
				r.step("cron", "running", mmsg("@reboot görevi alınmadı: %s", l))
				bad++
				continue
			}
			sched, cmd = f[0], cronRest(l, 1)
		} else if len(f) >= 6 {
			sched = strings.Join(f[:5], " ")
			cmd = cronRest(l, 5)
		} else {
			bad++
			continue
		}
		cmd = rep.Replace(cmd)
		res, e := callOp(r.ctx, "acron.add", map[string]any{"username": r.st.Username, "schedule": sched, "command": cmd, "label": "taşındı"})
		if e != nil {
			r.step("cron", "running", mmsg("alınamadı (%s): %s", l, e.Message))
			bad++
			continue
		}
		if j, ok := res.(AcctCron); ok {
			off := false
			_, _ = callOp(r.ctx, "acron.update", map[string]any{"username": r.st.Username, "id": j.ID, "enabled": off})
		}
		added++
	}
	if bad > 0 {
		state = "warn"
	}
	r.step("cron", "running", mmsg("%s görev eklendi, kapalı bırakıldı: alan adını bu sunucuya yönlendirdikten sonra Zamanlanmış görevler'den aç (iki sunucuda birden çalışmasın)", strconv.Itoa(added)))
	return state
}

// cronRest satırdan ilk n alanı atlayıp kalan komutu döndürür (komuttaki boşluklar korunur)
func cronRest(l string, n int) string {
	i := 0
	for k := 0; k < n; k++ {
		for i < len(l) && (l[i] == ' ' || l[i] == '\t') {
			i++
		}
		for i < len(l) && l[i] != ' ' && l[i] != '\t' {
			i++
		}
	}
	return strings.TrimSpace(l[i:])
}

func migSize(n int64) string {
	switch {
	case n >= 1<<30:
		return strconv.FormatFloat(float64(n)/(1<<30), 'f', 1, 64) + " GB"
	case n >= 1<<20:
		return strconv.FormatFloat(float64(n)/(1<<20), 'f', 1, 64) + " MB"
	default:
		return strconv.FormatInt((n+1023)/1024, 10) + " KB"
	}
}

func migAllEqual(v []string, x string) bool {
	for _, s := range v {
		if s != x {
			return false
		}
	}
	return len(v) > 0
}

// ---------------------------------------------------------------- e-posta (CWP: postfix veritabanı + /var/vmail)

var reMigVmail = regexp.MustCompile(`^[A-Za-z0-9._@+-]+(/[A-Za-z0-9._@+-]+)*$`)

// mailHash CWP'nin özetini Dovecot biçimine çevirir ($1$, $5$, $6$ crypt; {ŞEMA} önekliler olduğu gibi)
func mailHash(h string) string {
	switch {
	case strings.HasPrefix(h, "{"):
		return h
	case strings.HasPrefix(h, "$2y$"), strings.HasPrefix(h, "$2b$"), strings.HasPrefix(h, "$2a$"):
		return "{BLF-CRYPT}" + h
	case strings.HasPrefix(h, "$1$"), strings.HasPrefix(h, "$5$"), strings.HasPrefix(h, "$6$"):
		return "{CRYPT}" + h
	}
	return ""
}

func (r *migRunner) mail() string {
	state := "done"
	moved, made := 0, 0
	lim := loadMail().limits(r.st.Username)
	for _, b := range r.a.MailBox {
		at := strings.LastIndex(b.Addr, "@")
		local, dom := b.Addr[:at], b.Addr[at+1:]
		if !r.st.hasDomain(dom) {
			r.step("mail", "running", mmsg("%s: alan adı bu hesapta yok, atlandı", b.Addr))
			state = "warn"
			continue
		}
		hash := mailHash(b.Hash)
		mb := int(b.QuotaB / 1048576)
		if lim.BoxMB >= 0 && (mb == 0 || mb > lim.BoxMB) {
			mb = lim.BoxMB
		}
		if e := mailImportBox(r.ctx, r.st, dom, local, hash, mb); e != nil && e.Code != "conflict" {
			r.step("mail", "running", mmsg("%s: %s", b.Addr, e.Message))
			state = "warn"
			continue
		} else if e == nil {
			made++
		} // kutu zaten varsa (yeniden çalıştırma) yalnızca yeni iletiler eklenir
		if hash == "" {
			r.step("mail", "running", mmsg("%s: eski parola biçimi tanınmadı; kutu kapalı açıldı, panelden yeni parola ver", b.Addr))
			state = "warn"
		}
		// iletiler: /var/vmail/<maildir> → /home/<hesap>/mail/<alan>/<kutu>/Maildir (hesabın kimliğiyle)
		src := "/var/vmail/" + b.Dir
		if b.Dir == "" || !reMigVmail.MatchString(b.Dir) || strings.Contains(b.Dir, "..") {
			src = "/var/vmail/" + dom + "/" + local
		}
		dst := filepath.Join(r.home(), "mail", dom, local, "Maildir")
		if err := os.MkdirAll(dst, 0o700); err == nil {
			_ = os.Lchown(dst, r.st.UID, r.st.GID)
		}
		cmd := "cd " + shq(src) + " && tar -cf - --exclude=./dovecot.index* --exclude=./dovecot-uidlist --exclude=./dovecot.list.index* --exclude=./maildirsize . 2>/dev/null | gzip -1"
		pr, pw := io.Pipe()
		errc := make(chan error, 1)
		go func() {
			res, err := execx.RunIO(r.ctx, 24*time.Hour, execx.IO{Stdout: pw}, "/usr/bin/ssh", append(migSSHArgs(r.s), "--", cmd)...)
			if err == nil && res.ExitCode != 0 {
				err = errf("eski sunucu: %s", firstLine(res.Stderr))
			}
			pw.CloseWithError(err)
			errc <- err
		}()
		gz, err := gzip.NewReader(pr)
		if err != nil {
			pr.CloseWithError(err)
			<-errc
			r.step("mail", "running", mmsg("%s: iletiler alınamadı (klasör yok ya da boş)", b.Addr))
			state = "warn"
			continue
		}
		cr := &countReader{r: gz}
		terr := r.userTarTo(cr, dst)
		pr.CloseWithError(io.EOF)
		<-errc
		if terr != nil {
			r.step("mail", "running", mmsg("%s: %s", b.Addr, terr.Error()))
			state = "warn"
			continue
		}
		moved++
		r.step("mail", "running", mmsg("%s (%s)", b.Addr, migSize(cr.n)))
	}
	_, _ = execx.Run(r.ctx, time.Hour, "/usr/sbin/restorecon", "-R", filepath.Join(r.home(), "mail"))
	for _, b := range r.a.MailBox {
		_, _ = execx.Run(r.ctx, 5*time.Minute, "/usr/bin/doveadm", "quota", "recalc", "-u", b.Addr)
	}
	for _, al := range r.a.MailAl {
		at := strings.LastIndex(al.Addr, "@")
		if !r.st.hasDomain(al.Addr[at+1:]) {
			continue
		}
		if _, e := callOp(r.ctx, "mail.alias.set", map[string]any{"username": r.st.Username, "domain": al.Addr[at+1:], "local": al.Addr[:at], "to": al.To}); e != nil {
			r.step("mail", "running", mmsg("%s: %s", al.Addr, e.Message))
			state = "warn"
		}
	}
	r.step("mail", "running", mmsg("%s kutu açıldı, %s kutunun iletileri taşındı, %s yönlendirme. Kutular eski parolalarıyla çalışır; MX kaydını bu sunucuya çevirince yeni e-postalar buraya gelir.", strconv.Itoa(made), strconv.Itoa(moved), strconv.Itoa(len(r.a.MailAl))))
	return state
}
