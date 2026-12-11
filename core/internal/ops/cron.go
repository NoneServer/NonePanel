package ops

// Zamanlanmış görevler (root crontab). Kayıtlar crontab'ın kendisinde tutulur; ortam satırları
// (MAILTO=, PATH=) ve elle eklenmiş yorumlar korunur. Etiket, görevden önceki "# np: <etiket>" satırıdır.
// Devre dışı görev "#np-off# " önekiyle yorumlanır.

import (
	"context"
	"crypto/sha256"
	"encoding/hex"
	"encoding/json"
	"os"
	"path/filepath"
	"regexp"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

const (
	cronLabelPrefix = "# np: "
	cronOffPrefix   = "#np-off# "
)

var (
	reCronField   = regexp.MustCompile(`^(\*|[0-9]{1,2}(-[0-9]{1,2})?)(/[0-9]{1,2})?(,(\*|[0-9]{1,2}(-[0-9]{1,2})?)(/[0-9]{1,2})?)*$|^(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec|sun|mon|tue|wed|thu|fri|sat)(-(jan|feb|mar|apr|may|jun|jul|aug|sep|oct|nov|dec|sun|mon|tue|wed|thu|fri|sat))?$`)
	reCronSpecial = regexp.MustCompile(`^@(reboot|yearly|annually|monthly|weekly|daily|midnight|hourly)$`)
	reCronEnv     = regexp.MustCompile(`^[A-Za-z_][A-Za-z0-9_]*\s*=`)
	reCronNum     = regexp.MustCompile(`[0-9]+`)
)

func init() {
	register(Op{Name: "cron.list", ReadOnly: true, Run: cronList})
	register(Op{Name: "cron.add", Run: cronAdd})
	register(Op{Name: "cron.remove", Run: cronRemove})
	register(Op{Name: "cron.toggle", Run: cronToggle})
}

type CronJob struct {
	ID       string `json:"id"`
	Schedule string `json:"schedule"`
	Command  string `json:"command"`
	Label    string `json:"label"`
	Enabled  bool   `json:"enabled"`
}

type cronLine struct {
	raw string
	job *CronJob
}

// validSchedule beş alanlı ifade ya da @özel
func validSchedule(s string) bool {
	if reCronSpecial.MatchString(s) {
		return true
	}
	f := strings.Fields(strings.ToLower(s))
	if len(f) != 5 {
		return false
	}
	// dakika, saat, ayın günü, ay, haftanın günü (0 ve 7 = pazar)
	limits := [5][2]int{{0, 59}, {0, 23}, {1, 31}, {1, 12}, {0, 7}}
	for i, x := range f {
		if !reCronField.MatchString(x) {
			return false
		}
		for _, n := range reCronNum.FindAllString(x, -1) {
			v, _ := strconv.Atoi(n)
			if strings.Contains(x, "/"+n) { // adım: */5 — en az 1
				if v < 1 {
					return false
				}
				continue
			}
			if v < limits[i][0] || v > limits[i][1] {
				return false
			}
		}
	}
	return true
}

func cronID(schedule, command string) string {
	h := sha256.Sum256([]byte(schedule + "\x00" + command))
	return hex.EncodeToString(h[:6])
}

// parseJob bir crontab satırını görev olarak çözer; görev değilse nil.
func parseJob(line string) *CronJob {
	enabled := true
	t := strings.TrimSpace(line)
	if strings.HasPrefix(t, cronOffPrefix) {
		enabled, t = false, strings.TrimSpace(strings.TrimPrefix(t, cronOffPrefix))
	}
	if t == "" || strings.HasPrefix(t, "#") || reCronEnv.MatchString(t) {
		return nil
	}
	f := strings.Fields(t)
	var sched string
	var rest []string
	if strings.HasPrefix(f[0], "@") {
		if len(f) < 2 {
			return nil
		}
		sched, rest = f[0], f[1:]
	} else {
		if len(f) < 6 {
			return nil
		}
		sched, rest = strings.Join(f[:5], " "), f[5:]
	}
	if !validSchedule(sched) {
		return nil
	}
	// komutu özgün boşluklarıyla al
	cmd := strings.TrimSpace(t[strings.Index(t, rest[0]):])
	return &CronJob{ID: cronID(sched, cmd), Schedule: sched, Command: cmd, Enabled: enabled}
}

func readCrontab(ctx context.Context) ([]cronLine, error) {
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/crontab", "-l", "-u", "root")
	if err != nil {
		return nil, err
	}
	if r.ExitCode != 0 { // "no crontab for root"
		return nil, nil
	}
	var out []cronLine
	for _, l := range strings.Split(strings.TrimRight(r.Stdout, "\n"), "\n") {
		if l == "" && len(out) == 0 {
			continue
		}
		out = append(out, cronLine{raw: l, job: parseJob(l)})
	}
	// etiketleri bağla
	for i := range out {
		if out[i].job != nil && i > 0 && strings.HasPrefix(out[i-1].raw, cronLabelPrefix) {
			out[i].job.Label = strings.TrimPrefix(out[i-1].raw, cronLabelPrefix)
		}
	}
	return out, nil
}

func writeCrontab(ctx context.Context, lines []cronLine) error {
	var b strings.Builder
	for _, l := range lines {
		b.WriteString(l.raw)
		b.WriteByte('\n')
	}
	r, err := execx.RunInput(ctx, 15*time.Second, b.String(), "/usr/bin/crontab", "-u", "root", "-")
	if err != nil {
		return err
	}
	if r.ExitCode != 0 {
		return Errf("failed", "crontab reddetti: %s", strings.TrimSpace(r.Stderr))
	}
	return nil
}

func cronJobs(lines []cronLine) []CronJob {
	jobs := []CronJob{}
	for _, l := range lines {
		if l.job != nil {
			jobs = append(jobs, *l.job)
		}
	}
	return jobs
}

type SystemCron struct {
	File  string   `json:"file"`
	Lines []string `json:"lines"`
}

func cronList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	lines, err := readCrontab(ctx)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	// /etc/cron.d: paketlerin görevleri, salt okunur gösterilir
	sys := []SystemCron{}
	files, _ := filepath.Glob("/etc/cron.d/*")
	for _, f := range files {
		b, err := os.ReadFile(f)
		if err != nil || len(b) > 64<<10 {
			continue
		}
		var keep []string
		for _, l := range strings.Split(string(b), "\n") {
			if t := strings.TrimSpace(l); t != "" && !strings.HasPrefix(t, "#") {
				keep = append(keep, t)
			}
		}
		sys = append(sys, SystemCron{File: filepath.Base(f), Lines: keep})
	}
	return map[string]any{"jobs": cronJobs(lines), "system": sys}, nil
}

func cronAdd(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Schedule string `json:"schedule"`
		Command  string `json:"command"`
		Label    string `json:"label"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	p.Schedule = strings.Join(strings.Fields(strings.ToLower(p.Schedule)), " ")
	p.Command, p.Label = strings.TrimSpace(p.Command), strings.TrimSpace(p.Label)
	if !validSchedule(p.Schedule) {
		return nil, Errf("invalid_params", "geçersiz zamanlama: %q", p.Schedule)
	}
	if p.Command == "" || len(p.Command) > 1000 || strings.ContainsAny(p.Command, "\n\r\x00") || strings.Contains(p.Command, "%") {
		// cron'da % satır sonu anlamına gelir; kafa karıştırıcı hataları önlemek için kabul edilmez
		return nil, Errf("invalid_params", "komut 1–1000 karakter, tek satır olmalı ve %% içermemeli (gerekirse betik dosyası kullan)")
	}
	if len(p.Label) > 80 || strings.ContainsAny(p.Label, "\n\r") {
		return nil, Errf("invalid_params", "etiket en fazla 80 karakter, tek satır")
	}
	acctMu.Lock() // crontab okuma-yazma yarışını önlemek için genel kilit
	defer acctMu.Unlock()
	lines, err := readCrontab(ctx)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	id := cronID(p.Schedule, p.Command)
	for _, j := range cronJobs(lines) {
		if j.ID == id {
			return nil, Errf("conflict", "aynı görev zaten var")
		}
	}
	if p.Label != "" {
		lines = append(lines, cronLine{raw: cronLabelPrefix + p.Label})
	}
	job := &CronJob{ID: id, Schedule: p.Schedule, Command: p.Command, Label: p.Label, Enabled: true}
	lines = append(lines, cronLine{raw: p.Schedule + " " + p.Command, job: job})
	if err := writeCrontab(ctx, lines); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return job, nil
}

func cronFind(ctx context.Context, raw json.RawMessage, extra any) ([]cronLine, int, *Error) {
	var p struct {
		ID      string `json:"id"`
		Enabled *bool  `json:"enabled"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, 0, e
	}
	if b, ok := extra.(*bool); ok && p.Enabled != nil {
		*b = *p.Enabled
	}
	lines, err := readCrontab(ctx)
	if err != nil {
		return nil, 0, Errf("failed", "%v", err)
	}
	for i, l := range lines {
		if l.job != nil && l.job.ID == p.ID {
			return lines, i, nil
		}
	}
	return nil, 0, Errf("not_found", "görev bulunamadı (başka biri değiştirmiş olabilir; listeyi yenile)")
}

func cronRemove(ctx context.Context, raw json.RawMessage) (any, *Error) {
	acctMu.Lock()
	defer acctMu.Unlock()
	lines, i, e := cronFind(ctx, raw, nil)
	if e != nil {
		return nil, e
	}
	start := i
	if i > 0 && strings.HasPrefix(lines[i-1].raw, cronLabelPrefix) {
		start = i - 1
	}
	removed := *lines[i].job
	lines = append(lines[:start], lines[i+1:]...)
	if err := writeCrontab(ctx, lines); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"removed": removed}, nil
}

func cronToggle(ctx context.Context, raw json.RawMessage) (any, *Error) {
	acctMu.Lock()
	defer acctMu.Unlock()
	var enabled bool
	lines, i, e := cronFind(ctx, raw, &enabled)
	if e != nil {
		return nil, e
	}
	j := lines[i].job
	j.Enabled = enabled
	line := j.Schedule + " " + j.Command
	if !enabled {
		line = cronOffPrefix + line
	}
	lines[i].raw = line
	if err := writeCrontab(ctx, lines); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return j, nil
}
