package ops

// Sistem günlükleri (journald), salt okunur. Birim filtresi beyaz listeyle sınırlıdır.

import (
	"context"
	"encoding/json"
	"regexp"
	"strconv"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

func init() {
	register(Op{Name: "system.logs", ReadOnly: true, Run: systemLogs})
}

type LogEntry struct {
	At       string `json:"at"`
	Unit     string `json:"unit"`
	Priority int    `json:"priority"`
	Message  string `json:"message"`
	PID      string `json:"pid,omitempty"`
	usec     int64
}

var reSince = regexp.MustCompile(`^([0-9]{1,3})(m|h|d)$`)

// logUnits filtrede seçilebilecek birimler: beyaz listedeki servisler + hesapların PHP-FPM'i + NonePanel birimleri
func logUnits() map[string]bool {
	u := map[string]bool{"nonepanel-nft.service": true}
	for _, s := range services() {
		u[s.Unit+".service"] = true
	}
	if states, err := allStates(); err == nil {
		for _, s := range states {
			u["nonepanel-fpm@"+s.Username+".service"] = true
		}
	}
	return u
}

func systemLogs(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Unit     string `json:"unit"`     // "" = tümü, "kernel" = çekirdek
		Priority int    `json:"priority"` // 0-7, bu ve daha önemlileri; varsayılan 6 (bilgi)
		Since    string `json:"since"`    // 15m, 1h, 24h, 7d
		Before   int64  `json:"before"`   // µs: daha eski kayıtlar (sayfalama)
		Grep     string `json:"grep"`
		Limit    int    `json:"limit"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Limit == 0 {
		p.Limit = 200
	}
	if p.Limit < 10 || p.Limit > 1000 {
		return nil, Errf("invalid_params", "limit 10–1000")
	}
	if p.Priority < 0 || p.Priority > 7 {
		return nil, Errf("invalid_params", "priority 0–7")
	}
	if p.Priority == 0 && !strings.Contains(string(raw), `"priority"`) {
		p.Priority = 6
	}
	if len(p.Grep) > 100 || strings.ContainsAny(p.Grep, "\n\r\x00") {
		return nil, Errf("invalid_params", "arama en fazla 100 karakter")
	}

	args := []string{"-o", "json", "--no-pager", "-q", "-r", "-n", strconv.Itoa(p.Limit), "-p", strconv.Itoa(p.Priority)}
	switch {
	case p.Unit == "":
	case p.Unit == "kernel":
		args = append(args, "-k")
	case logUnits()[p.Unit]:
		args = append(args, "-u", p.Unit)
	default:
		return nil, Errf("invalid_params", "bu birim seçilemez: %q", p.Unit)
	}
	if p.Since != "" {
		m := reSince.FindStringSubmatch(p.Since)
		if m == nil {
			return nil, Errf("invalid_params", "since 15m, 1h, 7d biçiminde olmalı")
		}
		n, _ := strconv.Atoi(m[1])
		d := map[string]time.Duration{"m": time.Minute, "h": time.Hour, "d": 24 * time.Hour}[m[2]] * time.Duration(n)
		args = append(args, "--since", time.Now().Add(-d).Format("2006-01-02 15:04:05"))
	}
	if p.Before > 0 {
		args = append(args, "--until", time.UnixMicro(p.Before-1).Format("2006-01-02 15:04:05.000000"))
	}
	if p.Grep != "" {
		// düz metin araması: regex özel karakterleri kaçırılır (ağır desenlerle zaman aşımı olmasın)
		args = append(args, "--case-sensitive=false", "-g", regexp.QuoteMeta(p.Grep))
	}

	r, err := execx.Run(ctx, 20*time.Second, "/usr/bin/journalctl", args...)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	out := []LogEntry{}
	for _, line := range strings.Split(r.Stdout, "\n") {
		if line == "" {
			continue
		}
		var m map[string]any
		if json.Unmarshal([]byte(line), &m) != nil {
			continue
		}
		e := LogEntry{Unit: str(m["_SYSTEMD_UNIT"]), PID: str(m["_PID"]), Message: msgText(m["MESSAGE"])}
		if id := str(m["SYSLOG_IDENTIFIER"]); e.Unit == "" || e.Unit == "init.scope" || strings.HasPrefix(e.Unit, "session-") {
			if u := str(m["UNIT"]); u != "" {
				e.Unit = u
			} else if id != "" {
				e.Unit = id
			}
		}
		e.Priority, _ = strconv.Atoi(str(m["PRIORITY"]))
		if us, err := strconv.ParseInt(str(m["__REALTIME_TIMESTAMP"]), 10, 64); err == nil {
			e.usec = us
			e.At = time.UnixMicro(us).Format(time.RFC3339)
		}
		if len(e.Message) > 2000 {
			e.Message = e.Message[:2000] + "…"
		}
		out = append(out, e)
	}
	var oldest int64
	if len(out) > 0 {
		oldest = out[len(out)-1].usec
	}
	return map[string]any{"entries": out, "oldest": oldest, "more": len(out) == p.Limit}, nil
}

func str(v any) string {
	s, _ := v.(string)
	return s
}

// msgText: journald ikili mesajları bayt dizisi olarak verir
func msgText(v any) string {
	switch t := v.(type) {
	case string:
		return t
	case []any:
		b := make([]byte, 0, len(t))
		for _, x := range t {
			if f, ok := x.(float64); ok {
				b = append(b, byte(f))
			}
		}
		return strings.ToValidUTF8(string(b), "�")
	}
	return ""
}
