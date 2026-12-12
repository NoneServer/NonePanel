package ops

// Kötü amaçlı yazılım taraması (karar #102). Tarama arka planda tek bir systemd birimiyle
// ("nonecore scan-run <iş>") hesap hesap yapılır; her hesap için işçi (internal/scanner) hesap
// kullanıcısının kimliğiyle, hesap kafesinde (jailArgs) ve bellek/CPU sınırlı bir kapsamda çalışır:
// ClamAV güvenilmeyen dosyaları root olarak hiç ayrıştırmaz. Aynı anda tek tarama işi.
// Karantina: dosya işçiyle (#93) okunup root'a ait karantina klasörüne kopyalanır, sonra hesap
// kullanıcısı olarak silinir; geri yükleme aynı işçiyle yazılır. Sonuçta yalnızca göreli yollar tutulur.

import (
	"bufio"
	"context"
	"crypto/rand"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"sync"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/fm"
	"noneserver.com/nonecore/internal/scanner"
	"noneserver.com/nonecore/internal/validate"
)

var (
	scanDir      = "/var/lib/nonepanel/scan"
	scanCronFile = "/etc/cron.d/nonepanel-scan"
	scanLockFile = "/run/nonepanel-scan.lock"
	reScanID     = regexp.MustCompile(`^[0-9]{8}-[0-9]{6}-[a-f0-9]{6}$`)
	reHitID      = regexp.MustCompile(`^[a-f0-9]{16}$`)
	scanMu       sync.Mutex
)

type ScanJob struct {
	ID       string     `json:"id"`
	Mode     string     `json:"mode"` // quick | full
	Accounts []string   `json:"accounts"`
	By       string     `json:"by"` // root | customer | schedule
	Started  time.Time  `json:"started"`
	Finished *time.Time `json:"finished,omitempty"`
	Status   string     `json:"status"` // running | done | failed | cancelled
	Current  string     `json:"current,omitempty"`
	Index    int        `json:"index"`
	Phase    string     `json:"phase,omitempty"`
	N        int        `json:"n"`
	Total    int        `json:"total"`
	Files    int        `json:"files"`
	High     int        `json:"high"`
	Medium   int        `json:"medium"`
	ClamAV   bool       `json:"clamav"`
	Error    string     `json:"error,omitempty"`
}

type ScanHit struct {
	ID     string `json:"id"`
	Path   string `json:"path"`
	Engine string `json:"engine"`
	Sig    string `json:"sig"`
	Level  string `json:"level"`
	Size   int64  `json:"size"`
	MTime  int64  `json:"mtime"`
	SHA256 string `json:"sha256"`
	State  string `json:"state"` // open | quarantined | ignored
	QID    string `json:"qid,omitempty"`
}

type ScanResult struct {
	Username string    `json:"username"`
	Job      string    `json:"job"`
	Mode     string    `json:"mode"`
	When     time.Time `json:"when"`
	Files    int       `json:"files"`
	Bytes    int64     `json:"bytes"`
	ClamAV   bool      `json:"clamav"`
	Error    string    `json:"error,omitempty"`
	Hits     []ScanHit `json:"hits"`
}

type ScanQItem struct {
	ID       string    `json:"id"`
	Username string    `json:"username"`
	Path     string    `json:"path"`
	Sig      string    `json:"sig"`
	Size     int64     `json:"size"`
	SHA256   string    `json:"sha256"`
	When     time.Time `json:"when"`
}

func init() {
	register(Op{Name: "scan.status", ReadOnly: true, Run: scanStatus})
	register(Op{Name: "scan.accounts", ReadOnly: true, Run: scanAccounts})
	register(Op{Name: "scan.result", ReadOnly: true, Run: scanResultOp})
	register(Op{Name: "scan.start", Run: scanStart})
	register(Op{Name: "scan.cancel", Run: scanCancel})
	register(Op{Name: "scan.quarantine", Run: scanQuarantine})
	register(Op{Name: "scan.ignore", Run: scanIgnore})
	register(Op{Name: "scan.restore", Run: scanRestore})
	register(Op{Name: "scan.qdelete", Run: scanQDelete})
	register(Op{Name: "scan.schedule", Run: scanSchedule})
}

func scanJobPath(id string) string { return filepath.Join(scanDir, "jobs", id+".json") }
func scanResPath(u string) string  { return filepath.Join(scanDir, "acct", u+".json") }
func scanIgnPath(u string) string  { return filepath.Join(scanDir, "ignore", u+".json") }
func scanQDir(u string) string     { return filepath.Join(scanDir, "quarantine", u) }
func scanUnit(id string) string    { return "nonepanel-scan-" + id }
func hitID(rel, sig string) string {
	h := sha256.Sum256([]byte(rel + "\x00" + sig))
	return hex.EncodeToString(h[:8])
}
func scanSchedPath() string         { return filepath.Join(scanDir, "schedule.json") }
func clamInstalled() bool           { _, err := os.Stat("/usr/bin/clamscan"); return err == nil }
func ignKey(rel, sha string) string { return rel + "\x00" + sha }

func readJSON(p string, v any) bool {
	b, err := os.ReadFile(p)
	return err == nil && json.Unmarshal(b, v) == nil
}

func writeJSON(p string, v any) error {
	if err := os.MkdirAll(filepath.Dir(p), 0o700); err != nil {
		return err
	}
	b, _ := json.Marshal(v)
	return writeFileAtomic(p, b, 0o600)
}

// scanParams: root "username", müşteri "owner" (CustomerCore zorla yazar)
type scanParams struct {
	Username string `json:"username"`
	Owner    string `json:"owner"`
	ID       string `json:"id"`
	Mode     string `json:"mode"`
	All      bool   `json:"all"`
	On       bool   `json:"on"`
}

func (p *scanParams) account() (string, bool, *Error) {
	u, cust := p.Username, false
	if p.Owner != "" {
		u, cust = p.Owner, true
	}
	if err := validate.Username(u); err != nil {
		return "", cust, Errf("invalid_params", "%v", err)
	}
	if _, e := loadState(u); e != nil {
		return "", cust, e
	}
	return u, cust, nil
}

func loadJobs() []ScanJob {
	files, _ := filepath.Glob(filepath.Join(scanDir, "jobs", "*.json"))
	sort.Sort(sort.Reverse(sort.StringSlice(files)))
	out := []ScanJob{}
	for i, f := range files {
		var j ScanJob
		if readJSON(f, &j) {
			out = append(out, j)
		}
		if i >= 100 {
			_ = os.Remove(f) // en fazla 100 iş kaydı
		}
	}
	return out
}

// runningJob: birimi hâlâ çalışan son iş (birim ölmüş ama durumu "running" kalmışsa düzeltir)
func runningJob(ctx context.Context) *ScanJob {
	for _, j := range loadJobs() {
		if j.Status != "running" {
			continue
		}
		if r, _ := jobStatus(ctx, scanUnit(j.ID)); r {
			jj := j
			return &jj
		}
		j.Status = "failed"
		if j.Error == "" {
			j.Error = "tarama yarıda kesildi"
		}
		now := time.Now().UTC()
		j.Finished = &now
		_ = writeJSON(scanJobPath(j.ID), j)
	}
	return nil
}

func scanSchedule0() map[string]any {
	s := map[string]any{"mode": "off", "hour": 3}
	readJSON(scanSchedPath(), &s)
	return s
}

func clamDBDate() string {
	var t time.Time
	for _, f := range []string{"daily.cld", "daily.cvd"} {
		if fi, err := os.Stat(filepath.Join("/var/lib/clamav", f)); err == nil && fi.ModTime().After(t) {
			t = fi.ModTime()
		}
	}
	if t.IsZero() {
		return ""
	}
	return t.UTC().Format(time.RFC3339)
}

func scanStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	jobs := loadJobs()
	if len(jobs) > 15 {
		jobs = jobs[:15]
	}
	return map[string]any{"running": runningJob(ctx), "jobs": jobs, "schedule": scanSchedule0(),
		"clamav": clamInstalled(), "clamav_db": clamDBDate()}, nil
}

func loadResult(u string) *ScanResult {
	var r ScanResult
	if !readJSON(scanResPath(u), &r) {
		return nil
	}
	return &r
}

func scanAccounts(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	states, err := allStates()
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	out := []map[string]any{}
	for _, s := range states {
		m := map[string]any{"username": s.Username, "domain": s.Domain, "when": nil, "high": 0, "medium": 0, "quarantined": len(qList(s.Username))}
		if r := loadResult(s.Username); r != nil {
			hi, me := 0, 0
			for _, h := range r.Hits {
				if h.State != "open" {
					continue
				}
				if h.Level == "high" {
					hi++
				} else {
					me++
				}
			}
			m["when"], m["high"], m["medium"], m["files"], m["error"] = r.When, hi, me, r.Files, r.Error
		}
		out = append(out, m)
	}
	return out, nil
}

func scanResultOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p scanParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	u, cust, e := p.account()
	if e != nil {
		return nil, e
	}
	run := runningJob(ctx)
	running := run != nil && contains(run.Accounts, u)
	res := map[string]any{"result": loadResult(u), "quarantine": qList(u), "running": running, "clamav": clamInstalled()}
	if running && !cust {
		res["job"] = run
	}
	if running && cust {
		res["job"] = map[string]any{"current": run.Current == u, "phase": run.Phase, "n": run.N, "total": run.Total}
	}
	return res, nil
}

func contains(l []string, s string) bool {
	for _, x := range l {
		if x == s {
			return true
		}
	}
	return false
}

func newScanID() string {
	b := make([]byte, 3)
	_, _ = rand.Read(b)
	return time.Now().Format("20060102-150405") + "-" + hex.EncodeToString(b)
}

// startScan iş kaydını yazar ve birimi başlatır (op ve zamanlanmış tarama ortak)
func startScan(ctx context.Context, mode, by string, accounts []string) (*ScanJob, *Error) {
	scanMu.Lock()
	defer scanMu.Unlock()
	if runningJob(ctx) != nil {
		return nil, Errf("busy", "bir tarama zaten sürüyor; bitmesini bekle")
	}
	j := ScanJob{ID: newScanID(), Mode: mode, Accounts: accounts, By: by, Started: time.Now().UTC(), Status: "running", ClamAV: clamInstalled()}
	if err := writeJSON(scanJobPath(j.ID), j); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemd-run", "--unit="+scanUnit(j.ID), "--property=Type=oneshot", "--no-block",
		"--property=TimeoutStartSec=12h", "--property=Nice=19", "--property=IOSchedulingClass=idle", "--", fmBin, "scan-run", j.ID)
	if err != nil || r.ExitCode != 0 {
		_ = os.Remove(scanJobPath(j.ID))
		return nil, Errf("start_failed", "tarama başlatılamadı: %s", firstLine(r.Stderr))
	}
	return &j, nil
}

func scanStart(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p scanParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Mode != "quick" && p.Mode != "full" {
		return nil, Errf("invalid_params", "geçersiz tarama türü")
	}
	var accounts []string
	by := "root"
	if p.All && p.Owner == "" {
		states, err := allStates()
		if err != nil {
			return nil, Errf("internal", "%v", err)
		}
		for _, s := range states {
			accounts = append(accounts, s.Username)
		}
		if len(accounts) == 0 {
			return nil, Errf("invalid_params", "taranacak hesap yok")
		}
	} else {
		u, cust, e := p.account()
		if e != nil {
			return nil, e
		}
		if cust {
			by = "customer"
			// müşteri saatte bir tarama başlatabilir
			for _, j := range loadJobs() {
				if j.By == "customer" && len(j.Accounts) == 1 && j.Accounts[0] == u && time.Since(j.Started) < time.Hour {
					return nil, Errf("rate_limited", "saatte bir tarama başlatabilirsin; %d dakika sonra yeniden dene", 60-int(time.Since(j.Started).Minutes()))
				}
			}
		}
		accounts = []string{u}
	}
	return startScan(ctx, p.Mode, by, accounts)
}

func scanCancel(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	j := runningJob(ctx)
	if j == nil {
		return nil, Errf("not_found", "süren tarama yok")
	}
	_, _ = execx.Run(ctx, 30*time.Second, "/usr/bin/systemctl", "stop", scanUnit(j.ID)+".service")
	var cur ScanJob
	if readJSON(scanJobPath(j.ID), &cur) && cur.Status == "running" {
		now := time.Now().UTC()
		cur.Status, cur.Finished, cur.Error = "cancelled", &now, ""
		_ = writeJSON(scanJobPath(j.ID), cur)
	}
	return map[string]any{"cancelled": j.ID}, nil
}

// ------------------------------------------------------------------ iş (birimin içinde)

// ScanRun "nonecore scan-run <iş>" (systemd birimi içinde, root)
func ScanRun(args []string) int {
	if os.Geteuid() != 0 || len(args) != 1 || !reScanID.MatchString(args[0]) {
		fmt.Fprintln(os.Stderr, "kullanım: nonecore scan-run <iş>")
		return 2
	}
	_ = os.MkdirAll(filepath.Dir(scanLockFile), 0o755)
	lf, err := os.OpenFile(scanLockFile, os.O_CREATE|os.O_RDWR|syscall.O_NOFOLLOW, 0o600)
	if err != nil {
		return 1
	}
	defer lf.Close()
	if syscall.Flock(int(lf.Fd()), syscall.LOCK_EX|syscall.LOCK_NB) != nil {
		return 1
	}
	var j ScanJob
	if !readJSON(scanJobPath(args[0]), &j) {
		return 1
	}
	save := func() { _ = writeJSON(scanJobPath(j.ID), j) }
	var since int64
	if j.Mode == "quick" {
		since = time.Now().Add(-8 * 24 * time.Hour).Unix() // son 8 gün (haftalık tam taramayla örtüşür)
	}
	for i, u := range j.Accounts {
		st, e := loadState(u)
		if e != nil || st.UID < 1000 {
			continue
		}
		j.Current, j.Index, j.Phase, j.N, j.Total = u, i, "walk", 0, 0
		save()
		res, err := scanAccount(st, j.ID, since, func(phase string, n, total int) {
			j.Phase, j.N, j.Total = phase, n, total
			save()
		})
		if err != nil {
			res.Error = err.Error()
		}
		res.Mode = j.Mode
		j.Files += res.Files
		for _, h := range res.Hits {
			if h.State != "open" {
				continue
			}
			if h.Level == "high" {
				j.High++
			} else {
				j.Medium++
			}
		}
		if _, e := loadState(u); e == nil { // tarama sırasında silinmediyse
			_ = writeJSON(scanResPath(u), res)
		}
	}
	now := time.Now().UTC()
	j.Status, j.Finished, j.Current, j.Phase = "done", &now, "", ""
	save()
	return 0
}

func scanAccount(st AccountState, jobID string, since int64, progress func(string, int, int)) (ScanResult, error) {
	res := ScanResult{Username: st.Username, Job: jobID, When: time.Now().UTC(), Hits: []ScanHit{}}
	ign := map[string]bool{}
	readJSON(scanIgnPath(st.Username), &ign)
	unit := fmt.Sprintf("np-scan-%s-%d", st.Username, time.Now().UnixNano())
	c := exec.Command(termSystemdRun, jailArgs(st, unit, "nonepanel-scan.slice",
		[]string{"MemoryMax=2G", "MemorySwapMax=0", "CPUQuota=100%", "TasksMax=64", "RuntimeMaxSec=6h"},
		[]string{"NP_SCAN_SINCE", strconv.FormatInt(since, 10)},
		"/usr/bin/nice", "-n", "19", "/usr/bin/ionice", "-c", "3", fmBin, "scanwork")...)
	c.Env = []string{"PATH=/usr/sbin:/usr/bin", "LANG=C.UTF-8"}
	c.Dir = "/"
	so, err := c.StdoutPipe()
	if err != nil {
		return res, err
	}
	c.Stderr = io.Discard
	if err := c.Start(); err != nil {
		return res, err
	}
	sc := bufio.NewScanner(so)
	sc.Buffer(make([]byte, 64<<10), 1<<20)
	gotDone := false
	last := time.Time{}
	for sc.Scan() {
		line := sc.Bytes()
		var m struct {
			T     string `json:"t"`
			Phase string `json:"phase"`
			N     int    `json:"n"`
			Total int    `json:"total"`
		}
		if json.Unmarshal(line, &m) != nil {
			continue
		}
		var hit scanner.Hit
		var done scanner.Done
		switch m.T {
		case "p":
			if time.Since(last) > 2*time.Second {
				progress(m.Phase, m.N, m.Total)
				last = time.Now()
			}
		case "hit":
			if json.Unmarshal(line, &hit) != nil || len(res.Hits) >= scanner.MaxHits {
				continue
			}
			rel, ferr := fm.Clean(hit.Path)
			if ferr != nil || rel == "" {
				continue
			}
			h := ScanHit{ID: hitID(rel, hit.Sig), Path: rel, Engine: hit.Engine, Sig: hit.Sig, Level: hit.Level,
				Size: hit.Size, MTime: hit.MTime, SHA256: hit.SHA256, State: "open"}
			if h.Level != "high" {
				h.Level = "medium"
			}
			if ign[ignKey(rel, hit.SHA256)] {
				h.State = "ignored"
			}
			res.Hits = append(res.Hits, h)
		case "done":
			if json.Unmarshal(line, &done) == nil {
				gotDone = true
				res.Files, res.Bytes, res.ClamAV = done.Files, done.Bytes, done.ClamAV
				if done.Error != "" {
					res.Error = done.Error
				}
			}
		}
	}
	werr := c.Wait()
	if !gotDone {
		if werr != nil {
			return res, fmt.Errorf("tarama tamamlanamadı (%v)", werr)
		}
		return res, fmt.Errorf("tarama tamamlanamadı")
	}
	return res, nil
}

// ------------------------------------------------------------------ karantina

func qList(u string) []ScanQItem {
	files, _ := filepath.Glob(filepath.Join(scanQDir(u), "*.json"))
	out := []ScanQItem{}
	for _, f := range files {
		var q ScanQItem
		if readJSON(f, &q) {
			out = append(out, q)
		}
	}
	sort.Slice(out, func(i, j int) bool { return out[i].When.After(out[j].When) })
	return out
}

func findHit(u, id string) (*ScanResult, int, *Error) {
	if !reHitID.MatchString(id) {
		return nil, -1, Errf("invalid_params", "geçersiz kayıt")
	}
	r := loadResult(u)
	if r == nil {
		return nil, -1, Errf("not_found", "tarama sonucu yok")
	}
	for i, h := range r.Hits {
		if h.ID == id {
			return r, i, nil
		}
	}
	return nil, -1, Errf("not_found", "kayıt bulunamadı (yeni bir tarama yapılmış olabilir; listeyi yenile)")
}

func scanQuarantine(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p scanParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	u, _, e := p.account()
	if e != nil {
		return nil, e
	}
	scanMu.Lock()
	defer scanMu.Unlock()
	r, i, e := findHit(u, p.ID)
	if e != nil {
		return nil, e
	}
	h := r.Hits[i]
	if h.State == "quarantined" {
		return nil, Errf("conflict", "zaten karantinada")
	}
	st, e := loadState(u)
	if e != nil {
		return nil, e
	}
	qd := scanQDir(u)
	if err := os.MkdirAll(qd, 0o700); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	b := make([]byte, 8)
	_, _ = rand.Read(b)
	qid := hex.EncodeToString(b)
	dst := filepath.Join(qd, qid+".bin")
	f, err := os.OpenFile(dst, os.O_WRONLY|os.O_CREATE|os.O_EXCL|syscall.O_NOFOLLOW, 0o600)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	hs := sha256.New()
	cw := &capWriter{w: io.MultiWriter(f, hs), max: maxDownload}
	ctx, cancel := detached(rctx)
	defer cancel()
	_, fe := runFM(ctx, st, fm.Request{Op: "download", Path: h.Path}, nil, cw, time.Hour)
	_ = f.Close()
	if fe == nil && h.SHA256 != "" && hex.EncodeToString(hs.Sum(nil)) != h.SHA256 && cw.n <= 50<<20 {
		fe = Errf("changed", "dosya taramadan sonra değişmiş; yeniden tara")
	}
	if fe != nil {
		_ = os.Remove(dst)
		return nil, fe
	}
	if _, fe := runFM(ctx, st, fm.Request{Op: "delete", Paths: []string{h.Path}}, nil, nil, time.Minute); fe != nil {
		_ = os.Remove(dst)
		return nil, fe
	}
	q := ScanQItem{ID: qid, Username: u, Path: h.Path, Sig: h.Sig, Size: cw.n, SHA256: hex.EncodeToString(hs.Sum(nil)), When: time.Now().UTC()}
	if err := writeJSON(filepath.Join(qd, qid+".json"), q); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	r.Hits[i].State, r.Hits[i].QID = "quarantined", qid
	_ = writeJSON(scanResPath(u), r)
	return q, nil
}

func scanIgnore(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p scanParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	u, _, e := p.account()
	if e != nil {
		return nil, e
	}
	scanMu.Lock()
	defer scanMu.Unlock()
	r, i, e := findHit(u, p.ID)
	if e != nil {
		return nil, e
	}
	h := &r.Hits[i]
	if h.State == "quarantined" {
		return nil, Errf("conflict", "dosya karantinada")
	}
	ign := map[string]bool{}
	readJSON(scanIgnPath(u), &ign)
	if p.On {
		ign[ignKey(h.Path, h.SHA256)] = true
		h.State = "ignored"
	} else {
		delete(ign, ignKey(h.Path, h.SHA256))
		h.State = "open"
	}
	if len(ign) > 5000 {
		return nil, Errf("too_large", "çok fazla yok sayılan kayıt")
	}
	if err := writeJSON(scanIgnPath(u), ign); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = writeJSON(scanResPath(u), r)
	return h, nil
}

func loadQ(u, id string) (ScanQItem, *Error) {
	var q ScanQItem
	if !reHitID.MatchString(id) || !readJSON(filepath.Join(scanQDir(u), id+".json"), &q) || q.Username != u {
		return q, Errf("not_found", "karantina kaydı bulunamadı")
	}
	return q, nil
}

func scanRestore(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p scanParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	u, _, e := p.account()
	if e != nil {
		return nil, e
	}
	scanMu.Lock()
	defer scanMu.Unlock()
	q, e := loadQ(u, p.ID)
	if e != nil {
		return nil, e
	}
	st, e := loadState(u)
	if e != nil {
		return nil, e
	}
	f, err := os.OpenFile(filepath.Join(scanQDir(u), q.ID+".bin"), os.O_RDONLY|syscall.O_NOFOLLOW, 0)
	if err != nil {
		return nil, Errf("not_found", "karantina dosyası bulunamadı")
	}
	defer f.Close()
	ctx, cancel := detached(rctx)
	defer cancel()
	if _, fe := runFM(ctx, st, fm.Request{Op: "upload", Path: q.Path}, f, nil, time.Hour); fe != nil {
		return nil, fe
	}
	_ = os.Remove(filepath.Join(scanQDir(u), q.ID+".bin"))
	_ = os.Remove(filepath.Join(scanQDir(u), q.ID+".json"))
	if r := loadResult(u); r != nil {
		for i := range r.Hits {
			if r.Hits[i].QID == q.ID {
				r.Hits[i].State, r.Hits[i].QID = "open", ""
			}
		}
		_ = writeJSON(scanResPath(u), r)
	}
	return map[string]any{"restored": q.Path}, nil
}

func scanQDelete(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p scanParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	u, _, e := p.account()
	if e != nil {
		return nil, e
	}
	scanMu.Lock()
	defer scanMu.Unlock()
	q, e := loadQ(u, p.ID)
	if e != nil {
		return nil, e
	}
	_ = os.Remove(filepath.Join(scanQDir(u), q.ID+".bin"))
	_ = os.Remove(filepath.Join(scanQDir(u), q.ID+".json"))
	return map[string]any{"deleted": q.Path}, nil
}

// scanPurge hesap silinince tarama kayıtları ve karantina
func scanPurge(u string) {
	_ = os.Remove(scanResPath(u))
	_ = os.Remove(scanIgnPath(u))
	_ = os.RemoveAll(scanQDir(u))
}

// ------------------------------------------------------------------ zamanlama

func scanSchedule(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Mode string `json:"mode"` // off | daily_quick | weekly_full | daily_full
		Hour int    `json:"hour"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Hour < 0 || p.Hour > 23 {
		return nil, Errf("invalid_params", "geçersiz saat")
	}
	line := ""
	switch p.Mode {
	case "off":
	case "daily_quick", "daily_full":
		line = fmt.Sprintf("17 %d * * *", p.Hour)
	case "weekly_full":
		line = fmt.Sprintf("17 %d * * 0", p.Hour)
	default:
		return nil, Errf("invalid_params", "geçersiz zamanlama")
	}
	if err := writeJSON(scanSchedPath(), map[string]any{"mode": p.Mode, "hour": p.Hour}); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if line == "" {
		_ = os.Remove(scanCronFile)
	} else {
		c := "# NonePanel kötü amaçlı yazılım taraması (karar #102) — panelden yönetilir, elle düzenleme\n" +
			"SHELL=/bin/sh\nPATH=/usr/sbin:/usr/bin\n" + line + " root " + fmBin + " scan-cron\n"
		if err := writeFileAtomic(scanCronFile, []byte(c), 0o644); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	}
	return map[string]any{"mode": p.Mode, "hour": p.Hour}, nil
}

// ScanCron "nonecore scan-cron" (crond, root): zamanlanmış tüm hesap taraması
func ScanCron(args []string) int {
	if os.Geteuid() != 0 {
		return 2
	}
	s := scanSchedule0()
	mode, _ := s["mode"].(string)
	m := "full"
	switch mode {
	case "off", "":
		return 0
	case "daily_quick":
		m = "quick"
	}
	states, err := allStates()
	if err != nil || len(states) == 0 {
		return 1
	}
	var acc []string
	for _, st := range states {
		acc = append(acc, st.Username)
	}
	if _, e := startScan(context.Background(), m, "schedule", acc); e != nil {
		fmt.Fprintln(os.Stderr, e.Message)
		return 1
	}
	return 0
}
