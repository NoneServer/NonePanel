package ops

// Yedekleme (karar #86) — 1. aşama: sunucu içi yedek (CWP gibi, hesap başına .tar.gz).
//
// Yerleşim: <dizin>/<çalıştırma>/  (çalıştırma = 20261211-0330, aynı dakikada ikinci: -02)
//   manifest.json       ne zaman, etiketler (daily/weekly/monthly/manual), hesaplar, boyut, sha256
//   <hesap>.tar.gz      meta/account.json, meta/dns/<bölge>.zone, meta/db-users.sql,
//                       db/<veritabanı>.sql, home/<hesap>/… (tmp hariç, ACL'lerle)
//   _server.tar.gz      panel ve sunucu ayarları (felaket kurtarma; elle geri yüklenir)
// Saklama: en yeni N günlük, N haftalık, N aylık çalıştırma tutulur (bir çalıştırma birden çok
// etikete sahip olabilir); elle alınanlardan en yeni 5'i. Kalanlar silinir.
// Geri yükleme: dosyalar hesabın kendi kullanıcısıyla (setpriv) açılır — arşivdeki bağlantılar
// hesabın dışına yazamaz; veritabanı geri yüklenmeden önce mevcut hali karantinaya alınır.
// İşler arka planda, aynı anda tek iş; durum ve günlük /var/lib/nonepanel/backup-jobs.json.

import (
	"archive/tar"
	"bufio"
	"bytes"
	"compress/gzip"
	"context"
	"crypto/rand"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"path"
	"path/filepath"
	"regexp"
	"runtime"
	"sort"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

var (
	backupCfgFile   = "/etc/nonepanel/backup.json"
	backupJobsFile  = "/var/lib/nonepanel/backup-jobs.json"
	backupSchedFile = "/var/lib/nonepanel/backup-sched.json"
	backupMu        sync.Mutex // iş durumu
	backupCur       *BackupJob
	backupJobs      []*BackupJob
	backupBase      = context.Background()
	reRunID         = regexp.MustCompile(`^[0-9]{8}-[0-9]{4}(-[0-9]{2})?$`)
	reBackupTime    = regexp.MustCompile(`^([01][0-9]|2[0-3]):([0-5][0-9])$`)
	reBackupDir     = regexp.MustCompile(`^/[A-Za-z0-9._/-]+$`)
	reRelPath       = regexp.MustCompile(`^[^\x00-\x1f]*$`)
	pdnsDB          = "/var/lib/pdns/pdns.sqlite3"
	reGrant         = regexp.MustCompile("^GRANT (.+) ON (\\S+) TO `([^`]+)`@")
)

const backupManualKeep = 5

type BackupSettings struct {
	Local       bool     `json:"local"` // sunucu içi yedek (zamanlanmış) açık
	Dir         string   `json:"dir"`
	Time        string   `json:"time"` // SS:DD, sunucu saatiyle
	KeepDaily   int      `json:"keep_daily"`
	KeepWeekly  int      `json:"keep_weekly"`
	KeepMonthly int      `json:"keep_monthly"`
	Files       bool     `json:"files"`
	Databases   bool     `json:"databases"`
	Server      bool     `json:"server"`  // panel/sunucu ayarları arşivi
	Exclude     []string `json:"exclude"` // hesap yedeğine konmayacak hesaplar
	Saved       bool     `json:"saved"`
}

type BackupArchive struct {
	Size     int64    `json:"size"`
	SHA256   string   `json:"sha256"`
	DBs      []string `json:"dbs,omitempty"`
	Dirs     []string `json:"dirs,omitempty"` // ana dizindeki klasör ve dosyalar (seçerek geri yükleme için)
	Files    bool     `json:"files"`
	Warnings []Msg    `json:"warnings,omitempty"`
	Error    *Msg     `json:"error,omitempty"`
}

type BackupManifest struct {
	ID       string                   `json:"id"`
	Started  time.Time                `json:"started"`
	Finished *time.Time               `json:"finished,omitempty"`
	Tags     []string                 `json:"tags"`
	Accounts map[string]BackupArchive `json:"accounts"`
	Server   *BackupArchive           `json:"server,omitempty"`
}

type BackupJob struct {
	ID       string     `json:"id"`
	Kind     string     `json:"kind"` // backup | restore
	Title    Msg        `json:"title"`
	Started  time.Time  `json:"started"`
	Finished *time.Time `json:"finished,omitempty"`
	State    string     `json:"state"` // running | ok | partial | failed
	Progress *Msg       `json:"progress,omitempty"`
	Log      []logLine  `json:"log"`
	Run      string     `json:"run,omitempty"`
	Account  string     `json:"account,omitempty"` // müşteri işi: yalnızca bu hesap görebilir (karar #92)
}

type logLine struct {
	At time.Time `json:"at"`
	M  Msg       `json:"m"`
}

// UnmarshalJSON eski düz metin günlük satırlarını da okur
func (l *logLine) UnmarshalJSON(b []byte) error {
	var s string
	if json.Unmarshal(b, &s) == nil {
		*l = logLine{M: Msg{F: strings.ReplaceAll(s, "%", "%%")}}
		return nil
	}
	type raw logLine
	var r raw
	if err := json.Unmarshal(b, &r); err != nil {
		return err
	}
	*l = logLine(r)
	return nil
}

// view işi isteğin dilinde metne çevirir (panel düz metin alır)
func (j *BackupJob) view(ctx context.Context, lastOnly bool) map[string]any {
	lines := j.Log
	if lastOnly && len(lines) > 1 {
		lines = lines[len(lines)-1:]
	}
	log := make([]string, 0, len(lines))
	for _, l := range lines {
		t := l.M.Text(ctx)
		if !l.At.IsZero() {
			t = l.At.In(time.Local).Format("15:04:05") + " " + t
		}
		log = append(log, t)
	}
	out := map[string]any{"id": j.ID, "kind": j.Kind, "title": j.Title.Text(ctx), "started": j.Started, "finished": j.Finished,
		"state": j.State, "log": log, "run": j.Run, "progress": ""}
	if j.Progress != nil {
		out["progress"] = j.Progress.Text(ctx)
	}
	return out
}

// archiveView manifest kaydını isteğin dilinde döndürür
func archiveView(ctx context.Context, a BackupArchive) map[string]any {
	e := ""
	if a.Error != nil {
		e = a.Error.Text(ctx)
	}
	return map[string]any{"size": a.Size, "sha256": a.SHA256, "dbs": a.DBs, "dirs": a.Dirs, "files": a.Files, "warnings": msgsText(ctx, a.Warnings), "error": e}
}

func manifestView(ctx context.Context, m *BackupManifest) map[string]any {
	acc := map[string]any{}
	for u, a := range m.Accounts {
		acc[u] = archiveView(ctx, a)
	}
	out := map[string]any{"id": m.ID, "started": m.Started, "finished": m.Finished, "tags": m.Tags, "accounts": acc, "server": nil}
	if m.Server != nil {
		out["server"] = archiveView(ctx, *m.Server)
	}
	return out
}

func init() {
	register(Op{Name: "backup.status", ReadOnly: true, Run: backupStatus})
	register(Op{Name: "backup.settings.set", Run: backupSettingsSet})
	register(Op{Name: "backup.run", Run: backupRunOp})
	register(Op{Name: "backup.runs", ReadOnly: true, Run: backupRunsOp})
	register(Op{Name: "backup.restore", Run: backupRestoreOp})
	register(Op{Name: "backup.delete", Run: backupDeleteOp})
	register(Op{Name: "backup.job", ReadOnly: true, Run: backupJobOp})
}

func loadBackup() BackupSettings {
	s := BackupSettings{}
	if b, err := os.ReadFile(backupCfgFile); err == nil {
		_ = json.Unmarshal(b, &s)
	}
	if !s.Saved {
		s = BackupSettings{Dir: "/backup", Time: "03:30", KeepDaily: 7, KeepWeekly: 4, KeepMonthly: 3, Files: true, Databases: true, Server: true}
	}
	if s.Exclude == nil {
		s.Exclude = []string{}
	}
	return s
}

// validBackupDir yedek dizini sistem dizinlerinden biri ya da içi olamaz
func validBackupDir(d string) error {
	if !reBackupDir.MatchString(d) || filepath.Clean(d) != d || d == "/" || strings.Contains(d, "..") {
		return errf("geçersiz dizin: tam yol olmalı (ör. /backup)")
	}
	for _, bad := range []string{"/bin", "/boot", "/dev", "/etc", "/home", "/lib", "/lib64", "/proc", "/root", "/run", "/sbin", "/sys", "/tmp", "/usr", "/opt", "/var/lib", "/var/log", "/var/tmp", "/var/run", "/srv/www"} {
		if d == bad || strings.HasPrefix(d, bad+"/") {
			return errf("yedek dizini %s altında olamaz", bad)
		}
	}
	return nil
}

// ------------------------------------------------------------------ işler

func newJob(kind string, title Msg, account string) (*BackupJob, *Error) {
	backupMu.Lock()
	defer backupMu.Unlock()
	if backupCur != nil {
		// başlık başka hesabın adını içerebilir; müşteri panelinde de görünür
		return nil, Errf("busy", "başka bir yedekleme işi sürüyor; birkaç dakika sonra yeniden dene")
	}
	b := make([]byte, 4)
	_, _ = rand.Read(b)
	j := &BackupJob{ID: time.Now().Format("20060102150405") + "-" + hex.EncodeToString(b), Kind: kind, Title: title, Account: account, Started: time.Now().UTC(), State: "running", Log: []logLine{}}
	backupCur = j
	return j, nil
}

func (j *BackupJob) logf(format string, a ...any) {
	backupMu.Lock()
	defer backupMu.Unlock()
	j.Log = append(j.Log, logLine{At: time.Now().UTC(), M: newMsg(format, a...)})
	if len(j.Log) > 400 {
		j.Log = append(j.Log[:1], j.Log[len(j.Log)-399:]...)
	}
}

func (j *BackupJob) progress(format string, a ...any) {
	m := newMsg(format, a...)
	backupMu.Lock()
	j.Progress = &m
	backupMu.Unlock()
}

func (j *BackupJob) finish(state string) {
	backupMu.Lock()
	now := time.Now().UTC()
	j.Finished, j.State, j.Progress = &now, state, nil
	backupCur = nil
	backupJobs = append(loadJobsLocked(), j)
	if len(backupJobs) > 40 {
		backupJobs = backupJobs[len(backupJobs)-40:]
	}
	b, _ := json.MarshalIndent(backupJobs, "", " ")
	backupMu.Unlock()
	_ = os.MkdirAll("/var/lib/nonepanel", 0o711)
	_ = writeFileAtomic(backupJobsFile, b, 0o600)
}

func loadJobsLocked() []*BackupJob {
	if backupJobs != nil {
		return backupJobs
	}
	out := []*BackupJob{}
	if b, err := os.ReadFile(backupJobsFile); err == nil {
		_ = json.Unmarshal(b, &out)
	}
	return out
}

// ------------------------------------------------------------------ yedek alma

func diskFree(dir string) (free, total uint64) {
	for d := dir; ; d = filepath.Dir(d) {
		var st syscall.Statfs_t
		if syscall.Statfs(d, &st) == nil {
			return st.Bavail * uint64(st.Bsize), st.Blocks * uint64(st.Bsize)
		}
		if d == "/" {
			return 0, 0
		}
	}
}

func newRunID(dir string, at time.Time) string {
	base := at.Format("20060102-1504")
	id := base
	for i := 2; i < 100; i++ {
		if _, err := os.Stat(filepath.Join(dir, id)); os.IsNotExist(err) {
			return id
		}
		id = fmt.Sprintf("%s-%02d", base, i)
	}
	return id
}

func loadManifest(dir, id string) (*BackupManifest, error) {
	b, err := os.ReadFile(filepath.Join(dir, id, "manifest.json"))
	if err != nil {
		return nil, err
	}
	m := &BackupManifest{}
	return m, json.Unmarshal(b, m)
}

func saveManifest(dir string, m *BackupManifest) error {
	b, _ := json.MarshalIndent(m, "", " ")
	return writeFileAtomic(filepath.Join(dir, m.ID, "manifest.json"), b, 0o600)
}

func listRuns(dir string) []*BackupManifest {
	ents, _ := os.ReadDir(dir)
	out := []*BackupManifest{}
	for _, e := range ents {
		if !e.IsDir() || !reRunID.MatchString(e.Name()) {
			continue
		}
		if m, err := loadManifest(dir, e.Name()); err == nil && m.ID == e.Name() {
			out = append(out, m)
		}
	}
	sort.Slice(out, func(i, j int) bool { return out[i].ID > out[j].ID })
	return out
}

func hasTag(m *BackupManifest, t string) bool {
	for _, x := range m.Tags {
		if x == t {
			return true
		}
	}
	return false
}

// runTags zamanlanmış bir çalıştırmanın etiketleri: her zaman günlük; son 6,5 günde haftalık yoksa
// haftalık; bu ay aylık yoksa aylık (sunucu o gün kapalı olsa da kaçmaz)
func runTags(prev []*BackupManifest, now time.Time) []string {
	tags := []string{"daily"}
	weekly, monthly := true, true
	for _, m := range prev {
		if m.Finished == nil {
			continue
		}
		if hasTag(m, "weekly") && now.Sub(m.Started) < 156*time.Hour {
			weekly = false
		}
		if hasTag(m, "monthly") && m.Started.In(time.Local).Format("2006-01") == now.Format("2006-01") {
			monthly = false
		}
	}
	if weekly {
		tags = append(tags, "weekly")
	}
	if monthly {
		tags = append(tags, "monthly")
	}
	return tags
}

// pruneRuns saklama kuralına göre fazla çalıştırmaları siler; silinenleri döndürür
func pruneRuns(dir string, s BackupSettings, keepID string) []string {
	runs := listRuns(dir)
	keep := map[string]bool{keepID: true}
	cnt := map[string]int{}
	limit := map[string]int{"daily": s.KeepDaily, "weekly": s.KeepWeekly, "monthly": s.KeepMonthly, "manual": backupManualKeep}
	for _, m := range runs { // yeniden eskiye
		if m.Finished == nil {
			if time.Since(m.Started) < 24*time.Hour {
				keep[m.ID] = true // belki hâlâ sürüyor
			}
			continue
		}
		for _, t := range m.Tags {
			if cnt[t] < limit[t] {
				cnt[t]++
				keep[m.ID] = true
			}
		}
	}
	deleted := []string{}
	ents, _ := os.ReadDir(dir)
	for _, e := range ents {
		if e.IsDir() && reRunID.MatchString(e.Name()) && !keep[e.Name()] {
			if os.RemoveAll(filepath.Join(dir, e.Name())) == nil {
				deleted = append(deleted, e.Name())
			}
		}
	}
	return deleted
}

// pruneAccountArchives hesap bazında yedek tutma süresi (paket özelliği "backups", karar #136): süresi
// geçen çalıştırmalardan yalnızca o hesabın arşivi silinir; sunucunun genel saklama kuralı ayrıca geçerli.
func pruneAccountArchives(dir, keepID string, now time.Time) []string {
	states, err := allStates()
	if err != nil {
		return nil
	}
	days := map[string]int{}
	for _, st := range states {
		if st.BackupDays > 0 {
			days[st.Username] = st.BackupDays
		}
	}
	if len(days) == 0 {
		return nil
	}
	deleted := []string{}
	for _, m := range listRuns(dir) {
		if m.ID == keepID || m.Finished == nil {
			continue
		}
		changed := false
		for acct := range m.Accounts {
			d, ok := days[acct]
			if !ok || now.Sub(m.Started) < time.Duration(d)*24*time.Hour {
				continue
			}
			if err := os.Remove(filepath.Join(dir, m.ID, acct+".tar.gz")); err != nil && !os.IsNotExist(err) {
				continue
			}
			delete(m.Accounts, acct)
			changed = true
			deleted = append(deleted, m.ID+"/"+acct)
		}
		if changed {
			_ = saveManifest(dir, m)
		}
	}
	return deleted
}

// writeTarGz tar'ı (düşük öncelikle) çalıştırır, çıktısını gzip'leyip dosyaya yazar; boyut ve sha256 döner.
// tar'ın 1 çıkış kodu (yedek sırasında değişen dosya) uyarıdır.
func writeTarGz(ctx context.Context, out string, args ...string) (int64, string, []Msg, error) {
	f, err := os.OpenFile(out+".part", os.O_CREATE|os.O_TRUNC|os.O_WRONLY, 0o600)
	if err != nil {
		return 0, "", nil, err
	}
	pr, pw := io.Pipe()
	h := sha256.New()
	cw := &countWriter{}
	done := make(chan error, 1)
	go func() {
		runtime.LockOSThread() // sıkıştırma da düşük öncelikle (nice iş parçacığı başınadır)
		defer runtime.UnlockOSThread()
		execx.LowPriority(syscall.Gettid())
		bw := bufio.NewWriterSize(io.MultiWriter(f, h, cw), 1<<20)
		gz, _ := gzip.NewWriterLevel(bw, 6)
		_, err := io.Copy(gz, pr)
		if e := gz.Close(); err == nil {
			err = e
		}
		if e := bw.Flush(); err == nil {
			err = e
		}
		pr.CloseWithError(err)
		done <- err
	}()
	r, err := execx.RunIO(ctx, 12*time.Hour, execx.IO{Stdout: pw, Low: true}, "/usr/bin/tar", append([]string{"--create", "--file=-", "--acls", "--numeric-owner", "--warning=no-file-changed", "--warning=no-file-removed", "--warning=no-file-shrank"}, args...)...)
	pw.CloseWithError(err)
	gerr := <-done
	syncErr := f.Sync()
	f.Close()
	warn := []Msg{}
	if err == nil && r.ExitCode == 1 {
		warn = append(warn, newMsg("bazı dosyalar yedek sırasında değişti"))
	} else if err == nil && r.ExitCode != 0 {
		err = errf("tar: %s", firstLine(r.Stderr))
	}
	if err == nil {
		err = gerr
	}
	if err == nil {
		err = syncErr
	}
	if err != nil {
		os.Remove(out + ".part")
		return 0, "", warn, err
	}
	if err := os.Rename(out+".part", out); err != nil {
		return 0, "", warn, err
	}
	return cw.n, hex.EncodeToString(h.Sum(nil)), warn, nil
}

type countWriter struct{ n int64 }

func (c *countWriter) Write(p []byte) (int, error) { c.n += int64(len(p)); return len(p), nil }

// accountDatabases hesabın veritabanları
func accountDatabases(ctx context.Context, u string) ([]string, error) {
	out, err := sql(ctx, "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE "+likePrefix(u))
	if err != nil {
		return nil, err
	}
	l := strings.Fields(out)
	sort.Strings(l)
	return l, nil
}

// dbUsersSQL hesabın veritabanı kullanıcılarını ve yetkilerini yeniden oluşturacak SQL
func dbUsersSQL(ctx context.Context, u string) (string, error) {
	out, err := sql(ctx, "SELECT CONCAT(QUOTE(User),'@',QUOTE(Host)) FROM mysql.user WHERE User LIKE "+likePrefix(u))
	if err != nil {
		return "", err
	}
	var b strings.Builder
	for _, who := range strings.Fields(out) {
		cu, err := sql(ctx, "SHOW CREATE USER "+who)
		if err != nil {
			return "", err
		}
		if s := strings.TrimSpace(cu); strings.HasPrefix(s, "CREATE USER ") {
			b.WriteString("CREATE USER IF NOT EXISTS " + strings.TrimPrefix(s, "CREATE USER ") + ";\n")
		}
		gr, err := sql(ctx, "SHOW GRANTS FOR "+who)
		if err != nil {
			return "", err
		}
		for _, g := range strings.Split(strings.TrimSpace(gr), "\n") {
			if g = strings.TrimSpace(g); strings.HasPrefix(g, "GRANT ") && !strings.Contains(g, "IDENTIFIED BY") {
				b.WriteString(g + ";\n")
			}
		}
	}
	return b.String(), nil
}

func accountZones(st AccountState) []string {
	z := []string{st.Domain}
	for _, d := range st.Domains {
		if d.Kind == "addon" {
			z = append(z, d.Name)
		}
	}
	return z
}

// stageAccount hesabın meta verisini ve veritabanı dökümlerini stage/{meta,db} altına yazar
func stageAccount(ctx context.Context, j *BackupJob, stage string, st AccountState, databases bool) (dbs []string, warns []Msg, err error) {
	u := st.Username
	_ = os.RemoveAll(stage)
	if err := os.MkdirAll(filepath.Join(stage, "meta", "dns"), 0o700); err != nil {
		return nil, nil, err
	}
	_ = os.MkdirAll(filepath.Join(stage, "db"), 0o700)
	if b, err := os.ReadFile(statePath(u)); err == nil {
		_ = os.WriteFile(filepath.Join(stage, "meta", "account.json"), b, 0o600)
	}
	for _, z := range accountZones(st) {
		var txt string
		if err := pdns(ctx, "GET", "/zones/"+zoneID(z)+"/export", nil, &txt); err == nil {
			_ = os.WriteFile(filepath.Join(stage, "meta", "dns", z+".zone"), []byte(txt), 0o600)
		}
	}
	if !databases {
		return nil, nil, nil
	}
	if q, err := dbUsersSQL(ctx, u); err == nil {
		_ = os.WriteFile(filepath.Join(stage, "meta", "db-users.sql"), []byte(q), 0o600)
	} else {
		warns = append(warns, newMsg("veritabanı kullanıcıları: %v", err))
	}
	list, err := accountDatabases(ctx, u)
	if err != nil {
		warns = append(warns, newMsg("veritabanları listelenemedi: %v", err))
	}
	for _, d := range list {
		f, err := os.OpenFile(filepath.Join(stage, "db", d+".sql"), os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
		if err != nil {
			warns = append(warns, newMsg("%s: %v", d, err))
			continue
		}
		bw := bufio.NewWriterSize(f, 1<<20)
		r, err := execx.RunIO(ctx, 6*time.Hour, execx.IO{Stdout: bw, Low: true}, "/usr/bin/mariadb-dump", "--protocol=socket", "--single-transaction", "--quick", "--routines", "--triggers", "--events", "--hex-blob", "--databases", d)
		_ = bw.Flush()
		f.Close()
		if err == nil && r.ExitCode != 0 {
			err = errf("%s", firstLine(r.Stderr))
		}
		if err != nil {
			os.Remove(filepath.Join(stage, "db", d+".sql"))
			warns = append(warns, newMsg("%s: %v", d, err))
			j.logf("%s: %s veritabanı yedeklenemedi: %v", u, d, err)
			continue
		}
		dbs = append(dbs, d)
	}
	pdbs, pwarns := pgStage(ctx, j, stage, u) // PostgreSQL (#113)
	return append(dbs, pdbs...), append(warns, pwarns...), nil
}

// homeMembers hesabın ana dizinindeki öğeler (tmp hariç)
func homeMembers(u string) ([]string, error) {
	ents, err := os.ReadDir(filepath.Join(homeRoot, u))
	out := []string{}
	for _, e := range ents {
		if e.Name() != "tmp" {
			out = append(out, e.Name())
		}
	}
	return out, err
}

func backupAccount(ctx context.Context, j *BackupJob, runDir string, st AccountState, s BackupSettings) BackupArchive {
	a := BackupArchive{}
	u := st.Username
	stage := filepath.Join(runDir, "."+u+".stage")
	defer os.RemoveAll(stage)
	dbs, warns, err := stageAccount(ctx, j, stage, st, s.Databases)
	if err != nil {
		a.Error = msgFromErr(err)
		return a
	}
	a.DBs, a.Warnings = dbs, warns
	args := []string{"--directory=" + stage, "meta", "db"}
	if s.Files {
		names, err := homeMembers(u)
		if err != nil {
			a.Warnings = append(a.Warnings, *msgFromErr(err))
		}
		members := []string{}
		for _, n := range names {
			members = append(members, "home/"+u+"/"+n)
			a.Dirs = append(a.Dirs, n)
		}
		if len(members) > 0 {
			args = append(args, "--directory=/")
			args = append(args, members...)
			a.Files = true
		}
	}
	size, sum, warn, err := writeTarGz(ctx, filepath.Join(runDir, u+".tar.gz"), args...)
	a.Warnings = append(a.Warnings, warn...)
	if err != nil {
		a.Error = msgFromErr(err)
		return a
	}
	a.Size, a.SHA256 = size, sum
	return a
}

// serverPaths sunucu ayarları yedeğine giren yollar (/ altına göre)
func serverPaths() []string {
	out := []string{}
	for _, p := range []string{"etc/nonepanel", "var/lib/nonepanel", "etc/pdns", "etc/my.cnf.d", "etc/ssh/sshd_config.d", "root/.ssh/authorized_keys", "opt/nonepanel/panel/.env", "etc/firewalld"} {
		if _, err := os.Lstat("/" + p); err == nil {
			out = append(out, p)
		}
	}
	return out
}

// stageServer panel veritabanını ve pdns'i stage/db altına döker
func stageServer(ctx context.Context, stage string) (warns []Msg) {
	_ = os.RemoveAll(stage)
	_ = os.MkdirAll(filepath.Join(stage, "db"), 0o700)
	if f, err := os.OpenFile(filepath.Join(stage, "db", "nonepanel.sql"), os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600); err == nil {
		r, err := execx.RunIO(ctx, time.Hour, execx.IO{Stdout: f, Low: true}, "/usr/bin/mariadb-dump", "--protocol=socket", "--single-transaction", "--routines", "--triggers", "--databases", "nonepanel")
		f.Close()
		if err != nil || r.ExitCode != 0 {
			warns = append(warns, newMsg("%s: %s", "nonepanel", firstLine(r.Stderr)))
		}
	}
	if _, err := os.Stat(pdnsDB); err == nil {
		if r, err := execx.Run(ctx, 10*time.Minute, "/usr/bin/sqlite3", pdnsDB, ".backup '"+filepath.Join(stage, "db", "pdns.sqlite3")+"'"); err != nil || r.ExitCode != 0 {
			warns = append(warns, newMsg("%s: %s", "pdns", firstLine(r.Stderr)))
		}
	}
	return warns
}

func backupServer(ctx context.Context, runDir string) BackupArchive {
	a := BackupArchive{}
	stage := filepath.Join(runDir, ".server.stage")
	defer os.RemoveAll(stage)
	a.Warnings = stageServer(ctx, stage)
	members := serverPaths()
	args := []string{"--directory=" + stage, "db", "--exclude=var/lib/nonepanel/geoip", "--directory=/"}
	size, sum, warn, err := writeTarGz(ctx, filepath.Join(runDir, "_server.tar.gz"), append(args, members...)...)
	a.Warnings = append(a.Warnings, warn...)
	if err != nil {
		a.Error = msgFromErr(err)
		return a
	}
	a.Size, a.SHA256, a.Files = size, sum, true
	return a
}

// startBackup arka planda yedek alır. accounts boşsa: yedeğe dahil tüm hesaplar.
func startBackup(manual bool, accounts []string) (*BackupJob, *Error) {
	s := loadBackup()
	if err := validBackupDir(s.Dir); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	states, err := allStates()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	excl := map[string]bool{}
	for _, x := range s.Exclude {
		excl[x] = true
	}
	list := []AccountState{}
	if len(accounts) > 0 {
		want := map[string]bool{}
		for _, a := range accounts {
			want[a] = true
		}
		for _, st := range states {
			if want[st.Username] {
				list = append(list, st)
				delete(want, st.Username)
			}
		}
		for a := range want {
			return nil, Errf("not_found", "hesap yok: %s", a)
		}
	} else {
		for _, st := range states {
			if !excl[st.Username] {
				list = append(list, st)
			}
		}
	}
	title := newMsg("Zamanlanmış yedek")
	if manual {
		title = newMsg("Elle yedek")
	}
	j, e := newJob("backup", title, "")
	if e != nil {
		return nil, e
	}
	go func() {
		ctx := backupBase
		defer func() {
			if r := recover(); r != nil {
				j.logf("beklenmeyen hata: %v", r)
				j.finish("failed")
			}
		}()
		if err := os.MkdirAll(s.Dir, 0o700); err != nil {
			j.logf("dizin oluşturulamadı: %v", err)
			j.finish("failed")
			return
		}
		_ = os.Chmod(s.Dir, 0o700)
		now := time.Now()
		prev := listRuns(s.Dir)
		m := &BackupManifest{ID: newRunID(s.Dir, now), Started: now.UTC(), Accounts: map[string]BackupArchive{}}
		if manual {
			m.Tags = []string{"manual"}
		} else {
			m.Tags = runTags(prev, now)
		}
		backupMu.Lock()
		j.Run = m.ID
		backupMu.Unlock()
		runDir := filepath.Join(s.Dir, m.ID)
		if err := os.MkdirAll(runDir, 0o700); err != nil {
			j.logf("dizin oluşturulamadı: %v", err)
			j.finish("failed")
			return
		}
		_ = saveManifest(s.Dir, m)
		j.logf("yedek başladı: %s → %s (%d hesap)", m.ID, runDir, len(list))
		failed, warned := 0, 0
		for i, st := range list {
			j.progress("%d/%d %s", i+1, len(list), st.Username)
			if free, total := diskFree(s.Dir); total > 0 && (free < 1<<30 || float64(free)/float64(total) < 0.05) {
				j.logf("diskte yer kalmadı (%d MB boş); yedek durduruldu", free>>20)
				failed += len(list) - i
				break
			}
			t0 := time.Now()
			a := backupAccount(ctx, j, runDir, st, s)
			m.Accounts[st.Username] = a
			_ = saveManifest(s.Dir, m)
			switch {
			case a.Error != nil:
				failed++
				j.logf("%s: BAŞARISIZ: %s", st.Username, *a.Error)
			case len(a.Warnings) > 0:
				warned++
				j.logf("%s: tamam, uyarılarla (%s, %s)", st.Username, humanBytes(a.Size), time.Since(t0).Round(time.Second).String())
				for _, w := range a.Warnings {
					j.logf("%s: uyarı: %s", st.Username, w)
				}
			default:
				j.logf("%s: tamam (%s, %d veritabanı, %s)", st.Username, humanBytes(a.Size), len(a.DBs), time.Since(t0).Round(time.Second).String())
			}
		}
		if s.Server && len(accounts) == 0 {
			j.progress("sunucu ayarları")
			a := backupServer(ctx, runDir)
			m.Server = &a
			if a.Error != nil {
				failed++
				j.logf("sunucu ayarları: BAŞARISIZ: %s", *a.Error)
			} else {
				j.logf("sunucu ayarları: tamam (%s)", humanBytes(a.Size))
			}
		}
		fin := time.Now().UTC()
		m.Finished = &fin
		_ = saveManifest(s.Dir, m)
		if del := pruneRuns(s.Dir, s, m.ID); len(del) > 0 {
			j.logf("saklama süresi dolan yedekler silindi: %s", strings.Join(del, ", "))
		}
		if del := pruneAccountArchives(s.Dir, m.ID, time.Now()); len(del) > 0 {
			j.logf("hesap saklama süresi dolan arşivler silindi: %s", strings.Join(del, ", "))
		}
		state := "ok"
		if failed > 0 && failed >= len(list) {
			state = "failed"
		} else if failed > 0 || warned > 0 {
			state = "partial"
		}
		j.logf("bitti: %d hesap, %d başarısız, %d uyarılı", len(list), failed, warned)
		j.finish(state)
	}()
	return j, nil
}

func humanBytes(n int64) string {
	switch {
	case n >= 1<<30:
		return fmt.Sprintf("%.1f GB", float64(n)/(1<<30))
	case n >= 1<<20:
		return fmt.Sprintf("%.1f MB", float64(n)/(1<<20))
	default:
		return fmt.Sprintf("%d KB", (n+1023)/1024)
	}
}

// ------------------------------------------------------------------ geri yükleme

// openArchive arşivi açar ve sha256'yı manifestle karşılaştırmak için okuyucu döner
func archivePath(dir, run, acct string) (string, *BackupManifest, *Error) {
	if !reRunID.MatchString(run) {
		return "", nil, Errf("invalid_params", "geçersiz yedek: %s", run)
	}
	m, err := loadManifest(dir, run)
	if err != nil {
		return "", nil, Errf("not_found", "yedek bulunamadı: %s", run)
	}
	a, ok := m.Accounts[acct]
	if !ok || a.Error != nil || a.Size == 0 {
		return "", nil, Errf("not_found", "bu yedekte %s hesabı yok", acct)
	}
	return filepath.Join(dir, run, acct+".tar.gz"), m, nil
}

func verifyArchive(p, want string) error {
	f, err := os.Open(p)
	if err != nil {
		return err
	}
	defer f.Close()
	h := sha256.New()
	if _, err := io.Copy(h, f); err != nil {
		return err
	}
	if hex.EncodeToString(h.Sum(nil)) != want {
		return errf("arşiv bozulmuş (sha256 tutmuyor)")
	}
	return nil
}

// extractEntry arşivden tek bir dosyanın içeriğini fn'e akıtır
func extractEntry(p, name string, fn func(io.Reader) error) error {
	f, err := os.Open(p)
	if err != nil {
		return err
	}
	defer f.Close()
	gz, err := gzip.NewReader(bufio.NewReaderSize(f, 1<<20))
	if err != nil {
		return err
	}
	tr := tar.NewReader(gz)
	for {
		h, err := tr.Next()
		if err == io.EOF {
			return errf("arşivde yok: %s", name)
		}
		if err != nil {
			return err
		}
		if h.Name == name && h.Typeflag == tar.TypeReg {
			return fn(tr)
		}
	}
}

func restoreFiles(ctx context.Context, j *BackupJob, p string, st AccountState, rel string) error {
	f, err := os.Open(p)
	if err != nil {
		return err
	}
	defer f.Close()
	gz, err := gzip.NewReader(bufio.NewReaderSize(f, 1<<20))
	if err != nil {
		return err
	}
	return restoreTar(ctx, gz, st, rel)
}

// restoreTar home/<hesap>/… yollu bir tar akışını hesabın kendi kimliğiyle açar: arşivdeki
// bağlantılar ya da yollar hesabın dışına yazamaz. Salt okunur dosyalar (Dovecot'un 0444 dovecot-uidvalidity.*)
// --overwrite ile açılamıyordu (0.1.5, canlı test bulgusu); --unlink-first ise ev dizini root'a ait olduğu için
// en üst düzeydeki girdileri silemiyor. Bu yüzden önce hesabın kendi kimliğiyle bu dosyalara geçici yazma izni
// verilir, tar bitince arşivden yazılmayanlar eski izinlerine döner.
func restoreTar(ctx context.Context, rd io.Reader, st AccountState, rel string) error {
	member := "home/" + st.Username
	if rel != "" {
		member += "/" + rel
	}
	ro := unlockReadOnly(ctx, st, rel)
	defer relockReadOnly(st, ro)
	r, err := execx.RunIO(ctx, 12*time.Hour, execx.IO{Stdin: rd, Low: true}, "/usr/bin/setpriv",
		"--reuid="+strconv.Itoa(st.UID), "--regid="+strconv.Itoa(st.GID), "--clear-groups", "--inh-caps=-all", "--",
		"/usr/bin/tar", "--extract", "--file=-", "--directory="+filepath.Join(homeRoot, st.Username), "--strip-components=2",
		"--preserve-permissions", "--no-same-owner", "--acls", "--overwrite", "--warning=no-timestamp", member)
	if err != nil {
		return err
	}
	if r.ExitCode != 0 {
		return errf("tar: %s", firstLine(r.Stderr))
	}
	_, _ = execx.Run(ctx, 30*time.Minute, "/usr/sbin/restorecon", "-R", filepath.Join(homeRoot, st.Username))
	return nil
}

func restoreDB(ctx context.Context, j *BackupJob, p string, st AccountState, db string) error {
	users, dump := dbEntryPaths(db)
	return restoreDBFrom(ctx, j, st, db,
		func(fn func(io.Reader) error) error { return extractEntry(p, users, fn) },
		func(fn func(io.Reader) error) error { return extractEntry(p, dump, fn) })
}

// restoreDBFrom kaynaktan bağımsız veritabanı geri yükleme (yerel arşiv ya da dış hedef)
func restoreDBFrom(ctx context.Context, j *BackupJob, st AccountState, db string, users, dump func(func(io.Reader) error) error) error {
	if n, ok := strings.CutPrefix(db, "pg:"); ok {
		return restorePGFrom(ctx, j, st, n, users, dump)
	}
	if !strings.HasPrefix(db, st.Username+"_") {
		return errf("veritabanı bu hesaba ait değil: %s", db)
	}
	// önce kullanıcılar (yoksa oluşturulur; varsa parolası değişmez), sonra mevcut hali karantinaya
	_ = users(func(r io.Reader) error {
		b, err := io.ReadAll(io.LimitReader(r, 4<<20))
		if err != nil {
			return err
		}
		for _, stmt := range strings.Split(string(b), ";\n") {
			stmt = strings.TrimSpace(stmt)
			if stmt == "" {
				continue
			}
			if !restoreStmtAllowed(st.Username, stmt) {
				j.logf("atlandı (izin verilmeyen ifade): %.80s", stmt)
				continue
			}
			if _, err := sql(ctx, stmt); err != nil {
				j.logf("%v", err)
			}
		}
		return nil
	})
	// döküm önce yerel geçici dosyaya (0.1.5): yedekte yoksa ya da indirilemezse mevcut veritabanı silinmez
	df, err := stageDump(dump)
	if err != nil {
		return err
	}
	defer df.Close()
	exists, _ := sql(ctx, "SELECT COUNT(*) FROM information_schema.SCHEMATA WHERE SCHEMA_NAME = "+sqlStr(db))
	if strings.TrimSpace(exists) == "1" {
		q, err := dumpDB(ctx, db)
		if err != nil {
			return err
		}
		j.logf("%s: mevcut hali karantinaya alındı: %s", db, q)
		if _, err := sql(ctx, "DROP DATABASE "+sqlIdent(db)); err != nil {
			return err
		}
	}
	r, err := execx.RunIO(ctx, 12*time.Hour, execx.IO{Stdin: df, Low: true}, "/usr/bin/mariadb", "--protocol=socket", "--binary-mode")
	if err != nil {
		return err
	}
	if r.ExitCode != 0 {
		return errf("mariadb: %s", firstLine(r.Stderr))
	}
	return nil
}

// stageDump yedekteki dökümü önce yerel, adsız bir geçici dosyaya indirir (0.1.5, canlı test bulgusu: döküm yedekte
// yokken mevcut veritabanı karantinaya alınıp siliniyordu). Döküm okunamaz ya da boşsa hiçbir şeye dokunulmadan hata döner.
func stageDump(dump func(func(io.Reader) error) error) (*os.File, error) {
	dir := filepath.Join(remoteStage, "restore")
	if err := os.MkdirAll(dir, 0o700); err != nil {
		return nil, err
	}
	f, err := os.CreateTemp(dir, "dump-*")
	if err != nil {
		return nil, err
	}
	_ = os.Remove(f.Name()) // adsız: iş bitince (ya da süreç düşerse) kendiliğinden yer açılır
	if err := dump(func(r io.Reader) error { _, err := io.Copy(f, r); return err }); err != nil {
		f.Close()
		return nil, errf("yedekteki döküm okunamadı; mevcut veritabanına dokunulmadı: %v", err)
	}
	if fi, err := f.Stat(); err != nil || fi.Size() == 0 {
		f.Close()
		return nil, errf("yedekteki döküm boş; mevcut veritabanına dokunulmadı")
	}
	if _, err := f.Seek(0, io.SeekStart); err != nil {
		f.Close()
		return nil, err
	}
	return f, nil
}

// ------------------------------------------------------------------ işlemler

func backupStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s := loadBackup()
	free, total := diskFree(s.Dir)
	backupMu.Lock()
	var cur any
	if backupCur != nil {
		cur = backupCur.view(ctx, false)
	}
	all := append([]*BackupJob{}, loadJobsLocked()...)
	sort.Slice(all, func(i, j int) bool { return all[i].Started.After(all[j].Started) })
	jobs := make([]map[string]any, 0, len(all))
	for _, x := range all { // özet: tam günlük backup.job ile
		jobs = append(jobs, x.view(ctx, true))
	}
	backupMu.Unlock()
	accts := []string{}
	if states, err := allStates(); err == nil {
		for _, st := range states {
			accts = append(accts, st.Username)
		}
	}
	homeFree, homeTotal := diskFree(homeRoot)
	var sched map[string]string
	if b, err := os.ReadFile(backupSchedFile); err == nil {
		_ = json.Unmarshal(b, &sched)
	}
	return map[string]any{"settings": s, "running": cur, "jobs": jobs, "disk": map[string]any{"free": free, "total": total},
		"same_disk": sameFS(s.Dir, homeRoot), "home_disk": map[string]any{"free": homeFree, "total": homeTotal},
		"accounts": accts, "last_scheduled": sched["day"], "now": time.Now().Format("2006-01-02 15:04")}, nil
}

// sameFS yedek dizini hesaplarla aynı diskte mi (dizin yoksa en yakın üst dizine bakılır)
func sameFS(a, b string) bool {
	dev := func(p string) uint64 {
		for d := p; ; d = filepath.Dir(d) {
			var st syscall.Stat_t
			if syscall.Stat(d, &st) == nil {
				return st.Dev
			}
			if d == "/" {
				return 0
			}
		}
	}
	return dev(a) == dev(b)
}

func backupSettingsSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p BackupSettings
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if err := validBackupDir(p.Dir); err != nil {
		return nil, Errf("invalid_params", "%v", err)
	}
	if !reBackupTime.MatchString(p.Time) {
		return nil, Errf("invalid_params", "saat SS:DD biçiminde olmalı")
	}
	if p.KeepDaily < 0 || p.KeepDaily > 90 || p.KeepWeekly < 0 || p.KeepWeekly > 52 || p.KeepMonthly < 0 || p.KeepMonthly > 36 || p.KeepDaily+p.KeepWeekly+p.KeepMonthly == 0 {
		return nil, Errf("invalid_params", "saklama: günlük 0–90, haftalık 0–52, aylık 0–36 ve en az biri 0'dan büyük olmalı")
	}
	if !p.Files && !p.Databases {
		return nil, Errf("invalid_params", "dosyalar ya da veritabanlarından en az biri yedeklenmeli")
	}
	states, _ := allStates()
	known := map[string]bool{}
	for _, st := range states {
		known[st.Username] = true
	}
	ex := []string{}
	for _, x := range p.Exclude {
		if known[x] {
			ex = append(ex, x)
		}
	}
	sort.Strings(ex)
	p.Exclude, p.Saved = ex, true
	b, _ := json.MarshalIndent(p, "", "  ")
	if err := writeFileAtomic(backupCfgFile, b, 0o600); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return p, nil
}

func backupRunOp(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Accounts []string `json:"accounts"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	j, e := startBackup(true, p.Accounts)
	if e != nil {
		return nil, e
	}
	return map[string]any{"job": j.ID}, nil
}

func backupRunsOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Account string `json:"account"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s := loadBackup()
	runs := listRuns(s.Dir)
	if p.Account != "" {
		f := runs[:0]
		for _, m := range runs {
			if a, ok := m.Accounts[p.Account]; ok {
				m.Accounts = map[string]BackupArchive{p.Account: a}
				m.Server = nil
				f = append(f, m)
			}
		}
		runs = f
	}
	var total int64
	for _, m := range runs {
		for _, a := range m.Accounts {
			total += a.Size
		}
		if m.Server != nil {
			total += m.Server.Size
		}
	}
	views := make([]map[string]any, 0, len(runs))
	for _, m := range runs {
		views = append(views, manifestView(ctx, m))
	}
	return map[string]any{"runs": views, "dir": s.Dir, "total": total}, nil
}

func backupRestoreOp(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Run     string `json:"run"`
		Account string `json:"account"`
		What    string `json:"what"` // files | db | all
		Path    string `json:"path"` // files: ana dizine göre (boş = tümü)
		DB      string `json:"db"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	st, e := loadState(p.Account)
	if e != nil {
		return nil, e
	}
	s := loadBackup()
	ap, m, e := archivePath(s.Dir, p.Run, p.Account)
	if e != nil {
		return nil, e
	}
	arc := m.Accounts[p.Account]
	rel := strings.Trim(path.Clean("/"+p.Path), "/")
	if !reRelPath.MatchString(p.Path) || strings.Contains(p.Path, "..") {
		return nil, Errf("invalid_params", "geçersiz yol")
	}
	dbs := []string{}
	switch p.What {
	case "files":
		if !arc.Files {
			return nil, Errf("invalid_params", "bu yedekte dosya yok")
		}
	case "db":
		found := false
		for _, d := range arc.DBs {
			found = found || d == p.DB
		}
		if !found {
			return nil, Errf("not_found", "bu yedekte %s veritabanı yok", p.DB)
		}
		dbs = []string{p.DB}
	case "all":
		rel, dbs = "", arc.DBs
	default:
		return nil, Errf("invalid_params", "geçersiz geri yükleme türü")
	}
	title := newMsg("%s geri yükleme (%s)", p.Account, p.Run)
	j, e := newJob("restore", title, p.Account)
	if e != nil {
		return nil, e
	}
	j.Run = p.Run
	go func() {
		ctx := backupBase
		defer func() {
			if r := recover(); r != nil {
				j.logf("beklenmeyen hata: %v", r)
				j.finish("failed")
			}
		}()
		j.progress("arşiv doğrulanıyor")
		if err := verifyArchive(ap, arc.SHA256); err != nil {
			j.logf("%v", err)
			j.finish("failed")
			return
		}
		failed := 0
		if p.What == "files" || p.What == "all" {
			j.progress("dosyalar")
			what := "tüm dosyalar"
			if rel != "" {
				what = rel
			}
			if err := restoreFiles(ctx, j, ap, st, rel); err != nil {
				failed++
				j.logf("dosyalar (%s): BAŞARISIZ: %v", what, err)
			} else {
				j.logf("dosyalar (%s): geri yüklendi", what)
			}
		}
		for _, d := range dbs {
			j.progress("%s", d)
			if err := restoreDB(ctx, j, ap, st, d); err != nil {
				failed++
				j.logf("%s: BAŞARISIZ: %v", d, err)
			} else {
				j.logf("%s: geri yüklendi", d)
			}
		}
		state := "ok"
		if failed > 0 {
			state = "failed"
			if p.What == "all" && failed < 1+len(dbs) {
				state = "partial"
			}
		}
		j.finish(state)
	}()
	return map[string]any{"job": j.ID}, nil
}

func backupDeleteOp(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Run string `json:"run"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if !reRunID.MatchString(p.Run) {
		return nil, Errf("invalid_params", "geçersiz yedek: %s", p.Run)
	}
	s := loadBackup()
	backupMu.Lock()
	busy := backupCur != nil && backupCur.Run == p.Run
	backupMu.Unlock()
	if busy {
		return nil, Errf("busy", "bu yedek şu an kullanılıyor")
	}
	d := filepath.Join(s.Dir, p.Run)
	if _, err := os.Stat(filepath.Join(d, "manifest.json")); err != nil {
		return nil, Errf("not_found", "yedek bulunamadı: %s", p.Run)
	}
	if err := os.RemoveAll(d); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"deleted": p.Run}, nil
}

func backupJobOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID    string  `json:"id"`
		Owner *string `json:"owner"` // müşteri paneli: yalnızca kendi hesabının işi
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	mine := func(j *BackupJob) bool { return p.Owner == nil || (*p.Owner != "" && j.Account == *p.Owner) }
	backupMu.Lock()
	defer backupMu.Unlock()
	if backupCur != nil && backupCur.ID == p.ID && mine(backupCur) {
		return backupCur.view(ctx, false), nil
	}
	for _, j := range loadJobsLocked() {
		if j.ID == p.ID && mine(j) {
			return j.view(ctx, false), nil
		}
	}
	return nil, Errf("not_found", "iş bulunamadı")
}

// StartBackup zamanlayıcı: dakikada bir; günün saati geldiyse ve bugün alınmadıysa yedek başlatır
func StartBackup(ctx context.Context) {
	backupBase = ctx
	backupMu.Lock()
	backupJobs = loadJobsLocked()
	backupMu.Unlock()
	go func() {
		t := time.NewTicker(time.Minute)
		defer t.Stop()
		for {
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
			destSchedule()
			s := loadBackup()
			if !s.Local {
				continue
			}
			now := time.Now()
			if now.Format("15:04") < s.Time {
				continue
			}
			day := now.Format("2006-01-02")
			var sched map[string]string
			if b, err := os.ReadFile(backupSchedFile); err == nil {
				_ = json.Unmarshal(b, &sched)
			}
			if sched["day"] == day {
				continue
			}
			if _, e := startBackup(false, nil); e != nil {
				continue // başka iş sürüyor: bir sonraki dakika
			}
			b, _ := json.Marshal(map[string]string{"day": day})
			_ = writeFileAtomic(backupSchedFile, b, 0o600)
		}
	}()
}

// restoreStmtAllowed yalnızca bu hesabın kullanıcıları için, yalnızca kendi veritabanlarına yetki
func restoreStmtAllowed(u, stmt string) bool {
	if strings.ContainsAny(stmt, ";\x00") || strings.Contains(strings.ToUpper(stmt), "GRANT OPTION") {
		return false
	}
	if strings.HasPrefix(stmt, "CREATE USER IF NOT EXISTS `"+u+"_") {
		return true
	}
	m := reGrant.FindStringSubmatch(stmt)
	if m == nil || !strings.HasPrefix(m[3], u+"_") {
		return false
	}
	if m[2] == "*.*" {
		return strings.TrimSpace(m[1]) == "USAGE"
	}
	esc := strings.ReplaceAll(u, "_", "\\_")
	return strings.HasPrefix(m[2], "`"+esc+"\\_") || strings.HasPrefix(m[2], "`"+u+"_")
}

// asUser komutu hesabın kimliğiyle (ek gruplar ve yetenekler olmadan) çalıştırır.
func asUser(st AccountState, args ...string) []string {
	return append([]string{"--reuid=" + strconv.Itoa(st.UID), "--regid=" + strconv.Itoa(st.GID), "--clear-groups", "--inh-caps=-all", "--"}, args...)
}

// unlockReadOnly geri yükleme hedefindeki sahibine yazılamaz dosyalara u+w verir ve "mtime\0yol\0" listesini döner.
// find hesabın kimliğiyle çalışır ve bağlantıları izlemez; başka bir hesaba ya da sisteme dokunamaz.
func unlockReadOnly(ctx context.Context, st AccountState, rel string) []byte {
	r, err := execx.Run(ctx, 30*time.Minute, "/usr/bin/setpriv", asUser(st, "/usr/bin/find", filepath.Join(homeRoot, st.Username, rel),
		"-xdev", "-type", "f", "-user", strconv.Itoa(st.UID), "!", "-perm", "-u+w", "-printf", "%T@\\0%p\\0", "-exec", "/usr/bin/chmod", "u+w", "{}", "+")...)
	if err != nil || len(r.Stdout) == 0 {
		return nil
	}
	return []byte(r.Stdout)
}

// relockReadOnly tar'ın yeniden yazmadığı (mtime'ı değişmeyen) dosyaların yazma iznini geri alır. Arşivden
// gelenler zaten arşivdeki izinleri taşır.
func relockReadOnly(st AccountState, list []byte) {
	if len(list) == 0 {
		return
	}
	script := `while IFS= read -r -d '' t && IFS= read -r -d '' p; do [ -f "$p" ] && [ ! -L "$p" ] && [ "$(stat -c %Y -- "$p")" = "${t%.*}" ] && chmod u-w -- "$p"; done; exit 0`
	_, _ = execx.RunIO(context.Background(), 30*time.Minute, execx.IO{Stdin: bytes.NewReader(list), Low: true}, "/usr/bin/setpriv", asUser(st, "/usr/bin/bash", "-c", script)...)
}
