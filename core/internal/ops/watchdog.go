package ops

// Bekçi: ana servisleri izler, çökeni kendiliğinden yeniden başlatır. Bilerek durdurulan servise
// (panelden ya da SSH'tan "systemctl stop": Result=success) dokunmaz; yalnızca çöken (failed ya da
// başarısız biten) servisi toparlar. Bir servis bir saatte 3 denemede ayağa kalkmazsa Bekçi o
// servisi bırakır ve olay kaydına "vazgeçti" yazar (panel bildirim gönderir); servis yeniden
// çalışınca izleme kendiliğinden sürer. Güncelleme, bileşen kurulumu gibi bir iş sürerken beklenir.

import (
	"context"
	"encoding/json"
	"os"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

var watchdogFile = "/var/lib/nonepanel/watchdog.json"

const (
	wdInterval  = time.Minute
	wdMaxTries  = 3
	wdWindow    = time.Hour
	wdKeepEvent = 60
)

type WDEvent struct {
	At     time.Time `json:"at"`
	Unit   string    `json:"unit"`
	Title  string    `json:"title"`
	Action string    `json:"action"` // restarted | failed | gave_up | recovered
	Detail string    `json:"detail,omitempty"`
}

type wdUnit struct {
	Tries  []time.Time `json:"tries,omitempty"`
	GaveUp bool        `json:"gave_up,omitempty"`
	Seen   int         `json:"seen,omitempty"` // art arda kaç denetimde çökmüş görüldü
}

type wdState struct {
	Disabled bool               `json:"disabled,omitempty"`
	Units    map[string]*wdUnit `json:"units"`
	Events   []WDEvent          `json:"events"`
	LastRun  time.Time          `json:"last_run"`
}

var wdMu sync.Mutex

func init() {
	register(Op{Name: "watchdog.status", ReadOnly: true, Run: watchdogStatus})
	register(Op{Name: "watchdog.set", Run: watchdogSet})
}

func loadWD() *wdState {
	s := &wdState{}
	_ = readJSON(watchdogFile, s)
	if s.Units == nil {
		s.Units = map[string]*wdUnit{}
	}
	return s
}

func saveWD(s *wdState) {
	if len(s.Events) > wdKeepEvent {
		s.Events = s.Events[len(s.Events)-wdKeepEvent:]
	}
	b, _ := json.Marshal(s)
	_ = os.MkdirAll("/var/lib/nonepanel", 0o711)
	_ = writeFileAtomic(watchdogFile, b, 0o600)
}

// wdWatched Bekçi'nin izlediği servisler: kurulu ve açılışta başlayan, hesap Apache'leri ve NoneCore dışında
func wdWatched(ctx context.Context) []ServiceState {
	defs := []svcDef{}
	for _, d := range services() {
		if d.Kind == "account" || d.Unit == "nonecore" {
			continue
		}
		defs = append(defs, d)
	}
	st, e := queryServices(ctx, defs)
	if e != nil {
		return nil
	}
	out := []ServiceState{}
	for _, s := range st {
		if s.Installed && s.Enabled == "enabled" {
			out = append(out, s)
		}
	}
	return out
}

// wdBusy süren bir iş (güncelleme, bileşen kurulumu, PHP kurulumu…) varsa Bekçi bekler
func wdBusy(ctx context.Context) bool {
	if v, e := jobsActive(ctx, nil); e == nil {
		if l, ok := v.([]ActiveJob); ok && len(l) > 0 {
			for _, j := range l {
				if j.Kind != "backup" && j.Kind != "scan" {
					return true
				}
			}
		}
	}
	return false
}

func wdTick(ctx context.Context) {
	wdMu.Lock()
	defer wdMu.Unlock()
	s := loadWD()
	s.LastRun = time.Now().UTC()
	if s.Disabled || wdBusy(ctx) {
		saveWD(s)
		return
	}
	for _, sv := range wdWatched(ctx) {
		u := s.Units[sv.Unit]
		if u == nil {
			u = &wdUnit{}
			s.Units[sv.Unit] = u
		}
		if sv.State == "active" || sv.State == "activating" || sv.State == "reloading" {
			if u.GaveUp {
				s.Events = append(s.Events, WDEvent{At: time.Now().UTC(), Unit: sv.Unit, Title: sv.Title, Action: "recovered"})
			}
			u.GaveUp, u.Seen = false, 0
			continue
		}
		crashed := sv.State == "failed"
		if !crashed && sv.State == "inactive" {
			// temiz durdurma (Result=success) bilinçli bir tercihtir
			crashed = showProps(ctx, sv.Unit+".service", "Result")["Result"] != "success"
		}
		if !crashed || u.GaveUp {
			u.Seen = 0
			continue
		}
		u.Seen++
		if u.Seen < 2 { // bir sonraki denetimde hâlâ çökmüşse müdahale et (yeniden başlarken yakalamamak için)
			continue
		}
		now := time.Now().UTC()
		tries := u.Tries[:0]
		for _, t := range u.Tries {
			if now.Sub(t) < wdWindow {
				tries = append(tries, t)
			}
		}
		u.Tries = tries
		if len(u.Tries) >= wdMaxTries {
			u.GaveUp = true
			s.Events = append(s.Events, WDEvent{At: now, Unit: sv.Unit, Title: sv.Title, Action: "gave_up",
				Detail: T(ctx, "bir saatte %d denemede ayağa kalkmadı; elle bakılmalı", wdMaxTries)})
			continue
		}
		u.Tries = append(u.Tries, now)
		_, _ = execx.Run(ctx, 2*time.Minute, "/usr/bin/systemctl", "reset-failed", sv.Unit+".service")
		r, err := execx.Run(ctx, 2*time.Minute, "/usr/bin/systemctl", "restart", sv.Unit+".service")
		time.Sleep(3 * time.Second)
		if err == nil && r.ExitCode == 0 && showProps(ctx, sv.Unit+".service", "ActiveState")["ActiveState"] == "active" {
			u.Seen = 0
			s.Events = append(s.Events, WDEvent{At: now, Unit: sv.Unit, Title: sv.Title, Action: "restarted"})
		} else {
			d := ""
			if err == nil {
				d = firstLine(r.Stderr)
			} else {
				d = err.Error()
			}
			s.Events = append(s.Events, WDEvent{At: now, Unit: sv.Unit, Title: sv.Title, Action: "failed", Detail: d})
		}
	}
	saveWD(s)
}

// StartWatchdog NoneCore açılışından 3 dk sonra başlar (açılışta servisler zaten kalkıyor), dakikada bir döner
func StartWatchdog(ctx context.Context) {
	go func() {
		select {
		case <-ctx.Done():
			return
		case <-time.After(3 * time.Minute):
		}
		t := time.NewTicker(wdInterval)
		defer t.Stop()
		for {
			wdTick(ctx)
			oomAccounts() // yeni başlayan hesap süreçleri
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
		}
	}()
}

func watchdogStatus(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	wdMu.Lock()
	s := loadWD()
	wdMu.Unlock()
	watched := wdWatched(ctx)
	gaveUp := []string{}
	for unit, u := range s.Units {
		if u.GaveUp {
			gaveUp = append(gaveUp, unit)
		}
	}
	today, day := 0, time.Now().Add(-24*time.Hour)
	for _, ev := range s.Events {
		if ev.Action == "restarted" && ev.At.After(day) {
			today++
		}
	}
	ev := s.Events
	if len(ev) > 20 {
		ev = ev[len(ev)-20:]
	}
	rev := make([]WDEvent, 0, len(ev))
	for i := len(ev) - 1; i >= 0; i-- {
		rev = append(rev, ev[i])
	}
	return map[string]any{"enabled": !s.Disabled, "watched": len(watched), "recovered_24h": today, "gave_up": gaveUp,
		"events": rev, "last_run": s.LastRun}, nil
}

func watchdogSet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Enabled bool `json:"enabled"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	wdMu.Lock()
	s := loadWD()
	s.Disabled = !p.Enabled
	if p.Enabled {
		for _, u := range s.Units {
			u.GaveUp, u.Tries, u.Seen = false, nil, 0
		}
	}
	saveWD(s)
	wdMu.Unlock()
	return watchdogStatus(ctx, nil)
}
