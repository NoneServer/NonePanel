package ops

// NonePanel'in kendi güncellemesi ve geri alma (karar #126, Faz 7).
//
// Akış: NoneCore birkaç saatte bir yayın adreslerinden imzalı sürüm bildirimini (nonepanel.json + .sig) okur;
// imza derlemede gömülü açık anahtarlardan biriyle tutmazsa bildirim yok sayılır. Yeni sürüm varsa panel
// bildirir; root "Güncelle" deyince iş ayrı bir systemd birimi olarak çalışır (nonecore selfupdate-run):
// paket indirilir, boyut ve SHA-256 imzalı bildirimle karşılaştırılır, güvenli açılır, geri dönüş noktası
// alınır (NoneCore ve panel kodu + panel veritabanı), paketteki installer güncelleme kipinde çalışır, ardından
// sağlık denetimi yapılır. Kurulum ya da denetim başarısızsa geri dönüş noktası kendiliğinden geri yüklenir.
// Son 3 geri dönüş noktası saklanır; root bunlardan birine elle dönebilir (panel veritabanı da o ana döner).

import (
	"archive/tar"
	"bufio"
	"compress/gzip"
	"context"
	"crypto/ed25519"
	"crypto/sha256"
	"crypto/tls"
	"encoding/hex"
	"encoding/json"
	"errors"
	"fmt"
	"io"
	"math/rand"
	"net/http"
	"os"
	"os/exec"
	"os/user"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"sync"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/release"
)

// Derlemede gömülür (core/build.sh): güvenilen yayın anahtarları ve varsayılan yayın adresleri
var (
	ReleaseKeys   = ""
	UpdateSources = "https://nonepanel.noneserver.com/release/ https://github.com/NoneServer/NonePanel/releases/latest/download/"
)

const (
	suDir       = "/var/lib/nonepanel/selfupdate"
	suSnapDir   = "/var/lib/nonepanel/snapshots"
	suConf      = "/etc/nonepanel/update.json"
	suLock      = "/run/nonepanel-selfupdate.lock"
	suKeepSnaps = 3
	suPanel     = "/opt/nonepanel/panel"
	suMaxMeta   = 64 << 10
)

var (
	reSUUnit = regexp.MustCompile(`^nonepanel-selfupdate-[0-9]+$`)
	reSUID   = regexp.MustCompile(`^[0-9]{8}-[0-9]{6}$`)
	suMu     sync.Mutex
	suLastAt time.Time
)

// SULatest son denetimin sonucu
type SULatest struct {
	CheckedAt string            `json:"checked_at"`
	Source    string            `json:"source,omitempty"`
	KeyID     string            `json:"key_id,omitempty"`
	Manifest  *release.Manifest `json:"manifest,omitempty"`
	Raw       string            `json:"raw,omitempty"` // imzalı bayt dizisi (işte yeniden doğrulanır)
	Sig       string            `json:"sig,omitempty"`
	Error     string            `json:"error,omitempty"`
}

// SUJob güncelleme ya da geri alma işi
type SUJob struct {
	ID       string `json:"id"`
	Unit     string `json:"unit"`
	Kind     string `json:"kind"` // update | rollback
	From     string `json:"from"`
	To       string `json:"to"`
	Snapshot string `json:"snapshot,omitempty"`
	Phase    string `json:"phase"`  // download | verify | snapshot | install | health | restore | done
	Status   string `json:"status"` // running | success | failed | rolled_back
	Error    string `json:"error,omitempty"`
	Started  string `json:"started"`
	Finished string `json:"finished,omitempty"`
}

// SUSnap geri dönüş noktası
type SUSnap struct {
	ID      string `json:"id"`
	Version string `json:"version"` // bu noktadaki (güncelleme öncesi) sürüm
	To      string `json:"to,omitempty"`
	Created string `json:"created"`
	Size    int64  `json:"size"`
	Reason  string `json:"reason"`  // update | manual
	Changes int    `json:"changes"` // noktadan sonra NoneCore'da yapılan değişiklik sayısı (geri almada kaybolacak panel kayıtlarının göstergesi)
}

func init() {
	register(Op{Name: "panel.update.status", ReadOnly: true, Run: suStatusOp})
	register(Op{Name: "panel.update.job", ReadOnly: true, Run: suJobOp})
	register(Op{Name: "panel.update.check", Run: suCheckOp})
	register(Op{Name: "panel.update.apply", Run: suApplyOp})
	register(Op{Name: "panel.update.rollback", Run: suRollbackOp})
}

func suKeys() map[string]ed25519.PublicKey {
	k, err := release.ParseKeys(ReleaseKeys)
	if err != nil {
		return nil
	}
	return k
}

func suSources() []string {
	var c struct {
		Sources []string `json:"sources"`
	}
	if readJSON(suConf, &c) && len(c.Sources) > 0 {
		out := []string{}
		for _, s := range c.Sources {
			if (strings.HasPrefix(s, "https://") || strings.HasPrefix(s, "file:///")) && len(s) < 300 {
				if !strings.HasSuffix(s, "/") {
					s += "/"
				}
				out = append(out, s)
			}
		}
		if len(out) > 0 {
			return out
		}
	}
	return strings.Fields(UpdateSources)
}

// suHTTP yalnızca https (yönlendirmeler dahil); sistemin CA deposu
var suHTTP = &http.Client{
	Timeout: 10 * time.Minute,
	Transport: &http.Transport{
		Proxy:               http.ProxyFromEnvironment,
		TLSClientConfig:     &tls.Config{MinVersion: tls.VersionTLS12},
		TLSHandshakeTimeout: 15 * time.Second,
	},
	CheckRedirect: func(req *http.Request, via []*http.Request) error {
		if req.URL.Scheme != "https" || len(via) > 5 {
			return errors.New("güvensiz yönlendirme")
		}
		return nil
	},
}

// suOpen adresi okur: https:// ya da (yerel deneme/aynalama için) file:///; en fazla max bayt
func suOpen(ctx context.Context, url string, max int64) (io.ReadCloser, error) {
	if strings.HasPrefix(url, "file:///") {
		p := filepath.Clean(strings.TrimPrefix(url, "file://"))
		f, err := os.Open(p)
		if err != nil {
			return nil, err
		}
		return struct {
			io.Reader
			io.Closer
		}{io.LimitReader(f, max), f}, nil
	}
	if !strings.HasPrefix(url, "https://") {
		return nil, errors.New("yalnızca https")
	}
	req, err := http.NewRequestWithContext(ctx, "GET", url, nil)
	if err != nil {
		return nil, err
	}
	req.Header.Set("User-Agent", "NonePanel/"+Version)
	r, err := suHTTP.Do(req)
	if err != nil {
		return nil, err
	}
	if r.StatusCode != 200 {
		r.Body.Close()
		return nil, fmt.Errorf("HTTP %d", r.StatusCode)
	}
	return struct {
		io.Reader
		io.Closer
	}{io.LimitReader(r.Body, max), r.Body}, nil
}

func suFetchSmall(ctx context.Context, url string) ([]byte, error) {
	ctx, cancel := context.WithTimeout(ctx, 30*time.Second)
	defer cancel()
	rc, err := suOpen(ctx, url, suMaxMeta+1)
	if err != nil {
		return nil, err
	}
	defer rc.Close()
	b, err := io.ReadAll(rc)
	if err != nil {
		return nil, err
	}
	if len(b) > suMaxMeta {
		return nil, errors.New("dosya çok büyük")
	}
	return b, nil
}

// suCheck tüm adreslerden bildirimi okur, imzası geçerli olan en yüksek sürümü saklar
func suCheck(ctx context.Context) SULatest {
	keys := suKeys()
	out := SULatest{CheckedAt: time.Now().UTC().Format(time.RFC3339)}
	var errs []string
	if len(keys) == 0 {
		out.Error = "bu derlemede yayın anahtarı yok; güncelleme denetlenemez"
		return out
	}
	for _, src := range suSources() {
		raw, err := suFetchSmall(ctx, src+"nonepanel.json")
		if err != nil {
			errs = append(errs, src+": "+err.Error())
			continue
		}
		sig, err := suFetchSmall(ctx, src+"nonepanel.json.sig")
		if err != nil {
			errs = append(errs, src+": "+err.Error())
			continue
		}
		m, kid, err := release.Verify(raw, string(sig), keys)
		if err != nil {
			errs = append(errs, src+": "+err.Error())
			continue
		}
		if out.Manifest == nil || release.Compare(m.Version, out.Manifest.Version) > 0 {
			out.Manifest, out.KeyID, out.Source, out.Raw, out.Sig = m, kid, src, string(raw), string(sig)
		}
	}
	if out.Manifest == nil {
		out.Error = strings.Join(errs, "; ")
		if len(out.Error) > 600 {
			out.Error = out.Error[:600]
		}
	}
	return out
}

func suSaveLatest(l SULatest) {
	_ = os.MkdirAll(suDir, 0o700)
	// başarısız denetim önceki geçerli sonucu silmez; yalnızca hata ve zaman güncellenir
	if l.Manifest == nil {
		var old SULatest
		if readJSON(filepath.Join(suDir, "latest.json"), &old) && old.Manifest != nil {
			old.Error, old.CheckedAt = l.Error, l.CheckedAt
			l = old
		}
	}
	_ = writeJSON(filepath.Join(suDir, "latest.json"), l)
}

func suLoadLatest() SULatest {
	var l SULatest
	readJSON(filepath.Join(suDir, "latest.json"), &l)
	return l
}

// StartSelfUpdateCheck açılıştan birkaç dakika sonra, sonra ~6 saatte bir yeni sürüm denetler
// suInterrupted yarıda kalan işi kapatır (birim öldürüldü, sunucu kapandı). Güncelleme kurulum ya da sağlık
// denetimi sırasında kesildiyse dosyalar yarı yeni yarı eski olabilir: alınmış geri dönüş noktasına kendiliğinden
// döner. Geri dönüşün kendisi kesildiyse yalnızca başarısız işaretlenir (döngü olmasın; yönetici elle yeniden dener).
func suInterrupted(ctx context.Context, j *SUJob) *SUJob {
	suMu.Lock()
	defer suMu.Unlock()
	// aynı anda gelen başka bir istek işi zaten ele aldıysa güncel hâli dön
	if cur := suLoadJob(); cur != nil && (cur.ID != j.ID || cur.Status != "running" || suRunning(ctx, cur)) {
		return cur
	}
	if j.Kind == "update" && j.Snapshot != "" && (j.Phase == "install" || j.Phase == "health") {
		if _, err := os.Stat(filepath.Join(suSnapDir, j.Snapshot, "meta.json")); err == nil {
			j.Status, j.Error = "failed", "iş yarıda kaldı; geri dönüş noktasına dönülüyor"
			suSaveJob(j)
			r := &SUJob{Kind: "rollback", To: j.From, Snapshot: j.Snapshot}
			if e := suStart(ctx, r); e == nil {
				return r
			}
		}
	}
	j.Status, j.Error = "failed", "iş yarıda kaldı"
	suSaveJob(j)
	return j
}

func StartSelfUpdateCheck(ctx context.Context) {
	// açılışta: güncelleme sırasında sunucu kapandıysa yarım kalan kurulumu geri al
	go func() {
		select {
		case <-ctx.Done():
			return
		case <-time.After(20 * time.Second):
		}
		if j := suLoadJob(); j != nil && j.Status == "running" && !suRunning(ctx, j) {
			suInterrupted(ctx, j)
		}
	}()
	go func() {
		wait := 3*time.Minute + time.Duration(rand.Intn(120))*time.Second
		for {
			select {
			case <-ctx.Done():
				return
			case <-time.After(wait):
			}
			suMu.Lock()
			l := suCheck(ctx)
			suSaveLatest(l)
			suLastAt = time.Now()
			suMu.Unlock()
			wait = 6*time.Hour + time.Duration(rand.Intn(3600))*time.Second
		}
	}()
}

func suLoadJob() *SUJob {
	var j SUJob
	if !readJSON(filepath.Join(suDir, "job.json"), &j) || j.ID == "" {
		return nil
	}
	return &j
}

func suSaveJob(j *SUJob) { _ = writeJSON(filepath.Join(suDir, "job.json"), j) }

// suRunning işin birimi hâlâ çalışıyor mu (NoneCore yeniden başlasa da doğru okunur)
func suRunning(ctx context.Context, j *SUJob) bool {
	if j == nil || j.Status != "running" || !reSUUnit.MatchString(j.Unit) {
		return false
	}
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/systemctl", "show", "-p", "ActiveState", j.Unit+".service")
	if err != nil || !strings.Contains(r.Stdout, "ActiveState=") {
		return true // emin olunamıyor: sürüyor say
	}
	st := strings.TrimSpace(strings.TrimPrefix(strings.TrimSpace(r.Stdout), "ActiveState="))
	return st == "active" || st == "activating" || st == "reloading"
}

func suSnaps() []SUSnap {
	ents, _ := os.ReadDir(suSnapDir)
	out := []SUSnap{}
	for _, e := range ents {
		if !e.IsDir() || !reSUID.MatchString(e.Name()) {
			continue
		}
		var s SUSnap
		if readJSON(filepath.Join(suSnapDir, e.Name(), "meta.json"), &s) && s.ID == e.Name() {
			if _, err := os.Stat(filepath.Join(suSnapDir, e.Name(), "files.tar.gz")); err == nil {
				out = append(out, s)
			}
		}
	}
	sort.Slice(out, func(i, k int) bool { return out[i].ID > out[k].ID })
	return out
}

// suChangesSince denetim günlüğünde zamandan sonra başarıyla yapılmış değişiklik (yazma) işlemi sayısı
func suChangesSince(created string) int {
	t, err := time.Parse(time.RFC3339, created)
	if err != nil {
		return 0
	}
	f, err := os.Open("/var/log/nonepanel/audit.jsonl")
	if err != nil {
		return 0
	}
	defer f.Close()
	// büyük günlükte yalnızca son 8 MiB
	if st, err := f.Stat(); err == nil && st.Size() > 8<<20 {
		_, _ = f.Seek(st.Size()-8<<20, io.SeekStart)
	}
	sc := bufio.NewScanner(f)
	sc.Buffer(make([]byte, 64<<10), 4<<20)
	n := 0
	for sc.Scan() {
		var e struct {
			At     time.Time `json:"at"`
			Op     string    `json:"op"`
			Result string    `json:"result"`
		}
		if json.Unmarshal(sc.Bytes(), &e) != nil || e.Result != "success" || e.At.Before(t) || strings.HasPrefix(e.Op, "panel.update.") {
			continue
		}
		if op, ok := Get(e.Op); ok && !op.ReadOnly {
			n++
		}
	}
	return n
}

func suStatus(ctx context.Context) map[string]any {
	l := suLoadLatest()
	j := suLoadJob()
	running := suRunning(ctx, j)
	if j != nil && j.Status == "running" && !running {
		// birim bitti ama sonuç yazılamadı (ör. sunucu kapandı)
		j = suInterrupted(ctx, j)
		running = suRunning(ctx, j)
	}
	snaps := suSnaps()
	for i := range snaps {
		snaps[i].Changes = suChangesSince(snaps[i].Created)
	}
	kids := []string{}
	for k := range suKeys() {
		kids = append(kids, k)
	}
	sort.Strings(kids)
	out := map[string]any{
		"current":    Version,
		"checked_at": l.CheckedAt,
		"error":      l.Error,
		"source":     l.Source,
		"sources":    suSources(),
		"keys":       kids,
		"available":  false,
		"running":    running,
		"job":        j,
		"snapshots":  snaps,
	}
	if m := l.Manifest; m != nil {
		out["latest"] = map[string]any{"version": m.Version, "date": m.Date, "security": m.Security, "notes": m.Notes, "size": m.Size, "min_version": m.MinVersion, "key_id": l.KeyID}
		out["available"] = release.Compare(m.Version, Version) > 0
		out["blocked"] = m.MinVersion != "" && release.Compare(Version, m.MinVersion) < 0
	}
	return out
}

func suStatusOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	return suStatus(ctx), nil
}

// suJobOp yalnızca işin durumu (panel güncelleme sırasında sık yoklar)
func suJobOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	j := suLoadJob()
	running := suRunning(ctx, j)
	if j != nil && j.Status == "running" && !running {
		j = suInterrupted(ctx, j)
		running = suRunning(ctx, j)
	}
	return map[string]any{"job": j, "running": running, "current": Version}, nil
}

func suCheckOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	suMu.Lock()
	if time.Since(suLastAt) > 30*time.Second {
		suSaveLatest(suCheck(ctx))
		suLastAt = time.Now()
	}
	suMu.Unlock()
	return suStatus(ctx), nil
}

func suStart(ctx context.Context, j *SUJob) *Error {
	if running := suRunning(ctx, suLoadJob()); running {
		return Errf("busy", "süren bir NonePanel güncellemesi var")
	}
	if running, _ := jobState(ctx); running {
		return Errf("busy", "süren bir sistem güncellemesi var; bitince yeniden dene")
	}
	now := time.Now()
	j.ID = now.UTC().Format("20060102-150405")
	j.Unit = fmt.Sprintf("nonepanel-selfupdate-%d", now.Unix())
	j.Status, j.Phase, j.Started, j.From = "running", "download", now.UTC().Format(time.RFC3339), Version
	if j.Kind == "rollback" {
		j.Phase = "restore"
	}
	_ = os.MkdirAll(suDir, 0o700)
	suSaveJob(j)
	args := []string{"--unit=" + j.Unit, "--property=Type=oneshot", "--property=TimeoutStartSec=3600", "--collect", "--no-block",
		"--", "/usr/bin/nonecore", "selfupdate-run", j.ID}
	r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemd-run", args...)
	if err != nil || r.ExitCode != 0 {
		j.Status, j.Error = "failed", "başlatılamadı: "+firstLine(r.Stderr)
		suSaveJob(j)
		return Errf("start_failed", "güncelleme başlatılamadı: %s", firstLine(r.Stderr))
	}
	return nil
}

func suApplyOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Version string `json:"version"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	suMu.Lock()
	defer suMu.Unlock()
	l := suLoadLatest()
	m := l.Manifest
	switch {
	case m == nil:
		return nil, Errf("no_update", "yeni sürüm bilgisi yok; önce denetle")
	case m.Version != p.Version:
		return nil, Errf("stale", "sürüm bilgisi değişti; sayfayı yenile")
	case release.Compare(m.Version, Version) <= 0:
		return nil, Errf("no_update", "kurulu sürüm zaten güncel")
	case m.MinVersion != "" && release.Compare(Version, m.MinVersion) < 0:
		return nil, Errf("min_version", "bu sürüme geçmek için önce %s sürümüne güncellenmeli", m.MinVersion)
	}
	if e := suDiskCheck(m.Size); e != nil {
		return nil, e
	}
	j := &SUJob{Kind: "update", To: m.Version}
	if e := suStart(ctx, j); e != nil {
		return nil, e
	}
	return j, nil
}

func suRollbackOp(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Snapshot string `json:"snapshot"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if !reSUID.MatchString(p.Snapshot) {
		return nil, Errf("invalid_params", "geçersiz geri dönüş noktası")
	}
	var s SUSnap
	if !readJSON(filepath.Join(suSnapDir, p.Snapshot, "meta.json"), &s) || s.ID != p.Snapshot {
		return nil, Errf("not_found", "geri dönüş noktası bulunamadı")
	}
	suMu.Lock()
	defer suMu.Unlock()
	j := &SUJob{Kind: "rollback", To: s.Version, Snapshot: s.ID}
	if e := suStart(ctx, j); e != nil {
		return nil, e
	}
	return j, nil
}

// suDiskCheck paket, açılmış hâli ve geri dönüş noktası için yer var mı (kabaca paket×12 + 1 GiB)
func suDiskCheck(size int64) *Error {
	var st syscall.Statfs_t
	if err := syscall.Statfs("/var/lib", &st); err != nil {
		return nil
	}
	free := int64(st.Bavail) * int64(st.Bsize)
	need := size*12 + 1<<30
	if free < need {
		return Errf("no_space", "/var/lib için yeterli boş alan yok (gereken ~%d MB)", need>>20)
	}
	return nil
}

// ---------------------------------------------------------------- iş (systemd birimi içinde)

// SelfUpdateRun "nonecore selfupdate-run <iş>": güncelleme ya da geri alma
func SelfUpdateRun(args []string) int {
	if os.Geteuid() != 0 || len(args) != 1 || !reSUID.MatchString(args[0]) {
		fmt.Fprintln(os.Stderr, "kullanım: nonecore selfupdate-run <iş>")
		return 2
	}
	lf, err := os.OpenFile(suLock, os.O_CREATE|os.O_RDWR|syscall.O_NOFOLLOW, 0o600)
	if err != nil {
		return 1
	}
	defer lf.Close()
	if syscall.Flock(int(lf.Fd()), syscall.LOCK_EX|syscall.LOCK_NB) != nil {
		fmt.Fprintln(os.Stderr, "başka bir güncelleme işi sürüyor")
		return 1
	}
	j := suLoadJob()
	if j == nil || j.ID != args[0] || j.Status != "running" {
		fmt.Fprintln(os.Stderr, "iş bulunamadı")
		return 1
	}
	ctx := context.Background()
	phase := func(p string) {
		j.Phase = p
		suSaveJob(j)
		fmt.Println("==> aşama:", p)
	}
	finish := func(status, msg string) int {
		j.Status, j.Error, j.Finished = status, msg, time.Now().UTC().Format(time.RFC3339)
		j.Phase = "done"
		suSaveJob(j)
		fmt.Println("==> sonuç:", status, msg)
		if status == "success" {
			return 0
		}
		return 1
	}
	if j.Kind == "rollback" {
		if err := suRestore(ctx, j.Snapshot); err != nil {
			return finish("failed", "geri yükleme: "+err.Error())
		}
		phase("health")
		if err := suHealth(ctx); err != nil {
			return finish("failed", "geri yüklendi ama sağlık denetimi geçmedi: "+err.Error())
		}
		return finish("success", "")
	}

	// 1. bildirimi yeniden doğrula (dosya diskte değiştirilmiş olabilir)
	l := suLoadLatest()
	m, _, err := release.Verify([]byte(l.Raw), l.Sig, suKeys())
	if err != nil || m.Version != j.To {
		return finish("failed", "sürüm bildirimi doğrulanamadı")
	}
	// 2. indir ve özeti denetle
	work := filepath.Join(suDir, "work")
	_ = os.RemoveAll(work)
	if err := os.MkdirAll(work, 0o700); err != nil {
		return finish("failed", err.Error())
	}
	defer os.RemoveAll(work)
	pkg := filepath.Join(work, "nonepanel.tar.gz")
	if err := suDownload(ctx, m, pkg); err != nil {
		return finish("failed", "indirme: "+err.Error())
	}
	phase("verify")
	src, err := suExtract(pkg, filepath.Join(work, "src"), m.Version)
	if err != nil {
		return finish("failed", "paket: "+err.Error())
	}
	// 3. geri dönüş noktası
	phase("snapshot")
	snap, err := suSnapshot(ctx, j.From, m.Version)
	if err != nil {
		return finish("failed", "geri dönüş noktası alınamadı: "+err.Error())
	}
	j.Snapshot = snap
	suSaveJob(j)
	// 4. kurulum (güncelleme kipinde)
	phase("install")
	cmd := exec.Command("/usr/bin/bash", filepath.Join(src, "installer", "install.sh"), "--yes")
	cmd.Dir = src
	cmd.Env = []string{"PATH=/usr/sbin:/usr/bin", "LANG=C.UTF-8", "HOME=/root", "NP_SELFUPDATE=1"}
	cmd.Stdout, cmd.Stderr = os.Stdout, os.Stderr
	ierr := cmd.Run()
	// 5. sağlık
	var herr error
	if ierr == nil {
		phase("health")
		herr = suHealth(ctx)
		if herr == nil {
			if v := suInstalledVersion(ctx); v != m.Version {
				herr = fmt.Errorf("kurulu sürüm %q, beklenen %s", v, m.Version)
			}
		}
	}
	if ierr == nil && herr == nil {
		suPrune()
		return finish("success", "")
	}
	why := "kurulum başarısız"
	if ierr == nil {
		why = "sağlık denetimi: " + herr.Error()
	}
	fmt.Println("==> sorun:", why, "— geri dönüş noktası geri yükleniyor")
	phase("restore")
	if err := suRestore(ctx, snap); err != nil {
		return finish("failed", why+"; geri yükleme de başarısız: "+err.Error())
	}
	if err := suHealth(ctx); err != nil {
		return finish("failed", why+"; geri yüklendi ama sağlık denetimi geçmedi: "+err.Error())
	}
	j.Status = "rolled_back"
	return finish("rolled_back", why)
}

func suDownload(ctx context.Context, m *release.Manifest, dst string) error {
	ctx, cancel := context.WithTimeout(ctx, 30*time.Minute)
	defer cancel()
	rc, err := suOpen(ctx, m.URL, m.Size+1)
	if err != nil {
		return err
	}
	defer rc.Close()
	f, err := os.OpenFile(dst, os.O_CREATE|os.O_WRONLY|os.O_TRUNC, 0o600)
	if err != nil {
		return err
	}
	h := sha256.New()
	n, err := io.Copy(io.MultiWriter(f, h), rc)
	if cerr := f.Close(); err == nil {
		err = cerr
	}
	if err != nil {
		return err
	}
	if n != m.Size {
		return fmt.Errorf("boyut tutmuyor (%d / %d)", n, m.Size)
	}
	if hex.EncodeToString(h.Sum(nil)) != m.SHA256 {
		return errors.New("SHA-256 tutmuyor; paket bozuk ya da değiştirilmiş")
	}
	return nil
}

// suExtract paketi güvenle açar: tek üst klasör, mutlak yol / .. / dışarı işaret eden bağlantı yok
func suExtract(pkg, dst, ver string) (string, error) {
	f, err := os.Open(pkg)
	if err != nil {
		return "", err
	}
	defer f.Close()
	gz, err := gzip.NewReader(f)
	if err != nil {
		return "", err
	}
	tr := tar.NewReader(gz)
	top := ""
	var total int64
	for {
		h, err := tr.Next()
		if err == io.EOF {
			break
		}
		if err != nil {
			return "", err
		}
		name := strings.TrimPrefix(h.Name, "./")
		if name == "" || name == "." {
			continue
		}
		clean := filepath.Clean(name)
		if filepath.IsAbs(clean) || clean == ".." || strings.HasPrefix(clean, "../") {
			return "", fmt.Errorf("güvensiz yol: %s", h.Name)
		}
		first := strings.SplitN(clean, "/", 2)[0]
		if top == "" {
			if !strings.HasPrefix(first, "nonepanel-") {
				return "", fmt.Errorf("beklenmedik paket yapısı: %s", first)
			}
			top = first
		} else if first != top {
			return "", errors.New("pakette birden çok üst klasör")
		}
		p := filepath.Join(dst, clean)
		switch h.Typeflag {
		case tar.TypeDir:
			if err := os.MkdirAll(p, 0o755); err != nil {
				return "", err
			}
		case tar.TypeReg:
			total += h.Size
			if total > 4<<30 {
				return "", errors.New("paket açılınca çok büyük")
			}
			if err := os.MkdirAll(filepath.Dir(p), 0o755); err != nil {
				return "", err
			}
			mode := os.FileMode(0o644)
			if h.Mode&0o111 != 0 {
				mode = 0o755
			}
			out, err := os.OpenFile(p, os.O_CREATE|os.O_WRONLY|os.O_EXCL|syscall.O_NOFOLLOW, mode)
			if err != nil {
				return "", err
			}
			_, err = io.Copy(out, io.LimitReader(tr, h.Size))
			out.Close()
			if err != nil {
				return "", err
			}
		case tar.TypeSymlink:
			t := h.Linkname
			if filepath.IsAbs(t) {
				return "", fmt.Errorf("güvensiz bağlantı: %s", h.Name)
			}
			if r := filepath.Clean(filepath.Join(filepath.Dir(clean), t)); r == ".." || strings.HasPrefix(r, "../") || strings.SplitN(r, "/", 2)[0] != top {
				return "", fmt.Errorf("güvensiz bağlantı: %s", h.Name)
			}
			if err := os.MkdirAll(filepath.Dir(p), 0o755); err != nil {
				return "", err
			}
			if err := os.Symlink(t, p); err != nil {
				return "", err
			}
		default:
			return "", fmt.Errorf("desteklenmeyen dosya türü: %s", h.Name)
		}
	}
	if top == "" {
		return "", errors.New("paket boş")
	}
	src := filepath.Join(dst, top)
	b, err := os.ReadFile(filepath.Join(src, "VERSION"))
	if err != nil || strings.TrimSpace(string(b)) != ver {
		return "", errors.New("paketteki sürüm bildirimle tutmuyor")
	}
	for _, need := range []string{"installer/install.sh", "core/bin/nonecore", "panel/artisan"} {
		if _, err := os.Stat(filepath.Join(src, need)); err != nil {
			return "", fmt.Errorf("pakette %s yok", need)
		}
	}
	return src, nil
}

// suSnapPaths geri dönüş noktasına giren kod yolları (/ altında, başında / olmadan)
var suSnapPaths = []string{"usr/bin/nonecore", "usr/bin/nonepanel", "usr/libexec/nonepanel", "usr/lib/systemd/system/nonecore.service",
	"usr/lib/systemd/system-preset/80-nonepanel.preset", "usr/share/nonepanel", "opt/nonepanel/panel",
	// müşteri paneli yönlendirmesi (karar #158): geri dönüşte müşteri portu sürümle uyumlu havuza gitsin
	"etc/nginx/conf.d/nonepanel-user.conf", "etc/nginx/nonepanel"}

func suPanelDB() string {
	b, _ := os.ReadFile(filepath.Join(suPanel, ".env"))
	for _, l := range strings.Split(string(b), "\n") {
		if v, ok := strings.CutPrefix(l, "DB_DATABASE="); ok {
			v = strings.Trim(strings.TrimSpace(v), `"'`)
			if regexp.MustCompile(`^[A-Za-z0-9_]{1,64}$`).MatchString(v) {
				return v
			}
		}
	}
	return "nonepanel"
}

// suSnapshot kodu ve panel veritabanını /var/lib/nonepanel/snapshots/<kimlik> altına alır
func suSnapshot(ctx context.Context, from, to string) (string, error) {
	id := time.Now().UTC().Format("20060102-150405")
	dir := filepath.Join(suSnapDir, id)
	if err := os.MkdirAll(dir, 0o700); err != nil {
		return "", err
	}
	_ = os.Chmod(suSnapDir, 0o700)
	ok := false
	defer func() {
		if !ok {
			_ = os.RemoveAll(dir)
		}
	}()
	args := []string{"-czf", filepath.Join(dir, "files.tar.gz"), "-C", "/",
		"--exclude=opt/nonepanel/panel/storage", "--exclude=opt/nonepanel/panel/node_modules"}
	for _, p := range suSnapPaths {
		if _, err := os.Lstat("/" + p); err == nil {
			args = append(args, p)
		}
	}
	r, err := execx.Run(ctx, 20*time.Minute, "/usr/bin/tar", args...)
	if err != nil || r.ExitCode != 0 {
		return "", fmt.Errorf("tar: %s", firstLine(r.Stderr))
	}
	f, err := os.OpenFile(filepath.Join(dir, "db.sql.gz"), os.O_CREATE|os.O_WRONLY|os.O_EXCL, 0o600)
	if err != nil {
		return "", err
	}
	gz := gzip.NewWriter(f)
	r, err = execx.RunIO(ctx, 20*time.Minute, execx.IO{Stdout: gz}, "/usr/bin/mariadb-dump", "--single-transaction", "--routines",
		"--triggers", "--default-character-set=utf8mb4", "--databases", suPanelDB())
	gz.Close()
	f.Close()
	if err != nil || r.ExitCode != 0 {
		return "", fmt.Errorf("veritabanı yedeği: %s", firstLine(r.Stderr))
	}
	var size int64
	_ = filepath.Walk(dir, func(_ string, fi os.FileInfo, _ error) error {
		if fi != nil && !fi.IsDir() {
			size += fi.Size()
		}
		return nil
	})
	s := SUSnap{ID: id, Version: from, To: to, Created: time.Now().UTC().Format(time.RFC3339), Size: size, Reason: "update"}
	if err := writeJSON(filepath.Join(dir, "meta.json"), s); err != nil {
		return "", err
	}
	ok = true
	return id, nil
}

// suRestore geri dönüş noktasını geri yükler: panel bakım kipine alınır, kod ve veritabanı döner, servisler yenilenir
func suRestore(ctx context.Context, id string) error {
	dir := filepath.Join(suSnapDir, id)
	var s SUSnap
	if !reSUID.MatchString(id) || !readJSON(filepath.Join(dir, "meta.json"), &s) {
		return errors.New("geri dönüş noktası bulunamadı")
	}
	fmt.Println("==> geri yükleniyor:", id, "sürüm", s.Version)
	suArtisan(ctx, "down", "--retry=15")
	// panel kodu: storage, .env ve node_modules dışındakiler silinir, sonra arşivden açılır
	if ents, err := os.ReadDir(suPanel); err == nil {
		for _, e := range ents {
			switch e.Name() {
			case "storage", ".env", "node_modules":
				continue
			}
			_ = os.RemoveAll(filepath.Join(suPanel, e.Name()))
		}
	}
	_ = os.RemoveAll("/usr/libexec/nonepanel")
	r, err := execx.Run(ctx, 20*time.Minute, "/usr/bin/tar", "-xzf", filepath.Join(dir, "files.tar.gz"), "-C", "/")
	if err != nil || r.ExitCode != 0 {
		return fmt.Errorf("dosyalar açılamadı: %s", firstLine(r.Stderr))
	}
	_ = os.MkdirAll(filepath.Join(suPanel, "bootstrap", "cache"), 0o770)
	if u, err := user.Lookup("nonepanel"); err == nil {
		uid, _ := strconv.Atoi(u.Uid)
		gid, _ := strconv.Atoi(u.Gid)
		_ = filepath.Walk(filepath.Join(suPanel, "bootstrap", "cache"), func(p string, _ os.FileInfo, err error) error {
			if err == nil {
				_ = os.Lchown(p, uid, gid)
			}
			return nil
		})
	}
	// veritabanı: önce boşaltılır (yeni sürümün eklediği tablolar kalmasın), sonra yedekten
	db := suPanelDB()
	if _, err := execx.Run(ctx, 2*time.Minute, "/usr/bin/mariadb", "-e", "DROP DATABASE IF EXISTS `"+db+"`"); err != nil {
		return err
	}
	f, err := os.Open(filepath.Join(dir, "db.sql.gz"))
	if err != nil {
		return err
	}
	defer f.Close()
	gz, err := gzip.NewReader(f)
	if err != nil {
		return err
	}
	r, err = execx.RunIO(ctx, 20*time.Minute, execx.IO{Stdin: gz}, "/usr/bin/mariadb")
	if err != nil || r.ExitCode != 0 {
		return fmt.Errorf("veritabanı geri yüklenemedi: %s", firstLine(r.Stderr))
	}
	_, _ = execx.Run(ctx, time.Minute, "/usr/sbin/restorecon", "-R", suPanel, "/usr/bin/nonecore", "/usr/bin/nonepanel", "/usr/libexec/nonepanel")
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "daemon-reload")
	suArtisan(ctx, "optimize:clear")
	suArtisan(ctx, "optimize")
	suArtisanEnv(ctx, []string{"NP_PANEL=user", "APP_ROUTES_CACHE=" + filepath.Join(suPanel, "bootstrap/cache/routes-user.php")}, "route:cache")
	// müşteri paneli süreci (karar #158): geri dönülen sürümde varsa önbellekleri o sürümün koduyla yeniden kurulur
	if _, err := os.Stat(filepath.Join(suPanel, "scripts/customer-pool.sh")); err == nil {
		if r, err := execx.Run(ctx, 5*time.Minute, "/usr/bin/bash", filepath.Join(suPanel, "scripts/customer-pool.sh"), "caches"); err != nil || r.ExitCode != 0 {
			fmt.Println("customer-pool caches başarısız:", firstLine(r.Stderr), err)
		}
	}
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "reload", "php84-php-fpm")
	if r, err := execx.Run(ctx, time.Minute, "/usr/sbin/nginx", "-t", "-q"); err == nil && r.ExitCode == 0 {
		_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "reload", "nginx")
	}
	_, _ = execx.Run(ctx, 2*time.Minute, "/usr/bin/systemctl", "restart", "nonecore")
	suArtisan(ctx, "up")
	return nil
}

func suArtisan(ctx context.Context, args ...string) { suArtisanEnv(ctx, nil, args...) }

// suArtisanEnv panel komutunu panel kullanıcısıyla çalıştırır (iş birimi içinde; kod root'a ait, panel yazamaz)
func suArtisanEnv(ctx context.Context, env []string, args ...string) {
	a := append([]string{"--reuid=nonepanel", "--regid=nonepanel", "--init-groups", "--", "/usr/bin/env"}, env...)
	a = append(a, "/opt/remi/php84/root/usr/bin/php", filepath.Join(suPanel, "artisan"))
	a = append(a, args...)
	a = append(a, "-q", "--no-interaction")
	r, err := execx.RunIO(ctx, 3*time.Minute, execx.IO{}, "/usr/bin/setpriv", a...)
	if err != nil || r.ExitCode != 0 {
		fmt.Println("artisan", strings.Join(args, " "), "başarısız:", firstLine(r.Stderr), err)
	}
}

func suInstalledVersion(ctx context.Context) string {
	out, err := exec.CommandContext(ctx, "/usr/bin/nonecore", "version").Output()
	if err != nil {
		return ""
	}
	return strings.TrimSpace(strings.TrimPrefix(strings.TrimSpace(string(out)), "nonecore"))
}

// suHealth NoneCore çalışıyor, root ve müşteri panelleri yanıt veriyor mu (birkaç deneme)
func suHealth(ctx context.Context) error {
	cl := &http.Client{Timeout: 15 * time.Second, Transport: &http.Transport{TLSClientConfig: &tls.Config{InsecureSkipVerify: true}}, // yalnızca 127.0.0.1, kendi sertifikası
		CheckRedirect: func(*http.Request, []*http.Request) error { return http.ErrUseLastResponse }}
	ports := []int{panelPort()}
	if u := userPanelPort(); u > 0 {
		ports = append(ports, u)
	}
	var last error
	for try := 0; try < 10; try++ {
		if try > 0 {
			time.Sleep(3 * time.Second)
		}
		r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/systemctl", "is-active", "nonecore")
		if err != nil || strings.TrimSpace(r.Stdout) != "active" {
			last = errors.New("NoneCore çalışmıyor")
			continue
		}
		last = nil
		for _, p := range ports {
			resp, err := cl.Get("https://127.0.0.1:" + strconv.Itoa(p) + "/")
			if err != nil {
				last = fmt.Errorf("panel (%d): %v", p, err)
				break
			}
			resp.Body.Close()
			if resp.StatusCode >= 400 { // giriş sayfasına yönlendirme (302) ya da sayfa (200) beklenir; 5xx/4xx bozuk
				last = fmt.Errorf("panel (%d): HTTP %d", p, resp.StatusCode)
				break
			}
		}
		if last == nil {
			return nil
		}
	}
	return last
}

// suPrune en yeni suKeepSnaps noktayı tutar
func suPrune() {
	s := suSnaps()
	for i := suKeepSnaps; i < len(s); i++ {
		_ = os.RemoveAll(filepath.Join(suSnapDir, s[i].ID))
	}
}
