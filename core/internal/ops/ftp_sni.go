package ops

// FTPS alan adı sertifikası (SNI): müşteri FTP istemcisinde kendi alan adını (ör. ornek.com) yazınca
// Pure-FTPd o alan adının sertifikasını sunar; böylece istemci sunucu adı uyuşmazlığı uyarısı vermez.
// Pure-FTPd ExtCert ile pure-certd'ye sorar; pure-certd küçük bir betik çalıştırır, betik ad → dosya
// eşlemesini NoneCore'un yazdığı haritadan okur. Haritada olmayan ad ya da süresi geçmiş sertifika:
// sunucunun kendi sertifikası (önceki davranış). NoneCore kapalıyken de çalışır.

import (
	"context"
	"fmt"
	"os"
	"path/filepath"
	"strings"
	"time"

	"noneserver.com/nonecore/internal/execx"
)

var (
	ftpSNIMap      = "/etc/nonepanel/ftp-sni.map"
	ftpCertdSock   = "/run/nonepanel-certd.sock"
	ftpCertdScript = "/usr/libexec/nonepanel/ftp-certd.sh"
	ftpCertdUnit   = "/etc/systemd/system/nonepanel-ftp-certd.service"
	ftpCertdDropIn = "/etc/systemd/system/pure-ftpd.service.d/nonepanel-certd.conf"
)

const ftpCertdScriptBody = `#!/bin/sh
# NonePanel tarafından üretildi: FTPS SNI adı -> sertifika (pure-certd çalıştırır)
n=$(printf '%s' "$CERTD_SNI_NAME" | tr 'A-Z' 'a-z')
l=""
case $n in
  ''|*[!a-z0-9.-]*) ;;
  *) l=$(awk -v n="$n" -v w="*.${n#*.}" '$1 == n {print $2" "$3; f=1; exit} $1 == w && !g {g = $2" "$3} END {if (!f && g) print g}' ` + "/etc/nonepanel/ftp-sni.map" + ` 2>/dev/null) ;;
esac
if [ -n "$l" ]; then
  echo 'action:fallback'
  echo "cert_file:${l% *}"
  echo "key_file:${l#* }"
else
  echo 'action:default'
fi
echo 'end'
`

const ftpCertdUnitBody = `# NonePanel tarafından üretildi
[Unit]
Description=NonePanel FTPS certificate selector (pure-certd)
Before=pure-ftpd.service

[Service]
Type=simple
ExecStart=/usr/sbin/pure-certd --run ` + "/usr/libexec/nonepanel/ftp-certd.sh" + ` --socket ` + "/run/nonepanel-certd.sock" + `
Restart=always
RestartSec=2

[Install]
WantedBy=multi-user.target
`

const ftpCertdDropInBody = `# NonePanel tarafından üretildi
[Unit]
Wants=nonepanel-ftp-certd.service
After=nonepanel-ftp-certd.service
`

// ftpCertdAvailable pure-certd paketle geliyor mu
func ftpCertdAvailable() bool {
	_, err := os.Stat("/usr/sbin/pure-certd")
	return err == nil
}

// ftpWriteCertd betiği, servis birimini ve pure-ftpd bağımlılığını yazar (systemctl çağırmaz)
func ftpWriteCertd() error {
	if err := os.MkdirAll(filepath.Dir(ftpCertdScript), 0o755); err != nil {
		return err
	}
	if err := writeFileAtomic(ftpCertdScript, []byte(ftpCertdScriptBody), 0o755); err != nil {
		return err
	}
	if err := writeFileAtomic(ftpCertdUnit, []byte(ftpCertdUnitBody), 0o644); err != nil {
		return err
	}
	if err := os.MkdirAll(filepath.Dir(ftpCertdDropIn), 0o755); err != nil {
		return err
	}
	if err := writeFileAtomic(ftpCertdDropIn, []byte(ftpCertdDropInBody), 0o644); err != nil {
		return err
	}
	ftpSyncSNI()
	return nil
}

// ftpStartCertd birimleri yükler, seçiciyi açar
func ftpStartCertd(ctx context.Context) {
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "daemon-reload")
	_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "enable", "--now", "nonepanel-ftp-certd.service")
}

// ftpSyncSNI hesap sertifikalarından ad → dosya haritasını yeniden yazar (değişmediyse dokunmaz)
func ftpSyncSNI() {
	if !ftpInstalled() {
		return
	}
	files, _ := filepath.Glob(filepath.Join(sslDir, "*", "fullchain.pem"))
	more, _ := filepath.Glob(filepath.Join(sslDir, "*", "d", "*", "fullchain.pem"))
	files = append(files, more...)
	var b strings.Builder
	b.WriteString("# NonePanel tarafından üretildi: FTPS SNI adı, sertifika zinciri, anahtar\n")
	seen := map[string]bool{}
	now := time.Now()
	for _, f := range files {
		pem, err := os.ReadFile(f)
		if err != nil {
			continue
		}
		leaf, err := parseLeaf(pem)
		if err != nil || now.After(leaf.NotAfter) || now.Before(leaf.NotBefore) {
			continue
		}
		key := filepath.Join(filepath.Dir(f), "privkey.pem")
		if _, err := os.Stat(key); err != nil || strings.ContainsAny(f, " \t\n") {
			continue
		}
		for _, n := range leaf.DNSNames {
			n = strings.ToLower(strings.TrimSpace(n))
			if n == "" || seen[n] || strings.ContainsAny(n, " \t\n") {
				continue
			}
			seen[n] = true
			fmt.Fprintf(&b, "%s %s %s\n", n, f, key)
		}
	}
	if old, err := os.ReadFile(ftpSNIMap); err == nil && string(old) == b.String() {
		return
	}
	_ = writeFileAtomic(ftpSNIMap, []byte(b.String()), 0o600)
}

// StartFTPSNI eski kurulumları geçirir (ExtCert'siz yapılandırma) ve haritayı güncel tutar
func StartFTPSNI(ctx context.Context) {
	go func() {
		select {
		case <-ctx.Done():
			return
		case <-time.After(45 * time.Second):
		}
		if ftpInstalled() && ftpCertdAvailable() {
			if b, err := os.ReadFile(ftpConf); err == nil && !strings.Contains(string(b), "ExtCert") {
				if err := ftpWriteConf(loadFtpCfg()); err == nil {
					ftpStartCertd(ctx)
					_, _ = execx.Run(ctx, time.Minute, "/usr/bin/systemctl", "try-restart", "pure-ftpd.service")
				}
			}
		}
		t := time.NewTicker(time.Hour)
		defer t.Stop()
		for {
			ftpSyncSNI()
			select {
			case <-ctx.Done():
				return
			case <-t.C:
			}
		}
	}()
}
