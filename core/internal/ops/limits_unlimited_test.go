package ops

import (
	"strings"
	"testing"
)

// -1 = sınırsız (0.1.8): denetimden geçer, systemd ve xfs değerleri doğru üretilir
func TestUnlimitedLimits(t *testing.T) {
	l := Limits{DiskMB: Unlimited, Inodes: Unlimited, CPUPercent: Unlimited, MemoryMB: Unlimited, Tasks: Unlimited, IOWeight: 100, FPMChildren: 20}
	if e := l.check(); e != nil {
		t.Fatalf("sınırsız reddedildi: %v", e.Message)
	}
	s := renderSlice(l)
	for _, want := range []string{"CPUQuota=\n", "MemoryMax=infinity", "TasksMax=infinity", "MemorySwapMax=0", "IOWeight=100"} {
		if !strings.Contains(s, want) {
			t.Errorf("slice'ta %q yok:\n%s", want, s)
		}
	}
	if b, i := quotaWant(l); b != 0 || i != 0 {
		t.Errorf("kota sınırsızda 0 olmalı: %d %d", b, i)
	}
	if e := (Limits{DiskMB: -2, Inodes: 1000, CPUPercent: 100, MemoryMB: 512, Tasks: 128, IOWeight: 100, FPMChildren: 10}).check(); e == nil {
		t.Error("-2 kabul edilmemeli")
	}
	n := Limits{DiskMB: 1024, Inodes: 100000, CPUPercent: 150, MemoryMB: 512, Tasks: 128, IOWeight: 100, FPMChildren: 10}
	if s := renderSlice(n); !strings.Contains(s, "CPUQuota=150%") || !strings.Contains(s, "MemoryMax=512M") || !strings.Contains(s, "TasksMax=128") {
		t.Errorf("normal sınırlar bozuldu:\n%s", s)
	}
}
