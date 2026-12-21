package ops

import (
	"strings"
	"testing"
)

func TestCheckPHPIni(t *testing.T) {
	out, e := checkPHPIni(map[string]string{"memory_limit": "256M", "upload_max_filesize": "200", "post_max_size": "100M", "display_errors": "on", "date.timezone": "Europe/Istanbul", "max_execution_time": ""}, 512)
	if e != nil {
		t.Fatal(e)
	}
	if out["memory_limit"] != "256M" || out["upload_max_filesize"] != "200M" || out["post_max_size"] != "200M" || out["display_errors"] != "On" {
		t.Fatalf("%v", out)
	}
	if _, ok := out["max_execution_time"]; ok {
		t.Fatal("boş değer sunucuya bırakılmalı")
	}
	for _, bad := range []map[string]string{
		{"memory_limit": "1024M"}, // hesabın belleği 512
		{"disable_functions": ""}, // izin listesinde yok
		{"open_basedir": "/"},     // izin listesinde yok
		{"max_execution_time": "99999"},
		{"date.timezone": "../../etc"},
		{"upload_max_filesize": "1G\nx"},
	} {
		if _, e := checkPHPIni(bad, 512); e == nil {
			t.Fatalf("kabul edilmemeliydi: %v", bad)
		}
	}
	s := AccountState{Username: "u", PHPIni: map[string]string{"display_errors": "On", "memory_limit": "256M"}}
	r := renderPHPIni(s)
	if !strings.Contains(r, "php_flag[display_errors] = on") || !strings.Contains(r, "php_value[memory_limit] = 256M") || strings.Contains(r, "php_admin") {
		t.Fatal(r)
	}
	v := renderVhost(AccountState{Username: "u", Domain: "u.test", PHP: "8.3", PHPIni: map[string]string{"upload_max_filesize": "300M", "post_max_size": "300M"}})
	if !strings.Contains(v, "client_max_body_size 300m") {
		t.Fatal("vhost yükleme sınırı hesabın PHP ayarını izlemedi")
	}
	if o, _ := checkPHPIni(map[string]string{"upload_max_filesize": "100M"}, 0); o["post_max_size"] != "100M" {
		t.Fatalf("post_max_size yüklemeyle eşitlenmeli: %v", o)
	}
}
