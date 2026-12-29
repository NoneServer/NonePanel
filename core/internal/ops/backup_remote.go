package ops

// Dış yedek hedefleri (karar #87) — Google Drive ve OneDrive, restic (şifreli, artımlı) + rclone.
//
// Bağlama: OAuth "cihaz kodu" akışı. Panel bir kod gösterir; kullanıcı google.com/device ya da
// microsoft.com/devicelogin adresinde kodu girip izin verir; NoneCore jetonu alır. İzinler en dar
// kapsamda: Google'da drive.file (yalnızca NonePanel'in oluşturduğu dosyalar), OneDrive'da
// Files.ReadWrite.AppFolder (yalnızca Uygulamalar/<uygulama> klasörü). Uygulama kimlikleri root'un
// yaptığı uygulama kaydından gelir (/etc/nonepanel/backup/oauth.json).
//
// Hedef başına: /etc/nonepanel/backup/dest-<id>/{rclone.conf, restic.pass} (0600, root).
// Depo: rclone:np:<klasör>; anlık görüntü etiketleri np + account:<hesap> | server; sunucu adı host.
// Şifre anahtarı (restic) bir kez gösterilir: sunucu tümden giderse yedeği açmanın tek yolu.
// Sahip: "" = root (seçilen hesaplar + sunucu ayarları); hesap adı = müşterinin kendi hedefi
// (yalnızca o hesap; müşteri paneli gelince açılır).

import (
	"bufio"
	"context"
	"crypto/rand"
	"encoding/base64"
	"encoding/hex"
	"encoding/json"
	"fmt"
	"io"
	"net/http"
	"net/url"
	"os"
	"path/filepath"
	"regexp"
	"sort"
	"strconv"
	"strings"
	"sync"
	"time"

	"noneserver.com/nonecore/internal/execx"
	"noneserver.com/nonecore/internal/fm"
	"noneserver.com/nonecore/internal/validate"
)

var (
	remoteDir      = "/etc/nonepanel/backup"
	remoteDestFile = "/etc/nonepanel/backup/destinations.json"
	remoteOAuth    = "/etc/nonepanel/backup/oauth.json"
	remoteStage    = "/var/lib/nonepanel-backup-stage"
	remoteCache    = "/var/cache/nonepanel/restic"
	remoteHome     = "/var/lib/nonepanel-backup-stage/.home"
	destMu         sync.Mutex // hedef dosyası
	authMu         sync.Mutex
	pendingAuths   = map[string]*pendingAuth{}
	reDestID       = regexp.MustCompile(`^[a-f0-9]{12}$`)
	reGoogleID     = regexp.MustCompile(`^[0-9]+-[a-z0-9]+\.apps\.googleusercontent\.com$`)
	reGUID         = regexp.MustCompile(`^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$`)
	reFolder       = regexp.MustCompile(`^[A-Za-z0-9._-]{1,64}$`)
	reSnapID       = regexp.MustCompile(`^([a-f0-9]{8,64}|[a-z0-9_]{1,32}/[0-9]{8}-[0-9]{6})$`) // restic kimliği ya da şifresiz arşiv (hesap/zaman)
	oauthHTTP      = &http.Client{Timeout: 30 * time.Second}
)

type OAuthApps struct {
	GoogleID     string `json:"google_id"`
	GoogleSecret string `json:"google_secret"`
	MSID         string `json:"ms_id"`
}

type BackupDest struct {
	ID          string     `json:"id"`
	Name        string     `json:"name"`
	Provider    string     `json:"provider"` // gdrive | onedrive
	Owner       string     `json:"owner"`    // "" = root
	Login       string     `json:"login"`    // bağlanan hesap (e-posta)
	Folder      string     `json:"folder"`
	Repo        string     `json:"repo"`
	Enabled     bool       `json:"enabled"`
	Time        string     `json:"time"`
	KeepDaily   int        `json:"keep_daily"`
	KeepWeekly  int        `json:"keep_weekly"`
	KeepMonthly int        `json:"keep_monthly"`
	AllAccounts bool       `json:"all_accounts"`
	Accounts    []string   `json:"accounts"`
	Server      bool       `json:"server"`
	Created     time.Time  `json:"created"`
	LastDay     string     `json:"last_day,omitempty"`
	LastRun     *time.Time `json:"last_run,omitempty"`
	LastState   string     `json:"last_state,omitempty"`
	LastError   *Msg       `json:"last_error,omitempty"`
	Size        int64      `json:"size"`
	LastCheck   *time.Time `json:"last_check,omitempty"`
	// Plain: şifresiz hedef (0.1.5). Yedekler restic deposu yerine, NonePanel olmadan da açılabilen .tar.gz arşivleri
	// olarak <klasör>/<hesap>/<YYYYMMDD-HHMMSS>.tar.gz yoluna gider. Şifre anahtarı yoktur.
	Plain bool `json:"plain,omitempty"`
}

type oauthToken struct {
	AccessToken  string `json:"access_token"`
	TokenType    string `json:"token_type"`
	RefreshToken string `json:"refresh_token"`
	ExpiresIn    int    `json:"expires_in"`
	IDToken      string `json:"id_token"`
	Error        string `json:"error"`
	ErrorDesc    string `json:"error_description"`
}

type pendingAuth struct {
	ID         string
	Provider   string
	Owner      string
	DeviceCode string
	Interval   time.Duration
	Expires    time.Time
	LastPoll   time.Time
	Token      *oauthToken
	Login      string
	State      string
}

func init() {
	register(Op{Name: "backup.oauth.get", ReadOnly: true, Run: oauthGet})
	register(Op{Name: "backup.oauth.set", Run: oauthSet})
	register(Op{Name: "backup.dest.auth.start", Run: destAuthStart})
	register(Op{Name: "backup.dest.auth.poll", Run: destAuthPoll})
	register(Op{Name: "backup.dest.create", Run: destCreate})
	register(Op{Name: "backup.dest.list", ReadOnly: true, Run: destList})
	register(Op{Name: "backup.dest.update", Run: destUpdate})
	register(Op{Name: "backup.dest.delete", Run: destDelete})
	register(Op{Name: "backup.dest.run", Run: destRunOp})
	register(Op{Name: "backup.dest.snapshots", ReadOnly: true, Run: destSnapshots})
	register(Op{Name: "backup.dest.restore", Run: destRestoreOp})
}

// ------------------------------------------------------------------ uygulama kayıtları

func loadOAuth() OAuthApps {
	a := OAuthApps{}
	if b, err := os.ReadFile(remoteOAuth); err == nil {
		_ = json.Unmarshal(b, &a)
	}
	return a
}

func oauthGet(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p noParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	a := loadOAuth()
	return map[string]any{"google_id": a.GoogleID, "google_secret_set": a.GoogleSecret != "", "ms_id": a.MSID,
		"configured": map[string]bool{"gdrive": a.GoogleID != "" && a.GoogleSecret != "", "onedrive": a.MSID != ""}}, nil
}

func oauthSet(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		GoogleID     string `json:"google_id"`
		GoogleSecret string `json:"google_secret"` // boş = değiştirme
		ClearGoogle  bool   `json:"clear_google"`
		MSID         string `json:"ms_id"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	a := loadOAuth()
	p.GoogleID, p.MSID, p.GoogleSecret = strings.TrimSpace(p.GoogleID), strings.TrimSpace(p.MSID), strings.TrimSpace(p.GoogleSecret)
	if p.ClearGoogle {
		a.GoogleID, a.GoogleSecret = "", ""
	} else if p.GoogleID != "" {
		if !reGoogleID.MatchString(p.GoogleID) {
			return nil, Errf("invalid_params", "Google istemci kimliği …apps.googleusercontent.com ile bitmeli")
		}
		if p.GoogleSecret != "" && (len(p.GoogleSecret) < 10 || len(p.GoogleSecret) > 100 || strings.ContainsAny(p.GoogleSecret, " \t\r\n")) {
			return nil, Errf("invalid_params", "Google istemci gizli anahtarı geçersiz görünüyor")
		}
		if p.GoogleSecret == "" && a.GoogleID != p.GoogleID {
			return nil, Errf("invalid_params", "yeni istemci kimliği için gizli anahtarı da gir")
		}
		a.GoogleID = p.GoogleID
		if p.GoogleSecret != "" {
			a.GoogleSecret = p.GoogleSecret
		}
	}
	if p.MSID != "" && !reGUID.MatchString(p.MSID) {
		return nil, Errf("invalid_params", "Microsoft uygulama (istemci) kimliği GUID biçiminde olmalı")
	}
	a.MSID = p.MSID
	if err := os.MkdirAll(remoteDir, 0o700); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	b, _ := json.MarshalIndent(a, "", "  ")
	if err := writeFileAtomic(remoteOAuth, b, 0o600); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return oauthGet(rctx, nil)
}

// ------------------------------------------------------------------ cihaz kodu akışı

func oauthPost(ctx context.Context, endpoint string, form url.Values, out any) (int, error) {
	req, _ := http.NewRequestWithContext(ctx, "POST", endpoint, strings.NewReader(form.Encode()))
	req.Header.Set("Content-Type", "application/x-www-form-urlencoded")
	req.Header.Set("Accept", "application/json")
	resp, err := oauthHTTP.Do(req)
	if err != nil {
		return 0, err
	}
	defer resp.Body.Close()
	b, _ := io.ReadAll(io.LimitReader(resp.Body, 1<<20))
	if err := json.Unmarshal(b, out); err != nil {
		return resp.StatusCode, errf("beklenmeyen yanıt (HTTP %d)", resp.StatusCode)
	}
	return resp.StatusCode, nil
}

func apiJSON(ctx context.Context, method, endpoint, token string, body any, out any) error {
	var rd io.Reader
	if body != nil {
		b, _ := json.Marshal(body)
		rd = strings.NewReader(string(b))
	}
	req, _ := http.NewRequestWithContext(ctx, method, endpoint, rd)
	req.Header.Set("Authorization", "Bearer "+token)
	if body != nil {
		req.Header.Set("Content-Type", "application/json")
	}
	resp, err := oauthHTTP.Do(req)
	if err != nil {
		return err
	}
	defer resp.Body.Close()
	b, _ := io.ReadAll(io.LimitReader(resp.Body, 4<<20))
	if resp.StatusCode >= 300 {
		return cloudAPIError(resp.StatusCode, b)
	}
	if out != nil {
		return json.Unmarshal(b, out)
	}
	return nil
}

// cloudAPIError Google/Microsoft hata gövdesinden okunur bir ileti çıkarır (çok satırlı JSON'un yalnızca ilk satırı "{"
// olarak görünüyordu — canlı test bulgusu) ve sık nedenler için ne yapılacağını söyler.
func cloudAPIError(status int, body []byte) error {
	var ge struct {
		Error struct {
			Code    json.RawMessage `json:"code"`
			Message string          `json:"message"`
			Status  string          `json:"status"`
			Errors  []struct {
				Reason string `json:"reason"`
			} `json:"errors"`
			Details []struct {
				Reason string `json:"reason"`
			} `json:"details"`
		} `json:"error"`
	}
	msg := strings.TrimSpace(string(body))
	reasons := []string{}
	if json.Unmarshal(body, &ge) == nil && ge.Error.Message != "" {
		msg = ge.Error.Message
		for _, e := range ge.Error.Errors {
			reasons = append(reasons, e.Reason)
		}
		for _, d := range ge.Error.Details {
			reasons = append(reasons, d.Reason)
		}
		reasons = append(reasons, ge.Error.Status, strings.Trim(string(ge.Error.Code), `"`))
	}
	all := strings.ToLower(strings.Join(reasons, " ") + " " + msg)
	if len(msg) > 300 {
		msg = msg[:300] + "…"
	}
	msg = strings.Join(strings.Fields(msg), " ")
	switch {
	case strings.Contains(all, "accessnotconfigured") || strings.Contains(all, "service_disabled") || strings.Contains(all, "has not been used in project"):
		return errf("Google Cloud projesinde Google Drive API kapalı. console.cloud.google.com → API'ler ve Hizmetler → Kitaplık → \"Google Drive API\" → Etkinleştir; birkaç dakika bekleyip yeniden dene. (HTTP %d)", status)
	case strings.Contains(all, "insufficientpermissions") || strings.Contains(all, "access_token_scope_insufficient") || strings.Contains(all, "insufficient authentication scopes"):
		return errf("hesap bağlanırken dosya izni verilmedi; bağlantıyı yeniden başlat ve Google'ın izin ekranında tüm kutuları işaretle (HTTP %d)", status)
	case strings.Contains(all, "storagequotaexceeded") || strings.Contains(all, "quotalimitreached"):
		return errf("bulut depolama alanı dolu (HTTP %d)", status)
	}
	return errf("bulut hizmeti hata verdi (HTTP %d): %s", status, msg)
}

func randHex(n int) string {
	b := make([]byte, n)
	_, _ = rand.Read(b)
	return hex.EncodeToString(b)
}

func destAuthStart(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Provider string `json:"provider"`
		Owner    string `json:"owner"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Owner != "" {
		if _, e := loadState(p.Owner); e != nil {
			return nil, e
		}
	}
	a := loadOAuth()
	var endpoint string
	form := url.Values{}
	switch p.Provider {
	case "gdrive":
		if a.GoogleID == "" || a.GoogleSecret == "" {
			return nil, Errf("not_configured", "Google Drive için önce uygulama kaydını tamamla (Yedekleme → Uygulama kayıtları)")
		}
		endpoint = "https://oauth2.googleapis.com/device/code"
		form.Set("client_id", a.GoogleID)
		form.Set("scope", "https://www.googleapis.com/auth/drive.file email")
	case "onedrive":
		if a.MSID == "" {
			return nil, Errf("not_configured", "OneDrive için önce uygulama kaydını tamamla (Yedekleme → Uygulama kayıtları)")
		}
		endpoint = "https://login.microsoftonline.com/common/oauth2/v2.0/devicecode"
		form.Set("client_id", a.MSID)
		form.Set("scope", "Files.ReadWrite.AppFolder offline_access User.Read")
	default:
		return nil, Errf("invalid_params", "desteklenmeyen hedef: %s", p.Provider)
	}
	var r struct {
		DeviceCode      string `json:"device_code"`
		UserCode        string `json:"user_code"`
		VerificationURL string `json:"verification_url"`
		VerificationURI string `json:"verification_uri"`
		ExpiresIn       int    `json:"expires_in"`
		Interval        int    `json:"interval"`
		Error           string `json:"error"`
		ErrorDesc       string `json:"error_description"`
	}
	if _, err := oauthPost(rctx, endpoint, form, &r); err != nil {
		return nil, Errf("failed", "bağlantı başlatılamadı: %v", err)
	}
	if r.DeviceCode == "" || r.UserCode == "" {
		return nil, Errf("failed", "bağlantı başlatılamadı: %s", firstLine(r.Error+" "+r.ErrorDesc))
	}
	vu := r.VerificationURL
	if vu == "" {
		vu = r.VerificationURI
	}
	if r.Interval < 5 {
		r.Interval = 5
	}
	pa := &pendingAuth{ID: randHex(12), Provider: p.Provider, Owner: p.Owner, DeviceCode: r.DeviceCode,
		Interval: time.Duration(r.Interval) * time.Second, Expires: time.Now().Add(time.Duration(r.ExpiresIn) * time.Second), State: "pending"}
	authMu.Lock()
	for k, v := range pendingAuths {
		if time.Now().After(v.Expires.Add(30 * time.Minute)) {
			delete(pendingAuths, k)
		}
	}
	if len(pendingAuths) > 30 {
		authMu.Unlock()
		return nil, Errf("busy", "çok fazla bekleyen bağlantı; birkaç dakika sonra dene")
	}
	pendingAuths[pa.ID] = pa
	authMu.Unlock()
	return map[string]any{"auth_id": pa.ID, "user_code": r.UserCode, "verification_url": vu, "expires_in": r.ExpiresIn, "interval": r.Interval}, nil
}

func destAuthPoll(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		AuthID string  `json:"auth_id"`
		Owner  *string `json:"owner"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	pa := ownedAuth(p.AuthID, p.Owner)
	if pa == nil {
		return nil, Errf("not_found", "bağlantı isteği bulunamadı; yeniden başlat")
	}
	if pa.State != "pending" || time.Since(pa.LastPoll) < pa.Interval {
		return map[string]any{"state": pa.State, "login": pa.Login}, nil
	}
	if time.Now().After(pa.Expires) {
		pa.State = "expired"
		return map[string]any{"state": pa.State}, nil
	}
	pa.LastPoll = time.Now()
	a := loadOAuth()
	form := url.Values{"grant_type": {"urn:ietf:params:oauth:grant-type:device_code"}, "device_code": {pa.DeviceCode}}
	endpoint := "https://oauth2.googleapis.com/token"
	if pa.Provider == "gdrive" {
		form.Set("client_id", a.GoogleID)
		form.Set("client_secret", a.GoogleSecret)
	} else {
		endpoint = "https://login.microsoftonline.com/common/oauth2/v2.0/token"
		form.Set("client_id", a.MSID)
	}
	var t oauthToken
	if _, err := oauthPost(rctx, endpoint, form, &t); err != nil {
		return map[string]any{"state": "pending"}, nil // geçici ağ hatası: sonra yeniden dene
	}
	switch t.Error {
	case "":
	case "authorization_pending":
		return map[string]any{"state": "pending"}, nil
	case "slow_down":
		pa.Interval += 5 * time.Second
		return map[string]any{"state": "pending"}, nil
	case "access_denied", "authorization_declined":
		pa.State = "denied"
		return map[string]any{"state": pa.State}, nil
	case "expired_token", "bad_verification_code":
		pa.State = "expired"
		return map[string]any{"state": pa.State}, nil
	default:
		pa.State = "error"
		return nil, Errf("failed", "izin alınamadı: %s", firstLine(t.Error+" "+t.ErrorDesc))
	}
	if t.RefreshToken == "" {
		pa.State = "error"
		return nil, Errf("failed", "izin alınamadı: yenileme jetonu gelmedi")
	}
	pa.Token = &t
	pa.Login = tokenLogin(rctx, pa.Provider, &t)
	pa.State = "ok"
	return map[string]any{"state": "ok", "login": pa.Login}, nil
}

// tokenLogin bağlanan hesabın e-postası (yalnızca gösterim için)
func tokenLogin(ctx context.Context, provider string, t *oauthToken) string {
	if provider == "gdrive" {
		parts := strings.Split(t.IDToken, ".")
		if len(parts) == 3 {
			if b, err := base64.RawURLEncoding.DecodeString(parts[1]); err == nil {
				var c struct {
					Email string `json:"email"`
				}
				if json.Unmarshal(b, &c) == nil {
					return c.Email
				}
			}
		}
		return ""
	}
	var me struct {
		Mail string `json:"mail"`
		UPN  string `json:"userPrincipalName"`
	}
	if apiJSON(ctx, "GET", "https://graph.microsoft.com/v1.0/me?$select=mail,userPrincipalName", t.AccessToken, nil, &me) == nil {
		if me.Mail != "" {
			return me.Mail
		}
		return me.UPN
	}
	return ""
}

// ------------------------------------------------------------------ hedefler

func loadDests() []BackupDest {
	out := []BackupDest{}
	if b, err := os.ReadFile(remoteDestFile); err == nil {
		_ = json.Unmarshal(b, &out)
	}
	return out
}

func saveDests(l []BackupDest) error {
	if err := os.MkdirAll(remoteDir, 0o700); err != nil {
		return err
	}
	b, _ := json.MarshalIndent(l, "", "  ")
	return writeFileAtomic(remoteDestFile, b, 0o600)
}

func updateDest(id string, fn func(*BackupDest)) {
	destMu.Lock()
	defer destMu.Unlock()
	l := loadDests()
	for i := range l {
		if l[i].ID == id {
			fn(&l[i])
			_ = saveDests(l)
			return
		}
	}
}

func findDest(id string) (BackupDest, *Error) {
	if !reDestID.MatchString(id) {
		return BackupDest{}, Errf("invalid_params", "geçersiz hedef")
	}
	for _, d := range loadDests() {
		if d.ID == id {
			return d, nil
		}
	}
	return BackupDest{}, Errf("not_found", "hedef bulunamadı")
}

// ownedDest hedefi bulur; owner verilmişse (müşteri paneli, karar #92) yalnızca o hesabın hedefi
func ownedDest(id string, owner *string) (BackupDest, *Error) {
	d, e := findDest(id)
	if e != nil {
		return d, e
	}
	if owner != nil && (*owner == "" || d.Owner != *owner) {
		return BackupDest{}, Errf("not_found", "hedef bulunamadı")
	}
	return d, nil
}

// ownedAuth bekleyen bağlantı isteğini bulur; owner verilmişse yalnızca o hesabınki
func ownedAuth(id string, owner *string) *pendingAuth {
	authMu.Lock()
	pa := pendingAuths[id]
	authMu.Unlock()
	if pa == nil || (owner != nil && (*owner == "" || pa.Owner != *owner)) {
		return nil
	}
	return pa
}

func destDir(id string) string  { return filepath.Join(remoteDir, "dest-"+id) }
func destConf(id string) string { return filepath.Join(destDir(id), "rclone.conf") }
func destPass(id string) string { return filepath.Join(destDir(id), "restic.pass") }

func resticRun(ctx context.Context, d BackupDest, timeout time.Duration, o execx.IO, args ...string) (execx.Result, error) {
	_ = os.MkdirAll(remoteCache, 0o700)
	_ = os.MkdirAll(remoteHome, 0o700)
	o.Env = append(o.Env, "RESTIC_REPOSITORY="+d.Repo, "RESTIC_PASSWORD_FILE="+destPass(d.ID), "RESTIC_CACHE_DIR="+remoteCache,
		"HOME="+remoteHome, "RCLONE_CONFIG="+destConf(d.ID))
	full := append([]string{"-o", "rclone.program=/usr/bin/rclone", "-o", "rclone.args=serve restic --stdio --config " + destConf(d.ID)}, args...)
	return execx.RunIO(ctx, timeout, o, "/usr/bin/restic", full...)
}

// rcloneRun hedefin rclone yapılandırmasıyla rclone çalıştırır (şifresiz hedefler, 0.1.5). Bulut kökü "np:" bölümüdür.
func rcloneRun(ctx context.Context, d BackupDest, timeout time.Duration, o execx.IO, args ...string) (execx.Result, error) {
	_ = os.MkdirAll(remoteHome, 0o700)
	o.Env = append(o.Env, "HOME="+remoteHome)
	return execx.RunIO(ctx, timeout, o, "/usr/bin/rclone", append([]string{"--config", destConf(d.ID)}, args...)...)
}

func rcloneErr(r execx.Result, err error) error {
	if err != nil {
		return err
	}
	if r.ExitCode != 0 {
		lines := strings.Split(strings.TrimSpace(r.Stderr), "\n")
		return errf("rclone: %s", lines[len(lines)-1])
	}
	return nil
}

func resticErr(r execx.Result, err error) error {
	if err != nil {
		return err
	}
	if r.ExitCode != 0 {
		msg := strings.TrimSpace(r.Stderr)
		lines := strings.Split(msg, "\n")
		return errf("restic: %s", lines[len(lines)-1])
	}
	return nil
}

func rcloneConf(provider string, a OAuthApps, t *oauthToken, root string, driveID, driveType string) string {
	tok, _ := json.Marshal(map[string]string{"access_token": t.AccessToken, "token_type": "Bearer", "refresh_token": t.RefreshToken,
		"expiry": time.Now().Add(time.Duration(t.ExpiresIn) * time.Second).UTC().Format(time.RFC3339)})
	var b strings.Builder
	b.WriteString("# NonePanel tarafından üretildi; rclone jetonu kendisi yeniler\n[np]\n")
	if provider == "gdrive" {
		fmt.Fprintf(&b, "type = drive\nclient_id = %s\nclient_secret = %s\nscope = drive.file\nroot_folder_id = %s\ntoken = %s\n", a.GoogleID, a.GoogleSecret, root, tok)
	} else {
		fmt.Fprintf(&b, "type = onedrive\nclient_id = %s\nclient_secret = \naccess_scopes = Files.ReadWrite.AppFolder offline_access\ndrive_id = %s\ndrive_type = %s\nroot_folder_id = %s\ntoken = %s\n", a.MSID, driveID, driveType, root, tok)
	}
	return b.String()
}

// prepareRemoteRoot sağlayıcıda NonePanel klasörünü bulur ya da oluşturur
func prepareRemoteRoot(ctx context.Context, provider string, t *oauthToken) (root, driveID, driveType string, err error) {
	if provider == "gdrive" {
		var l struct {
			Files []struct {
				ID string `json:"id"`
			} `json:"files"`
		}
		q := url.QueryEscape("name = 'NonePanel' and mimeType = 'application/vnd.google-apps.folder' and trashed = false and 'root' in parents")
		if err := apiJSON(ctx, "GET", "https://www.googleapis.com/drive/v3/files?q="+q+"&fields=files(id)", t.AccessToken, nil, &l); err != nil {
			return "", "", "", err
		}
		if len(l.Files) > 0 {
			return l.Files[0].ID, "", "", nil
		}
		var f struct {
			ID string `json:"id"`
		}
		err := apiJSON(ctx, "POST", "https://www.googleapis.com/drive/v3/files?fields=id", t.AccessToken, map[string]any{"name": "NonePanel", "mimeType": "application/vnd.google-apps.folder"}, &f)
		return f.ID, "", "", err
	}
	var it struct {
		ID              string `json:"id"`
		ParentReference struct {
			DriveID   string `json:"driveId"`
			DriveType string `json:"driveType"`
		} `json:"parentReference"`
	}
	if err := apiJSON(ctx, "GET", "https://graph.microsoft.com/v1.0/me/drive/special/approot", t.AccessToken, nil, &it); err != nil {
		return "", "", "", err
	}
	if it.ID == "" || it.ParentReference.DriveID == "" {
		return "", "", "", errf("OneDrive uygulama klasörü alınamadı")
	}
	return it.ID, it.ParentReference.DriveID, it.ParentReference.DriveType, nil
}

type destParams struct {
	Name        string   `json:"name"`
	Enabled     bool     `json:"enabled"`
	Time        string   `json:"time"`
	KeepDaily   int      `json:"keep_daily"`
	KeepWeekly  int      `json:"keep_weekly"`
	KeepMonthly int      `json:"keep_monthly"`
	AllAccounts bool     `json:"all_accounts"`
	Accounts    []string `json:"accounts"`
	Server      bool     `json:"server"`
}

func (p *destParams) check(owner string) *Error {
	p.Name = strings.TrimSpace(p.Name)
	if r := []rune(p.Name); len(r) < 1 || len(r) > 60 || strings.ContainsAny(p.Name, "\x00\r\n") {
		return Errf("invalid_params", "ad 1–60 karakter olmalı")
	}
	if !reBackupTime.MatchString(p.Time) {
		return Errf("invalid_params", "saat SS:DD biçiminde olmalı")
	}
	if p.KeepDaily < 0 || p.KeepDaily > 90 || p.KeepWeekly < 0 || p.KeepWeekly > 52 || p.KeepMonthly < 0 || p.KeepMonthly > 36 || p.KeepDaily+p.KeepWeekly+p.KeepMonthly == 0 {
		return Errf("invalid_params", "saklama: günlük 0–90, haftalık 0–52, aylık 0–36 ve en az biri 0'dan büyük olmalı")
	}
	if owner != "" {
		p.AllAccounts, p.Accounts, p.Server = false, []string{owner}, false
		return nil
	}
	states, _ := allStates()
	known := map[string]bool{}
	for _, st := range states {
		known[st.Username] = true
	}
	acc := []string{}
	for _, a := range p.Accounts {
		if !known[a] {
			return Errf("not_found", "hesap yok: %s", a)
		}
		acc = append(acc, a)
	}
	sort.Strings(acc)
	p.Accounts = acc
	if !p.AllAccounts && len(acc) == 0 && !p.Server {
		return Errf("invalid_params", "en az bir hesap ya da sunucu ayarları seçilmeli")
	}
	return nil
}

func destCreate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		destParams
		AuthID   string  `json:"auth_id"`
		Folder   string  `json:"folder"`
		Password string  `json:"password"` // var olan bir depoya bağlanırken
		Owner    *string `json:"owner"`
		Encrypt  *bool   `json:"encrypt"` // varsayılan true; false = şifresiz arşivler (0.1.5)
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	pa := ownedAuth(p.AuthID, p.Owner)
	if pa == nil || pa.State != "ok" || pa.Token == nil {
		return nil, Errf("invalid_params", "önce hesabınla bağlantıyı tamamla")
	}
	if e := p.check(pa.Owner); e != nil {
		return nil, e
	}
	if p.Folder == "" {
		h, _ := os.Hostname()
		p.Folder = strings.Map(func(r rune) rune {
			if strings.ContainsRune("abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789.-_", r) {
				return r
			}
			return '-'
		}, h)
		if pa.Owner != "" {
			p.Folder += "-" + pa.Owner
		}
	}
	if !reFolder.MatchString(p.Folder) {
		return nil, Errf("invalid_params", "klasör adı yalnızca harf, rakam, nokta, tire ve alt çizgi içerebilir")
	}
	ctx, cancel := detached(rctx)
	defer cancel()
	root, driveID, driveType, err := prepareRemoteRoot(ctx, pa.Provider, pa.Token)
	if err != nil {
		return nil, Errf("failed", "bulut klasörü hazırlanamadı: %v", err)
	}
	d := BackupDest{ID: randHex(6), Name: p.Name, Provider: pa.Provider, Owner: pa.Owner, Login: pa.Login, Folder: p.Folder,
		Repo: "rclone:np:" + p.Folder, Enabled: p.Enabled, Time: p.Time, KeepDaily: p.KeepDaily, KeepWeekly: p.KeepWeekly, KeepMonthly: p.KeepMonthly,
		AllAccounts: p.AllAccounts, Accounts: p.Accounts, Server: p.Server, Created: time.Now().UTC()}
	if err := os.MkdirAll(destDir(d.ID), 0o700); err != nil {
		return nil, Errf("failed", "%v", err)
	}
	cleanup := func() { _ = os.RemoveAll(destDir(d.ID)) }
	if err := os.WriteFile(destConf(d.ID), []byte(rcloneConf(pa.Provider, loadOAuth(), pa.Token, root, driveID, driveType)), 0o600); err != nil {
		cleanup()
		return nil, Errf("failed", "%v", err)
	}
	if p.Encrypt != nil && !*p.Encrypt {
		d.Plain, d.Repo = true, ""
		// klasörde restic deposu varsa karışmasın
		if r, err := rcloneRun(ctx, d, 2*time.Minute, execx.IO{}, "lsf", "--max-depth", "1", "np:"+d.Folder); err == nil && r.ExitCode == 0 {
			for _, l := range strings.Split(r.Stdout, "\n") {
				if strings.TrimSpace(l) == "config" || strings.TrimSpace(l) == "keys/" {
					cleanup()
					return nil, Errf("exists", "bu klasörde şifreli bir yedek deposu var; şifresiz yedek için başka bir klasör adı seç")
				}
			}
		}
		if r, err := rcloneRun(ctx, d, 2*time.Minute, execx.IO{}, "mkdir", "np:"+d.Folder); err != nil || r.ExitCode != 0 {
			cleanup()
			return nil, Errf("failed", "bulut klasörü oluşturulamadı: %s", firstLine(r.Stderr))
		}
		destMu.Lock()
		l := append(loadDests(), d)
		err = saveDests(l)
		destMu.Unlock()
		if err != nil {
			cleanup()
			return nil, Errf("failed", "%v", err)
		}
		authMu.Lock()
		delete(pendingAuths, p.AuthID)
		authMu.Unlock()
		return map[string]any{"id": d.ID, "plain": true}, nil
	}
	pass, generated := strings.TrimSpace(p.Password), false
	if pass == "" {
		b := make([]byte, 24)
		_, _ = rand.Read(b)
		pass, generated = base64.RawURLEncoding.EncodeToString(b), true
	}
	if err := os.WriteFile(destPass(d.ID), []byte(pass+"\n"), 0o600); err != nil {
		cleanup()
		return nil, Errf("failed", "%v", err)
	}
	if generated {
		r, err := resticRun(ctx, d, 5*time.Minute, execx.IO{}, "init")
		if e := resticErr(r, err); e != nil {
			cleanup()
			if strings.Contains(r.Stderr, "already") {
				return nil, Errf("exists", "bu klasörde zaten bir yedek var; ona bağlanmak için şifre anahtarını gir ya da başka bir klasör adı seç")
			}
			return nil, Errf("failed", "yedek deposu oluşturulamadı: %v", e)
		}
	} else {
		r, err := resticRun(ctx, d, 5*time.Minute, execx.IO{}, "cat", "config")
		if e := resticErr(r, err); e != nil {
			cleanup()
			return nil, Errf("failed", "var olan yedeğe bağlanılamadı (şifre anahtarı ya da klasör yanlış): %v", e)
		}
	}
	destMu.Lock()
	l := append(loadDests(), d)
	err = saveDests(l)
	destMu.Unlock()
	if err != nil {
		cleanup()
		return nil, Errf("failed", "%v", err)
	}
	authMu.Lock()
	delete(pendingAuths, p.AuthID)
	authMu.Unlock()
	out := map[string]any{"id": d.ID}
	if generated {
		out["password"] = pass
	}
	return out, nil
}

func destView(ctx context.Context, d BackupDest) map[string]any {
	b, _ := json.Marshal(d)
	m := map[string]any{}
	_ = json.Unmarshal(b, &m)
	m["last_error"] = ""
	if d.LastError != nil {
		m["last_error"] = d.LastError.Text(ctx)
	}
	return m
}

func destList(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Owner *string `json:"owner"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	out := []map[string]any{}
	for _, d := range loadDests() {
		if p.Owner != nil && d.Owner != *p.Owner {
			continue
		}
		out = append(out, destView(ctx, d))
	}
	cfg, _ := oauthGet(ctx, nil)
	return map[string]any{"destinations": out, "oauth": cfg}, nil
}

func destUpdate(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		destParams
		ID    string  `json:"id"`
		Owner *string `json:"owner"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	d, e := ownedDest(p.ID, p.Owner)
	if e != nil {
		return nil, e
	}
	if e := p.check(d.Owner); e != nil {
		return nil, e
	}
	updateDest(d.ID, func(x *BackupDest) {
		x.Name, x.Enabled, x.Time, x.KeepDaily, x.KeepWeekly, x.KeepMonthly = p.Name, p.Enabled, p.Time, p.KeepDaily, p.KeepWeekly, p.KeepMonthly
		x.AllAccounts, x.Accounts, x.Server = p.AllAccounts, p.Accounts, p.Server
	})
	d, _ = findDest(d.ID)
	return destView(rctx, d), nil
}

func destDelete(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID    string  `json:"id"`
		Owner *string `json:"owner"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	d, e := ownedDest(p.ID, p.Owner)
	if e != nil {
		return nil, e
	}
	backupMu.Lock()
	busy := backupCur != nil && backupCur.Run == "dest:"+d.ID
	backupMu.Unlock()
	if busy {
		return nil, Errf("busy", "bu hedefte şu an bir iş sürüyor")
	}
	destMu.Lock()
	l := loadDests()
	out := l[:0]
	for _, x := range l {
		if x.ID != d.ID {
			out = append(out, x)
		}
	}
	err := saveDests(out)
	destMu.Unlock()
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	_ = os.RemoveAll(destDir(d.ID))
	return map[string]any{"deleted": d.ID}, nil
}

// ------------------------------------------------------------------ yedek alma

func destAccounts(d BackupDest) ([]AccountState, error) {
	states, err := allStates()
	if err != nil {
		return nil, err
	}
	if d.AllAccounts && d.Owner == "" {
		excl := map[string]bool{}
		for _, x := range loadBackup().Exclude {
			excl[x] = true
		}
		out := []AccountState{}
		for _, st := range states {
			if !excl[st.Username] {
				out = append(out, st)
			}
		}
		return out, nil
	}
	want := map[string]bool{}
	for _, a := range d.Accounts {
		want[a] = true
	}
	out := []AccountState{}
	for _, st := range states {
		if want[st.Username] {
			out = append(out, st)
		}
	}
	return out, nil
}

type resticSummary struct {
	MessageType string `json:"message_type"`
	DataAdded   int64  `json:"data_added"`
	TotalBytes  int64  `json:"total_bytes_processed"`
	SnapshotID  string `json:"snapshot_id"`
}

func resticBackup(ctx context.Context, d BackupDest, tags []string, excludes []string, paths ...string) (resticSummary, []Msg, error) {
	h, _ := os.Hostname()
	args := []string{"backup", "--json", "--host", h, "--tag", "np"}
	for _, t := range tags {
		args = append(args, "--tag", t)
	}
	for _, x := range excludes {
		args = append(args, "--exclude", x)
	}
	pr, pw := io.Pipe()
	sum := resticSummary{}
	done := make(chan struct{})
	go func() {
		sc := bufio.NewScanner(pr)
		sc.Buffer(make([]byte, 1<<20), 1<<20)
		for sc.Scan() {
			var s resticSummary
			if json.Unmarshal(sc.Bytes(), &s) == nil && s.MessageType == "summary" {
				sum = s
			}
		}
		_, _ = io.Copy(io.Discard, pr)
		close(done)
	}()
	r, err := resticRun(ctx, d, 24*time.Hour, execx.IO{Stdout: pw, Low: true}, append(args, paths...)...)
	pw.Close()
	<-done
	warns := []Msg{}
	if err == nil && r.ExitCode == 3 { // bazı dosyalar okunamadı; anlık görüntü yine oluştu
		warns = append(warns, newMsg("bazı dosyalar okunamadı: %s", firstLine(r.Stderr)))
		return sum, warns, nil
	}
	return sum, warns, resticErr(r, err)
}

func startDestBackup(d BackupDest, manual bool, only []string) (*BackupJob, *Error) {
	title := newMsg("%s: zamanlanmış dış yedek", d.Name)
	if manual {
		title = newMsg("%s: elle dış yedek", d.Name)
	}
	list, err := destAccounts(d)
	if err != nil {
		return nil, Errf("internal", "%v", err)
	}
	if len(only) > 0 {
		want := map[string]bool{}
		for _, a := range only {
			want[a] = true
		}
		f := list[:0]
		for _, st := range list {
			if want[st.Username] {
				f = append(f, st)
			}
		}
		list = f
	}
	j, e := newJob("backup", title, d.Owner)
	if e != nil {
		return nil, e
	}
	backupMu.Lock()
	j.Run = "dest:" + d.ID
	backupMu.Unlock()
	go func() {
		ctx := backupBase
		state := "ok"
		var lastErr *Msg
		defer func() {
			if r := recover(); r != nil {
				j.logf("beklenmeyen hata: %v", r)
				state = "failed"
			}
			now := time.Now().UTC()
			updateDest(d.ID, func(x *BackupDest) {
				x.LastRun, x.LastState, x.LastError = &now, state, lastErr
			})
			j.finish(state)
		}()
		j.logf("dış yedek başladı: %s (%s, %s)", d.Name, d.Provider, d.Login)
		failed, warned := 0, 0
		stageRoot := filepath.Join(remoteStage, d.ID)
		_ = os.MkdirAll(stageRoot, 0o700)
		defer os.RemoveAll(stageRoot)
		s := loadBackup()
		for i, st := range list {
			j.progress("%d/%d %s", i+1, len(list), st.Username)
			t0 := time.Now()
			if d.Plain { // şifresiz: arşiv olarak (0.1.5)
				size, warns, err := plainBackupAccount(ctx, j, d, stageRoot, st, s.Files || d.Owner != "")
				if err != nil {
					failed++
					lastErr = msgFromErr(err)
					j.logf("%s: BAŞARISIZ: %v", st.Username, err)
					continue
				}
				if len(warns) > 0 {
					warned++
					for _, w := range warns {
						j.logf("%s: uyarı: %s", st.Username, w)
					}
				}
				j.logf("%s: tamam (şifresiz arşiv, %s, %s)", st.Username, humanBytes(size), time.Since(t0).Round(time.Second).String())
				continue
			}
			stage := filepath.Join(stageRoot, st.Username)
			_, warns, err := stageAccount(ctx, j, stage, st, true)
			if err != nil {
				failed++
				lastErr = msgFromErr(err)
				j.logf("%s: BAŞARISIZ: %v", st.Username, err)
				continue
			}
			paths := []string{stage}
			if s.Files || d.Owner != "" {
				paths = append(paths, filepath.Join(homeRoot, st.Username))
			}
			sum, w2, err := resticBackup(ctx, d, []string{"account:" + st.Username}, []string{filepath.Join(homeRoot, st.Username, "tmp")}, paths...)
			_ = os.RemoveAll(stage)
			warns = append(warns, w2...)
			if err != nil {
				failed++
				lastErr = msgFromErr(err)
				j.logf("%s: BAŞARISIZ: %v", st.Username, err)
				continue
			}
			if len(warns) > 0 {
				warned++
				for _, w := range warns {
					j.logf("%s: uyarı: %s", st.Username, w)
				}
			}
			j.logf("%s: tamam (%s işlendi, %s yeni veri gönderildi, %s)", st.Username, humanBytes(sum.TotalBytes), humanBytes(sum.DataAdded), time.Since(t0).Round(time.Second).String())
		}
		if d.Plain && d.Server && d.Owner == "" && len(only) == 0 {
			j.progress("sunucu ayarları")
			size, warns, err := plainBackupServer(ctx, d, stageRoot)
			if err != nil {
				failed++
				lastErr = msgFromErr(err)
				j.logf("sunucu ayarları: BAŞARISIZ: %v", err)
			} else {
				for _, w := range warns {
					j.logf("%s: uyarı: %s", "server", w)
				}
				j.logf("sunucu ayarları: tamam (şifresiz arşiv, %s)", humanBytes(size))
			}
		} else if d.Server && d.Owner == "" && len(only) == 0 {
			j.progress("sunucu ayarları")
			stage := filepath.Join(stageRoot, "_server")
			warns := stageServer(ctx, stage)
			paths := []string{stage}
			for _, p := range serverPaths() {
				paths = append(paths, "/"+p)
			}
			sum, w2, err := resticBackup(ctx, d, []string{"server"}, []string{"/var/lib/nonepanel/geoip"}, paths...)
			warns = append(warns, w2...)
			if err != nil {
				failed++
				lastErr = msgFromErr(err)
				j.logf("sunucu ayarları: BAŞARISIZ: %v", err)
			} else {
				for _, w := range warns {
					j.logf("%s: uyarı: %s", "server", w)
				}
				j.logf("sunucu ayarları: tamam (%s)", humanBytes(sum.DataAdded))
			}
		}
		if d.Plain {
			j.progress("eski yedekler temizleniyor")
			if n, err := plainPrune(ctx, d); err != nil {
				warned++
				j.logf("saklama uygulanamadı: %v", err)
			} else if n > 0 {
				j.logf("saklama: %d eski arşiv silindi", n)
			}
			if sz, ok := plainSize(ctx, d); ok {
				updateDest(d.ID, func(x *BackupDest) { x.Size = sz })
				j.logf("buluttaki toplam boyut: %s", humanBytes(sz))
			}
			if failed > 0 && failed >= len(list)+1 {
				state = "failed"
			} else if failed > 0 || warned > 0 {
				state = "partial"
			}
			j.logf("bitti: %d hesap, %d başarısız, %d uyarılı", len(list), failed, warned)
			return
		}
		// saklama: hesap/sunucu başına (etiket + sunucu adı grubu)
		j.progress("eski yedekler temizleniyor")
		args := []string{"forget", "--prune", "--tag", "np", "--group-by", "host,tags"}
		if d.KeepDaily > 0 {
			args = append(args, "--keep-daily", strconv.Itoa(d.KeepDaily))
		}
		if d.KeepWeekly > 0 {
			args = append(args, "--keep-weekly", strconv.Itoa(d.KeepWeekly))
		}
		if d.KeepMonthly > 0 {
			args = append(args, "--keep-monthly", strconv.Itoa(d.KeepMonthly))
		}
		if r, err := resticRun(ctx, d, 12*time.Hour, execx.IO{Low: true}, args...); resticErr(r, err) != nil {
			warned++
			j.logf("saklama uygulanamadı: %v", resticErr(r, err))
		}
		// haftada bir bütünlük denetimi
		if d.LastCheck == nil || time.Since(*d.LastCheck) > 7*24*time.Hour {
			j.progress("bütünlük denetimi")
			r, err := resticRun(ctx, d, 12*time.Hour, execx.IO{Low: true}, "check")
			if e := resticErr(r, err); e != nil {
				failed++
				lastErr = msgFromErr(e)
				j.logf("bütünlük denetimi BAŞARISIZ: %v", e)
			} else {
				now := time.Now().UTC()
				updateDest(d.ID, func(x *BackupDest) { x.LastCheck = &now })
				j.logf("bütünlük denetimi: sorun yok")
			}
		}
		if r, err := resticRun(ctx, d, time.Hour, execx.IO{}, "stats", "--json", "--mode", "raw-data"); err == nil && r.ExitCode == 0 {
			var st struct {
				TotalSize int64 `json:"total_size"`
			}
			if json.Unmarshal([]byte(r.Stdout), &st) == nil {
				updateDest(d.ID, func(x *BackupDest) { x.Size = st.TotalSize })
				j.logf("buluttaki toplam boyut: %s", humanBytes(st.TotalSize))
			}
		}
		if failed > 0 && failed >= len(list)+1 {
			state = "failed"
		} else if failed > 0 || warned > 0 {
			state = "partial"
		}
		j.logf("bitti: %d hesap, %d başarısız, %d uyarılı", len(list), failed, warned)
	}()
	return j, nil
}

func destRunOp(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID       string   `json:"id"`
		Accounts []string `json:"accounts"`
		Owner    *string  `json:"owner"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	d, e := ownedDest(p.ID, p.Owner)
	if e != nil {
		return nil, e
	}
	j, e := startDestBackup(d, true, p.Accounts)
	if e != nil {
		return nil, e
	}
	return map[string]any{"job": j.ID}, nil
}

type resticSnap struct {
	ID      string    `json:"id"`
	ShortID string    `json:"short_id"`
	Time    time.Time `json:"time"`
	Host    string    `json:"hostname"`
	Tags    []string  `json:"tags"`
	Paths   []string  `json:"paths"`
	Summary *struct {
		Total int64 `json:"total_bytes_processed"`
		Added int64 `json:"data_added"`
	} `json:"summary"`
}

func listSnaps(ctx context.Context, d BackupDest, account string) ([]resticSnap, error) {
	if d.Plain {
		return plainSnaps(ctx, d, account)
	}
	args := []string{"snapshots", "--json", "--tag", "np"}
	if account != "" {
		args = []string{"snapshots", "--json", "--tag", "np,account:" + account}
	}
	r, err := resticRun(ctx, d, 10*time.Minute, execx.IO{}, args...)
	if e := resticErr(r, err); e != nil {
		return nil, e
	}
	out := []resticSnap{}
	if err := json.Unmarshal([]byte(r.Stdout), &out); err != nil {
		return nil, err
	}
	sort.Slice(out, func(i, j int) bool { return out[i].Time.After(out[j].Time) })
	return out, nil
}

func destSnapshots(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID      string  `json:"id"`
		Account string  `json:"account"`
		Owner   *string `json:"owner"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	d, e := ownedDest(p.ID, p.Owner)
	if e != nil {
		return nil, e
	}
	if p.Account != "" && validate.Username(p.Account) != nil {
		return nil, Errf("invalid_params", "geçersiz hesap")
	}
	if d.Owner != "" {
		p.Account = d.Owner
	}
	snaps, err := listSnaps(rctx, d, p.Account)
	if err != nil {
		return nil, Errf("failed", "yedekler listelenemedi: %v", err)
	}
	out := []map[string]any{}
	for _, s := range snaps {
		kind, acct := "", ""
		for _, t := range s.Tags {
			if a, ok := strings.CutPrefix(t, "account:"); ok {
				kind, acct = "account", a
			} else if t == "server" {
				kind = "server"
			}
		}
		m := map[string]any{"id": s.ID, "short_id": s.ShortID, "time": s.Time, "host": s.Host, "kind": kind, "account": acct, "size": int64(0)}
		if s.Summary != nil {
			m["size"] = s.Summary.Total
		}
		out = append(out, m)
	}
	return map[string]any{"snapshots": out}, nil
}

// ------------------------------------------------------------------ geri yükleme

func destRestoreOp(rctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		ID       string  `json:"id"`
		Snapshot string  `json:"snapshot"`
		What     string  `json:"what"` // all | files | db
		Path     string  `json:"path"`
		DB       string  `json:"db"`
		Owner    *string `json:"owner"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	d, e := ownedDest(p.ID, p.Owner)
	if e != nil {
		return nil, e
	}
	if !reSnapID.MatchString(p.Snapshot) {
		return nil, Errf("invalid_params", "geçersiz yedek: %s", p.Snapshot)
	}
	if !reRelPath.MatchString(p.Path) || strings.Contains(p.Path, "..") {
		return nil, Errf("invalid_params", "geçersiz yol")
	}
	rel := strings.Trim(filepath.Clean("/"+p.Path), "/")
	ctx, cancel := context.WithTimeout(rctx, 5*time.Minute)
	defer cancel()
	snaps, err := listSnaps(ctx, d, "")
	if err != nil {
		return nil, Errf("failed", "yedekler listelenemedi: %v", err)
	}
	var snap *resticSnap
	for i := range snaps {
		if snaps[i].ID == p.Snapshot || snaps[i].ShortID == p.Snapshot {
			snap = &snaps[i]
		}
	}
	if snap == nil {
		return nil, Errf("not_found", "yedek bulunamadı: %s", p.Snapshot)
	}
	acct := ""
	for _, t := range snap.Tags {
		if a, ok := strings.CutPrefix(t, "account:"); ok {
			acct = a
		}
	}
	if acct == "" || (d.Owner != "" && acct != d.Owner) {
		return nil, Errf("invalid_params", "bu yedek bir hesaba ait değil")
	}
	st, e := loadState(acct)
	if e != nil {
		return nil, e
	}
	if d.Plain {
		return plainRestoreStart(d, *snap, st, p.What, rel, p.DB)
	}
	// anlık görüntüdeki aşama dizini (yedeğin alındığı hedefin kimliğiyle)
	stage := ""
	for _, pp := range snap.Paths {
		if strings.HasPrefix(pp, remoteStage+"/") {
			stage = pp
		}
	}
	var dbs []string
	switch p.What {
	case "files":
	case "db":
		if !strings.HasPrefix(strings.TrimPrefix(p.DB, "pg:"), acct+"_") || stage == "" {
			return nil, Errf("not_found", "bu yedekte %s veritabanı yok", p.DB)
		}
		dbs = []string{p.DB}
	case "all":
		rel = ""
		if stage != "" {
			r, err := resticRun(ctx, d, 5*time.Minute, execx.IO{}, "ls", "--json", snap.ID, stage+"/db")
			if err == nil && r.ExitCode == 0 {
				for _, line := range strings.Split(r.Stdout, "\n") {
					var n struct {
						Type string `json:"type"`
						Name string `json:"name"`
					}
					if json.Unmarshal([]byte(line), &n) == nil && n.Type == "file" {
						if name := dbNameFromEntry(n.Name); name != "" {
							dbs = append(dbs, name)
						}
					}
				}
			}
		}
	default:
		return nil, Errf("invalid_params", "geçersiz geri yükleme türü")
	}
	j, e := newJob("restore", newMsg("%s geri yükleme (%s, %s)", acct, d.Name, snap.Time.In(time.Local).Format("2006-01-02 15:04")), acct)
	if e != nil {
		return nil, e
	}
	backupMu.Lock()
	j.Run = "dest:" + d.ID
	backupMu.Unlock()
	dump := func(path string, fn func(io.Reader) error, tarMode bool) error {
		pr, pw := io.Pipe()
		errc := make(chan error, 1)
		go func() {
			args := []string{"dump", snap.ID, path}
			if tarMode {
				args = []string{"dump", "-a", "tar", snap.ID, path}
			}
			r, err := resticRun(backupBase, d, 24*time.Hour, execx.IO{Stdout: pw, Low: true}, args...)
			e := resticErr(r, err)
			pw.CloseWithError(e)
			errc <- e
		}()
		ferr := fn(pr)
		pr.CloseWithError(io.ErrClosedPipe)
		if derr := <-errc; derr != nil {
			return derr
		}
		return ferr
	}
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
		failed := 0
		if p.What == "files" || p.What == "all" {
			j.progress("dosyalar")
			src := filepath.Join(homeRoot, acct)
			what := "tüm dosyalar"
			if rel != "" {
				src, what = filepath.Join(src, rel), rel
			}
			var err error
			if rel != "" && resticIsFile(ctx, d, snap.ID, src) {
				// tek dosya (0.1.5, canlı test bulgusu): restic tek dosyayı tar olarak değil düz içerik olarak verir;
				// dosya yöneticisiyle hesabın kendi kimliğiyle yazılır (bağlantı izlenmez, hesap dışına çıkılmaz)
				err = dump(src, func(r io.Reader) error {
					if _, fe := runFM(ctx, st, fm.Request{Op: "upload", Path: rel, Overwrite: true}, r, nil, 2*time.Hour); fe != nil {
						return errf("%s", fe.Message)
					}
					return nil
				}, false)
			} else {
				err = dump(src, func(r io.Reader) error { return restoreTar(ctx, r, st, rel) }, true)
			}
			if err != nil {
				failed++
				j.logf("dosyalar (%s): BAŞARISIZ: %v", what, err)
			} else {
				j.logf("dosyalar (%s): geri yüklendi", what)
			}
		}
		for _, db := range dbs {
			j.progress("%s", db)
			users, file := dbEntryPaths(db)
			err := restoreDBFrom(ctx, j, st, db,
				func(fn func(io.Reader) error) error { return dump(stage+"/"+users, fn, false) },
				func(fn func(io.Reader) error) error { return dump(stage+"/"+file, fn, false) })
			if err != nil {
				failed++
				j.logf("%s: BAŞARISIZ: %v", db, err)
			} else {
				j.logf("%s: geri yüklendi", db)
			}
		}
		if failed > 0 {
			state = "failed"
			if p.What == "all" && failed < 1+len(dbs) {
				state = "partial"
			}
		}
	}()
	return map[string]any{"job": j.ID}, nil
}

// destSchedule zamanlayıcıdan dakikada bir çağrılır
func destSchedule() {
	now := time.Now()
	day := now.Format("2006-01-02")
	for _, d := range loadDests() {
		if !d.Enabled || now.Format("15:04") < d.Time || d.LastDay == day {
			continue
		}
		if _, e := startDestBackup(d, false, nil); e != nil {
			return // başka iş sürüyor: sonraki dakika
		}
		updateDest(d.ID, func(x *BackupDest) { x.LastDay = day })
		return
	}
}

// resticIsFile anlık görüntüdeki yol tek bir dosya mı (klasör değil)
func resticIsFile(ctx context.Context, d BackupDest, snap, path string) bool {
	r, err := resticRun(ctx, d, 5*time.Minute, execx.IO{}, "ls", "--json", snap, path)
	if err != nil || r.ExitCode != 0 {
		return false
	}
	for _, line := range strings.Split(r.Stdout, "\n") {
		var n struct {
			Type string `json:"type"`
			Path string `json:"path"`
		}
		if json.Unmarshal([]byte(line), &n) == nil && n.Path == path {
			return n.Type == "file"
		}
	}
	return false
}
