#!/usr/bin/env bash
# Faz 1 — barındırma hesapları için sunucu hazırlığı ("Hesap = Kafes", ARCHITECTURE.md).
# Hesabın kendisini NoneCore (account.create) kurar; bu adım yalnızca ortak altyapıyı hazırlar.
# İdempotent: tekrar çalıştırmak güvenlidir.
set -euo pipefail
log() { printf '[accounts] %s\n' "$*"; }
[[ $EUID -eq 0 ]] || { echo "root olarak çalıştırın" >&2; exit 1; }

log "paketler (acl)"
dnf -y -q install acl nftables policycoreutils-python-utils >/dev/null

log "grup: nonepanel-users (yalıtılmış SFTP)"
getent group nonepanel-users >/dev/null || groupadd -r nonepanel-users
# SFTP erişimi kapatılan hesaplar (Hesap özellikleri → SFTP)
getent group nonepanel-nosftp >/dev/null || groupadd -r nonepanel-nosftp

log "dizinler"
install -d -m 0700 /etc/nonepanel/accounts /etc/nonepanel/nft
install -d -m 0755 /etc/nonepanel/fpm /etc/nginx/nonepanel/vhosts
install -d -m 0750 -o nginx -g root /var/log/nginx/vhosts
restorecon -R /var/log/nginx/vhosts /etc/nginx/nonepanel

log "SELinux"
# nginx + hesabın PHP-FPM'i home altındaki web içeriğini okuyabilsin (yazma: hesaba özel etiket, NoneCore ekler)
setsebool -P httpd_enable_homedirs on
# PHP siteleri dış API'lere (ödeme, güncelleme, şirket SQL Server'ı) bağlanabilsin. Çıkışın asıl
# denetimi hesap bazlı nftables kurallarıdır (karar #47); SELinux burada port ayrımı yapmaz.
setsebool -P httpd_can_network_connect on
semanage fcontext -l -C | grep -q '^/run/nonepanel-fpm' || semanage fcontext -a -t httpd_var_run_t '/run/nonepanel-fpm(/.*)?'
# /run her açılışta boşalır: hesap birimleri kendi alt klasörlerini açar ama üst klasör hesap yokken de
# olmalı (webmail havuzu soketi burada; yoksa panelin PHP servisi açılışta başlamaz → 502)
echo 'd /run/nonepanel-fpm 0755 root root -' > /etc/tmpfiles.d/nonepanel-fpm.conf
systemd-tmpfiles --create /etc/tmpfiles.d/nonepanel-fpm.conf
restorecon -R /run/nonepanel-fpm 2>/dev/null || true
# ikinci güvence: panelin PHP servisi başlamadan klasörü kendisi açar (tmpfiles satırı silinse de panel düşmesin)
install -d -m 0755 /etc/systemd/system/php84-php-fpm.service.d
cat > /etc/systemd/system/php84-php-fpm.service.d/nonepanel-rundir.conf <<'U'
[Service]
ExecStartPre=/usr/bin/install -d -m 0755 /run/nonepanel-fpm
ExecStartPre=-/usr/sbin/restorecon /run/nonepanel-fpm
U
systemctl daemon-reload

log "systemd: hesap PHP-FPM şablonu"
cat > /etc/systemd/system/nonepanel-accounts.target <<'U'
[Unit]
Description=NonePanel hosting accounts
[Install]
WantedBy=multi-user.target
U
cat > /etc/systemd/system/nonepanel-fpm@.service <<'U'
# NonePanel: hesaba ait PHP-FPM (katman 2: süreç kafesi). ExecStart hesap drop-in'indedir (PHP sürümü).
[Unit]
Description=NonePanel PHP-FPM account %i
After=network.target nonepanel-nft.service
PartOf=nonepanel-accounts.target

[Service]
Type=notify
ExecReload=/bin/kill -USR2 $MAINPID
Slice=nonepanel-u-%i.slice
# bellek tükenirse önce hesap süreçleri seçilsin, sistem servisleri değil
OOMScoreAdjust=300
RuntimeDirectory=nonepanel-fpm/%i
RuntimeDirectoryMode=0755
PrivateTmp=yes
PrivateDevices=yes
ProtectSystem=strict
ProtectHome=tmpfs
BindPaths=/home/%i
ReadWritePaths=/home/%i
ProtectProc=invisible
ProcSubset=pid
ProtectKernelTunables=yes
ProtectKernelModules=yes
ProtectKernelLogs=yes
ProtectControlGroups=yes
ProtectClock=yes
ProtectHostname=yes
RestrictNamespaces=yes
RestrictRealtime=yes
RestrictSUIDSGID=yes
LockPersonality=yes
NoNewPrivileges=yes
RestrictAddressFamilies=AF_UNIX AF_INET AF_INET6
SystemCallArchitectures=native
CapabilityBoundingSet=CAP_SETUID CAP_SETGID CAP_CHOWN CAP_DAC_OVERRIDE CAP_KILL
OOMPolicy=continue
Restart=on-failure
RestartSec=3

[Install]
WantedBy=nonepanel-accounts.target
U

log "nftables: hesap çıkış kuralları açılışta yüklensin"
[[ -f /etc/nonepanel/nft/nonepanel.nft ]] || printf 'destroy table inet nonepanel\ntable inet nonepanel {\n    set accounts { type uid; }\n}\n' > /etc/nonepanel/nft/nonepanel.nft
chmod 0600 /etc/nonepanel/nft/nonepanel.nft
cat > /etc/systemd/system/nonepanel-nft.service <<'U'
[Unit]
Description=NonePanel account network rules (nftables, skuid)
Wants=network-pre.target
Before=network-pre.target nonepanel-accounts.target
After=firewalld.service

[Service]
Type=oneshot
RemainAfterExit=yes
ExecStart=/usr/sbin/nft -f /etc/nonepanel/nft/nonepanel.nft
ExecStart=-/usr/sbin/nft -f /etc/nonepanel/nft/guard.nft
ExecReload=/usr/sbin/nft -f /etc/nonepanel/nft/nonepanel.nft
ExecReload=-/usr/sbin/nft -f /etc/nonepanel/nft/guard.nft

[Install]
WantedBy=multi-user.target
U
systemctl daemon-reload
systemctl enable --now nonepanel-nft.service nonepanel-accounts.target >/dev/null

log "nginx: varsayılan sunucu (tanımsız alan adları başka bir müşterinin sitesine düşmesin)"
install -d -m 0755 /usr/share/nonepanel/default-site
cat > /usr/share/nonepanel/default-site/index.html <<'H'
<!doctype html>
<html lang="tr"><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">
<title>Site bulunamadı</title>
<body style="font-family:system-ui,sans-serif;background:#14121F;color:#F4F3F8;display:grid;place-items:center;min-height:100vh;margin:0">
<div style="text-align:center;padding:24px"><h1 style="margin:0 0 8px;font-size:24px">Bu adreste bir site yok</h1>
<p style="color:#A9A5BA;margin:0">Alan adı bu sunucuda tanımlı değil ya da DNS kaydı yanlış sunucuyu gösteriyor.</p></div>
</body></html>
H
restorecon -R /usr/share/nonepanel/default-site
cat > /etc/nginx/conf.d/00-nonepanel-default.conf <<'N'
# NonePanel: Host başlığı hiçbir hesapla eşleşmeyen istekler (IP ile erişim, eski DNS kayıtları, tarayıcı botları)
server {
    listen 80 default_server;
    listen [::]:80 default_server;
    server_name nonepanel-default.invalid; # default_server; ad önemsiz (dağıtımın nginx.conf bloğuyla "_" çakışmasın)
    root /usr/share/nonepanel/default-site;
    access_log off;
    error_page 404 /index.html;
    # sayfayı NoneCore her açılışta yazar (#117); SSI istenen alan adını sayfaya yazar
    location = /index.html { internal; ssi on; }
    # panelin kendi sertifikası (#119): sunucu adı için Let's Encrypt HTTP-01 doğrulaması
    location ^~ /.well-known/acme-challenge/ { default_type text/plain; alias /var/lib/nonepanel/acme-challenge/; }
    location / { return 404; }
}
N

log "nginx: hesap vhost'ları"
cat > /etc/nginx/conf.d/nonepanel-vhosts.conf <<'N'
# NonePanel: barındırma hesaplarının siteleri (NoneCore üretir)
include /etc/nginx/nonepanel/vhosts/*.conf;
N
nginx -t -q && systemctl reload nginx

log "sshd: yalıtılmış SFTP"
cat > /etc/ssh/sshd_config.d/60-nonepanel.conf <<'S'
# NonePanel: barındırma hesapları yalnızca kafesli SFTP (katman 5). Shell, tünel, yönlendirme yok.
# SFTP erişimi kapatılan hesaplar tamamen reddedilir.
DenyGroups nonepanel-nosftp
Match Group nonepanel-users
    ChrootDirectory %h
    ForceCommand internal-sftp -d /public_html
    AllowTcpForwarding no
    AllowStreamLocalForwarding no
    AllowAgentForwarding no
    PermitTunnel no
    X11Forwarding no
    PermitTTY no
    # Hesapların SFTP girişi parolayla kalır; yönetici SSH ayarında parola girişini kapatsa bile (karar #76)
    PasswordAuthentication yes
S
sshd -t && systemctl reload sshd

log "tamam"
