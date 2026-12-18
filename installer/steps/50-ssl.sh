#!/usr/bin/env bash
# SSL altyapısı (karar #62): ACME klasörleri, SELinux etiketleri, 443 varsayılan sunucusu, güvenlik duvarı.
set -euo pipefail
log() { echo "[50-ssl] $*"; }

log "klasörler"
install -d -m 0700 /etc/nonepanel/acme /etc/nonepanel/ssl
install -d -m 0755 /var/lib/nonepanel/acme-challenge
chmod 0711 /var/lib/nonepanel # içerik listelenmesin (#120); nginx acme-challenge'a geçebilir

log "SELinux: sertifikalar cert_t, doğrulama dosyaları nginx'in okuyabileceği içerik"
semanage fcontext -a -t cert_t '/etc/nonepanel/ssl(/.*)?' 2>/dev/null || semanage fcontext -m -t cert_t '/etc/nonepanel/ssl(/.*)?'
semanage fcontext -a -t httpd_sys_content_t '/var/lib/nonepanel/acme-challenge(/.*)?' 2>/dev/null || semanage fcontext -m -t httpd_sys_content_t '/var/lib/nonepanel/acme-challenge(/.*)?'
restorecon -R /etc/nonepanel/ssl /var/lib/nonepanel/acme-challenge

log "nginx: 443 varsayılan sunucusu (tanımsız alan adına TLS el sıkışması reddedilir; başka müşterinin sertifikası gösterilmez)"
cat > /etc/nginx/conf.d/00-nonepanel-default-ssl.conf <<'N'
# NonePanel: SNI hiçbir hesapla eşleşmezse bağlantı reddedilir
server {
    listen 443 ssl default_server;
    listen [::]:443 ssl default_server;
    ssl_reject_handshake on;
}
N
nginx -t -q && systemctl reload nginx

log "güvenlik duvarı: http, https"
if systemctl is-active -q firewalld; then
  firewall-cmd -q --permanent --add-service=http --add-service=https
  firewall-cmd -q --reload
fi
log "tamam"
