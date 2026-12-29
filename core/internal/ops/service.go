package ops

import (
	"context"
	"encoding/json"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

// svcDef beyaz listedeki bir servis. Listede olmayan servis yönetilemez.
type svcDef struct {
	Unit  string
	Title string
	Group string // web | php | db | ftp | dns | mail | sys
	Kind  string // normal | locked (yalnızca restart) | critical (stop ek onay ister) | account (hesabın Apache'si: yalnızca restart, hesap etkin ve Apache modu açıkken)
}

var staticServices = []svcDef{
	{"nonecore", "NoneCore", "sys", "locked"},
	{"nginx", "Web sunucusu", "web", "normal"},
	{"mariadb", "MySQL / MariaDB", "db", "normal"},
	{"postgresql", "PostgreSQL", "db", "normal"},
	{"pdns", "DNS sunucusu", "dns", "normal"},
	{"pure-ftpd", "FTP sunucusu", "ftp", "normal"},
	{"postfix", "SMTP (Postfix)", "mail", "normal"},
	{"dovecot", "IMAP/POP3 (Dovecot)", "mail", "normal"},
	{"rspamd", "Spam filtresi", "mail", "normal"},
	{"valkey", "Spam filtresi önbelleği (Valkey)", "mail", "normal"},
	{"sshd", "SSH sunucusu", "sys", "critical"},
	{"crond", "Cron", "sys", "normal"},
	{"firewalld", "Güvenlik duvarı", "sys", "normal"},
	{"chronyd", "Saat senkronizasyonu", "sys", "normal"},
}

var rePhpUnit = regexp.MustCompile(`^php([5-9])([0-9])-php-fpm$`)

// services kurulu PHP-FPM sürümlerini ve Apache modu açık hesapların Apache süreçlerini de ekleyerek beyaz listeyi
// döndürür. Dağıtımın httpd.service'i listede YOK: hiç kullanılmaz (80'i nginx tutar, başlatılırsa açılamaz); her
// hesabın Apache'si kendi nonepanel-httpd@<hesap> biriminde çalışır (karar #109).
func services() []svcDef {
	out := append([]svcDef{}, staticServices...)
	if apacheInstalled() {
		if states, err := allStates(); err == nil {
			sort.Slice(states, func(i, j int) bool { return states[i].Username < states[j].Username })
			for _, s := range states {
				if s.usesApache() {
					out = append(out, svcDef{strings.TrimSuffix(apacheUnit(s.Username), ".service"), "Apache · " + s.Username, "web", "account"})
				}
			}
		}
	}
	units, _ := filepath.Glob("/usr/lib/systemd/system/php*-php-fpm.service")
	sort.Strings(units)
	for i := len(units) - 1; i >= 0; i-- {
		u := strings.TrimSuffix(filepath.Base(units[i]), ".service")
		if m := rePhpUnit.FindStringSubmatch(u); m != nil {
			out = append(out, svcDef{u, "PHP " + m[1] + "." + m[2] + " FPM", "php", "normal"})
		}
	}
	return out
}

func findService(unit string) (svcDef, bool) {
	for _, s := range services() {
		if s.Unit == unit {
			return s, true
		}
	}
	return svcDef{}, false
}

type ServiceState struct {
	Unit      string `json:"unit"`
	Title     string `json:"title"`
	Group     string `json:"group"`
	Kind      string `json:"kind"`
	Installed bool   `json:"installed"`
	Enabled   string `json:"enabled"`
	State     string `json:"state"` // active | inactive | failed | activating | deactivating
	Sub       string `json:"sub"`
	PID       int    `json:"pid"`
	MemoryMB  int64  `json:"memory_mb"`
	SinceSec  int64  `json:"since_sec"`
}

func init() {
	register(Op{Name: "service.list", ReadOnly: true, Run: serviceList})
	register(Op{Name: "service.action", Run: serviceAction})
}

func serviceList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	return queryServices(ctx, services())
}

func queryServices(ctx context.Context, defs []svcDef) ([]ServiceState, *Error) {
	args := []string{"show", "--no-pager", "-p", "Id,LoadState,ActiveState,SubState,MainPID,MemoryCurrent,ActiveEnterTimestampMonotonic,UnitFileState"}
	for _, d := range defs {
		args = append(args, d.Unit+".service")
	}
	r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemctl", args...)
	if err != nil {
		return nil, Errf("systemctl", "%v", err)
	}
	blocks := strings.Split(strings.TrimSpace(r.Stdout), "\n\n")
	monoNow := monotonicUsec()
	out := make([]ServiceState, 0, len(defs))
	for i, d := range defs {
		st := ServiceState{Unit: d.Unit, Title: d.Title, Group: d.Group, Kind: d.Kind}
		if i < len(blocks) {
			kv := map[string]string{}
			for _, line := range strings.Split(blocks[i], "\n") {
				if k, v, ok := strings.Cut(line, "="); ok {
					kv[k] = v
				}
			}
			st.Installed = kv["LoadState"] == "loaded"
			st.State = kv["ActiveState"]
			st.Sub = kv["SubState"]
			st.Enabled = kv["UnitFileState"]
			st.PID, _ = strconv.Atoi(kv["MainPID"])
			if m, err := strconv.ParseInt(kv["MemoryCurrent"], 10, 64); err == nil {
				st.MemoryMB = m / (1 << 20)
			}
			if t, err := strconv.ParseInt(kv["ActiveEnterTimestampMonotonic"], 10, 64); err == nil && t > 0 && st.State == "active" {
				st.SinceSec = (monoNow - t) / 1e6
			}
		}
		out = append(out, st)
	}
	return out, nil
}

type serviceActionParams struct {
	Unit   string `json:"unit"`
	Action string `json:"action"`
	// sshd durdurulurken panel kullanıcıdan 2FA aldıktan sonra true gönderir.
	AckRemoteAccessLoss bool `json:"ack_remote_access_loss"`
}

func serviceAction(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p serviceActionParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	def, ok := findService(p.Unit)
	if !ok {
		return nil, Errf("unknown_service", "servis beyaz listede değil: %q", p.Unit)
	}
	switch p.Action {
	case "start", "stop", "restart", "reload", "enable", "disable":
	default:
		return nil, Errf("invalid_params", "geçersiz eylem: %q", p.Action)
	}
	if (def.Kind == "locked" || def.Kind == "account") && p.Action != "restart" {
		return nil, Errf("forbidden", "%s yalnızca yeniden başlatılabilir", def.Title)
	}
	if def.Kind == "account" { // askıdaki hesabın Apache'si buradan uyandırılamaz
		s, e := loadState(strings.TrimPrefix(def.Unit, "nonepanel-httpd@"))
		if e != nil {
			return nil, e
		}
		if s.Status == "suspended" || !s.usesApache() {
			return nil, Errf("forbidden", "%s hesabı askıda ya da Apache modunda sitesi yok", s.Username)
		}
	}
	if def.Kind == "critical" && (p.Action == "stop" || p.Action == "disable") && !p.AckRemoteAccessLoss {
		return nil, Errf("confirmation_required", "%s durdurulursa uzaktan erişim kesilebilir; ek onay gerekli", def.Title)
	}
	cur, e := queryServices(ctx, []svcDef{def})
	if e != nil {
		return nil, e
	}
	if !cur[0].Installed {
		return nil, Errf("not_installed", "%s kurulu değil", def.Title)
	}

	// Panelin kendi isteğinin geçtiği servisler: nginx (panel onun arkasında), PHP-FPM (panelin havuzu) ve NoneCore.
	// systemctl'in bitmesini beklersek kilitlenir: nginx durdurulurken açık isteklerin bitmesini bekler, o isteklerden
	// biri de bu işlemin bitmesini bekleyen panel isteğidir (systemd zaman aşımı dolana kadar takılı kalırdı — kullanıcı
	// bildirdi). systemd'ye bırakılır, hemen dönülür; panel servisin durumunu birkaç saniye izleyip sonucu gösterir.
	if def.Unit == "nonecore" || def.Unit == "nginx" || rePhpUnit.MatchString(def.Unit) {
		if def.Unit == "nginx" && (p.Action == "restart" || p.Action == "reload" || p.Action == "start") {
			if r, err := execx.Run(ctx, 20*time.Second, "/usr/sbin/nginx", "-t"); err == nil && r.ExitCode != 0 {
				return nil, Errf("action_failed", "%s: yapılandırma hatalı, işlem yapılmadı: %s", def.Title, firstLine(r.Stderr))
			}
		}
		if _, err := execx.Run(ctx, 10*time.Second, "/usr/bin/systemctl", "--no-block", p.Action, def.Unit+".service"); err != nil {
			return nil, Errf("systemctl", "%v", err)
		}
		return map[string]any{"unit": def.Unit, "action": p.Action, "scheduled": true}, nil
	}

	r, err := execx.Run(ctx, 90*time.Second, "/usr/bin/systemctl", p.Action, def.Unit+".service")
	if err != nil {
		return nil, Errf("systemctl", "%v", err)
	}
	if r.ExitCode != 0 {
		msg := strings.TrimSpace(r.Stderr)
		if len(msg) > 300 {
			msg = msg[:300]
		}
		return nil, Errf("action_failed", "%s: %s", def.Title, msg)
	}
	after, e := queryServices(ctx, []svcDef{def})
	if e != nil {
		return nil, e
	}
	return after[0], nil
}

func monotonicUsec() int64 {
	b := readFile("/proc/uptime")
	f := strings.Fields(b)
	if len(f) == 0 {
		return 0
	}
	sec, _ := strconv.ParseFloat(f[0], 64)
	return int64(sec * 1e6)
}
