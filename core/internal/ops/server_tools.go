package ops

// Sunucu araçları (0.1.4): süreç listesi ve sonlandırma, dinlenen portlar ve sahibi olan süreç, donanım bilgisi.
// Süreç sonlandırmada kendini, çekirdek iş parçacıklarını ve sunucunun ayakta kalması için gereken
// temel süreçleri reddeder; PID yeniden kullanımına karşı adı da doğrular.

import (
	"context"
	"encoding/json"
	"net"
	"os"
	"path/filepath"
	"sort"
	"strconv"
	"strings"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

func init() {
	register(Op{Name: "proc.list", ReadOnly: true, Run: procList})
	register(Op{Name: "proc.kill", Run: procKill})
	register(Op{Name: "net.ports", ReadOnly: true, Run: netPorts})
	register(Op{Name: "system.hardware", ReadOnly: true, Run: systemHardware})
}

// korunan süreç adları: bunlar durursa sunucu ya da panel erişimi gider; servisler sayfasından yönetilmeli
var procProtected = map[string]bool{
	"systemd": true, "nonecore": true, "dbus-broker": true, "dbus-broker-lau": true, "systemd-journal": true,
	"systemd-logind": true, "systemd-udevd": true, "systemd-resolve": true, "firewalld": true, "auditd": true,
	"NetworkManager": true, "chronyd": true, "agetty": true, "polkitd": true,
}

func procIsProtected(pid, ppid int, user, comm string) (bool, string) {
	switch {
	case pid <= 2 || ppid == 2:
		return true, "çekirdek süreci"
	case pid == os.Getpid():
		return true, "NoneCore"
	case procProtected[comm]:
		return true, "sistemin temel süreci; Servisler sayfasından yönet"
	case comm == "sshd" && ppid == 1:
		return true, "SSH dinleyicisi; Servisler sayfasından yönet"
	case user == "nonepanel":
		return true, "panelin kendi süreci"
	}
	return false, ""
}

type procItem struct {
	PID       int     `json:"pid"`
	PPID      int     `json:"ppid"`
	User      string  `json:"user"`
	CPU       float64 `json:"cpu"`
	Mem       float64 `json:"mem"`
	RSSMB     float64 `json:"rss_mb"`
	Elapsed   int64   `json:"elapsed"`
	State     string  `json:"state"`
	Comm      string  `json:"comm"`
	Cmd       string  `json:"cmd"`
	Protected bool    `json:"protected"`
	Why       string  `json:"why,omitempty"`
}

func procList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Sort string `json:"sort"` // cpu | mem
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	key := "-pcpu"
	if p.Sort == "mem" {
		key = "-rss"
	}
	r, err := execx.Run(ctx, 20*time.Second, "/usr/bin/ps", "-eww", "-o", "pid=,ppid=,user:32=,pcpu=,pmem=,rss=,etimes=,stat=,comm=,args=", "--sort="+key)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	rows, total, threads := []procItem{}, 0, 0
	for _, l := range strings.Split(r.Stdout, "\n") {
		f := strings.Fields(l)
		if len(f) < 9 {
			continue
		}
		total++
		pid, _ := strconv.Atoi(f[0])
		ppid, _ := strconv.Atoi(f[1])
		if pid == 2 || ppid == 2 {
			threads++
			continue // çekirdek iş parçacıkları listeye girmez
		}
		if len(rows) >= 400 {
			continue
		}
		cpu, _ := strconv.ParseFloat(f[3], 64)
		mem, _ := strconv.ParseFloat(f[4], 64)
		rss, _ := strconv.ParseFloat(f[5], 64)
		et, _ := strconv.ParseInt(f[6], 10, 64)
		cmd := strings.Join(f[9:], " ")
		if cmd == "" {
			cmd = f[8]
		}
		if len(cmd) > 300 {
			cmd = cmd[:300] + "…"
		}
		prot, why := procIsProtected(pid, ppid, f[2], f[8])
		rows = append(rows, procItem{PID: pid, PPID: ppid, User: f[2], CPU: cpu, Mem: mem, RSSMB: round1(rss / 1024), Elapsed: et,
			State: f[7], Comm: f[8], Cmd: cmd, Protected: prot, Why: T(ctx, why)})
	}
	return map[string]any{"processes": rows, "total": total, "kernel_threads": threads}, nil
}

func procKill(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		PID    int    `json:"pid"`
		Comm   string `json:"comm"`
		Signal string `json:"signal"` // TERM | KILL
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	sig := syscall.SIGTERM
	switch p.Signal {
	case "", "TERM":
	case "KILL":
		sig = syscall.SIGKILL
	default:
		return nil, Errf("invalid_params", "sinyal TERM ya da KILL olmalı")
	}
	if p.PID <= 0 {
		return nil, Errf("invalid_params", "geçersiz süreç numarası")
	}
	comm := strings.TrimSpace(readFile("/proc/" + strconv.Itoa(p.PID) + "/comm"))
	if comm == "" {
		return nil, Errf("not_found", "süreç artık yok")
	}
	if comm != p.Comm {
		return nil, Errf("conflict", "bu numaradaki süreç değişmiş (şimdi %s); listeyi yenile", comm)
	}
	ppid, user := 0, ""
	for _, l := range strings.Split(readFile("/proc/"+strconv.Itoa(p.PID)+"/status"), "\n") {
		if v, ok := strings.CutPrefix(l, "PPid:"); ok {
			ppid, _ = strconv.Atoi(strings.TrimSpace(v))
		}
		if v, ok := strings.CutPrefix(l, "Uid:"); ok {
			if f := strings.Fields(v); len(f) > 0 {
				user = uidName(f[0])
			}
		}
	}
	if prot, why := procIsProtected(p.PID, ppid, user, comm); prot {
		return nil, Errf("forbidden", "bu süreç sonlandırılamaz: %s", T(ctx, why))
	}
	if err := syscall.Kill(p.PID, sig); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	// TERM sonrası kısa süre bekle: kapandı mı?
	gone := false
	for i := 0; i < 10; i++ {
		if _, err := os.Stat("/proc/" + strconv.Itoa(p.PID)); err != nil {
			gone = true
			break
		}
		time.Sleep(200 * time.Millisecond)
	}
	return map[string]any{"pid": p.PID, "signal": p.Signal, "gone": gone}, nil
}

func uidName(uid string) string {
	for _, l := range strings.Split(readFile("/etc/passwd"), "\n") {
		f := strings.Split(l, ":")
		if len(f) > 2 && f[2] == uid {
			return f[0]
		}
	}
	return uid
}

// ---------------------------------------------------------------- portlar

type portRow struct {
	Proto     string `json:"proto"`
	Addr      string `json:"addr"`
	Port      int    `json:"port"`
	LocalOnly bool   `json:"local_only"`
	PID       int    `json:"pid,omitempty"`
	Process   string `json:"process,omitempty"`
	User      string `json:"user,omitempty"`
}

func netPorts(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	// soket inode → süreç
	owner := map[string]int{}
	ents, _ := os.ReadDir("/proc")
	for _, e := range ents {
		pid, err := strconv.Atoi(e.Name())
		if err != nil {
			continue
		}
		fds, _ := os.ReadDir("/proc/" + e.Name() + "/fd")
		for _, fd := range fds {
			t, err := os.Readlink(filepath.Join("/proc", e.Name(), "fd", fd.Name()))
			if err == nil && strings.HasPrefix(t, "socket:[") {
				owner[strings.TrimSuffix(strings.TrimPrefix(t, "socket:["), "]")] = pid
			}
		}
	}
	rows := []portRow{}
	seen := map[string]bool{}
	for _, src := range []struct{ file, proto, state string }{
		{"/proc/net/tcp", "tcp", "0A"}, {"/proc/net/tcp6", "tcp", "0A"}, {"/proc/net/udp", "udp", "07"}, {"/proc/net/udp6", "udp", "07"},
	} {
		for _, line := range strings.Split(readFile(src.file), "\n")[1:] {
			f := strings.Fields(line)
			if len(f) < 10 || f[3] != src.state {
				continue
			}
			addrHex, portHex, ok := strings.Cut(f[1], ":")
			if !ok {
				continue
			}
			port64, _ := strconv.ParseUint(portHex, 16, 32)
			addr := hexIP(addrHex)
			k := src.proto + "|" + addr + "|" + portHex
			if seen[k] {
				continue
			}
			seen[k] = true
			row := portRow{Proto: src.proto, Addr: addr, Port: int(port64), LocalOnly: isLoopbackHex(addrHex)}
			if pid, ok := owner[f[9]]; ok {
				row.PID = pid
				row.Process = strings.TrimSpace(readFile("/proc/" + strconv.Itoa(pid) + "/comm"))
				for _, l := range strings.Split(readFile("/proc/"+strconv.Itoa(pid)+"/status"), "\n") {
					if v, ok := strings.CutPrefix(l, "Uid:"); ok {
						if ff := strings.Fields(v); len(ff) > 0 {
							row.User = uidName(ff[0])
						}
					}
				}
			}
			rows = append(rows, row)
		}
	}
	sort.Slice(rows, func(i, j int) bool {
		if rows[i].Port != rows[j].Port {
			return rows[i].Port < rows[j].Port
		}
		return rows[i].Proto < rows[j].Proto
	})
	return map[string]any{"ports": rows, "firewall": firewall(ctx)}, nil
}

func hexIP(h string) string {
	b := make([]byte, len(h)/2)
	for i := range b {
		v, _ := strconv.ParseUint(h[i*2:i*2+2], 16, 8)
		b[i] = byte(v)
	}
	if len(b) == 4 {
		return strconv.Itoa(int(b[3])) + "." + strconv.Itoa(int(b[2])) + "." + strconv.Itoa(int(b[1])) + "." + strconv.Itoa(int(b[0]))
	}
	if len(b) == 16 {
		ip := make([]byte, 16)
		for i := 0; i < 4; i++ {
			for j := 0; j < 4; j++ {
				ip[i*4+j] = b[i*4+3-j]
			}
		}
		allZero := true
		for _, x := range ip {
			if x != 0 {
				allZero = false
			}
		}
		if allZero {
			return "::"
		}
		return net.IP(ip).String()
	}
	return h
}

// ---------------------------------------------------------------- donanım

func systemHardware(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	cpu := map[string]any{}
	phys, cores := map[string]bool{}, map[string]bool{}
	threads, curPhys := 0, ""
	for _, l := range strings.Split(readFile("/proc/cpuinfo"), "\n") {
		k, v, ok := strings.Cut(l, ":")
		if !ok {
			continue
		}
		k, v = strings.TrimSpace(k), strings.TrimSpace(v)
		switch k {
		case "processor":
			threads++
		case "model name":
			cpu["model"] = v
		case "physical id":
			phys[v], curPhys = true, v
		case "core id":
			cores[curPhys+"/"+v] = true
		case "cache size":
			cpu["cache"] = v
		case "cpu MHz":
			if f, err := strconv.ParseFloat(v, 64); err == nil {
				cpu["mhz"] = int(f)
			}
		case "flags":
			fl := map[string]bool{}
			for _, x := range strings.Fields(v) {
				fl[x] = true
			}
			feat := []string{}
			for _, x := range []string{"aes", "avx", "avx2", "avx512f", "sha_ni", "hypervisor"} {
				if fl[x] {
					feat = append(feat, x)
				}
			}
			cpu["features"] = feat
		}
	}
	cpu["threads"] = threads
	cpu["sockets"] = max(1, len(phys))
	cpu["cores"] = max(1, len(cores))
	if len(cores) == 0 {
		cpu["cores"] = threads
	}

	mem := map[string]int64{}
	for _, l := range strings.Split(readFile("/proc/meminfo"), "\n") {
		k, v, ok := strings.Cut(l, ":")
		if !ok {
			continue
		}
		f := strings.Fields(v)
		if len(f) == 0 {
			continue
		}
		n, _ := strconv.ParseInt(f[0], 10, 64)
		switch k {
		case "MemTotal":
			mem["total_mb"] = n / 1024
		case "SwapTotal":
			mem["swap_mb"] = n / 1024
		case "SwapFree":
			mem["swap_free_mb"] = n / 1024
		}
	}

	dmi := map[string]string{}
	for _, k := range []string{"sys_vendor", "product_name", "board_vendor", "board_name", "bios_vendor", "bios_version", "bios_date"} {
		dmi[k] = strings.TrimSpace(readFile("/sys/class/dmi/id/" + k))
	}

	disks := []map[string]any{}
	blk, _ := os.ReadDir("/sys/block")
	for _, b := range blk {
		n := b.Name()
		if strings.HasPrefix(n, "loop") || strings.HasPrefix(n, "ram") || strings.HasPrefix(n, "dm-") || strings.HasPrefix(n, "zram") || strings.HasPrefix(n, "sr") {
			continue
		}
		sec, _ := strconv.ParseInt(strings.TrimSpace(readFile("/sys/block/"+n+"/size")), 10, 64)
		if sec == 0 {
			continue
		}
		rot := strings.TrimSpace(readFile("/sys/block/"+n+"/queue/rotational")) == "1"
		kind := "SSD"
		if strings.HasPrefix(n, "nvme") {
			kind = "NVMe"
		} else if rot {
			kind = "HDD"
		}
		if strings.HasPrefix(n, "vd") || strings.HasPrefix(n, "xvd") {
			kind = "virtual"
		}
		disks = append(disks, map[string]any{"name": n, "size_gb": round1(float64(sec) * 512 / 1e9), "type": kind,
			"model": strings.TrimSpace(readFile("/sys/block/" + n + "/device/model")), "vendor": strings.TrimSpace(readFile("/sys/block/" + n + "/device/vendor"))})
	}

	nics := []map[string]any{}
	nets, _ := os.ReadDir("/sys/class/net")
	for _, d := range nets {
		n := d.Name()
		if n == "lo" {
			continue
		}
		if _, err := os.Stat("/sys/class/net/" + n + "/device"); err != nil {
			continue // köprü, sanal arayüz
		}
		spd, _ := strconv.Atoi(strings.TrimSpace(readFile("/sys/class/net/" + n + "/speed")))
		drv := ""
		if t, err := os.Readlink("/sys/class/net/" + n + "/device/driver"); err == nil {
			drv = filepath.Base(t)
		}
		nics = append(nics, map[string]any{"name": n, "mac": strings.TrimSpace(readFile("/sys/class/net/" + n + "/address")),
			"speed_mbps": max(0, spd), "state": strings.TrimSpace(readFile("/sys/class/net/" + n + "/operstate")), "driver": drv})
	}
	return map[string]any{"cpu": cpu, "memory": mem, "dmi": dmi, "disks": disks, "nics": nics}, nil
}
