package ops

// Müşteri paneline hesabın kendi alan adıyla gelmek (karar #150): https://ornek.com:4644 → panelin adı.
// Panel portu yalnızca panelin sertifikasını (sunucu adı) sunar; müşteri alan adıyla gelen tarayıcı sertifika
// uyarısı görür, site HSTS gönderdiyse hiç geçemez. Burada SSL'i olan her site adı için müşteri paneli
// portunda, o sitenin kendi sertifikasıyla, panelin asıl adresine yönlendiren bir sunucu bloğu yazılır.
// Panelin Let's Encrypt sertifikası yoksa (asıl adres de uyarı verir) dosya boş kalır.

import (
	"context"
	"fmt"
	"os"
	"regexp"
	"slices"
	"strings"
	"time"
)

const (
	panelDomainsConf = "/etc/nginx/conf.d/nonepanel-zz-panel-domains.conf" // panel bloklarından SONRA: varsayılan sunucu panel kalır
	panelUserConf    = "/etc/nginx/conf.d/nonepanel-user.conf"
)

var reListenSSL = regexp.MustCompile(`(?m)^\s*listen (\d+) ssl;`)

func panelUserPort() string {
	if b, err := os.ReadFile(panelUserConf); err == nil {
		if m := reListenSSL.FindSubmatch(b); m != nil {
			return string(m[1])
		}
	}
	return "4644"
}

func panelHostName() string {
	pc := loadPanelCert()
	if pc.Type != "acme" || len(pc.Names) == 0 || time.Now().After(pc.NotAfter) {
		return ""
	}
	return pc.Names[0]
}

// renderPanelDomains cur: henüz kaydedilmemiş güncel hesap durumu (nil olabilir)
func renderPanelDomains(states []AccountState, cur *AccountState) string {
	host := panelHostName()
	if _, err := os.Stat(panelUserConf); err != nil || host == "" {
		return "# NonePanel (karar #150): panelin Let's Encrypt sertifikası yok; yönlendirme yazılmadı\n"
	}
	port := panelUserPort()
	if cur != nil {
		states = slices.DeleteFunc(slices.Clone(states), func(s AccountState) bool { return s.Username == cur.Username })
		states = append(states, *cur)
	}
	slices.SortFunc(states, func(a, b AccountState) int { return strings.Compare(a.Username, b.Username) })
	var b strings.Builder
	b.WriteString("# NonePanel (karar #150): müşteri paneline sitenin kendi adıyla gelenler panelin adresine yönlendirilir.\n# Bu dosyayı NoneCore yazar; elle değiştirme.\n")
	seen := map[string]bool{host: true}
	for _, s := range states {
		for _, st := range s.sites() {
			if st.SSL == nil || time.Now().After(st.SSL.NotAfter) || !sslActiveFor(s.Username, st.Key, st.SSL) {
				continue
			}
			names := []string{}
			for _, n := range []string{st.Host, "www." + st.Host} {
				if !seen[n] && slices.Contains(st.SSL.Names, n) && reHostName.MatchString(n) {
					names = append(names, n)
					seen[n] = true
				}
			}
			if len(names) == 0 {
				continue
			}
			_, chain, key := certPaths(s.Username, st.Key)
			fmt.Fprintf(&b, "server {\n    listen %[1]s ssl;\n    listen [::]:%[1]s ssl;\n    http2 on;\n    server_name %[2]s;\n    ssl_certificate %[3]s;\n    ssl_certificate_key %[4]s;\n    ssl_protocols TLSv1.2 TLSv1.3;\n    server_tokens off;\n    return 302 https://%[5]s:%[1]s$request_uri;\n}\n",
				port, strings.Join(names, " "), chain, key, host)
		}
	}
	return b.String()
}

var reHostName = regexp.MustCompile(`^[a-z0-9]([a-z0-9-]{0,62}\.)+[a-z0-9-]{2,63}$`)

// writePanelDomains dosyayı yazar (değiştiyse true); nginx'i yeniden yüklemek çağıranın işi
func writePanelDomains(cur *AccountState) bool {
	states, err := allStates()
	if err != nil {
		return false
	}
	want := renderPanelDomains(states, cur)
	if old, err := os.ReadFile(panelDomainsConf); err == nil && string(old) == want {
		return false
	}
	return writeFileAtomic(panelDomainsConf, []byte(want), 0o644) == nil
}

// syncPanelDomains panel sertifikası değişince (alınınca, yenilenince, kuruluma dönülünce)
func syncPanelDomains(ctx context.Context) {
	if writePanelDomains(nil) {
		_ = reloadNginx(ctx)
	}
}
