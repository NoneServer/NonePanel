package ops

// Genel bakışın ek verileri (karar: 0.1.4): diskler, en çok kaynak kullanan süreçler, posta kuyruğu,
// son 24 saatte başarısız SSH girişleri, hesap/alan adı/kutu/veritabanı sayıları ve engeller.
// Panel 5 sn'de bir yeniler; hesaplama 30 sn (SSH sayısı 5 dk) önbellekten verilir.

import (
	"context"
	"encoding/json"
	"os"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

func init() {
	register(Op{Name: "dashboard.info", ReadOnly: true, Run: dashboardInfo})
}

var (
	dashMu    sync.Mutex
	dashCache map[string]any
	dashAt    time.Time
	sshFailN  = -1
	sshFailAt time.Time
)

type diskRow struct {
	Mount   string  `json:"mount"`
	Device  string  `json:"device"`
	FSType  string  `json:"fstype"`
	TotalGB float64 `json:"total_gb"`
	UsedGB  float64 `json:"used_gb"`
	FreeGB  float64 `json:"free_gb"`
	Percent float64 `json:"percent"`
}

func realDisks() []diskRow {
	b, err := os.ReadFile("/proc/mounts")
	if err != nil {
		return nil
	}
	seen := map[string]bool{}
	out := []diskRow{}
	for _, l := range strings.Split(string(b), "\n") {
		f := strings.Fields(l)
		if len(f) < 3 {
			continue
		}
		dev, mnt, fs := f[0], f[1], f[2]
		switch fs {
		case "xfs", "ext4", "ext3", "btrfs", "vfat":
		default:
			continue
		}
		if seen[dev] || strings.HasPrefix(mnt, "/home/") || strings.HasPrefix(mnt, "/var/lib/nonepanel") {
			continue
		}
		seen[dev] = true
		var st syscall.Statfs_t
		if syscall.Statfs(mnt, &st) != nil || st.Blocks == 0 {
			continue
		}
		total := float64(st.Blocks) * float64(st.Bsize)
		free := float64(st.Bavail) * float64(st.Bsize)
		used := total - float64(st.Bfree)*float64(st.Bsize)
		g := float64(1 << 30)
		out = append(out, diskRow{Mount: mnt, Device: dev, FSType: fs, TotalGB: round1(total / g), UsedGB: round1(used / g),
			FreeGB: round1(free / g), Percent: round1(100 * used / (used + free))})
	}
	return out
}

type procRow struct {
	PID   int     `json:"pid"`
	User  string  `json:"user"`
	CPU   float64 `json:"cpu"`
	Mem   float64 `json:"mem"`
	RSSMB int     `json:"rss_mb"`
	Cmd   string  `json:"cmd"`
}

func topProcs(ctx context.Context) (int, []procRow) {
	total := 0
	if ents, err := os.ReadDir("/proc"); err == nil {
		for _, e := range ents {
			if _, err := strconv.Atoi(e.Name()); err == nil {
				total++
			}
		}
	}
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/ps", "-eo", "pid=,user:20=,pcpu=,pmem=,rss=,comm=", "--sort=-pcpu")
	if err != nil {
		return total, nil
	}
	out := []procRow{}
	for _, l := range strings.Split(r.Stdout, "\n") {
		f := strings.Fields(l)
		if len(f) < 6 {
			continue
		}
		pid, _ := strconv.Atoi(f[0])
		cpu, _ := strconv.ParseFloat(f[2], 64)
		mem, _ := strconv.ParseFloat(f[3], 64)
		rss, _ := strconv.Atoi(f[4])
		cmd := strings.Join(f[5:], " ")
		if cmd == "ps" {
			continue
		}
		out = append(out, procRow{PID: pid, User: f[1], CPU: cpu, Mem: mem, RSSMB: rss / 1024, Cmd: cmd})
		if len(out) >= 5 {
			break
		}
	}
	return total, out
}

// sshFailed24h son 24 saatteki başarısız SSH girişleri (5 dk önbellek)
func sshFailed24h(ctx context.Context) int {
	if sshFailN >= 0 && time.Since(sshFailAt) < 5*time.Minute {
		return sshFailN
	}
	r, err := execx.Run(ctx, 30*time.Second, "/usr/bin/journalctl", "_SYSTEMD_UNIT=sshd.service", "--since", "-24h", "-o", "cat", "--no-pager", "-q")
	n := 0
	if err == nil {
		for _, l := range strings.Split(r.Stdout, "\n") {
			if strings.Contains(l, "Failed password") || strings.Contains(l, "Invalid user") || strings.Contains(l, "Failed publickey") {
				n++
			}
		}
	}
	sshFailN, sshFailAt = n, time.Now()
	return n
}

func mailQueueCount(ctx context.Context) int {
	if !mailInstalled() {
		return -1
	}
	r, err := execx.Run(ctx, 20*time.Second, "/usr/sbin/postqueue", "-j")
	if err != nil {
		return -1
	}
	n := 0
	for _, l := range strings.Split(r.Stdout, "\n") {
		if strings.TrimSpace(l) != "" {
			n++
		}
	}
	return n
}

func dashCounts(ctx context.Context) map[string]int {
	c := map[string]int{"accounts": 0, "domains": 0, "mailboxes": 0, "databases": 0}
	if states, err := allStates(); err == nil {
		c["accounts"] = len(states)
		for _, s := range states {
			c["domains"] += len(s.sites())
		}
	}
	if mailInstalled() {
		for _, d := range loadMail().Domains {
			c["mailboxes"] += len(d.Boxes)
		}
	}
	if out, err := sql(ctx, "SELECT COUNT(*) FROM information_schema.schemata WHERE schema_name NOT IN ('information_schema','mysql','performance_schema','sys','nonepanel','phpmyadmin')"); err == nil {
		c["databases"], _ = strconv.Atoi(strings.TrimSpace(out))
	}
	return c
}

func dashboardInfo(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	dashMu.Lock()
	defer dashMu.Unlock()
	if dashCache != nil && time.Since(dashAt) < 30*time.Second {
		return dashCache, nil
	}
	total, top := topProcs(ctx)
	temp, perm := 0, 0
	for _, b := range loadFw().Block {
		if b.Auto {
			if b.Expires != nil && time.Now().Before(*b.Expires) {
				temp++
			}
		} else {
			perm++
		}
	}
	out := map[string]any{
		"disks":          realDisks(),
		"procs":          map[string]any{"total": total, "top": top},
		"mail_queue":     mailQueueCount(ctx),
		"ssh_failed_24h": sshFailed24h(ctx),
		"counts":         dashCounts(ctx),
		"blocks":         map[string]int{"temp": temp, "perm": perm},
	}
	dashCache, dashAt = out, time.Now()
	return out, nil
}
