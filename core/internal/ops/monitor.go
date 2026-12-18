package ops

// İzleme (karar #123): dakikalık metrik geçmişi ve site erişilebilirlik denetimleri.
//   - NoneCore her dakika CPU, bellek, yük, disk ve ağ kullanımını örnekler; son 24 saat dakikalık, son 30 gün
//     15 dakikalık ortalamalarla /var/lib/nonepanel/metrics'te tutulur (yeniden başlatmada kaybolmaz).
//   - "monitor.probe" verilen adresleri bu sunucudan dener (durum kodu, süre, anahtar kelime, sertifika). Paneldeki
//     zamanlayıcı her dakika çağırır; web sunucusu (httpd_t) dışarı bağlanamadığı için deneme burada yapılır.

import (
	"context"
	"crypto/tls"
	"encoding/json"
	"errors"
	"io"
	"math"
	"net"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"runtime"
	"strconv"
	"strings"
	"sync"
	"time"
)

const metricsDir = "/var/lib/nonepanel/metrics"

// MPoint bir örnek (kısa anahtarlar: dosyalar küçük kalsın)
type MPoint struct {
	T    int64   `json:"t"`
	CPU  float64 `json:"c"`
	Mem  float64 `json:"m"`
	Load float64 `json:"l"`
	Disk float64 `json:"d"`
	Rx   float64 `json:"rx"` // bayt/sn
	Tx   float64 `json:"tx"`
	CPUx float64 `json:"cx,omitempty"` // 15 dakikalıkta en yüksek CPU
}

var (
	metMu      sync.Mutex
	metMinute  []MPoint // son 24 saat, dakikalık
	metQuarter []MPoint // son 30 gün, 15 dakikalık
)

func init() {
	register(Op{Name: "metrics.history", ReadOnly: true, Run: metricsHistory})
	register(Op{Name: "monitor.probe", ReadOnly: true, Run: monitorProbe})
}

func netTotals() (rx, tx uint64) {
	for _, line := range strings.Split(readFile("/proc/net/dev"), "\n") {
		i := strings.Index(line, ":")
		if i < 0 {
			continue
		}
		iface := strings.TrimSpace(line[:i])
		if iface == "lo" || strings.HasPrefix(iface, "veth") || strings.HasPrefix(iface, "docker") {
			continue
		}
		f := strings.Fields(line[i+1:])
		if len(f) >= 9 {
			r, _ := strconv.ParseUint(f[0], 10, 64)
			t, _ := strconv.ParseUint(f[8], 10, 64)
			rx += r
			tx += t
		}
	}
	return
}

// StartMetrics örnekleyiciyi başlatır (serve)
func StartMetrics(ctx context.Context) {
	_ = os.MkdirAll(metricsDir, 0o700)
	metMu.Lock()
	_ = readJSON(filepath.Join(metricsDir, "minute.json"), &metMinute)
	_ = readJSON(filepath.Join(metricsDir, "quarter.json"), &metQuarter)
	metMu.Unlock()
	go func() {
		pt, pi := cpuTimes()
		pr, ptx := netTotals()
		last := time.Now()
		// ilk örnek bir sonraki dakika başında
		time.Sleep(time.Until(time.Now().Truncate(time.Minute).Add(time.Minute)))
		tk := time.NewTicker(time.Minute)
		defer tk.Stop()
		for {
			now := time.Now()
			t, i := cpuTimes()
			r, tx := netTotals()
			secs := now.Sub(last).Seconds()
			p := MPoint{T: now.Truncate(time.Minute).Unix()}
			if dt := float64(t - pt); dt > 0 {
				p.CPU = round1(100 * (dt - float64(i-pi)) / dt)
			}
			m := meminfo()
			if m["MemTotal"] > 0 {
				p.Mem = round1(100 * float64(m["MemTotal"]-m["MemAvailable"]) / float64(m["MemTotal"]))
			}
			p.Load = loadavg()[0]
			p.Disk = disk("/").Percent
			if secs > 0 && r >= pr && tx >= ptx {
				p.Rx, p.Tx = math.Round(float64(r-pr)/secs), math.Round(float64(tx-ptx)/secs)
			}
			pt, pi, pr, ptx, last = t, i, r, tx, now
			metAdd(p)
			select {
			case <-ctx.Done():
				return
			case <-tk.C:
			}
		}
	}()
}

func metAdd(p MPoint) {
	metMu.Lock()
	defer metMu.Unlock()
	metMinute = append(metMinute, p)
	if len(metMinute) > 1440 {
		metMinute = metMinute[len(metMinute)-1440:]
	}
	_ = writeJSON(filepath.Join(metricsDir, "minute.json"), metMinute)
	// 15 dakikalık dilim kapandıysa ortalamasını ekle
	q := p.T - p.T%900
	if p.T%900 == 840 || (len(metQuarter) > 0 && q-metQuarter[len(metQuarter)-1].T > 900) {
		var sum MPoint
		n := 0.0
		for _, x := range metMinute {
			if x.T >= q && x.T < q+900 {
				sum.CPU += x.CPU
				sum.Mem += x.Mem
				sum.Load += x.Load
				sum.Disk += x.Disk
				sum.Rx += x.Rx
				sum.Tx += x.Tx
				sum.CPUx = math.Max(sum.CPUx, x.CPU)
				n++
			}
		}
		if n > 0 && (len(metQuarter) == 0 || metQuarter[len(metQuarter)-1].T < q) {
			metQuarter = append(metQuarter, MPoint{T: q, CPU: round1(sum.CPU / n), Mem: round1(sum.Mem / n), Load: math.Round(sum.Load/n*100) / 100,
				Disk: round1(sum.Disk / n), Rx: math.Round(sum.Rx / n), Tx: math.Round(sum.Tx / n), CPUx: sum.CPUx})
			if len(metQuarter) > 2880 {
				metQuarter = metQuarter[len(metQuarter)-2880:]
			}
			_ = writeJSON(filepath.Join(metricsDir, "quarter.json"), metQuarter)
		}
	}
}

// metBucket noktaları step saniyelik dilimlere ortalar (CPUx dilimin en yükseği)
func metBucket(in []MPoint, from, step int64) []MPoint {
	out := []MPoint{}
	var cur MPoint
	n := 0.0
	flush := func() {
		if n > 0 {
			out = append(out, MPoint{T: cur.T, CPU: round1(cur.CPU / n), Mem: round1(cur.Mem / n), Load: math.Round(cur.Load/n*100) / 100,
				Disk: round1(cur.Disk / n), Rx: math.Round(cur.Rx / n), Tx: math.Round(cur.Tx / n), CPUx: cur.CPUx})
		}
	}
	for _, p := range in {
		if p.T < from {
			continue
		}
		b := p.T - (p.T-from)%step
		if n == 0 || b != cur.T {
			flush()
			cur, n = MPoint{T: b}, 0
		}
		cur.CPU += p.CPU
		cur.Mem += p.Mem
		cur.Load += p.Load
		cur.Disk += p.Disk
		cur.Rx += p.Rx
		cur.Tx += p.Tx
		mx := p.CPUx
		if mx == 0 {
			mx = p.CPU
		}
		cur.CPUx = math.Max(cur.CPUx, mx)
		n++
	}
	flush()
	return out
}

func metricsHistory(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Range string `json:"range"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	now := time.Now().Unix()
	metMu.Lock()
	minute := append([]MPoint{}, metMinute...)
	quarter := append([]MPoint{}, metQuarter...)
	metMu.Unlock()
	var pts []MPoint
	var step int64
	switch p.Range {
	case "", "1h":
		p.Range, step = "1h", 60
		pts = metBucket(minute, now-3600, step)
	case "24h":
		step = 300
		pts = metBucket(minute, now-86400, step)
	case "7d":
		step = 1800
		pts = metBucket(quarter, now-7*86400, step)
	case "30d":
		step = 7200
		pts = metBucket(quarter, now-30*86400, step)
	default:
		return nil, Errf("invalid_params", "aralık 1h, 24h, 7d ya da 30d olmalı")
	}
	return map[string]any{"range": p.Range, "step": step, "points": pts, "cores": runtime.NumCPU(), "since": func() int64 {
		if len(minute) > 0 {
			if len(quarter) > 0 && quarter[0].T < minute[0].T {
				return quarter[0].T
			}
			return minute[0].T
		}
		return 0
	}()}, nil
}

// ---------------------------------------------------------------- site denetimleri

type probeTarget struct {
	ID      int    `json:"id"`
	URL     string `json:"url"`
	Timeout int    `json:"timeout"`
	Keyword string `json:"keyword"`
	// Insecure: sertifika doğrulanmaz (iç ağda kendinden imzalı adresler için); süre yine raporlanır
	Insecure bool `json:"insecure"`
}

type probeResult struct {
	ID       int    `json:"id"`
	OK       bool   `json:"ok"`
	Code     int    `json:"code"`
	MS       int    `json:"ms"`
	Error    string `json:"error,omitempty"`  // dns | timeout | refused | tls | http | keyword | redirects | other
	Detail   string `json:"detail,omitempty"` // ham hata (other/tls)
	CertDays *int   `json:"cert_days,omitempty"`
}

func monitorProbe(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Targets []probeTarget `json:"targets"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if len(p.Targets) > 200 {
		return nil, Errf("invalid_params", "en fazla 200 adres denenebilir")
	}
	for _, t := range p.Targets {
		u, err := url.Parse(t.URL)
		if err != nil || (u.Scheme != "http" && u.Scheme != "https") || u.Host == "" || u.User != nil {
			return nil, Errf("invalid_params", "geçersiz adres: %s (http:// ya da https:// ile başlamalı)", t.URL)
		}
		if len(t.Keyword) > 200 {
			return nil, Errf("invalid_params", "anahtar kelime en fazla 200 karakter")
		}
	}
	out := make([]probeResult, len(p.Targets))
	sem := make(chan struct{}, 20)
	var wg sync.WaitGroup
	for i, t := range p.Targets {
		wg.Add(1)
		sem <- struct{}{}
		go func(i int, t probeTarget) {
			defer wg.Done()
			defer func() { <-sem }()
			out[i] = probe(ctx, t)
		}(i, t)
	}
	wg.Wait()
	return map[string]any{"results": out}, nil
}

func probe(ctx context.Context, t probeTarget) probeResult {
	res := probeResult{ID: t.ID}
	to := time.Duration(t.Timeout) * time.Second
	if to < 2*time.Second || to > 30*time.Second {
		to = 10 * time.Second
	}
	var certDays *int
	tr := &http.Transport{
		Proxy:               nil,
		DialContext:         (&net.Dialer{Timeout: to}).DialContext,
		TLSHandshakeTimeout: to,
		TLSClientConfig: &tls.Config{MinVersion: tls.VersionTLS12, InsecureSkipVerify: t.Insecure, VerifyConnection: func(cs tls.ConnectionState) error {
			if len(cs.PeerCertificates) > 0 && certDays == nil {
				d := int(time.Until(cs.PeerCertificates[0].NotAfter).Hours() / 24)
				certDays = &d
			}
			return nil
		}},
		DisableKeepAlives: true,
	}
	defer tr.CloseIdleConnections()
	cl := &http.Client{Transport: tr, Timeout: to, CheckRedirect: func(req *http.Request, via []*http.Request) error {
		if len(via) >= 5 {
			return errTooManyRedirects
		}
		return nil
	}}
	req, err := http.NewRequestWithContext(ctx, "GET", t.URL, nil)
	if err != nil {
		res.Error, res.Detail = "other", err.Error()
		return res
	}
	req.Header.Set("User-Agent", "NonePanel-Monitor/1.0")
	start := time.Now()
	resp, err := cl.Do(req)
	if err != nil {
		res.MS = int(time.Since(start).Milliseconds())
		res.Error, res.Detail = probeErr(err)
		res.CertDays = certDays
		return res
	}
	defer resp.Body.Close()
	body, _ := io.ReadAll(io.LimitReader(resp.Body, 2<<20))
	res.MS = int(time.Since(start).Milliseconds())
	res.Code = resp.StatusCode
	res.CertDays = certDays
	res.OK = resp.StatusCode >= 200 && resp.StatusCode < 400
	if !res.OK {
		res.Error = "http"
	} else if k := strings.TrimSpace(t.Keyword); k != "" && !strings.Contains(string(body), k) {
		res.OK = false
		res.Error = "keyword"
	}
	return res
}

var errTooManyRedirects = errors.New("redirects")

func probeErr(err error) (string, string) {
	var ue *url.Error
	if errors.As(err, &ue) {
		err = ue.Err
	}
	var de *net.DNSError
	m := err.Error()
	switch {
	case errors.Is(err, errTooManyRedirects):
		return "redirects", ""
	case errors.As(err, &de):
		return "dns", m
	case errors.Is(err, context.DeadlineExceeded), strings.Contains(m, "Client.Timeout"), strings.Contains(m, "i/o timeout"):
		return "timeout", ""
	case strings.Contains(m, "connection refused"):
		return "refused", ""
	case strings.Contains(m, "certificate"), strings.Contains(m, "x509"), strings.Contains(m, "tls:"):
		return "tls", m
	}
	if len(m) > 300 {
		m = m[:300]
	}
	return "other", m
}
