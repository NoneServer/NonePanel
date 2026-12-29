#!/usr/bin/env bash
# NonePanel — müşteri paneli süreci (karar #158). Kurulum, güncelleme ve geri dönüşte çalışır; idempotent.
#
# Müşteri paneli (4644) yönetici panelinden ayrı bir PHP-FPM havuzunda, ayrı sistem kullanıcısıyla (nonepanel-c) çalışır:
#   - kendi .env'i (/etc/nonepanel/customer/.env, root:nonepanel-c 0640), kendi APP_KEY'i, kendi depolama klasörü
#   - yetkisi kısıtlı MariaDB kullanıcısı (nonepanel_c): yalnızca settings/packages okuma, kendi oturum ve önbellek tabloları
#   - NoneCore istemci sertifikasına, panelin .env'ine, yönetici depolamasına erişemez
#   - yönetici tarafına yalnızca aracıdan (127.0.0.1:7445, belirteçli) ulaşır
# Giriş, 2FA, yönetici girişi ve etkinleştirme istekleri nginx'te doğrudan yönetici havuzuna gider (ön kapı).
#
# Kullanım: customer-pool.sh [setup|caches]   (varsayılan: setup + caches)
set -euo pipefail
[ "$(id -u)" -eq 0 ] || { echo "root gerekli" >&2; exit 1; }
MODE=${1:-all}
APP=/opt/nonepanel/panel
SEC=/etc/nonepanel/panel
CSEC=/etc/nonepanel/customer
CHOME=/var/lib/nonepanel-c
PHPV=${PHPV:-84}
PHP=/opt/remi/php${PHPV}/root/usr/bin/php
FPM_D=/etc/opt/remi/php${PHPV}/php-fpm.d
CSOCK=/var/opt/remi/php${PHPV}/run/php-fpm/nonepanel-c.sock
log() { printf '[customer-pool] %s\n' "$*"; }

CENV=(NP_ROLE=customer NP_PANEL=user
  APP_CONFIG_CACHE=$CHOME/cache/config.php APP_ROUTES_CACHE=$CHOME/cache/routes-user.php
  APP_SERVICES_CACHE=$CHOME/cache/services.php APP_PACKAGES_CACHE=$CHOME/cache/packages.php
  APP_EVENTS_CACHE=$CHOME/cache/events.php)

envget() { grep -E "^$1=" "$2" 2>/dev/null | head -1 | cut -d= -f2- || true; }
setkv() { # dosya anahtar değer
  local f=$1 k=$2 v=$3
  if grep -qE "^$k=" "$f"; then
    python3 - "$f" "$k" "$v" <<'PY'
import sys
f, k, v = sys.argv[1:4]
lines = open(f).read().split('\n')
lines = [k + '=' + v if l.startswith(k + '=') else l for l in lines]
open(f, 'w').write('\n'.join(lines))
PY
  else
    printf '%s=%s\n' "$k" "$v" >> "$f"
  fi
}

setup() {
  log "kullanıcı ve klasörler"
  id nonepanel-c >/dev/null 2>&1 || useradd --system --home-dir "$CHOME" --shell /sbin/nologin nonepanel-c
  install -d -m 0750 -o nonepanel-c -g nonepanel-c "$CHOME"
  for d in cache tmp storage storage/app storage/app/public storage/framework storage/framework/cache storage/framework/cache/data \
           storage/framework/sessions storage/framework/views storage/logs; do
    install -d -m 0700 -o nonepanel-c -g nonepanel-c "$CHOME/$d"
  done
  install -d -m 0750 -o root -g nonepanel-c "$CSEC"
  # dosya yükleme/indirme ara klasörü: zincir root'a ait (NoneCore da denetler ve eksikse oluşturur)
  install -d -m 0711 -o nonepanel -g nonepanel /var/lib/nonepanel
  install -d -m 0755 -o root -g root /var/lib/nonepanel/cspool
  install -d -m 0700 -o nonepanel-c -g nonepanel-c /var/lib/nonepanel/cspool/up
  install -d -m 0770 -o root -g nonepanel-c /var/lib/nonepanel/cspool/down

  log "anahtar ve .env"
  local RENV=$APP/.env CENVF=$CSEC/.env
  [ -f "$RENV" ] || { echo "panel .env yok" >&2; exit 1; }
  # müşteri sürecinin APP_KEY'i yönetici .env'inde de durur (ön kapı müşteri oturumunu bu anahtarla yazar)
  local CKEY; CKEY=$(envget CUSTOMER_APP_KEY "$RENV")
  if [ -z "$CKEY" ]; then
    CKEY="base64:$(openssl rand -base64 32)"
    setkv "$RENV" CUSTOMER_APP_KEY "$CKEY"
  fi
  if [ ! -f "$SEC/db-customer.pass" ]; then
    ( umask 077; openssl rand -base64 33 | tr -d '/+=\n' | head -c 40 > "$SEC/db-customer.pass" )
  fi
  chown root:root "$SEC/db-customer.pass"; chmod 0600 "$SEC/db-customer.pass"
  local CDBP; CDBP=$(cat "$SEC/db-customer.pass")
  local DB; DB=$(envget DB_DATABASE "$RENV"); DB=${DB:-nonepanel}
  # yönetici .env'inden gizli olmayan ayarlar; gizliler (APP_KEY, DB_PASSWORD, MAIL_PASSWORD, NONECORE_*) asla kopyalanmaz
  ( umask 027
    { echo "# NonePanel müşteri paneli süreci (karar #158). customer-pool.sh yazar; elle değiştirme."
      grep -E '^(APP_NAME|APP_ENV|APP_DEBUG|APP_URL|APP_LOCALE|APP_FALLBACK_LOCALE|APP_FAKER_LOCALE|APP_TIMEZONE|LOG_LEVEL|LOG_DAILY_DAYS|NP_USER_PORT|NONEPANEL_NAMESERVERS|SESSION_LIFETIME|PANEL_HOSTS|NP_AI_MOCK_URL|NP_VENDOR_URL)=' "$RENV" || true
      echo "APP_KEY=$CKEY"
      echo "NP_ROLE=customer"
      echo "LOG_CHANNEL=daily"
      echo "DB_CONNECTION=mysql"
      echo "DB_HOST=127.0.0.1"
      echo "DB_PORT=3306"
      echo "DB_DATABASE=$DB"
      echo "DB_USERNAME=nonepanel_c"
      echo "DB_PASSWORD=$CDBP"
      echo "SESSION_DRIVER=database"
      echo "SESSION_TABLE=customer_sessions"
      echo "SESSION_ENCRYPT=true"
      echo "SESSION_SECURE_COOKIE=true"
      echo "SESSION_COOKIE=np_user_session"
      echo "CACHE_STORE=database"
      echo "DB_CACHE_TABLE=customer_cache"
      echo "DB_CACHE_LOCK_TABLE=customer_cache_locks"
      echo "QUEUE_CONNECTION=sync"
      echo "MAIL_MAILER=log"
      echo "NP_BROKER_URL=http://127.0.0.1:7445"
      echo "NP_SPOOL=/var/lib/nonepanel/cspool"
      echo "NONECORE_CERT=/nonexistent"
      echo "NONECORE_KEY=/nonexistent"
    } > "$CENVF.new" )
  chown root:nonepanel-c "$CENVF.new"; chmod 0640 "$CENVF.new"; mv -f "$CENVF.new" "$CENVF"

  log "veritabanı kullanıcısı (yalnızca gerekli tablolar)"
  mysql -uroot <<SQL
CREATE USER IF NOT EXISTS 'nonepanel_c'@'127.0.0.1' IDENTIFIED BY '$CDBP';
ALTER USER 'nonepanel_c'@'127.0.0.1' IDENTIFIED BY '$CDBP' WITH MAX_USER_CONNECTIONS 40;
REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'nonepanel_c'@'127.0.0.1';
GRANT SELECT ON \`$DB\`.settings TO 'nonepanel_c'@'127.0.0.1';
GRANT SELECT ON \`$DB\`.packages TO 'nonepanel_c'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON \`$DB\`.customer_sessions TO 'nonepanel_c'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON \`$DB\`.customer_cache TO 'nonepanel_c'@'127.0.0.1';
GRANT SELECT, INSERT, UPDATE, DELETE ON \`$DB\`.customer_cache_locks TO 'nonepanel_c'@'127.0.0.1';
FLUSH PRIVILEGES;
SQL

  log "PHP-FPM havuzu (nonepanel-c)"
  cat > "$FPM_D/nonepanel-c.conf.new" <<POOL
; NonePanel müşteri paneli (karar #158) — customer-pool.sh yazar
[nonepanel-c]
user = nonepanel-c
group = nonepanel-c
listen = $CSOCK
listen.owner = nginx
listen.group = nginx
listen.mode = 0660
pm = ondemand
pm.max_children = 16
pm.process_idle_timeout = 30s
security.limit_extensions = .php
clear_env = yes
env[NP_ROLE] = customer
env[NP_PANEL] = user
env[APP_CONFIG_CACHE] = $CHOME/cache/config.php
env[APP_ROUTES_CACHE] = $CHOME/cache/routes-user.php
env[APP_SERVICES_CACHE] = $CHOME/cache/services.php
env[APP_PACKAGES_CACHE] = $CHOME/cache/packages.php
env[APP_EVENTS_CACHE] = $CHOME/cache/events.php
php_admin_value[expose_php] = Off
php_admin_value[open_basedir] = $APP:$CHOME:$CSEC:/var/lib/nonepanel/cspool
php_admin_value[upload_tmp_dir] = $CHOME/tmp
php_admin_value[sys_temp_dir] = $CHOME/tmp
php_admin_value[disable_functions] = exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec
php_admin_value[allow_url_include] = Off
php_admin_value[session.cookie_secure] = 1
php_admin_value[session.cookie_httponly] = 1
php_admin_value[upload_max_filesize] = 64M
php_admin_value[post_max_size] = 64M
POOL
  mv -f "$FPM_D/nonepanel-c.conf.new" "$FPM_D/nonepanel-c.conf"

  log "SELinux etiketleri"
  if command -v semanage >/dev/null; then
    semanage fcontext -a -t httpd_sys_rw_content_t "$CHOME(/.*)?" 2>/dev/null || semanage fcontext -m -t httpd_sys_rw_content_t "$CHOME(/.*)?"
    semanage fcontext -a -t httpd_sys_content_t "$CSEC(/.*)?" 2>/dev/null || semanage fcontext -m -t httpd_sys_content_t "$CSEC(/.*)?"
    semanage fcontext -a -t httpd_sys_rw_content_t "/var/lib/nonepanel/cspool(/.*)?" 2>/dev/null || semanage fcontext -m -t httpd_sys_rw_content_t "/var/lib/nonepanel/cspool(/.*)?"
    restorecon -R "$CHOME" "$CSEC" /var/lib/nonepanel/cspool 2>/dev/null || true
  fi
}

caches() {
  [ -f "$CSEC/.env" ] || return 0
  log "önbellekler (müşteri süreci ve aracı)"
  cd "$APP"
  # müşteri süreci: kendi önbellekleri, kendi kullanıcısıyla
  setpriv --reuid=nonepanel-c --regid=nonepanel-c --init-groups -- env -i PATH=/usr/bin:/bin HOME="$CHOME" "${CENV[@]}" "$PHP" artisan optimize:clear -q --no-interaction || true
  setpriv --reuid=nonepanel-c --regid=nonepanel-c --init-groups -- env -i PATH=/usr/bin:/bin HOME="$CHOME" "${CENV[@]}" "$PHP" artisan optimize -q --no-interaction
  # yönetici havuzu: müşteri portunun ön kapı rotaları ve aracı rotaları
  sudo -u nonepanel env NP_PANEL=user APP_ROUTES_CACHE="$APP/bootstrap/cache/routes-user.php" "$PHP" artisan route:cache -q
  sudo -u nonepanel env NP_BROKER=1 APP_ROUTES_CACHE="$APP/bootstrap/cache/routes-broker.php" "$PHP" artisan route:cache -q
}

case "$MODE" in
  setup) setup ;;
  caches) caches ;;
  all) setup; caches ;;
  *) echo "kullanım: $0 [setup|caches]" >&2; exit 2 ;;
esac
