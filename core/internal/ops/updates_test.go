package ops

import "testing"

func TestDnfProgress(t *testing.T) {
	dl := []string{"Dependencies resolved.", "Downloading Packages:", "(1/12): kernel-6.12.0-55.el10.x86_64.rpm   1.2 MB/s | 300 kB  00:00", "(3/12): nginx-1.26.3.rpm  2 MB/s | 40 kB 00:00"}
	if p := dnfProgress(dl); p.Phase != "download" || p.Done != 3 || p.Total != 12 || p.Line != "nginx-1.26.3.rpm" {
		t.Fatalf("%+v", p)
	}
	tx := append(dl, "Running transaction", "  Preparing        :                                                        1/1", "  Upgrading        : openssl-libs-1:3.2.2-16.el10.x86_64                   7/40", "  Cleanup          : openssl-libs-1:3.2.2-15.el10.x86_64                  21/40")
	if p := dnfProgress(tx); p.Phase != "install" || p.Done != 21 || p.Total != 40 {
		t.Fatalf("%+v", p)
	}
	if p := dnfProgress(append(tx, "  Verifying        : nginx-1.26.3                                          5/40")); p.Phase != "verify" || p.Done != 5 {
		t.Fatalf("%+v", p)
	}
	if p := dnfProgress([]string{"Last metadata expiration check: 0:01:02 ago", "Dependencies resolved."}); p.Phase != "prepare" || p.Total != 0 || p.Line != "Dependencies resolved." {
		t.Fatalf("%+v", p)
	}
}
