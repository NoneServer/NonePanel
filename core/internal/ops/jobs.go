package ops

// Süren arka plan işleri (karar #112): Genel bakış'ta tek listede — sistem güncellemesi, bileşen ve PHP sürümü
// kurulumları, WAF derlemesi, virüs taraması, yedekleme / geri yükleme, Python uygulaması kurulumları.
// Her iş kendi kaynağından okunur (ilerleme biliniyorsa yüzde, bilinmiyorsa -1 = belirsiz).

import (
	"context"
	"encoding/json"
	"fmt"
	"regexp"
	"sort"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

// ActiveJob listedeki bir iş (metinler isteğin dilinde)
type ActiveJob struct {
	Kind    string `json:"kind"` // update | component | php | waf | scan | backup | app
	Title   string `json:"title"`
	Detail  string `json:"detail,omitempty"`
	Percent int    `json:"percent"` // 0–100, -1 = belirsiz
	Step    string `json:"step,omitempty"`
	Started string `json:"started,omitempty"`
	Link    string `json:"link"` // panel rota adı
	Account string `json:"account,omitempty"`
}

var rePHPUnit = regexp.MustCompile(`^nonepanel-php([0-9]+)-(install|remove)-[0-9]+\.service$`)

func init() {
	register(Op{Name: "jobs.active", ReadOnly: true, Run: jobsActive})
}

// activeUnits öneki tutan, çalışan geçici birimler
func activeUnits(ctx context.Context, pattern string) []string {
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/systemctl", "list-units", "--type=service", "--state=activating,active", "--no-legend", "--plain", pattern)
	if err != nil {
		return nil
	}
	var out []string
	for _, l := range strings.Split(r.Stdout, "\n") {
		if f := strings.Fields(l); len(f) > 0 {
			out = append(out, f[0])
		}
	}
	return out
}

func unitStarted(ctx context.Context, unit string) string {
	st := showProps(ctx, unit, "ActiveEnterTimestamp")["ActiveEnterTimestamp"]
	if t, err := time.Parse("Mon 2006-01-02 15:04:05 MST", st); err == nil {
		return t.UTC().Format(time.RFC3339)
	}
	return ""
}

func pct(done, total int, from, span float64) int {
	if total <= 0 {
		return -1
	}
	return int(from + span*float64(done)/float64(total))
}

func jobsActive(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	jobs := []ActiveJob{}

	// sistem güncellemesi
	if running, _ := jobState(ctx); running {
		j := ActiveJob{Kind: "update", Title: T(ctx, "Sistem güncellemesi"), Percent: -1, Link: "updates.index"}
		if pr := updProgress(ctx); pr != nil {
			j.Started, j.Detail = pr.Started, pr.Line
			switch pr.Phase {
			case "download":
				j.Percent, j.Step = pct(pr.Done, pr.Total, 0, 30), T(ctx, "indiriliyor %d/%d", pr.Done, pr.Total)
			case "install":
				j.Percent, j.Step = pct(pr.Done, pr.Total, 30, 60), T(ctx, "kuruluyor %d/%d", pr.Done, pr.Total)
			case "verify":
				j.Percent, j.Step = pct(pr.Done, pr.Total, 90, 10), T(ctx, "doğrulanıyor %d/%d", pr.Done, pr.Total)
			default:
				j.Step = T(ctx, "hazırlanıyor")
			}
		}
		jobs = append(jobs, j)
	}

	// bileşenler
	compMu.Lock()
	cj := map[string]compJob{}
	for k, v := range compJobs {
		cj[k] = v
	}
	compMu.Unlock()
	for k, j := range cj {
		if running, _ := jobStatus(ctx, j.Unit); !running {
			continue
		}
		c, _ := findComponent(k)
		title := T(ctx, "%s kuruluyor", T(ctx, c.Title))
		if j.Op == "remove" {
			title = T(ctx, "%s kaldırılıyor", T(ctx, c.Title))
		}
		jobs = append(jobs, ActiveJob{Kind: "component", Title: title, Detail: jobLastLine(ctx, j.Unit), Percent: -1,
			Started: j.Started.UTC().Format(time.RFC3339), Link: "services.components"})
	}

	// PHP sürümü kurulum/kaldırma ve WAF derlemesi (geçici birimler)
	for _, u := range activeUnits(ctx, "nonepanel-php*") {
		m := rePHPUnit.FindStringSubmatch(u)
		if m == nil {
			continue
		}
		v := m[1]
		if len(v) >= 2 {
			v = v[:1] + "." + v[1:]
		}
		title := T(ctx, "PHP %s kuruluyor", v)
		if m[2] == "remove" {
			title = T(ctx, "PHP %s kaldırılıyor", v)
		}
		jobs = append(jobs, ActiveJob{Kind: "php", Title: title, Detail: jobLastLine(ctx, strings.TrimSuffix(u, ".service")), Percent: -1,
			Started: unitStarted(ctx, u), Link: "php.versions"})
	}
	for _, u := range activeUnits(ctx, "nonepanel-waf-rebuild*") {
		jobs = append(jobs, ActiveJob{Kind: "waf", Title: T(ctx, "Web güvenlik duvarı derleniyor"), Detail: jobLastLine(ctx, strings.TrimSuffix(u, ".service")),
			Percent: -1, Started: unitStarted(ctx, u), Link: "security.waf"})
	}

	// virüs taraması
	if run := runningJob(ctx); run != nil {
		title := T(ctx, "Virüs taraması (hızlı)")
		if run.Mode == "full" {
			title = T(ctx, "Virüs taraması (tam)")
		}
		j := ActiveJob{Kind: "scan", Title: title, Percent: pct(run.Index, len(run.Accounts), 0, 100), Started: run.Started.UTC().Format(time.RFC3339), Link: "security.malware"}
		if run.Current != "" {
			j.Detail = run.Current
			if run.Total > 0 {
				j.Detail += fmt.Sprintf(" · %d/%d", run.N, run.Total)
				j.Percent = pct(run.Index*run.Total+run.N, len(run.Accounts)*run.Total, 0, 100)
			}
		}
		j.Step = T(ctx, "hesap %d/%d", min(run.Index+1, len(run.Accounts)), len(run.Accounts))
		jobs = append(jobs, j)
	}

	// yedekleme / geri yükleme
	backupMu.Lock()
	if b := backupCur; b != nil && b.State == "running" {
		j := ActiveJob{Kind: "backup", Title: b.Title.Text(ctx), Percent: -1, Started: b.Started.UTC().Format(time.RFC3339), Link: "backup.index", Account: b.Account}
		if b.Progress != nil {
			j.Detail = b.Progress.Text(ctx)
		} else if n := len(b.Log); n > 0 {
			j.Detail = b.Log[n-1].M.Text(ctx)
		}
		jobs = append(jobs, j)
	}
	backupMu.Unlock()

	// Python uygulaması kurulumları
	if states, err := allStates(); err == nil {
		for _, s := range states {
			for _, a := range s.Apps {
				if a.Install == "" {
					continue
				}
				if running, _ := jobStatus(ctx, a.Install); running {
					jobs = append(jobs, ActiveJob{Kind: "app", Title: T(ctx, "Python uygulaması kuruluyor: %s", a.Name), Detail: jobLastLine(ctx, a.Install),
						Percent: -1, Started: unitStarted(ctx, a.Install+".service"), Link: "apps.index", Account: s.Username})
				}
			}
		}
	}

	sort.SliceStable(jobs, func(i, k int) bool { return jobs[i].Started < jobs[k].Started })
	return map[string]any{"jobs": jobs}, nil
}
