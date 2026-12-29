package ops

// Git ile yayınlama (karar #111): bir depoyu hesabın bir klasörüne klonlar ve günceller (yalnızca ileri sarma;
// sunucuda elle değiştirilmiş dosyalar ezilmez). İsteğe bağlı: composer install, Python uygulamasının
// bağımlılıkları ve yeniden başlatılması. Panelden elle ya da webhook ile (gizli anahtarlı adres).
//
// Güvenlik:
//   - İş hesabın kullanıcısıyla, hesabın diliminde, PHP-FPM ile aynı systemd kafesinde çalışır.
//   - Yalnızca https ve ssh taşıyıcıları (GIT_ALLOW_PROTOCOL): ext:: (komut çalıştırır) ve file:// kapalı.
//   - Hesapların dışarı çıkışı yalnızca 80/443: SSH, GitHub/GitLab/Bitbucket'ın 443'teki uçlarına yönlendirilir
//     (/etc/ssh/nonepanel_git_config, root'a ait, herkes okuyabilir); 22'yi açmak her hesaba dışarıya SSH imkânı verirdi.
//   - Deploy anahtarı NoneCore'da üretilir (ed25519), hesabın kimliğiyle kendi ~/.ssh klasörüne yazılır (0600);
//     ssh-keygen, kafesteki "yetki yükseltme yok" kuralı altında kendi SELinux alanına geçemediği için çalışmaz.
//   - Webhook adresindeki anahtar sabit zamanlı karşılaştırılır; iş zaten sürüyorsa yenisi başlamaz.

import (
	"context"
	"crypto/ed25519"
	"crypto/rand"
	"crypto/subtle"
	"encoding/json"
	"encoding/pem"
	"fmt"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strings"
	"time"

	"golang.org/x/crypto/ssh"
	"noneserver.com/nonecore/internal/execx"

	"noneserver.com/nonecore/internal/fm"
)

const (
	gitMaxRepos  = 20
	gitSSHConfig = "/etc/ssh/nonepanel_git_config" // /etc/nonepanel hesaplara kapalı; ssh hesabın kimliğiyle okur
)

// GitRepo hesabın yayın tanımı
type GitRepo struct {
	Name      string    `json:"name"`
	URL       string    `json:"url"`
	Branch    string    `json:"branch"`
	Path      string    `json:"path"`          // home'a göre hedef klasör
	App       string    `json:"app,omitempty"` // Python uygulaması (Path onun klasörü olmalı)
	Composer  bool      `json:"composer,omitempty"`
	HookKey   string    `json:"hook_key"`
	Deploy    string    `json:"deploy,omitempty"` // son yayın biriminin adı
	DeployAt  time.Time `json:"deploy_at,omitempty"`
	CreatedAt time.Time `json:"created_at"`
}

var (
	reGitName   = regexp.MustCompile(`^[a-z][a-z0-9-]{1,29}$`)
	reGitBranch = regexp.MustCompile(`^[A-Za-z0-9._/-]{1,100}$`)
	reGitHTTPS  = regexp.MustCompile(`^https://[A-Za-z0-9.-]+(:[0-9]{1,5})?/[A-Za-z0-9._~/-]+$`)
	reGitSCP    = regexp.MustCompile(`^[A-Za-z0-9._-]+@[A-Za-z0-9.-]+:[A-Za-z0-9._~/-]+$`)
	reGitSSH    = regexp.MustCompile(`^ssh://[A-Za-z0-9._-]+@[A-Za-z0-9.-]+(:[0-9]{1,5})?/[A-Za-z0-9._~/-]+$`)
	gitBadPaths = []string{".ssh", "logs", "tmp", ".cache", ".config", ".local", "mail", "etc"}
)

const gitSSHConfigText = `# NonePanel (karar #111): hesapların dışarı çıkışı yalnızca 80/443; bilinen Git sağlayıcılarının SSH'si 443'ten
Host github.com
    HostName ssh.github.com
    Port 443
Host gitlab.com
    HostName altssh.gitlab.com
    Port 443
Host bitbucket.org
    HostName altssh.bitbucket.org
    Port 443
Host *
    BatchMode yes
    ConnectTimeout 20
`

func init() {
	register(Op{Name: "git.list", ReadOnly: true, Run: gitList})
	register(Op{Name: "git.save", Run: gitSave})
	register(Op{Name: "git.remove", Run: gitRemove})
	register(Op{Name: "git.deploy", Run: gitDeploy})
	register(Op{Name: "git.log", ReadOnly: true, Run: gitLog})
	register(Op{Name: "git.key", Run: gitKey})
	register(Op{Name: "git.hook", Run: gitHook})
	register(Op{Name: "git.hook.rotate", Run: gitHookRotate})
}

func (s AccountState) repoByName(name string) (int, *GitRepo) {
	for i := range s.Repos {
		if s.Repos[i].Name == name {
			return i, &s.Repos[i]
		}
	}
	return -1, nil
}

func gitKeyRel(name string) string { return ".ssh/nonepanel_" + name }

func gitIsSSH(url string) bool { return !strings.HasPrefix(url, "https://") }

func validGitURL(u string) bool {
	if len(u) > 300 || strings.HasPrefix(u, "-") || strings.Contains(u, "..") {
		return false
	}
	return reGitHTTPS.MatchString(u) || reGitSCP.MatchString(u) || reGitSSH.MatchString(u)
}

func validGitPath(p string) bool {
	if !reAppRel.MatchString(p) || strings.Contains(p, "..") {
		return false
	}
	first := strings.SplitN(p, "/", 2)[0]
	for _, b := range gitBadPaths {
		if first == b {
			return false
		}
	}
	for _, seg := range strings.Split(p, "/") {
		if strings.HasPrefix(seg, ".") || seg == ".venv" {
			return false
		}
	}
	return true
}

func gitEnsureSSHConfig() error {
	if cur, err := os.ReadFile(gitSSHConfig); err == nil && string(cur) == gitSSHConfigText {
		return nil
	}
	if err := os.MkdirAll(filepath.Dir(gitSSHConfig), 0o755); err != nil {
		return err
	}
	return writeFileAtomic(gitSSHConfig, []byte(gitSSHConfigText), 0o644)
}

// gitSandbox geçici birimin kafes özellikleri (Python kurulumuyla aynı)
func gitSandbox(s AccountState, unit, workdir string) []string {
	home := "/home/" + s.Username
	return []string{"--unit=" + unit, "--uid=" + s.Username, "--gid=" + s.Username,
		"--property=Slice=nonepanel-u-" + s.Username + ".slice", "--property=WorkingDirectory=" + workdir,
		"--property=PrivateTmp=yes", "--property=ProtectSystem=strict", "--property=ProtectHome=tmpfs",
		"--property=BindPaths=" + home, "--property=ReadWritePaths=" + home, "--property=NoNewPrivileges=yes",
		"--property=CapabilityBoundingSet=", "--property=UMask=0022", "--property=OOMScoreAdjust=300",
		"--setenv=HOME=" + home, "--setenv=GIT_TERMINAL_PROMPT=0", "--setenv=GIT_ALLOW_PROTOCOL=https:ssh",
		"--setenv=COMPOSER_HOME=" + home + "/tmp/.composer", "--setenv=LANG=C.UTF-8"}
}

// yayın betiği: parametreler argüman (kabuk enjeksiyonu yok)
const gitDeployScript = `set -e
DIR="$1"; URL="$2"; BR="$3"; KEY="$4"; COMP="$5"; PY="$6"
if [ -n "$KEY" ]; then
  export GIT_SSH_COMMAND="ssh -F /etc/ssh/nonepanel_git_config -i $KEY -o IdentitiesOnly=yes -o UserKnownHostsFile=$HOME/.ssh/known_hosts -o StrictHostKeyChecking=accept-new"
fi
if [ -d "$DIR/.git" ]; then
  cd "$DIR"
  git remote set-url origin "$URL"
  echo "== çekiliyor: $BR"
  git fetch --prune origin "$BR"
  if [ "$(git rev-parse --abbrev-ref HEAD)" != "$BR" ]; then git checkout -q "$BR" 2>/dev/null || git checkout -q -b "$BR" --track "origin/$BR"; fi
  if ! git merge --ff-only "origin/$BR"; then
    echo "HATA: sunucudaki kopya depodan ayrılmış (sunucuda değiştirilmiş ya da geçmiş yeniden yazılmış dosyalar var). Değişiklikleri depoya taşı ya da 'Sıfırdan klonla' kullan."
    exit 4
  fi
else
  if [ -d "$DIR" ] && [ -n "$(ls -A "$DIR" | grep -vx 'index.html')" ]; then
    echo "HATA: hedef klasör boş değil ($DIR). Boş bir klasör seç ya da içindekileri taşı."
    exit 3
  fi
  if [ -d "$DIR" ] && [ -f "$DIR/index.html" ] && grep -qE "np-welcome|<title>Site hazır</title>" "$DIR/index.html"; then rm -f "$DIR/index.html"; fi
  echo "== klonlanıyor: $URL ($BR)"
  rm -rf "$DIR.np-clone"
  git clone --branch "$BR" --single-branch "$URL" "$DIR.np-clone"
  if [ -d "$DIR" ]; then rmdir "$DIR"; fi
  mv "$DIR.np-clone" "$DIR"
  cd "$DIR"
fi
echo "== sürüm: $(git log -1 --format='%h %s')"
if [ "$COMP" = "1" ] && [ -f composer.json ]; then
  echo "== composer install"
  composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
fi
if [ "$PY" = "1" ]; then
  if [ -x .venv/bin/python ] && [ -f requirements.txt ]; then echo "== Python bağımlılıkları"; .venv/bin/python -m pip install --disable-pip-version-check -r requirements.txt
  elif [ ! -x .venv/bin/python ]; then echo "== Python uygulaması henüz kurulmamış: panelden 'Kur'"; fi
fi
echo "== tamam"
`

func gitStart(ctx context.Context, s *AccountState, idx int, fresh bool) (string, *Error) {
	r := s.Repos[idx]
	if s.Status == "suspended" {
		return "", Errf("suspended", "hesap askıda")
	}
	if r.Deploy != "" {
		if running, _ := jobStatus(ctx, r.Deploy); running {
			return "", Errf("busy", "yayın sürüyor")
		}
	}
	if err := gitEnsureSSHConfig(); err != nil {
		return "", Errf("failed", "%v", err)
	}
	home := filepath.Join(homeRoot, s.Username)
	dir := filepath.Join(home, r.Path)
	// hedefin üst klasörleri hesabın kimliğiyle (bağlantı izlenmez); ~/apps root'a ait klasördür
	if strings.HasPrefix(r.Path, "apps/") {
		if err := appsDir(ctx, *s); err != nil {
			return "", Errf("failed", "%v", err)
		}
	}
	parts := strings.Split(r.Path, "/")
	for i := 1; i < len(parts); i++ {
		d := strings.Join(parts[:i], "/")
		if d == "apps" {
			continue
		}
		if _, e := runFM(ctx, *s, fm.Request{Op: "mkdir", Path: d}, nil, nil, 15*time.Second); e != nil && e.Code != "conflict" {
			return "", e
		}
	}
	if fresh {
		// sıfırdan klon: eski kopya karantinaya (silinmez)
		if fi, err := os.Lstat(dir); err == nil && fi.IsDir() && fi.Mode()&os.ModeSymlink == 0 {
			if _, err := moveDirToQuarantine(dir, s.Username+"-git-"+r.Name); err != nil {
				return "", Errf("failed", "eski kopya karantinaya taşınamadı: %v", err)
			}
		}
	}
	key := ""
	if gitIsSSH(r.URL) {
		if fi, err := os.Lstat(filepath.Join(home, gitKeyRel(r.Name))); err != nil || !fi.Mode().IsRegular() {
			return "", Errf("no_key", "SSH adresi için önce deploy anahtarı oluştur ve depoya ekle")
		}
		key = filepath.Join(home, gitKeyRel(r.Name))
	}
	comp, py := "0", "0"
	if r.Composer {
		comp = "1"
	}
	unit := fmt.Sprintf("nonepanel-git-%s-%s-%d", s.Username, r.Name, time.Now().Unix())
	args := gitSandbox(*s, unit, home)
	args = append(args, "--no-block", "--property=RuntimeMaxSec=1800")
	if r.App != "" {
		if _, a := s.appByName(r.App); a != nil {
			py = "1"
			// iş başarıyla bitince uygulama yeniden başlar (sabit komut, root; kullanıcı girdisi yok)
			args = append(args, fmt.Sprintf("--property=ExecStopPost=+/bin/sh -c 'test \"$SERVICE_RESULT\" = success && /usr/bin/systemctl try-restart %s || true'", appUnit(s.Username, a.Name)))
		}
	}
	args = append(args, "--", "/bin/sh", "-c", gitDeployScript, "sh", dir, r.URL, r.Branch, key, comp, py)
	res, err := execx.Run(ctx, 15*time.Second, "/usr/bin/systemd-run", args...)
	if err != nil || res.ExitCode != 0 {
		return "", Errf("start_failed", "yayın başlatılamadı: %s", firstLine(res.Stderr))
	}
	s.Repos[idx].Deploy = unit
	s.Repos[idx].DeployAt = time.Now().UTC()
	return unit, nil
}

// gitLastCommit son yayının günlüğünden "== sürüm:" satırı
func gitLastCommit(ctx context.Context, unit string) string {
	if unit == "" {
		return ""
	}
	r, err := execx.Run(ctx, 10*time.Second, "/usr/bin/journalctl", "_SYSTEMD_UNIT="+unit+".service", "-o", "cat", "--no-pager", "-g", "^== sürüm: ")
	if err != nil {
		return ""
	}
	lines := strings.Split(strings.TrimSpace(r.Stdout), "\n")
	return strings.TrimPrefix(lines[len(lines)-1], "== sürüm: ")
}

func gitView(ctx context.Context, s AccountState, r GitRepo) map[string]any {
	running, result := false, ""
	if r.Deploy != "" {
		running, result = jobStatus(ctx, r.Deploy)
	}
	pub := ""
	if gitIsSSH(r.URL) {
		if res, e := runFM(ctx, s, fm.Request{Op: "read", Path: gitKeyRel(r.Name) + ".pub"}, nil, nil, 10*time.Second); e == nil {
			var x struct {
				Content string `json:"content"`
			}
			if json.Unmarshal(res, &x) == nil {
				pub = strings.TrimSpace(x.Content)
			}
		}
	}
	at := ""
	if !r.DeployAt.IsZero() {
		at = r.DeployAt.Format(time.RFC3339)
	}
	return map[string]any{"name": r.Name, "url": r.URL, "branch": r.Branch, "path": r.Path, "app": r.App, "composer": r.Composer,
		"ssh": gitIsSSH(r.URL), "public_key": pub, "hook_key": r.HookKey, "running": running, "result": result,
		"deploy_at": at, "commit": gitLastCommit(ctx, r.Deploy)}
}

func gitLoad(raw json.RawMessage, p any, user *string) (AccountState, *Error) {
	return appLoad(raw, p, user)
}

func gitList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
	}
	s, e := gitLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	repos := []map[string]any{}
	for _, r := range s.Repos {
		repos = append(repos, gitView(ctx, s, r))
	}
	apps := []map[string]any{}
	for _, a := range s.Apps {
		apps = append(apps, map[string]any{"name": a.Name, "root": a.Root})
	}
	sites := []map[string]any{}
	for _, st := range s.sites() {
		sites = append(sites, map[string]any{"host": st.Host, "root": relRoot(s, st)})
	}
	return map[string]any{"repos": repos, "apps": apps, "sites": sites, "max": gitMaxRepos}, nil
}

func gitSave(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Create   bool   `json:"create"`
		URL      string `json:"url"`
		Branch   string `json:"branch"`
		Path     string `json:"path"`
		App      string `json:"app"`
		Composer bool   `json:"composer"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := gitLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	if !reGitName.MatchString(p.Name) {
		return nil, Errf("invalid_params", "ad küçük harf, rakam ve tire olmalı (2–30 karakter, harfle başlar)")
	}
	idx, cur := s.repoByName(p.Name)
	if p.Create && cur != nil {
		return nil, Errf("exists", "bu adla bir yayın zaten var")
	}
	if !p.Create && cur == nil {
		return nil, Errf("not_found", "yayın yok: %s", p.Name)
	}
	if p.Create && len(s.Repos) >= gitMaxRepos {
		return nil, Errf("limit", "bir hesapta en fazla %d yayın olabilir", gitMaxRepos)
	}
	p.URL = strings.TrimSpace(p.URL)
	if !validGitURL(p.URL) {
		return nil, Errf("invalid_params", "depo adresi https://… ya da git@sunucu:kullanıcı/depo.git biçiminde olmalı")
	}
	if p.Branch == "" {
		p.Branch = "main"
	}
	if !reGitBranch.MatchString(p.Branch) || strings.HasPrefix(p.Branch, "-") || strings.Contains(p.Branch, "..") {
		return nil, Errf("invalid_params", "geçersiz dal adı")
	}
	p.Path = strings.Trim(strings.TrimSpace(p.Path), "/")
	if cur != nil {
		p.Path = cur.Path // hedef klasör sonradan değişmez
	}
	if !validGitPath(p.Path) {
		return nil, Errf("invalid_params", "hedef klasör home'a göre bir yol olmalı (ör. public_html/site ya da apps/uygulama); .ssh, logs, tmp ve gizli klasörler olamaz")
	}
	for _, o := range s.Repos {
		if o.Name != p.Name && (o.Path == p.Path || strings.HasPrefix(p.Path+"/", o.Path+"/") || strings.HasPrefix(o.Path+"/", p.Path+"/")) {
			return nil, Errf("conflict", "bu klasör %s yayınıyla çakışıyor", o.Name)
		}
	}
	if p.App != "" {
		_, a := s.appByName(p.App)
		if a == nil {
			return nil, Errf("not_found", "uygulama yok: %s", p.App)
		}
		if a.Root != p.Path {
			return nil, Errf("invalid_params", "Python uygulamasına yayında hedef klasör uygulamanın klasörü olmalı (%s)", a.Root)
		}
	}
	r := GitRepo{Name: p.Name, URL: p.URL, Branch: p.Branch, Path: p.Path, App: p.App, Composer: p.Composer, HookKey: randHex(24), CreatedAt: time.Now().UTC()}
	if cur != nil {
		r.HookKey, r.Deploy, r.DeployAt, r.CreatedAt = cur.HookKey, cur.Deploy, cur.DeployAt, cur.CreatedAt
	}
	repos := append([]GitRepo{}, s.Repos...)
	if idx >= 0 {
		repos[idx] = r
	} else {
		repos = append(repos, r)
	}
	sort.Slice(repos, func(i, j int) bool { return repos[i].Name < repos[j].Name })
	s.Repos = repos
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return gitView(rctx, s, r), nil
}

func gitRemove(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := gitLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	idx, r := s.repoByName(p.Name)
	if r == nil {
		return nil, Errf("not_found", "yayın yok: %s", p.Name)
	}
	if r.Deploy != "" {
		if running, _ := jobStatus(rctx, r.Deploy); running {
			return nil, Errf("busy", "yayın sürüyor; bitince kaldır")
		}
	}
	path := r.Path
	s.Repos = append(append([]GitRepo{}, s.Repos[:idx]...), s.Repos[idx+1:]...)
	s.UpdatedAt = time.Now().UTC()
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"removed": p.Name, "path": path}, nil
}

func gitDeploy(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Fresh    bool   `json:"fresh"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := gitLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	idx, r := s.repoByName(p.Name)
	if r == nil {
		return nil, Errf("not_found", "yayın yok: %s", p.Name)
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	unit, e := gitStart(ctx, &s, idx, p.Fresh)
	if e != nil {
		return nil, e
	}
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"unit": unit}, nil
}

// gitHook webhook: kullanıcı adı + yayın adı + adresteki gizli anahtar
func gitHook(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
		Key      string `json:"key"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := gitLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, Errf("not_found", "bulunamadı")
	}
	idx, r := s.repoByName(p.Name)
	if r == nil || r.HookKey == "" || subtle.ConstantTimeCompare([]byte(r.HookKey), []byte(p.Key)) != 1 {
		return nil, Errf("not_found", "bulunamadı") // var olan yayınların adlarını sızdırma
	}
	if r.Deploy != "" {
		if running, _ := jobStatus(rctx, r.Deploy); running {
			return map[string]any{"status": "running"}, nil
		}
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	unit, e := gitStart(ctx, &s, idx, false)
	if e != nil {
		return nil, e
	}
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"status": "started", "unit": unit}, nil
}

func gitHookRotate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
	}
	acctMu.Lock()
	defer acctMu.Unlock()
	s, e := gitLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	idx, r := s.repoByName(p.Name)
	if r == nil {
		return nil, Errf("not_found", "yayın yok: %s", p.Name)
	}
	s.Repos[idx].HookKey = randHex(24)
	if err := saveState(s); err != nil {
		return nil, Errf("internal", "%v", err)
	}
	return map[string]any{"hook_key": s.Repos[idx].HookKey}, nil
}

// gitKey deploy anahtarını hesabın kimliğiyle ~/.ssh altında üretir (varsa dokunmaz) ve açık anahtarı döndürür
func gitKey(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
	}
	s, e := gitLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	_, r := s.repoByName(p.Name)
	if r == nil {
		return nil, Errf("not_found", "yayın yok: %s", p.Name)
	}
	home := filepath.Join(homeRoot, s.Username)
	if fi, err := os.Lstat(filepath.Join(home, gitKeyRel(r.Name))); err != nil || !fi.Mode().IsRegular() {
		pub, priv, err := ed25519.GenerateKey(rand.Reader)
		if err != nil {
			return nil, Errf("failed", "anahtar üretilemedi: %v", err)
		}
		comment := "nonepanel-" + s.Username + "-" + r.Name
		blk, err := ssh.MarshalPrivateKey(priv, comment)
		if err != nil {
			return nil, Errf("failed", "anahtar üretilemedi: %v", err)
		}
		sp, err := ssh.NewPublicKey(pub)
		if err != nil {
			return nil, Errf("failed", "anahtar üretilemedi: %v", err)
		}
		pubLine := strings.TrimSpace(string(ssh.MarshalAuthorizedKey(sp))) + " " + comment + "\n"
		// hesabın kimliğiyle (bağlantı izlenmez); ~/.ssh 0700 olduğu için chmod'a kadar başkası okuyamaz
		if e := fmWrite(rctx, s, gitKeyRel(r.Name), string(pem.EncodeToMemory(blk)), 0, true); e != nil {
			return nil, e
		}
		if _, e := runFM(rctx, s, fm.Request{Op: "chmod", Path: gitKeyRel(r.Name), Mode: "600"}, nil, nil, 10*time.Second); e != nil {
			return nil, e
		}
		if e := fmWrite(rctx, s, gitKeyRel(r.Name)+".pub", pubLine, 0, true); e != nil && e.Code != "conflict" {
			return nil, e
		}
	}
	return gitView(rctx, s, *r), nil
}

func gitLog(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Name     string `json:"name"`
	}
	s, e := gitLoad(raw, &p, &p.Username)
	if e != nil {
		return nil, e
	}
	_, r := s.repoByName(p.Name)
	if r == nil {
		return nil, Errf("not_found", "yayın yok: %s", p.Name)
	}
	out := map[string]any{"lines": []string{}, "running": false, "result": ""}
	if r.Deploy == "" {
		return out, nil
	}
	res, err := execx.Run(ctx, 15*time.Second, "/usr/bin/journalctl", "_SYSTEMD_UNIT="+r.Deploy+".service", "-n", "300", "-o", "cat", "--no-pager")
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	lines := []string{}
	for _, l := range strings.Split(strings.TrimRight(res.Stdout, "\n"), "\n") {
		if l == "" || l == "-- No entries --" {
			continue
		}
		if len(l) > 500 {
			l = l[:500]
		}
		lines = append(lines, l)
	}
	running, result := jobStatus(ctx, r.Deploy)
	out["lines"], out["running"], out["result"] = lines, running, result
	return out, nil
}
