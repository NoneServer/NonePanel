package ops

import (
	"context"
	"net"
	"os"
	"path/filepath"
	"strconv"
	"strings"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

type Usage struct {
	CPUPercent float64    `json:"cpu_percent"`
	Load       [3]float64 `json:"load"`
	MemTotalMB int64      `json:"mem_total_mb"`
	MemUsedMB  int64      `json:"mem_used_mb"`
	MemCacheMB int64      `json:"mem_cache_mb"`
	SwapTotal  int64      `json:"swap_total_mb"`
	SwapUsed   int64      `json:"swap_used_mb"`
	DiskRoot   Disk       `json:"disk_root"`
	DiskHome   Disk       `json:"disk_home"`
}

type Disk struct {
	Mount   string  `json:"mount"`
	TotalGB float64 `json:"total_gb"`
	UsedGB  float64 `json:"used_gb"`
	Percent float64 `json:"percent"`
}

type NetAddr struct {
	Iface   string `json:"iface"`
	Address string `json:"address"`
	Family  int    `json:"family"`
}

// cpuTimes /proc/stat ilk satırından toplam ve boşta süreyi okur.
func cpuTimes() (total, idle uint64) {
	b, err := os.ReadFile("/proc/stat")
	if err != nil {
		return 0, 0
	}
	line := strings.SplitN(string(b), "\n", 2)[0]
	f := strings.Fields(line)
	for i, v := range f[1:] {
		n, _ := strconv.ParseUint(v, 10, 64)
		total += n
		if i == 3 || i == 4 { // idle + iowait
			idle += n
		}
	}
	return
}

func cpuPercent(ctx context.Context) float64 {
	t1, i1 := cpuTimes()
	select {
	case <-time.After(250 * time.Millisecond):
	case <-ctx.Done():
		return 0
	}
	t2, i2 := cpuTimes()
	dt, di := float64(t2-t1), float64(i2-i1)
	if dt <= 0 {
		return 0
	}
	return round1(100 * (dt - di) / dt)
}

func meminfo() map[string]int64 {
	m := map[string]int64{}
	for _, line := range strings.Split(readFile("/proc/meminfo"), "\n") {
		f := strings.Fields(line)
		if len(f) >= 2 {
			v, _ := strconv.ParseInt(f[1], 10, 64)
			m[strings.TrimSuffix(f[0], ":")] = v / 1024
		}
	}
	return m
}

func loadavg() [3]float64 {
	var l [3]float64
	f := strings.Fields(readFile("/proc/loadavg"))
	for i := 0; i < 3 && i < len(f); i++ {
		l[i], _ = strconv.ParseFloat(f[i], 64)
	}
	return l
}

func disk(mount string) Disk {
	var st syscall.Statfs_t
	if syscall.Statfs(mount, &st) != nil {
		return Disk{Mount: mount}
	}
	total := float64(st.Blocks) * float64(st.Bsize)
	free := float64(st.Bfree) * float64(st.Bsize)
	used := total - free
	d := Disk{Mount: mount, TotalGB: round1(total / (1 << 30)), UsedGB: round1(used / (1 << 30))}
	if total > 0 {
		d.Percent = round1(100 * used / total)
	}
	return d
}

func usage(ctx context.Context) Usage {
	m := meminfo()
	cache := m["Cached"] + m["Buffers"] + m["SReclaimable"]
	return Usage{
		CPUPercent: cpuPercent(ctx),
		Load:       loadavg(),
		MemTotalMB: m["MemTotal"],
		MemUsedMB:  m["MemTotal"] - m["MemAvailable"],
		MemCacheMB: cache,
		SwapTotal:  m["SwapTotal"],
		SwapUsed:   m["SwapTotal"] - m["SwapFree"],
		DiskRoot:   disk("/"),
		DiskHome:   disk("/home"),
	}
}

func addresses() []NetAddr {
	out := []NetAddr{}
	ifs, _ := net.Interfaces()
	for _, i := range ifs {
		if i.Flags&net.FlagLoopback != 0 || i.Flags&net.FlagUp == 0 {
			continue
		}
		addrs, _ := i.Addrs()
		for _, a := range addrs {
			ipn, ok := a.(*net.IPNet)
			if !ok || ipn.IP.IsLinkLocalUnicast() {
				continue
			}
			fam := 6
			if ipn.IP.To4() != nil {
				fam = 4
			}
			out = append(out, NetAddr{Iface: i.Name, Address: ipn.String(), Family: fam})
		}
	}
	return out
}

// primaryIP varsayılan rotanın kaynak adresi (paket göndermez).
func primaryIP() string {
	c, err := net.Dial("udp", "1.1.1.1:53")
	if err != nil {
		return ""
	}
	defer c.Close()
	return c.LocalAddr().(*net.UDPAddr).IP.String()
}

func virtualization(ctx context.Context) string {
	r, err := execx.Run(ctx, 3*time.Second, "/usr/bin/systemd-detect-virt")
	v := strings.TrimSpace(r.Stdout)
	if err != nil || v == "" {
		return "bilinmiyor"
	}
	return v // "none" = fiziksel
}

func timezone() string {
	if p, err := filepath.EvalSymlinks("/etc/localtime"); err == nil {
		if i := strings.Index(p, "zoneinfo/"); i >= 0 {
			return p[i+len("zoneinfo/"):]
		}
	}
	return "UTC"
}

func round1(f float64) float64 { return float64(int64(f*10+0.5)) / 10 }
