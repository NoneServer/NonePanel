package ops

// Tutarlılık denetimi (karar #64, #50'nin genel hali). Hesap kayıtları (/etc/nonepanel/accounts) tek doğru
// kaynaktır; sistem bunlarla karşılaştırılır. Panel dışında yapılan değişiklikler (elle silinen dosya,
// bozulan izin, durdurulan servis, kaldırılan SELinux kuralı) burada görünür. Güvenle yeniden üretilebilen
// her şey "Onar" ile düzeltilir; veri içeren ya da karar gerektiren farklar (silinmiş kullanıcı, sahipsiz
// veritabanı) yalnızca bildirilir.

import (
	"context"
	"encoding/json"
	"fmt"
	"os"
	"os/user"
	"path/filepath"
	"sort"
	"strconv"
	"strings"
	"syscall"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

type Issue struct {
	ID       string `json:"id"`
	Account  string `json:"account,omitempty"`
	Area     string `json:"area"`     // kullanıcı · klasör · web · php · kaynak · ağ · ssl · veritabanı · sistem
	Severity string `json:"severity"` // critical | warning | info
	Message  string `json:"message"`
	Hint     string `json:"hint,omitempty"`
	Fixable  bool   `json:"fixable"`
}

type fixPlan struct {
	fn           func(context.Context) error
	daemonReload bool
	nginx        bool
	nft          bool
	after        func(context.Context) error // daemon-reload'dan sonra (servis yeniden başlatma vb.)
}

func init() {
	register(Op{Name: "system.reconcile", ReadOnly: true, Run: reconcileCheck})
	register(Op{Name: "system.reconcile.fix", Run: reconcileFix})
}

type rcRun struct {
	issues []Issue
	fixes  map[string]fixPlan
}

func (r *rcRun) add(i Issue, f *fixPlan) {
	if f != nil {
		i.Fixable = true
		r.fixes[i.ID] = *f
	}
	r.issues = append(r.issues, i)
}

func fileDiffers(path, want string) bool {
	b, err := os.ReadFile(path)
	return err != nil || string(b) != want
}

func writeFix(path, content string) func(context.Context) error {
	return func(context.Context) error {
		if err := os.MkdirAll(filepath.Dir(path), 0o755); err != nil {
			return err
		}
		return writeFileAtomic(path, []byte(content), 0o644)
	}
}

func quotaLimits(ctx context.Context) map[int][2]int64 {
	out := map[int][2]int64{}
	r, err := execx.Run(ctx, 20*time.Second, "/usr/sbin/xfs_quota", "-x", "-c", "report -u -n -N -b -i", homeRoot)
	if err != nil || r.ExitCode != 0 {
		return out
	}
	for _, line := range strings.Split(r.Stdout, "\n") {
		f := strings.Fields(line)
		if len(f) < 8 || !strings.HasPrefix(f[0], "#") {
			continue
		}
		uid, err := strconv.Atoi(strings.TrimPrefix(f[0], "#"))
		if err == nil {
			out[uid] = [2]int64{parseInt(f[3]), parseInt(f[7])} // bhard KiB, ihard
		}
	}
	return out
}

func unitState(ctx context.Context, unit string) (active, enabled string) {
	p := showProps(ctx, unit, "ActiveState", "UnitFileState")
	return p["ActiveState"], p["UnitFileState"]
}

// collect tüm denetimleri çalıştırır
func collect(ctx context.Context) (*rcRun, error) {
	rc := &rcRun{fixes: map[string]fixPlan{}}
	states, err := allStates()
	if err != nil {
		return nil, err
	}
	known := map[string]bool{}
	for _, s := range states {
		known[s.Username] = true
	}

	// ortak bilgiler bir kez okunur
	fctx := ""
	if r, err := execx.Run(ctx, 30*time.Second, "/usr/sbin/semanage", "fcontext", "-l", "-C"); err == nil {
		fctx = r.Stdout
	}
	quotas := quotaLimits(ctx)
	nftOut := ""
	if r, err := execx.Run(ctx, 10*time.Second, "/usr/sbin/nft", "list", "set", "inet", "nonepanel", "accounts"); err == nil && r.ExitCode == 0 {
		nftOut = r.Stdout
	}
	sysIPs := map[string]bool{}
	if sys, err := systemAddrs(ctx); err == nil {
		for _, a := range sys {
			sysIPs[a.Address] = true
		}
	}

	for _, s := range states {
		u := s.Username
		home := filepath.Join(homeRoot, u)

		// --- kullanıcı
		lu, err := user.Lookup(u)
		if err != nil {
			rc.add(Issue{ID: "user:" + u, Account: u, Area: T(ctx, "kullanıcı"), Severity: "critical",
				Message: T(ctx, "Linux kullanıcısı yok (panel dışında silinmiş olabilir)"), Hint: T(ctx, "Hesap çalışamaz. Hesabı silip yeniden oluşturmak gerekir; dosyalar /home altında duruyorsa önce yedekle.")}, nil)
			continue
		}
		if lu.Uid != strconv.Itoa(s.UID) {
			rc.add(Issue{ID: "uid:" + u, Account: u, Area: T(ctx, "kullanıcı"), Severity: "critical",
				Message: T(ctx, "kullanıcı kimliği değişmiş (kayıt %d, sistem %s)", s.UID, lu.Uid), Hint: T(ctx, "Kota, ağ kuralları ve dosya sahiplikleri yanlış kişiye uygulanır. Elle incelenmeli.")}, nil)
			continue
		}

		// --- home klasörü
		fi, err := os.Stat(home)
		if err != nil {
			rc.add(Issue{ID: "home:" + u, Account: u, Area: T(ctx, "klasör"), Severity: "critical", Message: T(ctx, "ana klasör yok: %s", home),
				Hint: T(ctx, "Sitenin dosyaları yok. Yedekten geri yükle ya da hesabı yeniden oluştur.")}, nil)
		} else {
			st := fi.Sys().(*syscall.Stat_t)
			if st.Uid != 0 || int(st.Gid) != s.GID || fi.Mode().Perm() != 0o750 {
				gid := s.GID
				rc.add(Issue{ID: "homeperm:" + u, Account: u, Area: T(ctx, "klasör"), Severity: "critical",
					Message: T(ctx, "ana klasör izinleri bozuk (%o %d:%d, olması gereken 750 root:%s)", fi.Mode().Perm(), st.Uid, st.Gid, u),
					Hint:    T(ctx, "Yanlış izin başka hesapların bu klasörü okumasına ya da SFTP kafesinin çalışmamasına yol açar.")},
					&fixPlan{fn: func(context.Context) error {
						if err := os.Chown(home, 0, gid); err != nil {
							return err
						}
						return os.Chmod(home, 0o750)
					}})
			}
			if r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/getfacl", "-cp", home); err == nil && !strings.Contains(r.Stdout, "user:nginx:--x") {
				rc.add(Issue{ID: "acl:" + u, Account: u, Area: T(ctx, "klasör"), Severity: "warning", Message: T(ctx, "nginx'in ana klasörden geçiş izni (ACL) yok — site açılmaz")},
					&fixPlan{fn: func(ctx context.Context) error { return run(ctx, "/usr/bin/setfacl", "-m", "u:nginx:x", home) }})
			}
			pub := filepath.Join(home, "public_html")
			if pi, err := os.Stat(pub); err != nil {
				uid, gid := s.UID, s.GID
				rc.add(Issue{ID: "pub:" + u, Account: u, Area: T(ctx, "klasör"), Severity: "critical", Message: T(ctx, "public_html klasörü yok — site boş")},
					&fixPlan{fn: func(ctx context.Context) error {
						if err := os.Mkdir(pub, 0o755); err != nil {
							return err
						}
						_ = os.Chmod(pub, 0o755)
						if err := os.Chown(pub, uid, gid); err != nil {
							return err
						}
						return run(ctx, "/usr/sbin/restorecon", "-RF", pub)
					}})
			} else if int(pi.Sys().(*syscall.Stat_t).Uid) != s.UID {
				uid, gid := s.UID, s.GID
				rc.add(Issue{ID: "pubown:" + u, Account: u, Area: T(ctx, "klasör"), Severity: "warning", Message: T(ctx, "public_html hesabın kendisine ait değil — müşteri dosya yükleyemez")},
					&fixPlan{fn: func(context.Context) error { return os.Chown(pub, uid, gid) }})
			}
			if fctx != "" && !strings.Contains(fctx, fcontextSpec(u)) {
				rc.add(Issue{ID: "selinux:" + u, Account: u, Area: T(ctx, "klasör"), Severity: "warning", Message: T(ctx, "SELinux yazma kuralı yok — site yükleme/önbellek klasörlerine yazamaz")},
					&fixPlan{fn: func(ctx context.Context) error {
						if err := ensureFcontext(ctx, u); err != nil {
							return err
						}
						return run(ctx, "/usr/sbin/restorecon", "-RF", home)
					}})
			}
		}

		// --- web
		vh := filepath.Join(vhostDir, u+".conf")
		if want := renderVhost(s); fileDiffers(vh, want) {
			_, err := os.Stat(vh)
			msg := T(ctx, "web sunucusu yapılandırması elle değiştirilmiş")
			if err != nil {
				msg = T(ctx, "web sunucusu yapılandırması (vhost) yok — site açılmaz")
			}
			rc.add(Issue{ID: "vhost:" + u, Account: u, Area: "web", Severity: "critical", Message: msg, Hint: T(ctx, "Onar, dosyayı hesap kaydından yeniden üretir; elle yapılan değişiklikler kaybolur.")},
				&fixPlan{fn: writeFix(vh, want), nginx: true})
		}

		// --- PHP-FPM
		unit := "nonepanel-fpm@" + u + ".service"
		confP := filepath.Join(fpmConfDir, u, "php-fpm.conf")
		dropP := filepath.Join(systemdDir, "nonepanel-fpm@"+u+".service.d", "10-php.conf")
		restart := func(ctx context.Context) error {
			if s.Status == "active" {
				return systemctl(ctx, "restart", unit)
			}
			return nil
		}
		if want := renderFPMConf(s); fileDiffers(confP, want) {
			rc.add(Issue{ID: "fpmconf:" + u, Account: u, Area: "php", Severity: "critical", Message: T(ctx, "PHP-FPM havuz yapılandırması değişmiş ya da yok")},
				&fixPlan{fn: writeFix(confP, want), after: restart})
		}
		if want := renderFPMDropIn(s); fileDiffers(dropP, want) {
			rc.add(Issue{ID: "fpmunit:" + u, Account: u, Area: "php", Severity: "critical", Message: T(ctx, "PHP sürüm ayarı (systemd) değişmiş ya da yok")},
				&fixPlan{fn: writeFix(dropP, want), daemonReload: true, after: restart})
		}
		active, enabled := unitState(ctx, unit)
		switch {
		case !phpInstalled(s.PHP):
			rc.add(Issue{ID: "php:" + u, Account: u, Area: "php", Severity: "critical", Message: T(ctx, "PHP %s sunucuda kurulu değil", s.PHP), Hint: T(ctx, "PHP → Sürümler sayfasından yeniden kur ya da hesabı başka sürüme taşı.")}, nil)
		case s.Status == "active" && (active != "active" || enabled != "enabled"):
			rc.add(Issue{ID: "fpmstate:" + u, Account: u, Area: "php", Severity: "critical", Message: T(ctx, "PHP-FPM çalışmıyor (%s, %s) — site PHP çalıştıramaz", active, enabled)},
				&fixPlan{fn: func(ctx context.Context) error { return systemctl(ctx, "enable", "--now", unit) }})
		case s.Status == "suspended" && active == "active":
			rc.add(Issue{ID: "fpmstate:" + u, Account: u, Area: "php", Severity: "warning", Message: T(ctx, "hesap askıda ama PHP-FPM çalışıyor")},
				&fixPlan{fn: func(ctx context.Context) error { return systemctl(ctx, "disable", "--now", unit) }})
		}

		// --- kaynak sınırları
		sliceName := "nonepanel-u-" + u + ".slice"
		slices := []string{filepath.Join(systemdDir, sliceName), filepath.Join(systemdDir, fmt.Sprintf("user-%d.slice.d", s.UID), "50-nonepanel.conf")}
		for i, p := range slices {
			if want := renderSlice(s.Limits); fileDiffers(p, want) {
				id := fmt.Sprintf("slice%d:%s", i, u)
				l := s.Limits
				rc.add(Issue{ID: id, Account: u, Area: "kaynak", Severity: "warning", Message: T(ctx, "CPU/bellek/işlem sınırı dosyası değişmiş ya da yok: %s", filepath.Base(p))},
					&fixPlan{fn: writeFix(p, want), daemonReload: true, after: func(ctx context.Context) error {
						if i == 0 {
							return systemctl(ctx, append([]string{"set-property", "--runtime", sliceName}, sliceProps(l)...)...)
						}
						return nil
					}})
			}
		}
		if qb, qi := quotaWant(s.Limits); func() bool {
			q, ok := quotas[s.UID]
			if !ok {
				return qb != 0 || qi != 0
			}
			return q[0] != int64(qb)*1024 || q[1] != int64(qi)
		}() {
			l := s.Limits
			rc.add(Issue{ID: "quota:" + u, Account: u, Area: "kaynak", Severity: "warning", Message: T(ctx, "disk kotası paketle aynı değil (olması gereken %d MB / %d dosya)", qb, qi)},
				&fixPlan{fn: func(ctx context.Context) error { return setQuota(ctx, u, l) }})
		}

		// --- ağ
		if nftOut != "" && !strings.Contains(nftOut, strconv.Itoa(s.UID)) {
			rc.add(Issue{ID: "nft:" + u, Account: u, Area: T(ctx, "ağ"), Severity: "critical", Message: T(ctx, "hesabın ağ kuralları yüklü değil — dışarı bağlantı sınırları çalışmıyor")}, &fixPlan{nft: true})
		}
		if s.IP != "" && len(sysIPs) > 0 && !sysIPs[s.IP] {
			rc.add(Issue{ID: "ip:" + u, Account: u, Area: T(ctx, "ağ"), Severity: "critical", Message: T(ctx, "atanmış IP (%s) sunucuda tanımlı değil", s.IP), Hint: T(ctx, "IP adresleri sayfasından IP'yi yeniden ekle ya da hesabı başka IP'ye taşı.")}, nil)
		}

		// --- alan adları ve SSL
		for _, st := range s.sites() {
			if st.Key != "" {
				if fi, err := os.Lstat(st.Root); err != nil || !fi.IsDir() {
					home, rel, uid, gid := filepath.Join(homeRoot, u), strings.TrimPrefix(st.Root, filepath.Join(homeRoot, u)+"/"), s.UID, s.GID
					rc.add(Issue{ID: "docroot:" + u + ":" + st.Host, Account: u, Area: "web", Severity: "critical",
						Message: T(ctx, "%s alan adının klasörü yok: %s", st.Host, st.Root)},
						&fixPlan{fn: func(ctx context.Context) error {
							if _, err := ensureDocRoot(home, rel, uid, gid); err != nil {
								return err
							}
							return run(ctx, "/usr/sbin/restorecon", "-RF", filepath.Join(home, rel))
						}})
				}
			}
			if st.SSL != nil && !sslActiveFor(u, st.Key, st.SSL) {
				rc.add(Issue{ID: "ssl:" + u + ":" + st.Host, Account: u, Area: "ssl", Severity: "critical", Message: T(ctx, "%s: sertifika kaydı var ama dosyaları yok — site yalnızca HTTP'den açılıyor", st.Host), Hint: T(ctx, "SSL sertifikaları sayfasından yeniden al.")}, nil)
			}
		}
	}

	// --- sahipsiz dosyalar ve servisler
	if entries, err := os.ReadDir(vhostDir); err == nil {
		for _, e := range entries {
			n := strings.TrimSuffix(e.Name(), ".conf")
			if !strings.HasSuffix(e.Name(), ".conf") || known[n] {
				continue
			}
			p := filepath.Join(vhostDir, e.Name())
			rc.add(Issue{ID: "orphanvhost:" + n, Area: "web", Severity: "warning", Message: T(ctx, "hiçbir hesaba ait olmayan vhost dosyası: %s", e.Name()), Hint: T(ctx, "Onar, dosyayı karantinaya taşır.")},
				&fixPlan{fn: func(context.Context) error { return moveToQuarantine(p, "orphan-vhost") }, nginx: true})
		}
	}
	if r, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemctl", "list-units", "--all", "--plain", "--no-legend", "nonepanel-fpm@*"); err == nil {
		for _, line := range strings.Split(r.Stdout, "\n") {
			f := strings.Fields(line)
			if len(f) < 3 {
				continue
			}
			n := strings.TrimSuffix(strings.TrimPrefix(f[0], "nonepanel-fpm@"), ".service")
			if known[n] || f[2] != "active" {
				continue
			}
			unit := f[0]
			rc.add(Issue{ID: "orphanfpm:" + n, Area: "php", Severity: "warning", Message: T(ctx, "hiçbir hesaba ait olmayan PHP-FPM servisi çalışıyor: %s", unit)},
				&fixPlan{fn: func(ctx context.Context) error { return systemctl(ctx, "disable", "--now", unit) }})
		}
	}
	if out, err := sql(ctx, "SELECT SCHEMA_NAME FROM information_schema.SCHEMATA WHERE SCHEMA_NAME LIKE '%\\_%' AND SCHEMA_NAME NOT IN ('mysql','information_schema','performance_schema','sys','nonepanel')"); err == nil {
		for _, db := range strings.Fields(out) {
			if i := strings.Index(db, "_"); i > 0 && !known[db[:i]] {
				rc.add(Issue{ID: "orphandb:" + db, Area: T(ctx, "veritabanı"), Severity: "info", Message: T(ctx, "sahibi olmayan veritabanı: %s", db), Hint: T(ctx, "Silinmiş bir hesaptan kalmış ya da elle oluşturulmuş olabilir. İçinde veri olabileceği için otomatik silinmez.")}, nil)
			}
		}
	}

	// --- sistem
	if err := run(ctx, "/usr/sbin/nginx", "-t", "-q"); err != nil {
		rc.add(Issue{ID: "nginx", Area: T(ctx, "sistem"), Severity: "critical", Message: T(ctx, "nginx yapılandırması geçersiz: %v", err), Hint: T(ctx, "nginx yeniden yüklenemez; bir sonraki yeniden başlatmada tüm siteler kapanır.")}, nil)
	}
	if _, en := unitState(ctx, "nonepanel-nft.service"); en != "enabled" {
		rc.add(Issue{ID: "nftunit", Area: T(ctx, "sistem"), Severity: "critical", Message: T(ctx, "hesap ağ kuralları açılışta yüklenmiyor (nonepanel-nft.service kapalı)")},
			&fixPlan{fn: func(ctx context.Context) error { return systemctl(ctx, "enable", "nonepanel-nft.service") }})
	}

	if rc.issues == nil {
		rc.issues = []Issue{}
	}
	sort.SliceStable(rc.issues, func(i, j int) bool {
		rank := map[string]int{"critical": 0, "warning": 1, "info": 2}
		return rank[rc.issues[i].Severity] < rank[rc.issues[j].Severity]
	})
	return rc, nil
}

func moveToQuarantine(path, kind string) error {
	dir := filepath.Join(quarantineDir, "files")
	if err := os.MkdirAll(dir, 0o700); err != nil {
		return err
	}
	dst := filepath.Join(dir, fmt.Sprintf("%s-%s-%s", kind, time.Now().UTC().Format("20060102T150405Z"), filepath.Base(path)))
	// /etc ile /home farklı bölümlerde: rename yerine kopyala + sil
	b, err := os.ReadFile(path)
	if err != nil {
		return err
	}
	if err := os.WriteFile(dst, b, 0o600); err != nil {
		return err
	}
	return os.Remove(path)
}

func reconcileCheck(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	rc, err := collect(ctx)
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	if rc.issues == nil {
		rc.issues = []Issue{}
	}
	return map[string]any{"issues": rc.issues, "checked_at": time.Now().UTC()}, nil
}

func reconcileFix(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		IDs []string `json:"ids"`
		All bool     `json:"all"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if !p.All && len(p.IDs) == 0 {
		return nil, Errf("invalid_params", "ids ya da all gerekli")
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	ctx, cancel := context.WithTimeout(context.WithoutCancel(rctx), 3*time.Minute)
	defer cancel()
	// her zaman güncel durumdan: panelin gördüğü liste eskimiş olabilir
	rc, err := collect(ctx)
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	want := map[string]bool{}
	for _, id := range p.IDs {
		want[id] = true
	}
	fixed, failed := []string{}, map[string]string{}
	var reload, nginx, nft bool
	var afters []func(context.Context) error
	for _, i := range rc.issues {
		f, ok := rc.fixes[i.ID]
		if !ok || (!p.All && !want[i.ID]) {
			continue
		}
		if f.fn != nil {
			if err := f.fn(ctx); err != nil {
				failed[i.ID] = err.Error()
				continue
			}
		}
		reload = reload || f.daemonReload
		nginx = nginx || f.nginx
		nft = nft || f.nft
		if f.after != nil {
			afters = append(afters, f.after)
		}
		fixed = append(fixed, i.ID)
	}
	if reload {
		if err := systemctl(ctx, "daemon-reload"); err != nil {
			failed["daemon-reload"] = err.Error()
		}
	}
	for _, a := range afters {
		if err := a(ctx); err != nil {
			failed["servis"] = err.Error()
		}
	}
	if nginx {
		if err := reloadNginx(ctx); err != nil {
			failed["nginx"] = err.Error()
		}
	}
	if nft {
		if err := applyNft(ctx, nil, ""); err != nil {
			failed["nft"] = err.Error()
		}
	}
	// kalanlar
	after, _ := collect(ctx)
	left := []Issue{}
	if after != nil {
		left = after.issues
	}
	return map[string]any{"fixed": fixed, "failed": failed, "issues": left}, nil
}
