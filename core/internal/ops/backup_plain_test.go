package ops

import (
	"testing"
	"time"
)

func TestKeepSet(t *testing.T) {
	base := time.Date(2026, 12, 29, 4, 0, 0, 0, time.Local)
	times := []time.Time{}
	for i := 0; i < 60; i++ { // 60 gün, günde bir
		times = append(times, base.AddDate(0, 0, -i))
	}
	times = append([]time.Time{base.Add(2 * time.Hour)}, times...) // aynı gün ikinci yedek (en yeni)
	k := keepSet(times, 7, 4, 3)
	if !k[0] || k[1] { // aynı günün yalnızca en yenisi
		t.Fatalf("aynı gün: %v %v", k[0], k[1])
	}
	n := 0
	for range k {
		n++
	}
	// 7 gün + en fazla 4 hafta + en fazla 3 ay (örtüşenler bir kez sayılır)
	if n < 7 || n > 14 {
		t.Fatalf("saklanan sayı beklenmedik: %d", n)
	}
	if len(keepSet(nil, 7, 4, 3)) != 0 || !keepSet(times[:1], 0, 0, 1)[0] {
		t.Fatal("kenar durum")
	}
}

func TestPlainSnapID(t *testing.T) {
	for _, ok := range []string{"alpha/20261229-163110", "_server/20261229-163110", "6fc750d4"} {
		if !reSnapID.MatchString(ok) {
			t.Fatal(ok)
		}
	}
	for _, bad := range []string{"../x/20261229-163110", "alpha/2026", "alpha/../20261229-163110", "Alpha/20261229-163110"} {
		if reSnapID.MatchString(bad) {
			t.Fatal(bad)
		}
	}
}
