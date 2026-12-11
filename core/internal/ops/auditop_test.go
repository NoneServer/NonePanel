package ops

import (
	"encoding/json"
	"fmt"
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestAuditScan(t *testing.T) {
	dir := t.TempDir()
	old := AuditPath
	AuditPath = filepath.Join(dir, "a.jsonl")
	defer func() { AuditPath = old }()
	var b strings.Builder
	for i := 0; i < 5000; i++ {
		op := "account.create"
		if i%3 == 0 {
			op = "db.create"
		}
		if i%10 == 0 {
			op = "system.info"
		}
		res := "success"
		if i%7 == 0 {
			res = "failure"
		}
		fmt.Fprintf(&b, `{"n":%d,"op":%q,"result":%q,"pad":%q}`+"\n", i, op, res, strings.Repeat("x", 100))
	}
	_ = os.WriteFile(AuditPath, []byte(b.String()), 0o600)
	num := func(r json.RawMessage) int {
		var v struct{ N int }
		_ = json.Unmarshal(r, &v)
		return v.N
	}
	p, _ := scanAudit(auditFilter{limit: 50})
	if len(p.entries) != 50 || num(p.entries[0]) != 4999 {
		t.Fatalf("ilk sayfa: %d %d", len(p.entries), num(p.entries[0]))
	}
	// sayfalama: tekrar ve atlama olmamalı, gürültü (system.info) hariç
	seen := map[int]bool{}
	before, pages := int64(0), 0
	for {
		pg, _ := scanAudit(auditFilter{limit: 200, before: before})
		for _, e := range pg.entries {
			n := num(e)
			if seen[n] {
				t.Fatalf("tekrar: %d", n)
			}
			seen[n] = true
		}
		pages++
		if pg.next == 0 || len(pg.entries) == 0 {
			break
		}
		before = pg.next
		if pages > 100 {
			t.Fatal("bitmedi")
		}
	}
	if len(seen) != 4500 {
		t.Fatalf("toplam %d, beklenen 4500", len(seen))
	}
	f, _ := scanAudit(auditFilter{limit: 1000, op: "db.", result: "failure"})
	for _, e := range f.entries {
		if s := string(e); !strings.Contains(s, "db.create") || !strings.Contains(s, "failure") {
			t.Fatal(s)
		}
	}
	if len(f.entries) == 0 {
		t.Fatal("filtre boş")
	}
}
