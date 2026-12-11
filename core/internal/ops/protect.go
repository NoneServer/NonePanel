package ops

// Panel dışından yapılan değişikliklere karşı koruma: kullanımdaki PHP sürümleri ve panelin
// çalıştığı yığın dnf'in korumalı paketler listesine yazılır. "dnf remove php83-php-fpm" reddedilir;
// güncellemeler etkilenmez. Liste hesap ve PHP değişikliklerinde yeniden üretilir.

import (
	"context"
	"log"
	"os"
	"sort"
	"strings"
)

var protectedFile = "/etc/dnf/protected.d/nonepanel.conf"

// panelin kendi yığını: bunlar olmadan panel ya da siteler çalışmaz
var protectedBase = []string{"nginx", "mariadb-server", "nftables", "policycoreutils-python-utils", "acl", "chrony"}

// phpInUse hesapların kullandığı sürümler + ortak FPM'i çalışan sürüm (panel)
func phpInUse(ctx context.Context) []string {
	set := map[string]bool{}
	if states, err := allStates(); err == nil {
		for _, s := range states {
			set[s.PHP] = true
		}
	}
	for v := range phpEOL {
		if phpInstalled(v) && serviceState(ctx, phpGlobalFPM(v)) == "active" {
			set[v] = true
		}
	}
	out := make([]string, 0, len(set))
	for v := range set {
		out = append(out, v)
	}
	sort.Strings(out)
	return out
}

// syncProtected korumalı paket listesini günceller. Hata olursa yalnızca kaydedilir (iş durmaz).
func syncProtected(ctx context.Context) (err error) {
	defer func() {
		if err != nil {
			log.Printf("UYARI: dnf koruma listesi yazılamadı: %v", err)
		}
	}()
	if _, err := os.Stat("/etc/dnf/protected.d"); err != nil {
		return nil
	}
	var b strings.Builder
	b.WriteString("# NonePanel tarafından üretildi: kullanımdaki PHP sürümleri ve panel yığını.\n")
	b.WriteString("# Bu paketler dnf ile kaldırılamaz (güncelleme serbest). Sürümü kaldırmak için önce hesapları başka sürüme taşı.\n")
	for _, p := range protectedBase {
		b.WriteString(p + "\n")
	}
	for _, v := range phpInUse(ctx) {
		pre := phpPrefix(v)
		b.WriteString(pre + "fpm\n" + pre + "common\n" + pre + "cli\n")
	}
	if cur, err := os.ReadFile(protectedFile); err == nil && string(cur) == b.String() {
		return nil
	}
	return writeFileAtomic(protectedFile, []byte(b.String()), 0o644)
}
