package ops

import "testing"

func TestCronParse(t *testing.T) {
	ok := []string{"*/5 * * * *", "0 3 * * 1-5", "@reboot", "15 2 1,15 * *", "0 0 * jan mon"}
	for _, s := range ok {
		if !validSchedule(s) {
			t.Errorf("geçerli sayılmalı: %q", s)
		}
	}
	for _, s := range []string{"* * * *", "a b c d e", "@sometimes", "* * * * * *", "*/5;rm * * * *", "61 * * * *", "0 24 * * *", "0 0 0 * *", "0 0 * 13 *", "0 0 * * 8", "*/0 * * * *"} {
		if validSchedule(s) {
			t.Errorf("geçersiz sayılmalı: %q", s)
		}
	}
	j := parseJob("#np-off# 0 3 * * *   /usr/bin/foo --x  ")
	if j == nil || j.Enabled || j.Schedule != "0 3 * * *" || j.Command != "/usr/bin/foo --x" {
		t.Fatalf("yanlış çözüm: %+v", j)
	}
	if parseJob("MAILTO=root") != nil || parseJob("# yorum") != nil {
		t.Fatal("ortam/yorum satırı görev sayıldı")
	}
}
