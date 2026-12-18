package ops

import (
	"context"
	"encoding/json"
	"fmt"
	"os"
	"regexp"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

type UpdatePkg struct {
	Name     string `json:"name"`
	Version  string `json:"version"`
	Security bool   `json:"security"`
}

type UpdatesInfo struct {
	CheckedAt     string       `json:"checked_at"`
	Total         int          `json:"total"`
	Security      int          `json:"security"`
	Kernel        bool         `json:"kernel"`
	RebootNeeded  bool         `json:"reboot_needed"`
	Packages      []UpdatePkg  `json:"packages"`
	Running       bool         `json:"running"`         // bir güncelleme işi sürüyor mu
	LastJobResult string       `json:"last_job_result"` // success | failed | ""
	Progress      *JobProgress `json:"progress,omitempty"`
}

// JobProgress uzun işin ilerlemesi (dnf'in günlüğünden): phase download | install | prepare
type JobProgress struct {
	Phase   string `json:"phase"`
	Done    int    `json:"done"`
	Total   int    `json:"total"`
	Line    string `json:"line"`
	Started string `json:"started"`
}

var (
	reDnfDl   = regexp.MustCompile(`^\((\d+)/(\d+)\): (\S+)`)
	reDnfStep = regexp.MustCompile(`^\s+([A-Z][A-Za-z ]+?)\s+:\s+(\S+)\s+(\d+)/(\d+)\s*$`)
)

// dnfProgress dnf çıktısının son satırlarından aşama ve adım; kurulum (doğrulama dahil) indirmeden sonra gelir
func dnfProgress(lines []string) *JobProgress {
	p := &JobProgress{Phase: "prepare"}
	for _, l := range lines {
		if m := reDnfStep.FindStringSubmatch(l); m != nil {
			d, _ := strconv.Atoi(m[3])
			t, _ := strconv.Atoi(m[4])
			p.Phase, p.Done, p.Total, p.Line = "install", d, t, strings.TrimSpace(m[1])+": "+m[2]
			if strings.HasPrefix(m[1], "Verifying") {
				p.Phase = "verify"
			}
		} else if m := reDnfDl.FindStringSubmatch(l); m != nil && p.Phase != "install" && p.Phase != "verify" {
			d, _ := strconv.Atoi(m[1])
			t, _ := strconv.Atoi(m[2])
			p.Phase, p.Done, p.Total, p.Line = "download", d, t, m[3]
		} else if t := strings.TrimSpace(l); t != "" && p.Total == 0 && !strings.HasPrefix(t, "=") && !strings.HasPrefix(t, "-") {
			p.Line = t
		}
	}
	if len(p.Line) > 160 {
		p.Line = p.Line[:160]
	}
	return p
}

func updProgress(ctx context.Context) *JobProgress {
	if updJob == "" || !reUnitJob.MatchString(updJob) {
		return nil
	}
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/journalctl", "_SYSTEMD_UNIT="+updJob+".service", "-n", "400", "-o", "cat", "--no-pager")
	if err != nil {
		return nil
	}
	p := dnfProgress(strings.Split(r.Stdout, "\n"))
	if st := showProps(ctx, updJob+".service", "ExecMainStartTimestamp")["ExecMainStartTimestamp"]; st != "" {
		if t, err := time.Parse("Mon 2006-01-02 15:04:05 MST", st); err == nil {
			p.Started = t.UTC().Format(time.RFC3339)
		}
	}
	return p
}

var (
	updMu     sync.Mutex
	updCache  *UpdatesInfo
	updAt     time.Time
	updJob    string
	reUnitJob = regexp.MustCompile(`^nonepanel-update-[0-9]+$`)
)

const updTTL = 30 * time.Minute

const updJobFile = "/var/lib/nonepanel/update-job"

// loadUpdJob son güncelleme işinin adını (NoneCore yeniden başladıysa) dosyadan geri okur.
func loadUpdJob() {
	if updJob != "" {
		return
	}
	if b, err := os.ReadFile(updJobFile); err == nil {
		if j := strings.TrimSpace(string(b)); reUnitJob.MatchString(j) {
			updJob = j
		}
	}
}

func init() {
	register(Op{Name: "system.updates.check", ReadOnly: true, Run: updatesCheck})
	register(Op{Name: "system.updates.apply", Run: updatesApply})
	register(Op{Name: "system.updates.history", ReadOnly: true, Run: updatesHistory})
}

type HistoryItem struct {
	ID      int    `json:"id"`
	Command string `json:"command"`
	Date    string `json:"date"`
	Actions string `json:"actions"`
	Altered int    `json:"altered"`
}

// updatesHistory dnf işlem geçmişi (paket kurma/kaldırma/güncelleme), en yeni önce
func updatesHistory(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	r, err := execx.Run(ctx, 30*time.Second, "/usr/bin/dnf", "-q", "history", "list")
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	out := []HistoryItem{}
	for _, line := range strings.Split(r.Stdout, "\n") {
		f := strings.Split(line, "|")
		if len(f) < 5 {
			continue
		}
		id, err := strconv.Atoi(strings.TrimSpace(f[0]))
		if err != nil {
			continue
		}
		n, _ := strconv.Atoi(strings.TrimSpace(f[4]))
		out = append(out, HistoryItem{ID: id, Command: strings.TrimSpace(f[1]), Date: strings.TrimSpace(f[2]), Actions: strings.TrimSpace(f[3]), Altered: n})
		if len(out) >= 30 {
			break
		}
	}
	return map[string]any{"items": out}, nil
}

type updatesCheckParams struct {
	Refresh bool `json:"refresh"`
}

func updatesCheck(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p updatesCheckParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	updMu.Lock()
	defer updMu.Unlock()
	running, result := jobState(ctx)
	if !p.Refresh && updCache != nil && time.Since(updAt) < updTTL && !(updCache.Running && !running) {
		c := *updCache
		c.Running, c.LastJobResult = running, result
		if running {
			c.Progress = updProgress(ctx)
		}
		return c, nil
	}
	info, e := scanUpdates(ctx)
	if e != nil {
		return nil, e
	}
	info.Running, info.LastJobResult = running, result
	updCache, updAt = info, time.Now()
	if running {
		c := *info
		c.Progress = updProgress(ctx)
		return c, nil
	}
	return *info, nil
}

func scanUpdates(ctx context.Context) (*UpdatesInfo, *Error) {
	info := &UpdatesInfo{CheckedAt: time.Now().Format(time.RFC3339), Packages: []UpdatePkg{}}
	r, err := execx.Run(ctx, 3*time.Minute, "/usr/bin/dnf", "-q", "check-update")
	if err != nil {
		return nil, Errf("dnf", "%v", err)
	}
	if r.ExitCode != 0 && r.ExitCode != 100 {
		return nil, Errf("dnf", "check-update başarısız: %s", firstLine(r.Stderr))
	}
	sec := map[string]bool{}
	if s, err := execx.Run(ctx, 2*time.Minute, "/usr/bin/dnf", "-q", "updateinfo", "list", "--security", "--available"); err == nil {
		for _, line := range strings.Split(s.Stdout, "\n") {
			if f := strings.Fields(line); len(f) >= 3 {
				sec[pkgName(f[len(f)-1])] = true
			}
		}
	}
	for _, line := range strings.Split(r.Stdout, "\n") {
		f := strings.Fields(line)
		if len(f) != 3 || !strings.Contains(f[0], ".") || strings.HasPrefix(line, " ") {
			continue
		}
		name := f[0][:strings.LastIndex(f[0], ".")]
		pk := UpdatePkg{Name: name, Version: f[1], Security: sec[name]}
		info.Packages = append(info.Packages, pk)
		if pk.Security {
			info.Security++
		}
		if strings.HasPrefix(name, "kernel") {
			info.Kernel = true
		}
	}
	info.Total = len(info.Packages)
	if n, err := execx.Run(ctx, time.Minute, "/usr/bin/dnf", "-q", "needs-restarting", "-r"); err == nil && n.ExitCode == 1 {
		info.RebootNeeded = true
	}
	return info, nil
}

// "openssl-libs-1:3.2.2-16.el10.x86_64" → "openssl-libs"
var reNEVRA = regexp.MustCompile(`^(.+)-[^-]+-[^-]+$`)

func pkgName(nevra string) string {
	nevra = strings.TrimSuffix(nevra, ".x86_64")
	nevra = strings.TrimSuffix(nevra, ".noarch")
	if m := reNEVRA.FindStringSubmatch(nevra); m != nil {
		return m[1]
	}
	return nevra
}

type updatesApplyParams struct {
	SecurityOnly bool `json:"security_only"`
}

// updatesApply güncellemeyi geçici bir systemd birimi olarak başlatır ve hemen döner;
// böylece uzun süren dnf, NoneCore'un istek süresine takılmaz ve NoneCore yeniden başlasa da devam eder.
func updatesApply(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p updatesApplyParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	updMu.Lock()
	defer updMu.Unlock()
	if running, _ := jobState(ctx); running {
		return nil, Errf("busy", "zaten süren bir güncelleme var")
	}
	unit := fmt.Sprintf("nonepanel-update-%d", time.Now().Unix())
	// -q yok: ilerleme günlükten okunur. İndirmede ayna/ağ hatası olursa (kullanıcı bildirdi: 64 paketin 20'sinde
	// durdu, ikinci denemede bitti) dnf kendi içinde yeniden dener; yine olmazsa iş 15 sn sonra bir kez daha çalışır.
	dnf := "/usr/bin/dnf -y --setopt=retries=10 --setopt=timeout=60 upgrade"
	if p.SecurityOnly {
		dnf += " --security"
	}
	script := dnf + " || { echo 'NonePanel: ilk deneme tamamlanamadı, 15 sn sonra yeniden deneniyor'; sleep 15; " + dnf + "; }"
	args := []string{"--unit=" + unit, "--property=Type=oneshot", "--no-block", "--", "/bin/sh", "-c", script}
	r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemd-run", args...)
	if err != nil || r.ExitCode != 0 {
		return nil, Errf("start_failed", "güncelleme başlatılamadı: %s", firstLine(r.Stderr))
	}
	updJob = unit
	_ = os.WriteFile(updJobFile, []byte(unit), 0o600) // NoneCore yeniden başlasa da iş takip edilir
	updCache = nil                                    // bittiğinde yeniden taranacak
	return map[string]any{"job": unit, "security_only": p.SecurityOnly}, nil
}

// jobState son güncelleme işinin durumunu döndürür.
func jobState(ctx context.Context) (running bool, result string) {
	loadUpdJob()
	if updJob == "" || !reUnitJob.MatchString(updJob) {
		return false, ""
	}
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/systemctl", "show", "-p", "ActiveState,Result", updJob+".service")
	if err != nil || r.ExitCode != 0 || !strings.Contains(r.Stdout, "ActiveState=") {
		// Güncelleme dbus/systemd paketlerini yenilerken systemctl birkaç saniye yanıt veremez. Bunu "iş bitti"
		// sanmak paneli yanlışlıkla "güncelleme başarısız" dedirtiyordu (kullanıcı bildirdi: 64 paketin ~20'sinde,
		// dbus-libs sırasında). Emin olunamayınca iş sürüyor sayılır; bir sonraki yoklamada gerçek durum okunur.
		return true, ""
	}
	kv := map[string]string{}
	for _, line := range strings.Split(r.Stdout, "\n") {
		if k, v, ok := strings.Cut(line, "="); ok {
			kv[k] = v
		}
	}
	switch kv["ActiveState"] {
	case "activating", "active", "reloading":
		return true, ""
	}
	if kv["Result"] == "success" {
		return false, "success"
	}
	if kv["Result"] != "" {
		return false, "failed"
	}
	return false, ""
}

func firstLine(s string) string {
	s = strings.TrimSpace(s)
	if i := strings.IndexByte(s, '\n'); i >= 0 {
		s = s[:i]
	}
	if len(s) > 200 {
		s = s[:200]
	}
	return s
}
