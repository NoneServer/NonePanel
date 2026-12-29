#!/usr/bin/env bash
# NonePanel installer adımı: panel çalışma ortamı.
#   nginx (:8443, yalnızca panel) · PHP 8.4 FPM (nonepanel havuzu) · MariaDB (127.0.0.1) · composer · nodejs
#   nonepanel sistem kullanıcısı · SELinux etiketleri · firewalld
# İdempotent. Gizli değerler /etc/nonepanel/panel/ altında (0640 root:nonepanel).
set -euo pipefail
log() { printf '[panel-stack] %s\n' "$*"; }
[ "$(id -u)" -eq 0 ] || { echo "root gerekli" >&2; exit 1; }

PHPV=${PHPV:-84}
APP=/opt/nonepanel/panel
SEC=/etc/nonepanel/panel
FPM_D=/etc/opt/remi/php${PHPV}/php-fpm.d
SOCK=/var/opt/remi/php${PHPV}/run/php-fpm/nonepanel.sock
PORT=${NONEPANEL_ROOT_PORT:-4643}   # root panel. Diğer panellerin portlarıyla çakışmaz.
UPORT=${NONEPANEL_USER_PORT:-4644} # müşteri paneli (karar #89)

log "paketler"
rpm -q remi-release >/dev/null 2>&1 || dnf -y -q install https://rpms.remirepo.net/enterprise/remi-release-10.rpm
dnf -y -q install nginx mariadb-server git unzip nodejs npm bubblewrap policycoreutils-python-utils \
  php${PHPV}-php-fpm php${PHPV}-php-cli php${PHPV}-php-mysqlnd php${PHPV}-php-mbstring php${PHPV}-php-xml \
  php${PHPV}-php-intl php${PHPV}-php-zip php${PHPV}-php-bcmath php${PHPV}-php-gd php${PHPV}-php-sodium \
  php${PHPV}-php-opcache php${PHPV}-php-process php${PHPV}-php-pdo >/dev/null
ln -sf /opt/remi/php${PHPV}/root/usr/bin/php /usr/local/bin/php
if ! command -v composer >/dev/null; then
  dnf -y -q install composer >/dev/null 2>&1 || {
    log "composer dnf'te yok, imzası doğrulanarak indiriliyor"
    EXPECTED=$(curl -fsSL https://composer.github.io/installer.sig)
    php -r "copy('https://getcomposer.org/installer', '/tmp/composer-setup.php');"
    ACTUAL=$(php -r "echo hash_file('sha384', '/tmp/composer-setup.php');")
    [ "$EXPECTED" = "$ACTUAL" ] || { echo "composer imzası tutmadı" >&2; exit 1; }
    php /tmp/composer-setup.php --quiet --install-dir=/usr/local/bin --filename=composer; rm -f /tmp/composer-setup.php
  }
fi

log "kullanıcı ve dizinler"
id nonepanel >/dev/null 2>&1 || useradd --system --home-dir /var/lib/nonepanel --shell /sbin/nologin nonepanel
install -d -m 0755 -o root -g root /opt/nonepanel
chmod 0711 /etc/nonepanel   # panel kullanıcısı /etc/nonepanel/panel'e geçebilsin; içerik listelenemez
install -d -m 0750 -o root -g nonepanel "$SEC"
install -d -m 0711 -o nonepanel -g nonepanel /var/lib/nonepanel # nginx yalnızca acme-challenge'a geçer (#120)

log "panelin NoneCore istemci sertifikası (CA anahtarı panelle paylaşılmaz)"
for f in panel.crt ca.crt; do install -m 0644 -o root -g nonepanel /etc/nonepanel/pki/$f "$SEC/$f"; done
install -m 0640 -o root -g nonepanel /etc/nonepanel/pki/panel.key "$SEC/panel.key"

log "panel web sertifikası (ayrı ECDSA web CA'sı; ileride Let's Encrypt)"
# Not: NoneCore'un iç CA'sı Ed25519'dur; tarayıcılar Ed25519 imzalı sertifikaları KABUL ETMEZ.
# Bu yüzden web için ayrı bir ECDSA P-384 CA kullanılır.
PKI=/etc/nonepanel/pki
if [ ! -f "$PKI/web-ca.key" ]; then
  ( umask 077
    openssl ecparam -name secp384r1 -genkey -noout -out "$PKI/web-ca.key"
    openssl req -x509 -new -key "$PKI/web-ca.key" -sha384 -days 3650 -subj "/O=NonePanel/CN=NonePanel Web CA ($(hostname -f))" \
      -addext "basicConstraints=critical,CA:TRUE,pathlen:0" -addext "keyUsage=critical,keyCertSign,cRLSign" -out "$PKI/web-ca.crt" )
  chmod 0644 "$PKI/web-ca.crt"
fi
# Panelden Let's Encrypt sertifikası alındıysa (#119) dokunulmaz; yenilemeyi NoneCore yapar
if grep -qs '"type": "acme"' /etc/nonepanel/acme/panel-cert.json; then
  log "panel sertifikası: Let's Encrypt (NoneCore yönetiyor)"
elif [ ! -f "$SEC/web.crt" ] || ! openssl verify -CAfile "$PKI/web-ca.crt" "$SEC/web.crt" >/dev/null 2>&1; then
  FQDN=$(hostname -f); IP=$(ip -4 route get 1.1.1.1 | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}')
  ( umask 077
    openssl ecparam -name prime256v1 -genkey -noout -out "$SEC/web.key"
    openssl req -new -key "$SEC/web.key" -subj "/O=NonePanel/CN=$FQDN" -out /tmp/web.csr
    printf 'basicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature\nextendedKeyUsage=serverAuth\nsubjectAltName=DNS:%s,IP:%s\n' "$FQDN" "$IP" > /tmp/web.ext
    openssl x509 -req -sha256 -in /tmp/web.csr -CA "$PKI/web-ca.crt" -CAkey "$PKI/web-ca.key" -CAcreateserial -days 398 -extfile /tmp/web.ext -out "$SEC/web.crt" 2>/dev/null
    rm -f /tmp/web.csr /tmp/web.ext )
  chgrp root "$SEC/web.key"; chmod 0640 "$SEC/web.key"; chmod 0644 "$SEC/web.crt"
  systemctl reload nginx 2>/dev/null || true
fi

log "MariaDB (yalnızca 127.0.0.1)"
cat > /etc/my.cnf.d/nonepanel.cnf <<CNF
[mysqld]
bind-address=127.0.0.1
skip-name-resolve
local-infile=0
CNF
systemctl enable --now mariadb >/dev/null 2>&1
if [ ! -f "$SEC/db.pass" ]; then
  ( umask 077; openssl rand -base64 33 | tr -d '/+=\n' | head -c 40 > "$SEC/db.pass" )
  chown root:nonepanel "$SEC/db.pass"; chmod 0640 "$SEC/db.pass"
fi
DBP=$(cat "$SEC/db.pass")
mysql -uroot <<SQL
CREATE DATABASE IF NOT EXISTS nonepanel CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci;
CREATE USER IF NOT EXISTS 'nonepanel'@'127.0.0.1' IDENTIFIED BY '$DBP';
ALTER USER 'nonepanel'@'127.0.0.1' IDENTIFIED BY '$DBP';
GRANT ALL PRIVILEGES ON nonepanel.* TO 'nonepanel'@'127.0.0.1';
DELETE FROM mysql.global_priv WHERE User='';
DROP DATABASE IF EXISTS test;
FLUSH PRIVILEGES;
SQL

log "PHP-FPM havuzu"
[ -f "$FPM_D/www.conf" ] && mv "$FPM_D/www.conf" "$FPM_D/www.conf.disabled"
cat > "$FPM_D/nonepanel.conf" <<POOL
[nonepanel]
user = nonepanel
group = nonepanel
listen = $SOCK
listen.owner = nginx
listen.group = nginx
listen.mode = 0660
pm = ondemand
pm.max_children = 10
pm.process_idle_timeout = 30s
security.limit_extensions = .php
php_admin_value[expose_php] = Off
php_admin_value[open_basedir] = $APP:/etc/nonepanel/panel:/tmp:/var/lib/nonepanel
php_admin_value[disable_functions] = exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec
php_admin_value[session.cookie_secure] = 1
php_admin_value[session.cookie_httponly] = 1
php_admin_value[upload_max_filesize] = 64M
php_admin_value[post_max_size] = 64M
POOL
systemctl enable --now php${PHPV}-php-fpm >/dev/null 2>&1; systemctl restart php${PHPV}-php-fpm

log "nginx (:$PORT)"
install -d -m 0755 /etc/nginx/nonepanel/panel.d
# http düzeyi sertleştirme: sürüm bilgisi hiçbir sunucu bloğunda görünmesin (siteler dahil)
cat > /etc/nginx/conf.d/00-nonepanel-http.conf <<'NGX'
# NonePanel — http düzeyi ayarlar
server_tokens off;
# Panel CSP'si (karar #108): panel sayfalarında satır içi betik ve eval yok.
# phpMyAdmin kendi satır içi betiklerini kullanır; yalnızca /phpmyadmin/ altında gevşek kalır.
map $uri $np_panel_csp {
    ~^/satin-al/siparis/[A-Za-z0-9]+/ode/paytr "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.bunny.net; font-src 'self' https://fonts.bunny.net data:; img-src 'self' data: https:; connect-src 'self'; frame-src https://www.paytr.com; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'";
    ~^/phpmyadmin/ "default-src 'self'; script-src 'self' 'unsafe-inline' 'unsafe-eval'; style-src 'self' 'unsafe-inline' https://fonts.bunny.net; font-src 'self' https://fonts.bunny.net data:; img-src 'self' data: blob: https:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'";
    default        "default-src 'self'; script-src 'self'; style-src 'self' 'unsafe-inline' https://fonts.bunny.net; font-src 'self' https://fonts.bunny.net data:; img-src 'self' data: blob: https:; connect-src 'self'; frame-ancestors 'none'; base-uri 'self'; form-action 'self'; object-src 'none'";
}
NGX

cat > /etc/nginx/conf.d/nonepanel.conf <<NGX
server {
    listen $PORT ssl;
    listen [::]:$PORT ssl;
    http2 on;
    server_name _;
    root $APP/public;
    index index.php;

    ssl_certificate     $SEC/web.crt;
    ssl_certificate_key $SEC/web.key;
    ssl_protocols TLSv1.2 TLSv1.3;
    ssl_prefer_server_ciphers off;

    server_tokens off;
    # https portuna düz http ile gelen isteği https'e çevir (nginx'in "400 plain HTTP" sayfası yerine)
    error_page 497 =301 https://\$host:\$server_port\$request_uri;
    client_max_body_size 64m;
    # Livewire istekleri (bileşen durumu + form) çoğu zaman 16 KB'ı aşar; varsayılan tamponla diske yazılıp
    # "client request body is buffered to a temporary file" uyarısı üretir. Büyük yüklemeler yine diske gider.
    client_body_buffer_size 256k;
    add_header X-Frame-Options "DENY" always;
    add_header X-Content-Type-Options "nosniff" always;
    add_header Referrer-Policy "same-origin" always;
    add_header Strict-Transport-Security "max-age=31536000" always;
    add_header Permissions-Policy "camera=(), microphone=(), geolocation=()" always;
    # CSP yola göre 00-nonepanel-http.conf'taki map'ten gelir (karar #108)
    add_header Content-Security-Policy \$np_panel_csp always;

    include /etc/nginx/nonepanel/panel.d/*.conf;
    location / { try_files \$uri \$uri/ /index.php?\$query_string; }
    # panelin PHP-FPM'i çalışmıyorsa NonePanel sayfası (#117; sayfayı NoneCore yazar)
    error_page 502 504 /__nonepanel/panel-down.html;
    location ^~ /__nonepanel/ { internal; ssi on; alias /usr/share/nonepanel/pages/; }
    location ~ \.php\$ {
        try_files \$uri =404;
        fastcgi_pass unix:$SOCK;
        fastcgi_param SCRIPT_FILENAME \$realpath_root\$fastcgi_script_name;
        include fastcgi_params;
        # uzun işlemler (SSL alma, veritabanı yedekleyip silme) için; PHP tarafında işlem bazında set_time_limit
        fastcgi_read_timeout 300s;
        fastcgi_hide_header X-Powered-By;
    }
    location ~ /\.(?!well-known) { deny all; }
}
NGX
# müşteri paneli (karar #89): aynı uygulama, ayrı port. 0.1.4'ten (karar #158) ayrı PHP-FPM havuzunda (nonepanel-c,
# scripts/customer-pool.sh): giriş/2FA/yönetici girişi/etkinleştirme "ön kapı" olarak yönetici havuzuna, geri kalan her şey
# müşteri sürecine gider. Müşteri süreci yönetici tarafına yalnızca aracıdan (127.0.0.1:7445) ulaşır.
CSOCK=/var/opt/remi/php${PHPV}/run/php-fpm/nonepanel-c.sock
install -d -m 0755 /etc/nginx/nonepanel
cat > /etc/nginx/nonepanel/front.conf <<NGX
# NonePanel (karar #158): müşteri portunun ön kapısı — bu istekler yönetici havuzunda işlenir (gerçek istemci IP'si,
# hız sınırı, otomatik engelleme, giriş geçmişi). Oturum müşteri sürecinin anahtarıyla yazılır.
location ~ ^/(giris(/dogrulama)?|dil)\$ { include /etc/nginx/nonepanel/front-fcgi.conf; }
location ^~ /_np/gir/ { include /etc/nginx/nonepanel/front-fcgi.conf; }
location ^~ /_np/parola/ { include /etc/nginx/nonepanel/front-fcgi.conf; }
location ^~ /_np/marka/ { include /etc/nginx/nonepanel/front-fcgi.conf; }
location ^~ /destek/ek/ { include /etc/nginx/nonepanel/front-fcgi.conf; }
location ^~ /api/hook/git/ { include /etc/nginx/nonepanel/front-fcgi.conf; }
# faturalama (0.1.7): sipariş sayfası ve ödeme dönüşleri
location ^~ /satin-al { include /etc/nginx/nonepanel/front-fcgi.conf; }
location ^~ /_np/odeme/ { include /etc/nginx/nonepanel/front-fcgi.conf; }
NGX
cat > /etc/nginx/nonepanel/front-fcgi.conf <<NGX
include fastcgi_params;
fastcgi_pass unix:$SOCK;
fastcgi_param SCRIPT_FILENAME $APP/public/index.php;
fastcgi_param SCRIPT_NAME /index.php;
fastcgi_param NP_PANEL user;
fastcgi_param NP_FRONT 1;
fastcgi_param APP_ROUTES_CACHE $APP/bootstrap/cache/routes-user.php;
fastcgi_read_timeout 120s;
fastcgi_hide_header X-Powered-By;
NGX
sed -e "s|listen $PORT ssl;|listen $UPORT ssl;|" -e "s|listen \[::\]:$PORT ssl;|listen [::]:$UPORT ssl;|" \
    -e 's|    include /etc/nginx/nonepanel/panel.d/\*.conf;|    include /etc/nginx/nonepanel/user.d/*.conf;\n    include /etc/nginx/nonepanel/front.conf;|' \
    -e "s|        fastcgi_pass unix:$SOCK;|        fastcgi_pass unix:$CSOCK;|" \
    -e "s|        include fastcgi_params;|        include fastcgi_params;\n        fastcgi_param NP_PANEL user;|" \
    /etc/nginx/conf.d/nonepanel.conf > /etc/nginx/conf.d/nonepanel-user.conf
# aracı (karar #158): yalnızca 127.0.0.1; müşteri sürecinin yönetici tarafına tek yolu (belirteçli /_b/* işlemleri)
cat > /etc/nginx/conf.d/nonepanel-broker.conf <<NGX
# NonePanel aracı (karar #158) — müşteri paneli süreci → yönetici havuzu. Dışarıya kapalı (yalnızca 127.0.0.1).
server {
    listen 127.0.0.1:7445;
    server_name _;
    server_tokens off;
    access_log off;
    client_max_body_size 32m;
    client_body_buffer_size 1m;
    location ^~ /_b/ {
        include fastcgi_params;
        fastcgi_pass unix:$SOCK;
        fastcgi_param SCRIPT_FILENAME $APP/public/index.php;
        fastcgi_param SCRIPT_NAME /index.php;
        fastcgi_param NP_BROKER 1;
        fastcgi_param APP_ROUTES_CACHE $APP/bootstrap/cache/routes-broker.php;
        fastcgi_read_timeout 960s;
        fastcgi_hide_header X-Powered-By;
    }
    location / { return 404; }
}
NGX
install -d -m 0755 /etc/nginx/nonepanel/user.d
# aracı portu (7445) SELinux modülünde: nginx dinlemeden önce yüklü olmalı
install -D -m 0644 "$(dirname "$0")/../../packaging/selinux/nonepanel.cil" /usr/share/nonepanel/selinux/nonepanel.cil 2>/dev/null || true
[ -f /usr/share/nonepanel/selinux/nonepanel.cil ] && semodule -i /usr/share/nonepanel/selinux/nonepanel.cil
# panel portları nginx başlamadan önce SELinux'ta http_port_t olmalı (temiz kurulumda bind() Permission denied)
semanage port -a -t http_port_t -p tcp $PORT 2>/dev/null || semanage port -m -t http_port_t -p tcp $PORT
semanage port -a -t http_port_t -p tcp $UPORT 2>/dev/null || semanage port -m -t http_port_t -p tcp $UPORT
nginx -t -q
systemctl enable nginx >/dev/null 2>&1
if systemctl is-active -q nginx; then systemctl reload nginx; else systemctl start nginx; fi

log "web terminali (karar #94): nginx → 127.0.0.1:7444 (NoneCore), her panel kendi adıyla"
install -d -m 0755 /etc/nginx/nonepanel/panel.d /etc/nginx/nonepanel/user.d
for P in panel user; do
  NAME=root; [ "$P" = user ] && NAME=user
  cat > /etc/nginx/nonepanel/$P.d/terminal.conf <<NGX
# NonePanel: web terminali — tek kullanımlık anahtarla (NoneCore term.open), yalnızca WebSocket
location ^~ /_np/term/ {
    proxy_pass http://127.0.0.1:7444;
    proxy_http_version 1.1;
    proxy_set_header Upgrade \$http_upgrade;
    proxy_set_header Connection "upgrade";
    proxy_set_header Host 127.0.0.1;
    proxy_set_header X-NP-Panel $NAME;
    proxy_set_header X-NP-Host \$http_host;
    proxy_read_timeout 1h;
    proxy_send_timeout 1h;
    proxy_buffering off;
}
NGX
done
# terminal oturumlarının toplam sınırı (her oturumun kendi sınırı ayrıca birim özelliklerinde)
cat > /etc/systemd/system/nonepanel-term.slice <<'SL'
[Unit]
Description=NonePanel web terminal sessions
[Slice]
MemoryMax=4G
TasksMax=1024
CPUQuota=200%
SL
# kötü amaçlı yazılım taraması (karar #102): tüm tarama süreçlerinin toplam sınırı
cat > /etc/systemd/system/nonepanel-scan.slice <<'SL'
[Unit]
Description=NonePanel malware scan
[Slice]
MemoryMax=3G
CPUQuota=100%
IOWeight=10
SL
systemctl daemon-reload
nginx -t -q && systemctl reload nginx

log "SELinux"
install -D -m 0644 "$(dirname "$0")/../../packaging/selinux/nonepanel.cil" /usr/share/nonepanel/selinux/nonepanel.cil 2>/dev/null || true
semanage fcontext -a -t httpd_sys_content_t "$APP(/.*)?" 2>/dev/null || semanage fcontext -m -t httpd_sys_content_t "$APP(/.*)?"
semanage fcontext -a -t httpd_sys_rw_content_t "$APP/(storage|bootstrap/cache)(/.*)?" 2>/dev/null || semanage fcontext -m -t httpd_sys_rw_content_t "$APP/(storage|bootstrap/cache)(/.*)?"
semanage fcontext -a -t httpd_sys_content_t "$SEC(/.*)?" 2>/dev/null || true
semanage port -a -t http_port_t -p tcp $PORT 2>/dev/null || true
semanage port -a -t http_port_t -p tcp $UPORT 2>/dev/null || true
# php-fpm → NoneCore: yalnızca 7443'e izin veren özel modül (httpd_can_network_connect AÇILMAZ)
semanage port -d -t http_port_t -p tcp 7443 2>/dev/null || true
semodule -i /usr/share/nonepanel/selinux/nonepanel.cil
setsebool -P httpd_can_network_connect_db 1
restorecon -R "$SEC" /opt/nonepanel 2>/dev/null || true

log "firewalld"
# Kullanılmayan servisleri dışarı kapat (saldırı testi bulgusu: cockpit açık görünüyordu)
for svc in cockpit; do firewall-cmd -q --permanent --remove-service=$svc 2>/dev/null || true; done
firewall-cmd -q --permanent --add-port=$PORT/tcp --add-port=$UPORT/tcp && firewall-cmd -q --reload

log "tamam: https://$(hostname -f):$PORT"
