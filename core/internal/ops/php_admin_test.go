package ops

import (
	"os"
	"path/filepath"
	"strings"
	"testing"
)

func TestNormalizeIni(t *testing.T) {
	ok := map[[2]string]string{
		{"memory_limit", "256m"}: "256M", {"memory_limit", "2G"}: "2G", {"display_errors", "on"}: "On",
		{"display_errors", "0"}: "Off", {"max_execution_time", "60"}: "60", {"date.timezone", "Europe/Istanbul"}: "Europe/Istanbul",
	}
	for in, want := range ok {
		if got, err := normalizeIni(in[0], in[1]); err != nil || got != want {
			t.Errorf("%v → %q, %v (beklenen %q)", in, got, err, want)
		}
	}
	for _, in := range [][2]string{{"memory_limit", "-1"}, {"memory_limit", "9G"}, {"memory_limit", "128"}, {"max_execution_time", "99999"},
		{"disable_functions", ""}, {"date.timezone", "Mars/Base"}, {"display_errors", "belki"}, {"open_basedir", "/"}} {
		if _, err := normalizeIni(in[0], in[1]); err == nil {
			t.Errorf("reddedilmeliydi: %v", in)
		}
	}
}

func TestExtensionPackage(t *testing.T) {
	for _, n := range []string{"php84-php-pecl-redis6", "php84-php-gd", "php84-php-sqlsrv"} {
		if !extensionPackage(n) {
			t.Errorf("eklenti sayılmalı: %s", n)
		}
	}
	for _, n := range []string{"php84-php-fpm", "php84-php-devel", "php84-php-pecl-apcu-devel", "php84-php-cli", "nginx", "php84-runtime"} {
		if extensionPackage(n) {
			t.Errorf("eklenti sayılmamalı: %s", n)
		}
	}
}

func TestIniExtensions(t *testing.T) {
	d := t.TempDir()
	f := filepath.Join(d, "40-redis.ini")
	os.WriteFile(f, []byte("; Enable redis\nextension=redis.so\n; NonePanel kapattı: extension=igbinary\n;extension=foo\n"), 0o644)
	got := iniExtensions(f)
	if len(got) != 2 || got[0].Name != "redis" || !got[0].Enabled || got[1].Name != "igbinary" || got[1].Enabled {
		t.Fatalf("yanlış: %+v", got)
	}
}

func TestBackupKey(t *testing.T) {
	a, b, c := "php.ini.nonepanel-20261210-160914", "php.ini.nonepanel-20261210-160914-2", "php.ini.nonepanel-20261210-160914-10"
	if !(backupKey(b) > backupKey(a) && backupKey(c) > backupKey(b)) || !reIniBackup.MatchString(c) || reIniBackup.MatchString("php.ini.nonepanel-x/../y") {
		t.Fatal("yedek sıralaması/deseni hatalı")
	}
}

func TestDBNames(t *testing.T) {
	if n, e := fullName("alpha", "wordpress"); e != nil || n != "alpha_wordpress" {
		t.Fatal(n, e)
	}
	if n, _ := fullName("alpha", "alpha_wp"); n != "alpha_wp" {
		t.Fatal("ön ek iki kez eklenmemeli:", n)
	}
	for _, bad := range []string{"", "a-b", "x`y", "../x", "a b", "Ü", "_x", strings.Repeat("a", 33)} {
		if _, e := fullName("alpha", bad); e == nil {
			t.Errorf("reddedilmeliydi: %q", bad)
		}
	}
	if sqlStr(`a'b\c`) != `'a\'b\\c'` {
		t.Fatal(sqlStr(`a'b\c`))
	}
	if likePrefix("al_ph") != `'al\\_ph\\_%'` {
		t.Fatal(likePrefix("al_ph"))
	}
}

func TestQPath(t *testing.T) {
	for _, bad := range []string{"", "/", "..", "../etc", "databases", "files", "databases/../../etc/passwd"} {
		if p, ok := qPath(bad); ok && !strings.HasPrefix(p, quarantineDir+"/") {
			t.Errorf("%q kaçtı: %s", bad, p)
		} else if ok && (p == quarantineDir+"/databases" || p == quarantineDir+"/files") {
			t.Errorf("%q kök klasörü silebilir", bad)
		}
	}
	if p, ok := qPath("../etc"); ok && p != quarantineDir+"/etc" {
		t.Fatal(p)
	}
	if _, ok := qPath("alpha-20261210T000000Z"); !ok {
		t.Fatal("geçerli yol reddedildi")
	}
}
