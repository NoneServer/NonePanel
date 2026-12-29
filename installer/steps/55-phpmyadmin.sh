#!/usr/bin/env bash
# phpMyAdmin (karar #72): EPEL paketi, yalnızca panel portundan (4643) ve panel oturumuyla.
# Kendi PHP-FPM havuzu (nonepanel-pma kullanıcısı); panelden hesap başına tek tıkla giriş (geçici MariaDB kullanıcısı).
set -euo pipefail
log() { echo "[55-phpmyadmin] $*"; }
SRC="$(cd "$(dirname "$0")/../.." && pwd)"

log "paket"
dnf -y -q install phpMyAdmin

log "paketin web sunucusu parçaları etkisizleştiriliyor (phpMyAdmin sitelerde açılmasın)"
for f in /etc/nginx/default.d/phpMyAdmin.conf /etc/nginx/conf.d/phpMyAdmin.conf /etc/httpd/conf.d/phpMyAdmin.conf; do
  if [ -f "$f" ]; then printf '# NonePanel: phpMyAdmin yalnızca panel portundan (4643) sunulur. Bu dosya bilerek boş.\n' > "$f"; fi
done
# dağıtımın PHP-FPM'i bağımlılık olarak gelir; kullanılmaz
systemctl disable --now php-fpm.service >/dev/null 2>&1 || true

log "kullanıcı ve klasörler"
id nonepanel-pma >/dev/null 2>&1 || useradd -r -M -d /var/lib/nonepanel-pma -s /sbin/nologin -c "NonePanel phpMyAdmin" nonepanel-pma
install -d -m 0750 -o nonepanel-pma -g nonepanel-pma /var/lib/nonepanel-pma /var/lib/nonepanel-pma/sessions /var/lib/nonepanel-pma/tmp
# token klasörü: NoneCore (root) yazar, phpMyAdmin okur ve siler; listeleyemez
install -d -m 0730 -o root -g nonepanel-pma /var/lib/nonepanel-pma/tokens
install -d -m 0755 /usr/share/nonepanel/pma
install -m 0644 "$SRC/packaging/phpmyadmin/np-signon.php" /usr/share/nonepanel/pma/np-signon.php
install -m 0644 "$SRC/packaging/phpmyadmin/np-config.php" /usr/share/nonepanel/pma/np-config.php
semanage fcontext -a -t httpd_sys_rw_content_t '/var/lib/nonepanel-pma(/.*)?' 2>/dev/null || semanage fcontext -m -t httpd_sys_rw_content_t '/var/lib/nonepanel-pma(/.*)?'
semanage fcontext -a -t httpd_sys_content_t '/usr/share/nonepanel/pma(/.*)?' 2>/dev/null || semanage fcontext -m -t httpd_sys_content_t '/usr/share/nonepanel/pma(/.*)?'
restorecon -R /var/lib/nonepanel-pma /usr/share/nonepanel/pma

log "yapılandırma"
CFG=/etc/phpMyAdmin/config.inc.php
if ! grep -q 'NonePanel' "$CFG" 2>/dev/null; then
  [ -f "$CFG" ] && cp -a "$CFG" "$CFG.rpm-orig"
  SECRET=$(head -c 24 /dev/urandom | base64 | tr -d '\n' | cut -c1-32)
  cat > "$CFG" <<PHP
<?php
// NonePanel tarafından üretildi (installer/steps/55-phpmyadmin.sh). Elle değişiklik yapılabilir;
// yeniden kurulumda bu satır görüldüğü için üzerine yazılmaz.
\$cfg['blowfish_secret'] = '$SECRET';
\$i = 1;
// 1: panelden tek tıkla giriş (hesaba özel geçici kullanıcı)
\$cfg['Servers'][\$i]['verbose'] = 'NonePanel';
\$cfg['Servers'][\$i]['auth_type'] = 'signon';
\$cfg['Servers'][\$i]['SignonSession'] = 'NPPMASignon';
\$cfg['Servers'][\$i]['SignonURL'] = '/veritabanlari/phpmyadmin';
\$cfg['Servers'][\$i]['LogoutURL'] = '/veritabanlari/phpmyadmin';
\$cfg['Servers'][\$i]['host'] = 'localhost';
\$cfg['Servers'][\$i]['AllowRoot'] = false;
\$i++;
// 2: veritabanı kullanıcı adı ve parolasıyla
\$cfg['Servers'][\$i]['verbose'] = 'MariaDB (user / password)';
\$cfg['Servers'][\$i]['auth_type'] = 'cookie';
\$cfg['Servers'][\$i]['host'] = 'localhost';
\$cfg['Servers'][\$i]['AllowRoot'] = false;
\$cfg['TempDir'] = '/var/lib/nonepanel-pma/tmp';
\$cfg['UploadDir'] = '';
\$cfg['SaveDir'] = '';
\$cfg['VersionCheck'] = false;
\$cfg['SendErrorReports'] = 'never';
\$cfg['ShowPhpInfo'] = false;
\$cfg['ShowServerInfo'] = false;
\$cfg['LoginCookieValidity'] = 3600;
\$cfg['ExecTimeLimit'] = 300;
// Yapılandırma depolaması (phpmyadmin veritabanı) kullanılmıyor: girişler geçici kullanıcılarla
// yapıldığı için kişisel ayar saklanamaz; uyarıyı gizle
\$cfg['PmaNoRelation_DisableWarning'] = true;
PHP
fi
# NonePanel ek ayarları (yönetici girişinde sunucu kartları vb.): eski kurulumlara da eklenir
grep -q 'np-config.php' "$CFG" || printf "\nrequire '/usr/share/nonepanel/pma/np-config.php';\n" >> "$CFG"
# paket /etc/phpMyAdmin'u root:apache 0750 kurar (güncellemede de böyle kalır): havuz kullanıcısı apache grubunda
getent group apache >/dev/null && usermod -aG apache nonepanel-pma
chown root:apache "$CFG"; chmod 0640 "$CFG"
[ -d /var/lib/phpMyAdmin ] && chown -R nonepanel-pma:nonepanel-pma /var/lib/phpMyAdmin || true

log "PHP-FPM havuzu (Remi PHP 8.4)"
cat > /etc/opt/remi/php84/php-fpm.d/nonepanel-pma.conf <<'F'
; NonePanel: phpMyAdmin havuzu
[nonepanel-pma]
user = nonepanel-pma
group = nonepanel-pma
listen = /var/opt/remi/php84/run/php-fpm/nonepanel-pma.sock
listen.owner = nginx
listen.group = nginx
listen.mode = 0660
pm = ondemand
pm.max_children = 8
pm.process_idle_timeout = 60s
security.limit_extensions = .php
php_admin_value[open_basedir] = /usr/share/phpMyAdmin/:/usr/share/php/:/etc/phpMyAdmin/:/var/lib/phpMyAdmin/:/var/lib/nonepanel-pma/:/usr/share/nonepanel/pma/
php_admin_value[session.save_path] = /var/lib/nonepanel-pma/sessions
php_admin_value[session.gc_maxlifetime] = 7200
php_admin_value[upload_tmp_dir] = /var/lib/nonepanel-pma/tmp
php_admin_value[sys_temp_dir] = /var/lib/nonepanel-pma/tmp
php_admin_value[upload_max_filesize] = 256M
php_admin_value[post_max_size] = 256M
php_admin_value[memory_limit] = 512M
php_admin_value[max_execution_time] = 300
php_admin_flag[expose_php] = off
php_admin_value[disable_functions] = exec,passthru,shell_exec,system,proc_open,popen,pcntl_exec,dl
F
systemctl reload php84-php-fpm || systemctl restart php84-php-fpm

log "nginx: panel sunucusuna phpMyAdmin konumları"
install -d -m 0755 /etc/nginx/nonepanel/panel.d
cat > /etc/nginx/nonepanel/panel.d/phpmyadmin.conf <<'N'
# NonePanel: phpMyAdmin — yalnızca panele giriş yapmış yöneticiye (auth_request → panel)
location = /_np_auth {
    internal;
    fastcgi_pass unix:/var/opt/remi/php84/run/php-fpm/nonepanel.sock;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /opt/nonepanel/panel/public/index.php;
    fastcgi_param SCRIPT_NAME /index.php;
    fastcgi_param REQUEST_URI /_np/pma-auth;
    fastcgi_param QUERY_STRING "";
    fastcgi_param REQUEST_METHOD GET;
    fastcgi_param CONTENT_LENGTH "";
    fastcgi_param CONTENT_TYPE "";
    fastcgi_pass_request_body off;
}
location @np_pma_login { return 302 /veritabanlari/phpmyadmin; }
location = /phpmyadmin { return 301 /phpmyadmin/; }
location = /phpmyadmin/np-signon.php {
    auth_request /_np_auth;
    error_page 401 = @np_pma_login;
    fastcgi_pass unix:/var/opt/remi/php84/run/php-fpm/nonepanel-pma.sock;
    include fastcgi_params;
    fastcgi_param SCRIPT_FILENAME /usr/share/nonepanel/pma/np-signon.php;
    fastcgi_param HTTPS on;
}
location ^~ /phpmyadmin/ {
    auth_request /_np_auth;
    error_page 401 = @np_pma_login;
    alias /usr/share/phpMyAdmin/;
    index index.php;
    client_max_body_size 256m;
    location ~ ^/phpmyadmin/(setup|libraries|templates|vendor|sql|doc|examples|test)/ { deny all; }
    location ~ ^/phpmyadmin/(.+\.php)$ {
        alias /usr/share/phpMyAdmin/$1;
        fastcgi_pass unix:/var/opt/remi/php84/run/php-fpm/nonepanel-pma.sock;
        include fastcgi_params;
        fastcgi_param SCRIPT_FILENAME /usr/share/phpMyAdmin/$1;
        fastcgi_param HTTPS on;
        fastcgi_read_timeout 300s;
        fastcgi_hide_header X-Powered-By;
    }
}
N
CONF=/etc/nginx/conf.d/nonepanel.conf
if ! grep -q 'panel.d/\*.conf' "$CONF"; then
  sed -i 's|^    location / { try_files \$uri \$uri/ /index.php?\$query_string; }|    include /etc/nginx/nonepanel/panel.d/*.conf;\n&|' "$CONF"
fi
# müşteri paneli (karar #91): aynı konumlar, giriş denetimi müşteri oturumuyla (yalnızca kendi veritabanları)
if [ -d /etc/nginx/nonepanel/user.d ]; then
  APP=/opt/nonepanel/panel
  # giriş denetimi müşteri paneli sürecinde (karar #158): oturum ve hesap aracıdan
  sed -e "s|^    include fastcgi_params;$|    include fastcgi_params;\n    fastcgi_param NP_PANEL user;|" \
      -e 's|fastcgi_pass unix:/var/opt/remi/php84/run/php-fpm/nonepanel.sock;|fastcgi_pass unix:/var/opt/remi/php84/run/php-fpm/nonepanel-c.sock;|' \
      -e '1s|.*|# NonePanel: phpMyAdmin — müşteri paneli (4644), müşteri oturumuyla (auth_request → müşteri paneli süreci)|' \
      /etc/nginx/nonepanel/panel.d/phpmyadmin.conf > /etc/nginx/nonepanel/user.d/phpmyadmin.conf
fi
nginx -t -q && systemctl reload nginx
log "tamam"
