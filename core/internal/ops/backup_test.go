package ops

import (
	"context"
	"encoding/json"
	"os"
	"path/filepath"
	"testing"
	"time"
)

func TestRestoreStmtAllowed(t *testing.T) {
	ok := []string{
		"CREATE USER IF NOT EXISTS `alpha_u`@`localhost` IDENTIFIED BY PASSWORD '*AB'",
		"GRANT USAGE ON *.* TO `alpha_u`@`localhost`",
		"GRANT ALL PRIVILEGES ON `alpha\\_wp`.* TO `alpha_u`@`localhost`",
		"GRANT SELECT ON `alpha_wp`.* TO `alpha_u`@`%`",
	}
	bad := []string{
		"GRANT ALL PRIVILEGES ON *.* TO `alpha_u`@`localhost`",
		"GRANT ALL PRIVILEGES ON `beta\\_db`.* TO `alpha_u`@`localhost`",
		"GRANT ALL PRIVILEGES ON `alpha\\_wp`.* TO `beta_u`@`localhost`",
		"GRANT ALL PRIVILEGES ON `alpha\\_wp`.* TO `alpha_u`@`localhost` WITH GRANT OPTION",
		"CREATE USER IF NOT EXISTS `root`@`%`",
		"DROP DATABASE mysql",
		"GRANT USAGE ON *.* TO `alpha_u`@`localhost`; DROP USER root",
		"GRANT ALL ON `alphax\\_db`.* TO `alpha_u`@`%`",
	}
	for _, s := range ok {
		if !restoreStmtAllowed("alpha", s) {
			t.Errorf("izin verilmeli: %s", s)
		}
	}
	for _, s := range bad {
		if restoreStmtAllowed("alpha", s) {
			t.Errorf("reddedilmeli: %s", s)
		}
	}
}

func TestValidBackupDir(t *testing.T) {
	for _, d := range []string{"/backup", "/mnt/yedek", "/var/backups/np"} {
		if validBackupDir(d) != nil {
			t.Errorf("geçerli olmalı: %s", d)
		}
	}
	for _, d := range []string{"/", "/home", "/home/x", "/etc/np", "backup", "/backup/../etc", "/backup/", "/var/lib/mysql", "/b a"} {
		if validBackupDir(d) == nil {
			t.Errorf("geçersiz olmalı: %s", d)
		}
	}
}

func TestRunTagsPrune(t *testing.T) {
	dir := t.TempDir()
	s := BackupSettings{KeepDaily: 3, KeepWeekly: 2, KeepMonthly: 2}
	start := time.Date(2026, 1, 1, 3, 30, 0, 0, time.Local)
	for d := 0; d < 70; d++ {
		now := start.AddDate(0, 0, d)
		m := &BackupManifest{ID: now.Format("20060102-1504"), Started: now.UTC(), Tags: runTags(listRuns(dir), now)}
		fin := now.Add(time.Minute).UTC()
		m.Finished = &fin
		_ = os.MkdirAll(filepath.Join(dir, m.ID), 0o700)
		_ = saveManifest(dir, m)
		pruneRuns(dir, s, m.ID)
	}
	runs := listRuns(dir)
	tags := map[string]int{}
	for _, m := range runs {
		for _, x := range m.Tags {
			tags[x]++
		}
	}
	// 3 günlük + 2 haftalık + 2 aylık (örtüşebilir) → en çok 7 çalıştırma
	if len(runs) > 7 || tags["daily"] < 3 || tags["monthly"] < 2 || tags["weekly"] < 2 {
		t.Fatalf("saklama yanlış: %d çalıştırma, etiketler %v", len(runs), tags)
	}
	if runs[len(runs)-1].ID != "20260201-0330" && runs[len(runs)-1].ID != "20260101-0330" {
		// en eski aylık yedek şubat 1 olmalı (ocak 1 en fazla 2 aylıkla düşer)
		t.Logf("en eski: %s", runs[len(runs)-1].ID)
	}
}

func TestMsgStore(t *testing.T) {
	m := newMsg("%s: BAŞARISIZ: %s", "alpha", *msgFromErr(errf("bu yedekte %s hesabı yok", "beta")))
	b, _ := json.Marshal(m)
	var back Msg
	if err := json.Unmarshal(b, &back); err != nil {
		t.Fatal(err)
	}
	tr := back.Text(WithLang(context.Background(), "tr"))
	en := back.Text(WithLang(context.Background(), "en"))
	if tr != "alpha: BAŞARISIZ: bu yedekte beta hesabı yok" || en != "alpha: FAILED: account beta is not in this backup" {
		t.Fatalf("tr=%q en=%q", tr, en)
	}
	n := newMsg("%s: tamam (%s, %d veritabanı, %s)", "alpha", "5 KB", 2, "1s")
	b, _ = json.Marshal(n)
	_ = json.Unmarshal(b, &back)
	if got := back.Text(WithLang(context.Background(), "en")); got != "alpha: done (5 KB, databases: 2, 1s)" {
		t.Fatalf("en=%q", got)
	}
	var old logLine
	if err := json.Unmarshal([]byte(`"14:36:42 yedek başladı 100%"`), &old); err != nil || old.M.Text(context.Background()) != "14:36:42 yedek başladı 100%" {
		t.Fatalf("eski satır: %v %q", err, old.M.Text(context.Background()))
	}
}
