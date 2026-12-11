package ops

import "testing"

func TestRemoteSource(t *testing.T) {
	for in, want := range map[string][2]string{
		"203.0.113.7":      {"203.0.113.7", "203.0.113.7"},
		" 203.0.113.7/32 ": {"203.0.113.7", "203.0.113.7"},
		"203.0.113.9/24":   {"203.0.113.0/24", "203.0.113.0/255.255.255.0"},
		"10.0.0.0/8":       {"10.0.0.0/8", "10.0.0.0/255.0.0.0"},
	} {
		s, h, err := remoteSource(in)
		if err != nil || s != want[0] || h != want[1] {
			t.Errorf("%q: %q %q %v", in, s, h, err)
		}
	}
	for _, bad := range []string{"", "x", "0.0.0.0/0", "1.0.0.0/7", "127.0.0.1", "2001:db8::1", "224.0.0.1", "0.0.0.0", "1.2.3.4/33", "1.2.3.4'--"} {
		if _, _, err := remoteSource(bad); err == nil {
			t.Errorf("reddedilmeli: %q", bad)
		}
	}
}

func TestMySettings(t *testing.T) {
	ram := int64(8 << 30)
	by := map[string]mySetting{}
	for _, s := range mySettings {
		by[s.Key] = s
	}
	ok := map[string][2]string{"innodb_buffer_pool_size": {"2g", "2G"}, "max_connections": {"300", "300"}, "slow_query_log": {"1", "ON"}, "long_query_time": {"0.5", "0.5"}, "innodb_flush_log_at_trx_commit": {"2", "2"}, "tmp_table_size": {"65536K", "64M"}}
	for k, v := range ok {
		if got, err := normalizeSetting(by[k], v[0], ram); err != nil || got != v[1] {
			t.Errorf("%s=%s: %q %v", k, v[0], got, err)
		}
	}
	bad := map[string]string{"innodb_buffer_pool_size": "7G", "max_connections": "5", "slow_query_log": "evet", "long_query_time": "NaN", "innodb_flush_log_at_trx_commit": "3", "tmp_table_size": "1T", "wait_timeout": "1;DROP"}
	for k, v := range bad {
		if _, err := normalizeSetting(by[k], v, ram); err == nil {
			t.Errorf("reddedilmeli: %s=%s", k, v)
		}
	}
	for name, pr := range mysqlProfiles(ram) {
		for k, v := range pr {
			if _, err := normalizeSetting(by[k], v, ram); err != nil {
				t.Errorf("profil %s geçersiz: %v", name, err)
			}
		}
	}
	if mysqlProfiles(ram)["balanced"]["innodb_buffer_pool_size"] != "2432M" {
		t.Errorf("dengeli havuz: %s", mysqlProfiles(ram)["balanced"]["innodb_buffer_pool_size"])
	}
	if mysqlProfiles(1 << 30)["light"]["innodb_buffer_pool_size"] != "128M" {
		t.Error("küçük sunucuda en az 128M")
	}
}
