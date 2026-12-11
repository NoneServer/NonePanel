package ops

import (
	"bufio"
	"context"
	"encoding/json"
	"os"
	"runtime"
	"strconv"
	"strings"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

// Version derleme sırasında -ldflags ile ayarlanır.
var Version = "0.1.0-dev"

var watchedServices = []string{"sshd", "firewalld", "chronyd", "nginx", "mariadb", "nonecore"}

type SystemInfo struct {
	Hostname        string            `json:"hostname"`
	OS              string            `json:"os"`
	Kernel          string            `json:"kernel"`
	CPULevel        string            `json:"cpu_level"`
	PHPMode         string            `json:"php_mode"`
	NonecoreVersion string            `json:"nonecore_version"`
	Resources       Resources         `json:"resources"`
	Services        map[string]string `json:"services"`
	UptimeSeconds   int64             `json:"uptime_seconds"`
	Usage           Usage             `json:"usage"`
	Arch            string            `json:"arch"`
	Virtualization  string            `json:"virtualization"`
	Timezone        string            `json:"timezone"`
	ServerTime      string            `json:"server_time"`
	PrimaryIP       string            `json:"primary_ip"`
	Addresses       []NetAddr         `json:"addresses"`
}

type Resources struct {
	CPUCores       int   `json:"cpu_cores"`
	RAMMB          int64 `json:"ram_mb"`
	DiskHomeFreeGB int64 `json:"disk_home_free_gb"`
	DiskRootFreeGB int64 `json:"disk_root_free_gb"`
}

func init() {
	register(Op{Name: "system.info", ReadOnly: true, Run: systemInfo})
}

func systemInfo(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	host := SystemHostname(ctx)
	lvl := CPULevel()
	info := SystemInfo{
		Hostname:        host,
		OS:              osRelease("PRETTY_NAME"),
		Kernel:          strings.TrimSpace(readFile("/proc/sys/kernel/osrelease")),
		CPULevel:        lvl,
		PHPMode:         phpMode(lvl),
		NonecoreVersion: Version,
		Resources: Resources{
			CPUCores:       runtime.NumCPU(),
			RAMMB:          memTotalMB(),
			DiskHomeFreeGB: freeGB("/home"),
			DiskRootFreeGB: freeGB("/"),
		},
		Services:       map[string]string{},
		UptimeSeconds:  uptime(),
		Usage:          usage(ctx),
		Arch:           runtime.GOARCH,
		Virtualization: virtualization(ctx),
		Timezone:       timezone(),
		ServerTime:     time.Now().Format(time.RFC3339),
		PrimaryIP:      primaryIP(),
		Addresses:      addresses(),
	}
	if info.Arch == "amd64" {
		info.Arch = "x86_64"
	}
	for _, s := range watchedServices {
		r, err := execx.Run(ctx, 5*time.Second, "/usr/bin/systemctl", "is-active", s+".service")
		state := strings.TrimSpace(r.Stdout)
		if err != nil || state == "" {
			state = "unknown"
		}
		info.Services[s] = state
	}
	return info, nil
}

// CPULevel x86-64 mikro mimari seviyesini /proc/cpuinfo bayraklarından bulur.
func CPULevel() string {
	flags := map[string]bool{}
	f, err := os.Open("/proc/cpuinfo")
	if err != nil {
		return "unknown"
	}
	defer f.Close()
	sc := bufio.NewScanner(f)
	sc.Buffer(make([]byte, 64*1024), 1024*1024)
	for sc.Scan() {
		if line := sc.Text(); strings.HasPrefix(line, "flags") {
			if i := strings.IndexByte(line, ':'); i >= 0 {
				for _, fl := range strings.Fields(line[i+1:]) {
					flags[fl] = true
				}
			}
			break
		}
	}
	has := func(names ...string) bool {
		for _, n := range names {
			if !flags[n] {
				return false
			}
		}
		return true
	}
	switch {
	case has("avx512f", "avx512bw", "avx512cd", "avx512dq", "avx512vl"):
		return "v4"
	case has("avx2", "bmi1", "bmi2", "fma", "movbe"):
		return "v3"
	case has("sse4_2", "popcnt", "ssse3"):
		return "v2"
	default:
		return "v1"
	}
}

func phpMode(cpuLevel string) string {
	if cpuLevel == "v3" || cpuLevel == "v4" {
		return "full"
	}
	return "limited"
}

func osRelease(key string) string {
	for _, line := range strings.Split(readFile("/etc/os-release"), "\n") {
		if strings.HasPrefix(line, key+"=") {
			return strings.Trim(strings.TrimPrefix(line, key+"="), `"`)
		}
	}
	return ""
}

func readFile(p string) string {
	b, _ := os.ReadFile(p)
	return string(b)
}

func memTotalMB() int64 {
	for _, line := range strings.Split(readFile("/proc/meminfo"), "\n") {
		if f := strings.Fields(line); len(f) >= 2 && f[0] == "MemTotal:" {
			kb, _ := strconv.ParseInt(f[1], 10, 64)
			return kb / 1024
		}
	}
	return 0
}

func freeGB(path string) int64 {
	var st syscall.Statfs_t
	if syscall.Statfs(path, &st) != nil {
		return -1
	}
	return int64(st.Bavail) * int64(st.Bsize) / (1 << 30)
}

func uptime() int64 {
	var si syscall.Sysinfo_t
	if syscall.Sysinfo(&si) != nil {
		return 0
	}
	return int64(si.Uptime)
}
