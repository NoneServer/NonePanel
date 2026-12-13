package ops

// Hesap günlükleri (Faz 4: yapay zekâ asistanı ve müşteri paneli için). Yalnızca sabit yollar okunur:
//   access/error → /var/log/nginx/vhosts/<hesap>.{access,error}.log (nginx'e ait, root okur)
//   php          → ~/logs/php-error.log (hesaba ait)
//   apache       → ~/logs/apache-error.log (hesaba ait)
// Hesabın klasöründeki dosyalarda bağlantı izlenmez ve yalnızca sahibi hesap olan düz dosya okunur (hesap
// php-error.log'u /etc/shadow'a bağlantı yapsa bile root onu okumaz). Dosyanın en fazla son 2 MB'ı taranır.

import (
	"context"
	"encoding/json"
	"os"
	"path/filepath"
	"strings"
	"syscall"
)

func init() {
	register(Op{Name: "logs.account", ReadOnly: true, Run: logsAccount})
}

// tailSafe dosyanın son satırları; owner >= 0 ise sahibi o uid olmalı. grep büyük/küçük harf duyarsız.
func tailSafe(path string, owner, n int, grep string) ([]string, bool, error) {
	f, err := os.OpenFile(path, os.O_RDONLY|syscall.O_NOFOLLOW|syscall.O_NONBLOCK, 0)
	if err != nil {
		if os.IsNotExist(err) {
			return []string{}, false, nil
		}
		return nil, false, err
	}
	defer f.Close()
	var st syscall.Stat_t
	if err := syscall.Fstat(int(f.Fd()), &st); err != nil {
		return nil, false, err
	}
	if st.Mode&syscall.S_IFMT != syscall.S_IFREG || (owner >= 0 && int(st.Uid) != owner) {
		return nil, false, errf("günlük dosyası güvenli değil (düz dosya değil ya da sahibi hesap değil)")
	}
	const max = 2 << 20
	off := st.Size - max
	if off < 0 {
		off = 0
	}
	b := make([]byte, st.Size-off)
	k, _ := f.ReadAt(b, off)
	all := strings.Split(strings.TrimRight(string(b[:k]), "\n"), "\n")
	if off > 0 && len(all) > 0 {
		all = all[1:] // yarım satır
	}
	g := strings.ToLower(grep)
	out := []string{}
	for i := len(all) - 1; i >= 0 && len(out) < n; i-- {
		l := all[i]
		if strings.TrimSpace(l) == "" || (g != "" && !strings.Contains(strings.ToLower(l), g)) {
			continue
		}
		if len(l) > 600 {
			l = l[:600] + "…"
		}
		out = append(out, l)
	}
	for i, j := 0, len(out)-1; i < j; i, j = i+1, j-1 {
		out[i], out[j] = out[j], out[i]
	}
	return out, off > 0, nil
}

func logsAccount(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Username string `json:"username"`
		Kind     string `json:"kind"` // access | error | php | apache
		Lines    int    `json:"lines"`
		Grep     string `json:"grep"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	s, e := loadState(p.Username)
	if e != nil {
		return nil, e
	}
	if p.Lines <= 0 {
		p.Lines = 100
	}
	if p.Lines > 500 {
		p.Lines = 500
	}
	if len(p.Grep) > 200 {
		return nil, Errf("invalid_params", "arama metni çok uzun")
	}
	var path string
	owner := -1
	switch p.Kind {
	case "access", "error":
		path = filepath.Join("/var/log/nginx/vhosts", s.Username+"."+p.Kind+".log")
	case "php":
		path, owner = filepath.Join(homeRoot, s.Username, "logs", "php-error.log"), s.UID
	case "apache":
		path, owner = apacheLog(s.Username), s.UID
	default:
		return nil, Errf("invalid_params", "günlük türü access, error, php ya da apache olmalı")
	}
	lines, truncated, err := tailSafe(path, owner, p.Lines, p.Grep)
	if err != nil {
		return nil, Errf("failed", "%v", err)
	}
	return map[string]any{"kind": p.Kind, "lines": lines, "partial": truncated}, nil
}
