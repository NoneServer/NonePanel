package ops

// Şifresiz dış hedef (0.1.5, kullanıcı isteği: "şifreleme anahtarı kaybolursa yedek çöp olur").
// Yedekler restic deposu yerine yerel yedekle aynı biçimdeki .tar.gz arşivleri olarak gider:
//   <klasör>/<hesap>/<YYYYMMDD-HHMMSS>.tar.gz   (içinde meta/, db/, home/<hesap>/…)
//   <klasör>/_server/<YYYYMMDD-HHMMSS>.tar.gz   (sunucu ayarları)
// NonePanel olmadan da indirilip açılabilir. Bulut hesabına erişen herkes içeriği okuyabilir; panel bunu
// seçim sırasında açıkça söyler ve onay ister. Geri yükleme arşivi indirip yerel geri yükleme kodunu kullanır.

import (
	"archive/tar"
	"bufio"
	"compress/gzip"
	"context"
	"encoding/json"
	"fmt"
	"io"
	"os"
	"path"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/validate"
)

var rePlainName = regexp.MustCompile(`^([0-9]{8}-[0-9]{6})\.tar\.gz$`)

const plainServerDir = "_server"

func plainStamp(t time.Time) string { return t.Local().Format("20060102-150405") }

// plainUpload yerel arşivi buluta yükler ve boyutunu bulutta doğrular
func plainUpload(ctx context.Context, d BackupDest, local, remote string) error {
	fi, err := os.Stat(local)
	if err != nil {
		return err
	}
	dst := "np:" + d.Folder + "/" + remote
	if e := rcloneErr(rcloneRun(ctx, d, 24*time.Hour, execx.IO{Low: true}, "copyto", "--retries", "5", local, dst)); e != nil {
		return e
	}
	r, err := rcloneRun(ctx, d, 5*time.Minute, execx.IO{}, "lsjson", dst)
	if e := rcloneErr(r, err); e != nil {
		return e
	}
	var l []struct {
		Size int64 `json:"Size"`
	}
	if json.Unmarshal([]byte(r.Stdout), &l) != nil || len(l) != 1 || l[0].Size != fi.Size() {
		return errf("buluttaki dosya boyutu tutmuyor: %s", remote)
	}
	return nil
}

// plainBackupAccount hesabın arşivini (yerel yedekle aynı biçim) oluşturur ve yükler
func plainBackupAccount(ctx context.Context, j *BackupJob, d BackupDest, stageRoot string, st AccountState, files bool) (int64, []Msg, error) {
	a := backupAccount(ctx, j, stageRoot, st, BackupSettings{Files: files, Databases: true})
	local := filepath.Join(stageRoot, st.Username+".tar.gz")
	defer os.Remove(local)
	if a.Error != nil {
		return 0, a.Warnings, fmt.Errorf("%s", a.Error.Text(ctx))
	}
	if err := plainUpload(ctx, d, local, st.Username+"/"+plainStamp(time.Now())+".tar.gz"); err != nil {
		return 0, a.Warnings, err
	}
	return a.Size, a.Warnings, nil
}

func plainBackupServer(ctx context.Context, d BackupDest, stageRoot string) (int64, []Msg, error) {
	a := backupServer(ctx, stageRoot)
	local := filepath.Join(stageRoot, "_server.tar.gz")
	defer os.Remove(local)
	if a.Error != nil {
		return 0, a.Warnings, fmt.Errorf("%s", a.Error.Text(ctx))
	}
	if err := plainUpload(ctx, d, local, plainServerDir+"/"+plainStamp(time.Now())+".tar.gz"); err != nil {
		return 0, a.Warnings, err
	}
	return a.Size, a.Warnings, nil
}

type plainEntry struct {
	Dir  string
	Name string
	Time time.Time
	Size int64
}

// plainEntries buluttaki arşivler (account boşsa hepsi), en yeni önce
func plainEntries(ctx context.Context, d BackupDest, account string) ([]plainEntry, error) {
	src := "np:" + d.Folder
	if account != "" {
		src += "/" + account
	}
	r, err := rcloneRun(ctx, d, 10*time.Minute, execx.IO{}, "lsjson", "-R", "--files-only", src)
	if e := rcloneErr(r, err); e != nil {
		if account != "" && strings.Contains(r.Stderr, "directory not found") {
			return nil, nil
		}
		return nil, e
	}
	var l []struct {
		Path string `json:"Path"`
		Size int64  `json:"Size"`
	}
	if err := json.Unmarshal([]byte(r.Stdout), &l); err != nil {
		return nil, err
	}
	out := []plainEntry{}
	for _, x := range l {
		p := x.Path
		if account != "" {
			p = account + "/" + p
		}
		dir, name := path.Split(p)
		dir = strings.TrimSuffix(dir, "/")
		m := rePlainName.FindStringSubmatch(name)
		if m == nil || strings.Contains(dir, "/") || (dir != plainServerDir && validate.Username(dir) != nil) {
			continue
		}
		t, err := time.ParseInLocation("20060102-150405", m[1], time.Local)
		if err != nil {
			continue
		}
		out = append(out, plainEntry{Dir: dir, Name: name, Time: t, Size: x.Size})
	}
	sort.Slice(out, func(i, j int) bool { return out[i].Time.After(out[j].Time) })
	return out, nil
}

// plainSnaps şifresiz arşivleri restic anlık görüntüsü biçiminde verir (liste ve geri yükleme ortak kodu kullanır)
func plainSnaps(ctx context.Context, d BackupDest, account string) ([]resticSnap, error) {
	l, err := plainEntries(ctx, d, account)
	if err != nil {
		return nil, err
	}
	h, _ := os.Hostname()
	out := []resticSnap{}
	for _, e := range l {
		tags := []string{"np", "server"}
		if e.Dir != plainServerDir {
			tags = []string{"np", "account:" + e.Dir}
		}
		s := resticSnap{ID: e.Dir + "/" + strings.TrimSuffix(e.Name, ".tar.gz"), ShortID: strings.TrimSuffix(e.Name, ".tar.gz"),
			Time: e.Time, Host: h, Tags: tags}
		s.Summary = &struct {
			Total int64 `json:"total_bytes_processed"`
			Added int64 `json:"data_added"`
		}{Total: e.Size}
		out = append(out, s)
	}
	return out, nil
}

// keepSet restic'in --keep-daily/weekly/monthly kuralı: her dönemin en yeni yedeği, dönem sayısı kadar (zamanlar yeniden eskiye)
func keepSet(times []time.Time, daily, weekly, monthly int) map[int]bool {
	keep := map[int]bool{}
	rule := func(n int, key func(time.Time) string) {
		seen := map[string]bool{}
		for i, t := range times {
			if len(seen) >= n {
				return
			}
			k := key(t)
			if !seen[k] {
				seen[k] = true
				keep[i] = true
			}
		}
	}
	rule(daily, func(t time.Time) string { return t.Format("2006-01-02") })
	rule(weekly, func(t time.Time) string { y, w := t.ISOWeek(); return fmt.Sprintf("%d-%02d", y, w) })
	rule(monthly, func(t time.Time) string { return t.Format("2006-01") })
	if len(times) > 0 {
		keep[0] = true // en yeni her zaman kalır
	}
	return keep
}

// plainPrune saklama kuralını hesap (ve sunucu ayarları) başına uygular; silinen arşiv sayısı
func plainPrune(ctx context.Context, d BackupDest) (int, error) {
	l, err := plainEntries(ctx, d, "")
	if err != nil {
		return 0, err
	}
	groups := map[string][]plainEntry{}
	for _, e := range l {
		groups[e.Dir] = append(groups[e.Dir], e)
	}
	n := 0
	for dir, g := range groups {
		times := make([]time.Time, len(g))
		for i, e := range g {
			times[i] = e.Time
		}
		keep := keepSet(times, d.KeepDaily, d.KeepWeekly, d.KeepMonthly)
		for i, e := range g {
			if keep[i] {
				continue
			}
			if e := rcloneErr(rcloneRun(ctx, d, 10*time.Minute, execx.IO{}, "deletefile", "np:"+d.Folder+"/"+dir+"/"+e.Name)); e != nil {
				return n, e
			}
			n++
		}
	}
	return n, nil
}

func plainSize(ctx context.Context, d BackupDest) (int64, bool) {
	r, err := rcloneRun(ctx, d, time.Hour, execx.IO{}, "size", "--json", "np:"+d.Folder)
	if err != nil || r.ExitCode != 0 {
		return 0, false
	}
	var s struct {
		Bytes int64 `json:"bytes"`
	}
	if json.Unmarshal([]byte(r.Stdout), &s) != nil {
		return 0, false
	}
	return s.Bytes, true
}

// plainFetch arşivi yerel geçici dosyaya indirir (geri yükleme yerel arşiv koduyla yapılır); dosyayı silmek çağıranın işi
func plainFetch(ctx context.Context, d BackupDest, snapID string, size int64) (string, error) {
	if !reSnapID.MatchString(snapID) || !strings.Contains(snapID, "/") {
		return "", errf("geçersiz yedek: %s", snapID)
	}
	dir := filepath.Join(remoteStage, "restore")
	if err := os.MkdirAll(dir, 0o700); err != nil {
		return "", err
	}
	if free, _ := diskFree(dir); size > 0 && uint64(size)+(512<<20) > free {
		return "", errf("geri yükleme için sunucuda yeterli boş alan yok (%s gerekiyor)", humanBytes(size))
	}
	dst := filepath.Join(dir, "plain-"+randHex(8)+".tar.gz")
	if e := rcloneErr(rcloneRun(ctx, d, 24*time.Hour, execx.IO{Low: true}, "copyto", "--retries", "5", "np:"+d.Folder+"/"+snapID+".tar.gz", dst)); e != nil {
		_ = os.Remove(dst)
		return "", e
	}
	return dst, nil
}

// archiveDBs arşivdeki veritabanı dökümleri (db/ altı) ve arşivde hesap dosyaları (home/) var mı
func archiveDBs(p string) ([]string, bool, error) {
	f, err := os.Open(p)
	if err != nil {
		return nil, false, err
	}
	defer f.Close()
	gz, err := gzip.NewReader(bufio.NewReaderSize(f, 1<<20))
	if err != nil {
		return nil, false, err
	}
	tr := tar.NewReader(gz)
	out, home := []string{}, false
	for {
		h, err := tr.Next()
		if err == io.EOF {
			return out, home, nil
		}
		if err != nil {
			return out, home, err
		}
		if strings.HasPrefix(h.Name, "home/") {
			home = true
		}
		if h.Typeflag == tar.TypeReg && strings.HasPrefix(h.Name, "db/") {
			if n := dbNameFromEntry(path.Base(h.Name)); n != "" {
				out = append(out, n)
			}
		}
	}
}

// plainRestoreStart şifresiz arşivden geri yükleme: arşiv indirilir, yerel geri yükleme koduyla açılır
func plainRestoreStart(d BackupDest, snap resticSnap, st AccountState, what, rel, db string) (any, *Error) {
	switch what {
	case "files":
	case "all":
		rel = ""
	case "db":
		if !strings.HasPrefix(strings.TrimPrefix(db, "pg:"), st.Username+"_") {
			return nil, Errf("not_found", "bu yedekte %s veritabanı yok", db)
		}
	default:
		return nil, Errf("invalid_params", "geçersiz geri yükleme türü")
	}
	size := int64(0)
	if snap.Summary != nil {
		size = snap.Summary.Total
	}
	j, e := newJob("restore", newMsg("%s geri yükleme (%s, %s)", st.Username, d.Name, snap.Time.In(time.Local).Format("2006-01-02 15:04")), st.Username)
	if e != nil {
		return nil, e
	}
	backupMu.Lock()
	j.Run = "dest:" + d.ID
	backupMu.Unlock()
	go func() {
		ctx := backupBase
		state := "ok"
		defer func() {
			if r := recover(); r != nil {
				j.logf("beklenmeyen hata: %v", r)
				state = "failed"
			}
			j.finish(state)
		}()
		j.progress("arşiv indiriliyor")
		ap, err := plainFetch(ctx, d, snap.ID, size)
		if err != nil {
			j.logf("arşiv indirilemedi: %v", err)
			state = "failed"
			return
		}
		defer os.Remove(ap)
		j.logf("arşiv indirildi (%s)", humanBytes(size))
		dbs, hasHome, err := archiveDBs(ap)
		if err != nil {
			j.logf("arşiv okunamadı: %v", err)
			state = "failed"
			return
		}
		if what == "db" {
			dbs = []string{db}
		} else if what == "files" {
			dbs = nil
		}
		failed, steps := 0, len(dbs)
		if what == "files" || (what == "all" && hasHome) {
			steps++
			j.progress("dosyalar")
			label := "tüm dosyalar"
			if rel != "" {
				label = rel
			}
			if err := restoreFiles(ctx, j, ap, st, rel); err != nil {
				failed++
				j.logf("dosyalar (%s): BAŞARISIZ: %v", label, err)
			} else {
				j.logf("dosyalar (%s): geri yüklendi", label)
			}
		}
		for _, x := range dbs {
			j.progress("%s", x)
			if err := restoreDB(ctx, j, ap, st, x); err != nil {
				failed++
				j.logf("%s: BAŞARISIZ: %v", x, err)
			} else {
				j.logf("%s: geri yüklendi", x)
			}
		}
		if failed > 0 {
			state = "failed"
			if failed < steps {
				state = "partial"
			}
		}
	}()
	return map[string]any{"job": j.ID}, nil
}
