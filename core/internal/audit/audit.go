// Package audit her isteği JSON Lines olarak kaydeder; gizli alanları maskeler.
package audit

import (
	"encoding/json"
	"os"
	"path/filepath"
	"regexp"
	"strings"
	"sync"
	"time"
)

type Entry struct {
	At         time.Time       `json:"at"`
	RequestID  string          `json:"request_id"`
	Op         string          `json:"op"`
	Transport  string          `json:"transport"`       // socket | mtls
	Peer       string          `json:"peer"`            // istemci sertifika CN'i veya yerel uid
	Actor      string          `json:"actor,omitempty"` // panel kullanıcısı (panelin bildirdiği)
	Params     json.RawMessage `json:"params,omitempty"`
	Result     string          `json:"result"` // success | failure | rejected | replay
	ErrorCode  string          `json:"error_code,omitempty"`
	DurationMs int64           `json:"duration_ms"`
}

type Logger struct {
	mu sync.Mutex
	f  *os.File
}

func Open(path string) (*Logger, error) {
	if err := os.MkdirAll(filepath.Dir(path), 0o750); err != nil {
		return nil, err
	}
	f, err := os.OpenFile(path, os.O_APPEND|os.O_CREATE|os.O_WRONLY, 0o640)
	if err != nil {
		return nil, err
	}
	return &Logger{f: f}, nil
}

func (l *Logger) Write(e Entry) {
	e.Params = Mask(e.Params)
	b, _ := json.Marshal(e)
	l.mu.Lock()
	defer l.mu.Unlock()
	_, _ = l.f.Write(append(b, '\n'))
	_ = l.f.Sync()
}

var secretWords = []string{"password", "passwd", "secret", "token", "key", "private", "content"} // content: dosya yöneticisinde kaydedilen dosya (ör. wp-config.php)

// Mask, anahtar adında gizli bir kelime geçen tüm değerleri "***" yapar (iç içe yapılar dahil).
func Mask(raw json.RawMessage) json.RawMessage {
	if len(raw) == 0 {
		return raw
	}
	var v any
	if json.Unmarshal(raw, &v) != nil {
		return json.RawMessage(`"<geçersiz json>"`)
	}
	b, _ := json.Marshal(maskValue(v))
	return b
}

func maskValue(v any) any {
	switch t := v.(type) {
	case map[string]any:
		for k, val := range t {
			// "key" bileşen, ayar gibi bir adı da taşıyabilir (component.install {"key":"mail"}): kısa küçük harfli ad gizli değildir
			if strings.EqualFold(k, "key") {
				if str, ok := val.(string); ok && reIdent.MatchString(str) {
					continue
				}
			}
			if isSecret(k) {
				t[k] = "***"
			} else {
				t[k] = maskValue(val)
			}
		}
	case []any:
		for i := range t {
			t[i] = maskValue(t[i])
		}
	}
	return v
}

var reIdent = regexp.MustCompile(`^[a-z][a-z0-9_.-]{0,31}$`)

func isSecret(k string) bool {
	lk := strings.ToLower(k)
	if lk == "pass" || strings.HasSuffix(lk, "_pass") || strings.HasPrefix(lk, "pass_") { // admin_pass, db_pass (karar #149)
		return true
	}
	for _, s := range secretWords {
		if strings.Contains(lk, s) {
			return true
		}
	}
	return false
}
