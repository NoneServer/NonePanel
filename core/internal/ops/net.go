package ops

import (
	"context"
	"encoding/hex"
	"encoding/json"
	"net"
	"sort"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

type NetInfo struct {
	Iface     string       `json:"iface"`
	Addresses []NetAddr    `json:"addresses"`
	SpeedMbps int          `json:"speed_mbps"`
	RxMbps    float64      `json:"rx_mbps"`
	TxMbps    float64      `json:"tx_mbps"`
	RxTotalGB float64      `json:"rx_total_gb"`
	TxTotalGB float64      `json:"tx_total_gb"`
	Listening []ListenPort `json:"listening"`
	Firewall  Firewall     `json:"firewall"`
}

type ListenPort struct {
	Port      int  `json:"port"`
	LocalOnly bool `json:"local_only"`
}

type Firewall struct {
	Active   bool     `json:"active"`
	Zone     string   `json:"zone"`
	Services []string `json:"services"`
	Ports    []string `json:"ports"`
}

func init() {
	register(Op{Name: "net.info", ReadOnly: true, Run: netInfo})
}

func netDev() map[string][2]uint64 {
	out := map[string][2]uint64{}
	for _, line := range strings.Split(readFile("/proc/net/dev"), "\n") {
		name, rest, ok := strings.Cut(line, ":")
		if !ok {
			continue
		}
		f := strings.Fields(rest)
		if len(f) < 9 {
			continue
		}
		rx, _ := strconv.ParseUint(f[0], 10, 64)
		tx, _ := strconv.ParseUint(f[8], 10, 64)
		out[strings.TrimSpace(name)] = [2]uint64{rx, tx}
	}
	return out
}

func defaultIface() string {
	for _, line := range strings.Split(readFile("/proc/net/route"), "\n")[1:] {
		f := strings.Fields(line)
		if len(f) > 2 && f[1] == "00000000" {
			return f[0]
		}
	}
	return ""
}

func listening() []ListenPort {
	seen := map[int]bool{} // port → yalnızca yerel mi
	for _, file := range []string{"/proc/net/tcp", "/proc/net/tcp6"} {
		for _, line := range strings.Split(readFile(file), "\n")[1:] {
			f := strings.Fields(line)
			if len(f) < 4 || f[3] != "0A" { // LISTEN
				continue
			}
			addr, portHex, ok := strings.Cut(f[1], ":")
			if !ok {
				continue
			}
			port64, _ := strconv.ParseUint(portHex, 16, 32)
			port := int(port64)
			local := isLoopbackHex(addr)
			if prev, ok := seen[port]; ok {
				seen[port] = prev && local
			} else {
				seen[port] = local
			}
		}
	}
	out := make([]ListenPort, 0, len(seen))
	for p, l := range seen {
		out = append(out, ListenPort{Port: p, LocalOnly: l})
	}
	sort.Slice(out, func(i, j int) bool { return out[i].Port < out[j].Port })
	return out
}

// /proc/net/tcp adresleri ters bayt sıralı hex'tir.
func isLoopbackHex(h string) bool {
	b, err := hex.DecodeString(h)
	if err != nil {
		return false
	}
	if len(b) == 4 {
		return b[3] == 127
	}
	if len(b) == 16 {
		ip := make(net.IP, 16)
		for i := 0; i < 4; i++ {
			for j := 0; j < 4; j++ {
				ip[i*4+j] = b[i*4+3-j]
			}
		}
		return ip.IsLoopback() || (ip.To4() != nil && ip.To4()[0] == 127)
	}
	return false
}

func firewall(ctx context.Context) Firewall {
	fw := Firewall{}
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/firewall-cmd", "--state")
	if err != nil || strings.TrimSpace(r.Stdout) != "running" {
		return fw
	}
	fw.Active = true
	if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/firewall-cmd", "--get-default-zone"); err == nil {
		fw.Zone = strings.TrimSpace(r.Stdout)
	}
	if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/firewall-cmd", "--list-services"); err == nil {
		fw.Services = strings.Fields(r.Stdout)
	}
	if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/firewall-cmd", "--list-ports"); err == nil {
		fw.Ports = strings.Fields(r.Stdout)
	}
	return fw
}

func netInfo(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ifc := defaultIface()
	a := netDev()[ifc]
	select {
	case <-time.After(time.Second):
	case <-ctx.Done():
	}
	b := netDev()[ifc]
	info := NetInfo{
		Iface:     ifc,
		Addresses: []NetAddr{},
		RxMbps:    round1(float64(b[0]-a[0]) * 8 / 1e6),
		TxMbps:    round1(float64(b[1]-a[1]) * 8 / 1e6),
		RxTotalGB: round1(float64(b[0]) / (1 << 30)),
		TxTotalGB: round1(float64(b[1]) / (1 << 30)),
		Listening: listening(),
		Firewall:  firewall(ctx),
	}
	if s, err := strconv.Atoi(strings.TrimSpace(readFile("/sys/class/net/" + ifc + "/speed"))); err == nil && s > 0 {
		info.SpeedMbps = s
	}
	for _, ad := range addresses() {
		if ad.Iface == ifc {
			info.Addresses = append(info.Addresses, ad)
		}
	}
	return info, nil
}
