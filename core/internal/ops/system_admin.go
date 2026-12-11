package ops

// "Sunucu işlemleri" menüsü (karar #49): güç yönetimi, saat/NTP, sunucu adı.

import (
	"bufio"
	"context"
	"encoding/json"
	"math"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

var (
	shutdownSchedFile = "/run/systemd/shutdown/scheduled"
	chronyConf        = "/etc/chrony.conf"
	chronySourcesDir  = "/etc/nonepanel/chrony"
)

const maxPowerDelayMin = 31 * 24 * 60 // en fazla 31 gün ileri

func init() {
	register(Op{Name: "system.power.status", ReadOnly: true, Run: powerStatus})
	register(Op{Name: "system.power", Run: powerAction})
	register(Op{Name: "system.time", ReadOnly: true, Run: timeInfo})
	register(Op{Name: "system.time.set", Run: timeSet})
	register(Op{Name: "system.hostname.set", Run: hostnameSet})
}

// ------------------------------------------------------------------ güç

type PowerStatus struct {
	Scheduled      bool   `json:"scheduled"`
	Mode           string `json:"mode,omitempty"` // reboot | poweroff
	At             string `json:"at,omitempty"`   // RFC3339
	InSec          int64  `json:"in_sec,omitempty"`
	Message        string `json:"message,omitempty"`
	UpdatesRunning bool   `json:"updates_running"`
	BootedAt       string `json:"booted_at"`
}

func readPowerStatus(ctx context.Context) PowerStatus {
	st := PowerStatus{}
	if f, err := os.Open(shutdownSchedFile); err == nil {
		sc := bufio.NewScanner(f)
		for sc.Scan() {
			k, v, _ := strings.Cut(sc.Text(), "=")
			switch k {
			case "USEC":
				if us, err := strconv.ParseInt(v, 10, 64); err == nil {
					t := time.UnixMicro(us)
					st.At, st.InSec = t.Format(time.RFC3339), int64(time.Until(t).Seconds())
				}
			case "MODE":
				st.Mode = map[string]string{"reboot": "reboot", "poweroff": "poweroff", "halt": "poweroff"}[v]
			case "WALL_MESSAGE":
				st.Message = unescapeSystemd(v)
			}
		}
		f.Close()
		st.Scheduled = st.Mode != "" && st.At != ""
	}
	st.UpdatesRunning = updatesRunning(ctx)
	if b, err := os.ReadFile("/proc/uptime"); err == nil {
		if up, err := strconv.ParseFloat(strings.Fields(string(b))[0], 64); err == nil {
			st.BootedAt = time.Now().Add(-time.Duration(up * float64(time.Second))).Truncate(time.Second).Format(time.RFC3339)
		}
	}
	return st
}

// unescapeSystemd \x20 biçimindeki kaçışları çözer
func unescapeSystemd(s string) string {
	var b strings.Builder
	for i := 0; i < len(s); i++ {
		if s[i] == '\\' && i+3 < len(s) && s[i+1] == 'x' {
			if n, err := strconv.ParseUint(s[i+2:i+4], 16, 8); err == nil {
				b.WriteByte(byte(n))
				i += 3
				continue
			}
		}
		b.WriteByte(s[i])
	}
	return b.String()
}

func updatesRunning(ctx context.Context) bool {
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/systemctl", "list-units", "--plain", "--no-legend", "--state=active,activating", "nonepanel-update-*")
	return err == nil && strings.TrimSpace(r.Stdout) != ""
}

func powerStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	return readPowerStatus(ctx), nil
}

type powerParams struct {
	Action   string `json:"action"`    // reboot | poweroff | cancel
	DelayMin *int   `json:"delay_min"` // 0 = hemen
	At       string `json:"at"`        // RFC3339; delay_min yerine
	Message  string `json:"message"`
	Force    bool   `json:"force"` // güncelleme sürerken de yap
}

var reWall = regexp.MustCompile(`^[\p{L}\p{N} .,:!?()-]{0,120}$`)

func powerAction(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p powerParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Action == "cancel" {
		cur := readPowerStatus(ctx)
		if !cur.Scheduled {
			return map[string]any{"cancelled": false, "status": cur}, nil
		}
		if err := run(ctx, "/usr/sbin/shutdown", "-c", "NonePanel: planlı işlem iptal edildi"); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		return map[string]any{"cancelled": true, "status": readPowerStatus(ctx)}, nil
	}
	flag := map[string]string{"reboot": "-r", "poweroff": "-P"}[p.Action]
	if flag == "" {
		return nil, Errf("invalid_params", "action reboot, poweroff ya da cancel olmalı")
	}
	if !reWall.MatchString(p.Message) {
		return nil, Errf("invalid_params", "mesaj en fazla 120 karakter; harf, rakam, boşluk ve . , : ! ? ( ) - kullanılabilir")
	}

	var minutes int
	switch {
	case p.At != "" && p.DelayMin != nil:
		return nil, Errf("invalid_params", "at ve delay_min birlikte verilemez")
	case p.At != "":
		t, err := time.Parse(time.RFC3339, p.At)
		if err != nil {
			return nil, Errf("invalid_params", "at RFC3339 olmalı: %v", err)
		}
		minutes = int(math.Ceil(time.Until(t).Minutes()))
		if minutes < 1 {
			return nil, Errf("invalid_params", "zaman geçmişte ya da 1 dakikadan yakın")
		}
	case p.DelayMin != nil:
		minutes = *p.DelayMin
	default:
		return nil, Errf("invalid_params", "delay_min ya da at gerekli")
	}
	if minutes < 0 || minutes > maxPowerDelayMin {
		return nil, Errf("invalid_params", "gecikme 0 ile %d dakika arasında olmalı", maxPowerDelayMin)
	}
	if !p.Force && updatesRunning(ctx) {
		return nil, Errf("updates_running", "işletim sistemi güncellemesi sürüyor; bitmesini bekle ya da force ile zorla")
	}

	msg := p.Message
	if msg == "" {
		msg = map[string]string{"reboot": "NonePanel: planlı yeniden başlatma", "poweroff": "NonePanel: planlı kapatma"}[p.Action]
	}
	if minutes == 0 {
		// Yanıt panele ulaşsın diye birkaç saniye sonraya kurulur
		_ = run(ctx, "/usr/sbin/shutdown", "-c")
		verb := map[string]string{"reboot": "reboot", "poweroff": "poweroff"}[p.Action]
		if err := run(ctx, "/usr/bin/systemd-run", "--unit=nonepanel-power-"+strconv.FormatInt(time.Now().Unix(), 10),
			"--on-active=5", "--timer-property=AccuracySec=1s", "/usr/bin/systemctl", verb); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		return map[string]any{"action": p.Action, "in_sec": 5}, nil
	}
	if err := run(ctx, "/usr/sbin/shutdown", flag, "+"+strconv.Itoa(minutes), msg); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"action": p.Action, "status": readPowerStatus(ctx)}, nil
}

// ------------------------------------------------------------------ saat / NTP

type TimeSource struct {
	Name    string `json:"name"`
	State   string `json:"state"` // selected | candidate | unreachable | other
	Stratum int    `json:"stratum"`
	Offset  string `json:"offset"`
	Reach   int    `json:"reach"`
}

type TimeInfo struct {
	Timezone      string       `json:"timezone"`
	Now           string       `json:"now"`
	NTP           bool         `json:"ntp"`
	Synchronized  bool         `json:"synchronized"`
	Reference     string       `json:"reference"`
	Stratum       int          `json:"stratum"`
	OffsetSec     float64      `json:"offset_sec"` // + = sistem saati ileride
	Sources       []TimeSource `json:"sources"`
	CustomServers []string     `json:"custom_servers"` // boş = dağıtımın varsayılan havuzu
	Zones         []string     `json:"zones,omitempty"`
}

func timeInfo(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Zones bool `json:"zones"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	ti := TimeInfo{Now: time.Now().Format(time.RFC3339), Sources: []TimeSource{}, CustomServers: customNTPServers()}
	if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/timedatectl", "show"); err == nil {
		for _, line := range strings.Split(r.Stdout, "\n") {
			k, v, _ := strings.Cut(line, "=")
			switch k {
			case "Timezone":
				ti.Timezone = v
			case "NTP":
				ti.NTP = v == "yes"
			case "NTPSynchronized":
				ti.Synchronized = v == "yes"
			}
		}
	}
	if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/chronyc", "-n", "tracking"); err == nil {
		for _, line := range strings.Split(r.Stdout, "\n") {
			k, v, ok := strings.Cut(line, ":")
			if !ok {
				continue
			}
			k, v = strings.TrimSpace(k), strings.TrimSpace(v)
			switch k {
			case "Reference ID":
				if i := strings.Index(v, "("); i >= 0 {
					ti.Reference = strings.Trim(v[i:], "()")
				}
			case "Stratum":
				ti.Stratum, _ = strconv.Atoi(v)
			case "System time": // "0.000043104 seconds fast of NTP time"
				f := strings.Fields(v)
				if len(f) >= 3 {
					sec, _ := strconv.ParseFloat(f[0], 64)
					if f[2] == "slow" {
						sec = -sec
					}
					ti.OffsetSec = sec
				}
			}
		}
	}
	if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/chronyc", "-n", "sources"); err == nil {
		for _, line := range strings.Split(r.Stdout, "\n") {
			f := strings.Fields(line)
			if len(f) < 7 || len(f[0]) != 2 || !strings.ContainsAny(f[0][:1], "^=#") {
				continue
			}
			st := map[byte]string{'*': "selected", '+': "candidate", '-': "candidate", '?': "unreachable", 'x': "unreachable", '~': "unreachable"}[f[0][1]]
			if st == "" {
				st = "other"
			}
			stratum, _ := strconv.Atoi(f[2])
			reach, _ := strconv.ParseInt(f[4], 8, 32)
			off := f[6]
			if i := strings.Index(off, "["); i > 0 {
				off = off[:i]
			}
			ti.Sources = append(ti.Sources, TimeSource{Name: f[1], State: st, Stratum: stratum, Reach: int(reach), Offset: off})
		}
	}
	if p.Zones {
		if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/timedatectl", "list-timezones"); err == nil {
			ti.Zones = strings.Fields(r.Stdout)
		}
	}
	return ti, nil
}

func customNTPServers() []string {
	out := []string{}
	b, err := os.ReadFile(filepath.Join(chronySourcesDir, "nonepanel.sources"))
	if err != nil {
		return out
	}
	for _, line := range strings.Split(string(b), "\n") {
		if f := strings.Fields(line); len(f) >= 2 && (f[0] == "server" || f[0] == "pool") {
			out = append(out, f[1])
		}
	}
	return out
}

var reNTPHost = regexp.MustCompile(`^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.)*[a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?$|^[0-9a-f:.]{2,45}$`)

type timeSetParams struct {
	Timezone   string    `json:"timezone"`
	NTPServers *[]string `json:"ntp_servers"` // nil: değiştirme, []: varsayılan havuza dön
	SyncNow    bool      `json:"sync_now"`
}

func timeSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p timeSetParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Timezone == "" && p.NTPServers == nil && !p.SyncNow {
		return nil, Errf("invalid_params", "değiştirilecek bir şey yok")
	}
	var changed []string

	if p.Timezone != "" {
		r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/timedatectl", "list-timezones")
		if err != nil {
			return nil, Errf("failed", "%v", err)
		}
		zones := strings.Fields(r.Stdout)
		i := sort.SearchStrings(zones, p.Timezone)
		if !sort.StringsAreSorted(zones) {
			i = -1
			for j, z := range zones {
				if z == p.Timezone {
					i = j
				}
			}
		}
		if i < 0 || i >= len(zones) || zones[i] != p.Timezone {
			return nil, Errf("invalid_params", "bilinmeyen saat dilimi: %q", p.Timezone)
		}
		if err := run(ctx, "/usr/bin/timedatectl", "set-timezone", p.Timezone); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		changed = append(changed, "timezone")
	}

	if p.NTPServers != nil {
		servers := *p.NTPServers
		if len(servers) > 8 {
			return nil, Errf("invalid_params", "en fazla 8 NTP sunucusu")
		}
		seen := map[string]bool{}
		for i, s := range servers {
			s = strings.ToLower(strings.TrimSpace(s))
			if !reNTPHost.MatchString(s) || len(s) > 253 || seen[s] {
				return nil, Errf("invalid_params", "geçersiz ya da tekrarlanan NTP sunucusu: %q", s)
			}
			seen[s] = true
			servers[i] = s
		}
		if err := applyNTPServers(ctx, servers); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		changed = append(changed, "ntp_servers")
	}

	if p.SyncNow {
		// makestep: sapma büyükse saati hemen düzeltir (normalde yavaşça kaydırılır)
		if err := run(ctx, "/usr/bin/chronyc", "makestep"); err != nil {
			return nil, Errf("failed", "%v", err)
		}
		changed = append(changed, "sync")
	}
	return map[string]any{"changed": changed}, nil
}

// applyNTPServers özel sunucu listesini uygular. Liste boşsa dağıtımın varsayılan havuzuna döner.
// chrony.conf'taki pool/server satırları silinmez, "#nonepanel# " önekiyle yorum yapılır (geri alınabilir).
func applyNTPServers(ctx context.Context, servers []string) error {
	orig, err := os.ReadFile(chronyConf)
	if err != nil {
		return err
	}
	srcFile := filepath.Join(chronySourcesDir, "nonepanel.sources")
	oldSrc, _ := os.ReadFile(srcFile)
	const mark = "#nonepanel# "
	sourcedirLine := "sourcedir " + chronySourcesDir

	var out []string
	hasSourcedir := false
	for _, line := range strings.Split(strings.TrimRight(string(orig), "\n"), "\n") {
		t := strings.TrimSpace(line)
		switch {
		case t == sourcedirLine:
			hasSourcedir = true
			out = append(out, line)
		case len(servers) > 0 && (strings.HasPrefix(t, "pool ") || strings.HasPrefix(t, "server ")):
			out = append(out, mark+line)
		case len(servers) == 0 && strings.HasPrefix(line, mark):
			out = append(out, strings.TrimPrefix(line, mark))
		default:
			out = append(out, line)
		}
	}
	if !hasSourcedir {
		out = append(out, "# NonePanel: panelden girilen NTP sunucuları", sourcedirLine)
	}
	var src strings.Builder
	src.WriteString("# NonePanel tarafından üretildi\n")
	for _, s := range servers {
		src.WriteString("server " + s + " iburst\n")
	}
	if err := os.MkdirAll(chronySourcesDir, 0o755); err != nil {
		return err
	}
	// chronyd kaynakları ayrıcalığını bıraktıktan sonra (chrony kullanıcısı) okur; NoneCore'un umask'ı dar
	_ = os.Chmod(chronySourcesDir, 0o755)
	if err := writeFileAtomic(srcFile, []byte(src.String()), 0o644); err != nil {
		return err
	}
	if err := writeFileAtomic(chronyConf, []byte(strings.Join(out, "\n")+"\n"), 0o644); err != nil {
		return err
	}
	_ = run(ctx, "/usr/sbin/restorecon", chronyConf, srcFile)
	// sourcedir satırı yeni eklendiyse ya da pool değiştiyse yeniden başlatmak gerekir
	if err := systemctl(ctx, "restart", "chronyd"); err != nil {
		_ = writeFileAtomic(chronyConf, orig, 0o644)
		_ = writeFileAtomic(srcFile, oldSrc, 0o644)
		_ = systemctl(ctx, "restart", "chronyd")
		return errf("chronyd yeni ayarla başlamadı, eski ayara dönüldü: %w", err)
	}
	return nil
}

// ------------------------------------------------------------------ sunucu adı

func hostnameSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Hostname string `json:"hostname"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	h := strings.ToLower(strings.TrimSpace(p.Hostname))
	if err := validate.Domain(h); err != nil || len(strings.Split(h, ".")) < 3 {
		return nil, Errf("invalid_params", "tam nitelikli bir sunucu adı gir (ör. sunucu1.ornek.com)")
	}
	old := SystemHostname(ctx)
	if h == old {
		return map[string]any{"hostname": h, "changed": false}, nil
	}
	if err := run(ctx, "/usr/bin/hostnamectl", "set-hostname", h); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"hostname": h, "previous": old, "changed": true}, nil
}

// SystemHostname gerçek sunucu adını hostnamed'den (D-Bus) okur. NoneCore ProtectHostname=yes ile
// kendi UTS ad alanında çalışır; os.Hostname() orada açılıştaki adı gösterir, sonraki değişiklikleri görmez.
func SystemHostname(ctx context.Context) string {
	if r, err := execx.Run(ctx, 5*time.Second, "/usr/bin/hostnamectl", "hostname"); err == nil && r.ExitCode == 0 {
		if h := strings.TrimSpace(r.Stdout); h != "" {
			return h
		}
	}
	h, _ := os.Hostname()
	return h
}
