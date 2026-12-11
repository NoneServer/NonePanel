package ops

// Müşteri zamanlanmış görevleri (karar #96). Görevler hesabın crontab'ına yazılmaz: kullanıcı crontab'ı
// crond'un içinde, hesabın kaynak sınırları ve kafesi dışında çalışırdı. Bunun yerine görevler
// /var/lib/nonepanel/cron/<hesap>.json'da tutulur, /etc/cron.d/nonepanel-<hesap> dosyasına yalnızca sabit
// bir satır yazılır: "<zaman> root /usr/bin/nonecore cronrun <hesap> <kimlik>". cronrun görevi hesabın
// kendi slice'ında (paketin CPU/RAM/işlem sınırları), web terminaliyle aynı kafeste ve hesap kullanıcısı
// olarak çalıştırır; çıktı ~/logs/cron.log'a (hesap kullanıcısı tarafından) eklenir. Aynı görev üst üste
// binmez (kilit), en fazla 1 saat sürer, askıdaki hesapta çalışmaz.

import (
	"context"
	"encoding/json"
	"fmt"
	"os"
	"os/exec"
	"path/filepath"
	"regexp"
	"strings"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/validate"
)

var (
	acronDir     = "/var/lib/nonepanel/cron"
	acronCronD   = "/etc/cron.d"
	acronLockDir = "/run/nonepanel-cron"
	acronMax     = 30
	acronTimeout = "1h"
	reAcronID    = regexp.MustCompile(`^[a-f0-9]{12}$`)
)

type AcctCron struct {
	ID       string     `json:"id"`
	Schedule string     `json:"schedule"`
	Command  string     `json:"command"`
	Label    string     `json:"label"`
	Enabled  bool       `json:"enabled"`
	Created  time.Time  `json:"created"`
	LastRun  *time.Time `json:"last_run,omitempty"`
	LastExit *int       `json:"last_exit,omitempty"`
	LastSecs int        `json:"last_secs,omitempty"`
}

func init() {
	register(Op{Name: "acron.list", ReadOnly: true, Run: acronList})
	register(Op{Name: "acron.add", Run: acronAdd})
	register(Op{Name: "acron.update", Run: acronUpdate})
	register(Op{Name: "acron.remove", Run: acronRemove})
	register(Op{Name: "acron.run", Run: acronRunNow})
	register(Op{Name: "acron.pause", Run: acronPause})
}

func acronPath(u string) string     { return filepath.Join(acronDir, u+".json") }
func acronLastPath(u string) string { return filepath.Join(acronDir, u+".last.json") }

// acronPaused: paket özelliği "cron" kapalıysa panel görevleri duraklatır; kayıtlar silinmez
func acronPausedPath(u string) string { return filepath.Join(acronDir, u+".paused") }
func acronPaused(u string) bool {
	_, err := os.Stat(acronPausedPath(u))
	return err == nil
}

func acronLoad(u string) []AcctCron {
	out := []AcctCron{}
	if b, err := os.ReadFile(acronPath(u)); err == nil {
		_ = json.Unmarshal(b, &out)
	}
	// son çalıştırma bilgisi ayrı dosyada (cronrun yazar)
	last := map[string]AcctCron{}
	if b, err := os.ReadFile(acronLastPath(u)); err == nil {
		_ = json.Unmarshal(b, &last)
	}
	for i := range out {
		if l, ok := last[out[i].ID]; ok {
			out[i].LastRun, out[i].LastExit, out[i].LastSecs = l.LastRun, l.LastExit, l.LastSecs
		}
	}
	return out
}

// acronSave görevleri ve cron.d dosyasını yazar (acctMu altında çağrılır)
func acronSave(st AccountState, jobs []AcctCron) error {
	if err := os.MkdirAll(acronDir, 0o700); err != nil {
		return err
	}
	b, _ := json.MarshalIndent(jobs, "", "  ")
	if err := writeFileAtomic(acronPath(st.Username), b, 0o600); err != nil {
		return err
	}
	f := filepath.Join(acronCronD, "nonepanel-"+st.Username)
	var sb strings.Builder
	sb.WriteString("# NonePanel: " + st.Username + " hesabının zamanlanmış görevleri. Elle düzenleme; panelden yönetilir.\n")
	sb.WriteString("SHELL=/bin/sh\nPATH=/usr/sbin:/usr/bin\nMAILTO=\"\"\n")
	n := 0
	for _, j := range jobs {
		if j.Enabled && st.Status != "suspended" && !acronPaused(st.Username) {
			fmt.Fprintf(&sb, "%s root %s cronrun %s %s\n", j.Schedule, fmBin, st.Username, j.ID)
			n++
		}
	}
	if n == 0 {
		if err := os.Remove(f); err != nil && !os.IsNotExist(err) {
			return err
		}
		return nil
	}
	return writeFileAtomic(f, []byte(sb.String()), 0o644)
}

// acronSync askıya alma/açma ve silme sonrası cron.d dosyasını yeniler
func acronSync(u string) {
	st, e := loadState(u)
	if e != nil {
		_ = os.Remove(filepath.Join(acronCronD, "nonepanel-"+u))
		return
	}
	_ = acronSave(st, acronLoad(u))
}

// acronPurge hesap silinince görevleri kaldırır
func acronPurge(u string) {
	_ = os.Remove(filepath.Join(acronCronD, "nonepanel-"+u))
	_ = os.Remove(acronPath(u))
	_ = os.Remove(acronLastPath(u))
	_ = os.Remove(acronPausedPath(u))
}

// acronPause paket özelliği değişince panel çağırır (özellik kapalı → görevler çalışmaz)
func acronPause(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Paused   bool   `json:"paused"`
	}
	st, e := acronAccount(raw, &p)
	if e != nil {
		return nil, e
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	if err := os.MkdirAll(acronDir, 0o700); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	if p.Paused {
		if err := os.WriteFile(acronPausedPath(st.Username), nil, 0o600); err != nil {
			return nil, Errf("failed", "%v", err)
		}
	} else if err := os.Remove(acronPausedPath(st.Username)); err != nil && !os.IsNotExist(err) {
		return nil, Errf("failed", "%v", err)
	}
	if err := acronSave(st, acronLoad(st.Username)); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"paused": p.Paused}, nil
}

func acronAccount(raw json.RawMessage, p any) (AccountState, *Error) {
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
	return loadState(u.Username)
}

func acronList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	st, e := acronAccount(raw, &p)
	if e != nil {
		return nil, e
	}
	return map[string]any{"jobs": acronLoad(st.Username), "max": acronMax, "log": "logs/cron.log"}, nil
}

func acronValidate(schedule, command, label *string) *Error {
	*schedule = strings.Join(strings.Fields(strings.ToLower(*schedule)), " ")
	*command, *label = strings.TrimSpace(*command), strings.TrimSpace(*label)
	if strings.HasPrefix(*schedule, "@reboot") || !validSchedule(*schedule) {
		return Errf("invalid_params", "geçersiz zamanlama: %q", *schedule)
	}
	if *command == "" || len(*command) > 1000 || strings.ContainsAny(*command, "\n\r\x00") {
		return Errf("invalid_params", "komut 1–1000 karakter ve tek satır olmalı")
	}
	if len(*label) > 80 || strings.ContainsAny(*label, "\n\r\x00") {
		return Errf("invalid_params", "etiket en fazla 80 karakter, tek satır")
	}
	return nil
}

func acronAdd(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Schedule string `json:"schedule"`
		Command  string `json:"command"`
		Label    string `json:"label"`
	}
	st, e := acronAccount(raw, &p)
	if e != nil {
		return nil, e
	}
	if e := acronValidate(&p.Schedule, &p.Command, &p.Label); e != nil {
		return nil, e
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	jobs := acronLoad(st.Username)
	if len(jobs) >= acronMax {
		return nil, Errf("limit", "en fazla %d görev eklenebilir", acronMax)
	}
	j := AcctCron{ID: randHex(6), Schedule: p.Schedule, Command: p.Command, Label: p.Label, Enabled: true, Created: time.Now().UTC()}
	jobs = append(jobs, j)
	if err := acronSave(st, jobs); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return j, nil
}

func acronUpdate(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string  `json:"username"`
		ID       string  `json:"id"`
		Schedule *string `json:"schedule"`
		Command  *string `json:"command"`
		Label    *string `json:"label"`
		Enabled  *bool   `json:"enabled"`
	}
	st, e := acronAccount(raw, &p)
	if e != nil {
		return nil, e
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	jobs := acronLoad(st.Username)
	for i := range jobs {
		if jobs[i].ID != p.ID {
			continue
		}
		j := jobs[i]
		if p.Schedule != nil {
			j.Schedule = *p.Schedule
		}
		if p.Command != nil {
			j.Command = *p.Command
		}
		if p.Label != nil {
			j.Label = *p.Label
		}
		if p.Enabled != nil {
			j.Enabled = *p.Enabled
		}
		if e := acronValidate(&j.Schedule, &j.Command, &j.Label); e != nil {
			return nil, e
		}
		jobs[i] = j
		if err := acronSave(st, jobs); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		return j, nil
	}
	return nil, Errf("not_found", "görev bulunamadı (başka biri değiştirmiş olabilir; listeyi yenile)")
}

func acronRemove(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		ID       string `json:"id"`
	}
	st, e := acronAccount(raw, &p)
	if e != nil {
		return nil, e
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	jobs := acronLoad(st.Username)
	out := jobs[:0]
	found := false
	for _, j := range jobs {
		if j.ID == p.ID {
			found = true
			continue
		}
		out = append(out, j)
	}
	if !found {
		return nil, Errf("not_found", "görev bulunamadı (başka biri değiştirmiş olabilir; listeyi yenile)")
	}
	if err := acronSave(st, out); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"removed": p.ID}, nil
}

// acronRunNow görevi hemen, arka planda çalıştırır (cron'un yaptığının aynısı)
func acronRunNow(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		ID       string `json:"id"`
	}
	st, e := acronAccount(raw, &p)
	if e != nil {
		return nil, e
	}
	if st.Status == "suspended" || acronPaused(st.Username) {
		return nil, Errf("forbidden", "hesap askıda; görev çalıştırılamaz")
	}
	if !reAcronID.MatchString(p.ID) {
		return nil, Errf("invalid_params", "geçersiz görev")
	}
	found := false
	for _, j := range acronLoad(st.Username) {
		found = found || j.ID == p.ID
	}
	if !found {
		return nil, Errf("not_found", "görev bulunamadı (başka biri değiştirmiş olabilir; listeyi yenile)")
	}
	c := exec.Command(fmBin, "cronrun", st.Username, p.ID)
	c.SysProcAttr = &syscall.SysProcAttr{Setsid: true}
	if err := c.Start(); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	go func() { _ = c.Wait() }()
	return map[string]any{"started": true}, nil
}

// CronRun "nonecore cronrun <hesap> <kimlik>" girişi (root, crond ya da NoneCore çalıştırır)
func CronRun(args []string) int {
	if os.Geteuid() != 0 || len(args) != 2 || validate.Username(args[0]) != nil || !reAcronID.MatchString(args[1]) {
		fmt.Fprintln(os.Stderr, "kullanım: nonecore cronrun <hesap> <görev>")
		return 2
	}
	u, id := args[0], args[1]
	st, e := loadState(u)
	if e != nil || st.Status == "suspended" || st.UID < 1000 || acronPaused(u) {
		return 1
	}
	var job *AcctCron
	for _, j := range acronLoad(u) {
		if j.ID == id && j.Enabled {
			jj := j
			job = &jj
		}
	}
	if job == nil {
		return 1
	}
	// üst üste binmesin: önceki çalıştırma sürüyorsa bu sefer atla
	_ = os.MkdirAll(acronLockDir, 0o700)
	lf, err := os.OpenFile(filepath.Join(acronLockDir, u+"-"+id+".lock"), os.O_CREATE|os.O_RDWR|syscall.O_NOFOLLOW, 0o600)
	if err != nil {
		return 1
	}
	defer lf.Close()
	if syscall.Flock(int(lf.Fd()), syscall.LOCK_EX|syscall.LOCK_NB) != nil {
		return 0
	}
	label := job.Label
	if label == "" {
		label = job.ID
	}
	// çıktı hesabın kendi günlüğüne, hesap kullanıcısı tarafından eklenir (root bu dosyayı hiç açmaz)
	script := `mkdir -p "$HOME/logs" 2>/dev/null; exec >>"$HOME/logs/cron.log" 2>&1 || exec >/dev/null 2>&1; ` +
		`printf '\n== %s · %s\n' "$(date '+%F %T')" "$NP_CRON_LABEL"; ` + job.Command
	unit := fmt.Sprintf("np-cron-%s-%s-%d", u, id, time.Now().Unix())
	start := time.Now()
	c := exec.Command(termSystemdRun, jailArgs(st, unit, "nonepanel-u-"+u+".slice",
		[]string{"RuntimeMaxSec=" + acronTimeout}, []string{"NP_CRON_LABEL", label}, termShell, "-c", script)...)
	c.Env = []string{"PATH=/usr/sbin:/usr/bin", "LANG=C.UTF-8"}
	c.Dir = "/"
	err = c.Run()
	code := 0
	if err != nil {
		code = -1
		if ee, ok := err.(*exec.ExitError); ok {
			code = ee.ExitCode()
		}
	}
	// son çalıştırma bilgisi
	acctMu.Lock()
	last := map[string]AcctCron{}
	if b, err := os.ReadFile(acronLastPath(u)); err == nil {
		_ = json.Unmarshal(b, &last)
	}
	now := start.UTC()
	last[id] = AcctCron{LastRun: &now, LastExit: &code, LastSecs: int(time.Since(start).Seconds())}
	b, _ := json.Marshal(last)
	_ = writeFileAtomic(acronLastPath(u), b, 0o600)
	acctMu.Unlock()
	return 0
}
