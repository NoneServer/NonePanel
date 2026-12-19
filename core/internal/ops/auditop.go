package ops

import (
	"context"
	"encoding/json"
	"os"
	"strings"
)

// AuditPath main tarafından ayardan atanır.
var AuditPath = "/var/log/nonepanel/audit.jsonl"

type auditRecentParams struct {
	Limit int `json:"limit"`
}

func init() {
	register(Op{Name: "audit.recent", ReadOnly: true, Run: auditRecent})
	register(Op{Name: "audit.search", ReadOnly: true, Run: auditSearch})
}

// panelin periyodik okumaları (başarısız olsalar bile) listeyi doldurmasın
var auditNoise = map[string]bool{"system.info": true, "service.list": true, "net.info": true, "mysql.info": true,
	"audit.recent": true, "audit.search": true, "system.updates.check": true, "php.list": true, "panel.update.job": true, "panel.update.status": true}

func auditRecent(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p auditRecentParams
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Limit <= 0 || p.Limit > 200 {
		p.Limit = 20
	}
	r, _ := scanAudit(auditFilter{limit: p.Limit})
	return r.entries, nil
}

type auditFilter struct {
	limit  int
	before int64 // bu bayttan önceki kayıtlar (0 = dosya sonu)
	op     string
	result string
	q      string
	noise  bool
}

type auditPage struct {
	entries []json.RawMessage
	next    int64 // "daha eski" için before değeri (0 = başa gelindi)
	size    int64
}

// scanAudit dosyayı sondan başa parça parça okur (dosya büyük olsa da belleğe tümü alınmaz).
func scanAudit(f auditFilter) (auditPage, error) {
	out := auditPage{entries: []json.RawMessage{}}
	fh, err := os.Open(AuditPath)
	if err != nil {
		return out, nil
	}
	defer fh.Close()
	st, _ := fh.Stat()
	out.size = st.Size()
	end := st.Size()
	if f.before > 0 && f.before < end {
		end = f.before
	}
	const chunk = 256 << 10
	carry := []byte{}
	q := strings.ToLower(f.q)
	scanned := int64(0)
	for end > 0 && len(out.entries) < f.limit && scanned < 64<<20 {
		start := end - chunk
		if start < 0 {
			start = 0
		}
		buf := make([]byte, end-start)
		if _, err := fh.ReadAt(buf, start); err != nil && len(buf) == 0 {
			break
		}
		scanned += int64(len(buf))
		buf = append(buf, carry...)
		lines := strings.Split(string(buf), "\n")
		// ilk parça yarım olabilir: bir sonraki (daha eski) okumaya taşınır
		first := 0
		if start > 0 {
			carry = []byte(lines[0])
			first = 1
		} else {
			carry = nil
		}
		// satır sonlarının dosyadaki konumları: next değeri için
		pos := start + int64(len(lines[0]))
		offs := make([]int64, len(lines))
		for i := 1; i < len(lines); i++ {
			offs[i] = pos + 1
			pos += 1 + int64(len(lines[i]))
		}
		for i := len(lines) - 1; i >= first && len(out.entries) < f.limit; i-- {
			line := strings.TrimSpace(lines[i])
			if line == "" {
				continue
			}
			var e struct {
				Op     string `json:"op"`
				Result string `json:"result"`
			}
			if json.Unmarshal([]byte(line), &e) != nil {
				continue
			}
			out.next = offs[i]
			if (!f.noise && auditNoise[e.Op]) || (f.op != "" && !strings.HasPrefix(e.Op, f.op)) ||
				(f.result != "" && e.Result != f.result) || (q != "" && !strings.Contains(strings.ToLower(line), q)) {
				continue
			}
			out.entries = append(out.entries, json.RawMessage(line))
		}
		end = start
	}
	if end == 0 && len(out.entries) < f.limit {
		out.next = 0
	}
	return out, nil
}

func auditSearch(ctx context.Context, raw json.RawMessage) (any, *Error) {
	var p struct {
		Limit  int    `json:"limit"`
		Before int64  `json:"before"`
		Op     string `json:"op"`
		Result string `json:"result"`
		Q      string `json:"q"`
	}
	if e := decodeParams(raw, &p); e != nil {
		return nil, e
	}
	if p.Limit <= 0 || p.Limit > 200 {
		p.Limit = 50
	}
	if len(p.Q) > 100 || len(p.Op) > 60 {
		return nil, Errf("invalid_params", "arama metni çok uzun")
	}
	switch p.Result {
	case "", "success", "failure", "rejected", "replay":
	default:
		return nil, Errf("invalid_params", "geçersiz result")
	}
	r, _ := scanAudit(auditFilter{limit: p.Limit, before: p.Before, op: p.Op, result: p.Result, q: p.Q})
	return map[string]any{"entries": r.entries, "next": r.next, "size": r.size}, nil
}
