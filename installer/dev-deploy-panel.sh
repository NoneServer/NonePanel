#!/usr/bin/env bash
# GELİŞTİRME: VM'deki /opt/nonepanel/panel kaynağını derler ve yayına alır.
# (Üretimde bu iş nonepanel RPM paketinin içinde, önceden derlenmiş gelecek.)
set -euo pipefail
APP=/opt/nonepanel/panel; SEC=/etc/nonepanel/panel
cd "$APP"
export COMPOSER_ALLOW_SUPERUSER=1 COMPOSER_NO_INTERACTION=1

if [ ! -f .env ]; then cp .env.example .env; fi
setenv() { grep -q "^$1=" .env && sed -i "s|^$1=.*|$1=$2|" .env || echo "$1=$2" >> .env; }
setenv APP_NAME NonePanel
setenv APP_ENV production
setenv APP_DEBUG false
setenv APP_URL "https://$(ip -4 route get 1.1.1.1 | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}'):4643"
setenv APP_LOCALE tr
setenv APP_FALLBACK_LOCALE en
setenv APP_FAKER_LOCALE tr_TR
setenv DB_CONNECTION mysql
setenv DB_HOST 127.0.0.1
setenv DB_PORT 3306
setenv DB_DATABASE nonepanel
setenv DB_USERNAME nonepanel
setenv DB_PASSWORD "$(cat $SEC/db.pass)"
setenv SESSION_DRIVER database
setenv SESSION_SECURE_COOKIE true
setenv SESSION_ENCRYPT true
setenv LOG_CHANNEL daily
sed -i 's|^\(#\s*\)\?APP_TIMEZONE=.*||' .env
chown root:nonepanel .env; chmod 0640 .env

# composer, sistemdeki /usr/bin/php ile değil panelin PHP 8.4 (Remi) sürümüyle çalışmalı
php84 "$(command -v composer)" install --no-dev --optimize-autoloader -q
# uygulama anahtarı: vendor kurulduktan sonra (temiz kurulumda vendor/ yok)
grep -q '^APP_KEY=base64' .env || php84 artisan key:generate --force -q
npm install --no-audit --no-fund --loglevel=error
npm run build >/dev/null

chown -R root:root "$APP"; chown root:nonepanel .env
# kod: root'a ait, herkes okur, kimse (panel dahil) yazamaz
find "$APP" -path "$APP/storage" -prune -o -path "$APP/bootstrap/cache" -prune -o -path "$APP/vendor" -prune -o -path "$APP/node_modules" -prune -o -type d -exec chmod 0755 {} + -o -type f -exec chmod 0644 {} +
chmod 0755 artisan; chmod 0640 .env
chown -R nonepanel:nonepanel storage bootstrap/cache
find storage bootstrap/cache -type d -exec chmod 0770 {} +
restorecon -R "$APP"

sudo -u nonepanel php84 artisan migrate --force -q
sudo -u nonepanel php84 artisan optimize:clear -q
sudo -u nonepanel php84 artisan optimize -q
# müşteri paneli rotaları ayrı önbellekte (karar #89)
sudo -u nonepanel env NP_PANEL=user APP_ROUTES_CACHE="$APP/bootstrap/cache/routes-user.php" php84 artisan route:cache -q
# müşteri paneli ayrı süreçte (karar #158): kullanıcı, havuz, .env, kısıtlı veritabanı kullanıcısı, önbellekler, aracı rotaları
bash "$APP/scripts/customer-pool.sh" setup
sudo -u nonepanel php84 artisan config:cache -q   # CUSTOMER_APP_KEY ilk kurulumda .env'e yeni eklenmiş olabilir
bash "$APP/scripts/customer-pool.sh" caches
systemctl reload php84-php-fpm
nginx -t -q && systemctl reload nginx
echo "dağıtım tamam"
