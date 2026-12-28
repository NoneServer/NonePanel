#!/usr/bin/env bash
# NonePanel kurulum doğrulaması — sistemde değişiklik yapmaz. Kurulumdan sonra ya da sorun ararken çalıştırılır.
# Çıkış: 0 = her şey yerinde, 1 = en az bir FAIL.
set -u
F=0; W=0
L=${NP_LANG:-tr}
t() { if [ "$L" = en ]; then printf '%s' "$2"; else printf '%s' "$1"; fi; }
if [ -t 1 ]; then G=$'\e[32m'; Y=$'\e[33m'; R=$'\e[31m'; B=$'\e[1m'; N=$'\e[0m'; else G=; Y=; R=; B=; N=; fi
ok()   { printf '  %s[ OK ]%s %s\n' "$G" "$N" "$1"; }
bad()  { printf '  %s[FAIL]%s %s\n' "$R" "$N" "$1"; F=$((F+1)); }
meh()  { printf '  %s[WARN]%s %s\n' "$Y" "$N" "$1"; W=$((W+1)); }
chk()  { if eval "$2" >/dev/null 2>&1; then ok "$1"; else bad "$1"; fi; }
sec()  { printf '\n%s%s%s\n' "$B" "$1" "$N"; }

sec "$(t 'Servisler' 'Services')"
for u in nonecore nginx mariadb php84-php-fpm pdns firewalld chronyd sshd; do
  chk "$(t "$u çalışıyor ve açılışta başlıyor" "$u running and enabled at boot")" "systemctl is-active -q $u && systemctl is-enabled -q $u"
done
if grep -qs '^ExtCert' /etc/pure-ftpd/pure-ftpd.conf; then
  chk "$(t "FTPS sertifika seçici (nonepanel-ftp-certd) çalışıyor" "FTPS certificate selector (nonepanel-ftp-certd) running")" "systemctl is-active -q nonepanel-ftp-certd && test -S /run/nonepanel-certd.sock"
fi
chk "$(t "panel zamanlayıcısı (nonepanel-scheduler.timer)" "panel scheduler (nonepanel-scheduler.timer)")" "systemctl is-active -q nonepanel-scheduler.timer && systemctl is-enabled -q nonepanel-scheduler.timer"
chk "$(t "nonepanel-nft.service açılışta (hesap ağ kuralları)" "nonepanel-nft.service at boot (account network rules)")" "systemctl is-enabled -q nonepanel-nft.service"
chk "$(t "nonepanel-accounts.target" "nonepanel-accounts.target")" "systemctl cat nonepanel-accounts.target"
chk "$(t "hesap PHP-FPM şablonu (nonepanel-fpm@.service)" "account PHP-FPM template (nonepanel-fpm@.service)")" "systemctl cat nonepanel-fpm@.service"
chk "$(t "DNS yönetim API'si yalnızca 127.0.0.1:8081" "DNS management API only on 127.0.0.1:8081")" "curl -fs -H \"X-API-Key: $(cat /etc/nonepanel/pdns-api.key 2>/dev/null)\" http://127.0.0.1:8081/api/v1/servers/localhost && ! ss -ltn | grep -E '(0\.0\.0\.0|\[::\]|\*):8081 '"

sec "$(t 'NoneCore' 'NoneCore')"
chk "$(t "socket yanıt veriyor" "socket responds")" "curl -sf --max-time 5 --unix-socket /run/nonecore/nonecore.sock http://nc/v1/op -d '{\"op\":\"system.info\",\"request_id\":\"$(cat /proc/sys/kernel/random/uuid)\",\"params\":{}}' | grep -q '\"ok\":true'"
chk "$(t "mTLS yalnızca 127.0.0.1:7443" "mTLS only on 127.0.0.1:7443")" "ss -Htln | awk '{print \$4}' | grep -qx '127.0.0.1:7443'"
chk "$(t "birim AF_PACKET izinli (IP çakışma denetimi)" "unit allows AF_PACKET (IP conflict check)")" "systemctl show -p RestrictAddressFamilies nonecore | grep -q AF_PACKET"
chk "$(t "ağ kuralları yüklü (inet nonepanel)" "network rules loaded (inet nonepanel)")" "nft list table inet nonepanel"
chk "$(t "audit günlüğü yazılabilir" "audit log writable")" "test -f /var/log/nonepanel/audit.jsonl"
chk "$(t "panel istemci sertifikası" "panel client certificate")" "test -r /etc/nonepanel/panel/panel.crt && test -r /etc/nonepanel/panel/panel.key"

sec "$(t 'Panel' 'Panel')"
chk "$(t "https://127.0.0.1:4643 yanıt veriyor" "https://127.0.0.1:4643 responds")" "curl -sk -o /dev/null -w '%{http_code}' https://127.0.0.1:4643/login | grep -q 200"
chk "$(t ".env 0640 root:nonepanel" ".env 0640 root:nonepanel")" "[ \"\$(stat -c '%a %U:%G' /opt/nonepanel/panel/.env)\" = '640 root:nonepanel' ]"
chk "$(t "kod panel kullanıcısınca yazılamaz" "code not writable by the panel user")" "! sudo -u nonepanel test -w /opt/nonepanel/panel/app"
chk "$(t "veritabanı göçleri tamam" "database migrations done")" "cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan migrate:status --no-ansi | grep -q Ran && ! (sudo -u nonepanel php84 artisan migrate:status --no-ansi | grep -q Pending)"
chk "$(t "derlenmiş arayüz (public/build)" "built front end (public/build)")" "test -f /opt/nonepanel/panel/public/build/manifest.json"
if (cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan tinker --execute='echo App\Models\User::count();' 2>/dev/null | tail -1 | grep -qx 0); then
  meh "$(t 'henüz panel yöneticisi yok' 'no panel admin yet') (sudo -u nonepanel php84 artisan panel:admin-create)"
else ok "$(t 'panel yöneticisi var' 'panel admin exists')"; fi

sec "$(t 'Web' 'Web')"
chk "$(t "nginx yapılandırması geçerli" "nginx configuration valid")" "nginx -t -q"
chk "$(t "80 varsayılan sunucusu (tanımsız alan adı → 404)" "default server on 80 (unknown domain → 404)")" "[ \"\$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: np-verify.invalid' http://127.0.0.1/)\" = 404 ]"
chk "$(t "443 tanımsız SNI reddediliyor" "unknown SNI rejected on 443")" "! curl -sk --max-time 5 --resolve np-verify.invalid:443:127.0.0.1 https://np-verify.invalid/ -o /dev/null"
chk "$(t "ACME doğrulama klasörü" "ACME challenge folder")" "test -d /var/lib/nonepanel/acme-challenge && ls -Zd /var/lib/nonepanel/acme-challenge | grep -q httpd_sys_content_t"
chk "$(t "sertifika klasörü cert_t" "certificate folder cert_t")" "ls -Zd /etc/nonepanel/ssl | grep -q cert_t"
chk "$(t "vhost klasörü dahil" "vhost folder included")" "grep -q /etc/nginx/nonepanel/vhosts /etc/nginx/conf.d/nonepanel-vhosts.conf"
chk "$(t "web terminali: bubblewrap kurulu" "web terminal: bubblewrap installed")" "test -x /usr/bin/bwrap"
chk "$(t "web terminali: NoneCore 127.0.0.1:7444'te" "web terminal: NoneCore on 127.0.0.1:7444")" "ss -ltn | grep -q '127.0.0.1:7444'"
chk "$(t "web terminali: panellerde yönlendirme" "web terminal: routing in the panels")" "test -f /etc/nginx/nonepanel/panel.d/terminal.conf -a -f /etc/nginx/nonepanel/user.d/terminal.conf"

sec "$(t 'Güvenlik' 'Security')"
chk "$(t "SELinux enforcing" "SELinux enforcing")" "[ \"\$(getenforce)\" = Enforcing ]"
chk "$(t "SELinux modülü nonepanel yüklü" "SELinux module nonepanel loaded")" "semodule -l | grep -qx nonepanel"
chk "$(t "httpd_enable_homedirs açık" "httpd_enable_homedirs on")" "getsebool httpd_enable_homedirs | grep -q on"
chk "$(t "güvenlik duvarı: http, https, 4643" "firewall: http, https, 4643")" "firewall-cmd --list-services | grep -qw http && firewall-cmd --list-services | grep -qw https && firewall-cmd --list-ports | grep -q 4643/tcp"
chk "$(t "MariaDB yalnızca 127.0.0.1" "MariaDB only on 127.0.0.1")" "! ss -Htln | awk '{print \$4}' | grep -E '(^|[^0-9.])(0\\.0\\.0\\.0|\\*|\\[::\\]):3306$'"
chk "$(t "SFTP yalıtımı (sshd Match Group nonepanel-users)" "SFTP jail (sshd Match Group nonepanel-users)")" "sshd -T -C user=np-verify,host=x,addr=127.0.0.1 2>/dev/null | grep -qi '^denygroups.*nonepanel-nosftp' || grep -rqs 'nonepanel-users' /etc/ssh/sshd_config.d/"
chk "$(t "dnf korumalı paketler (panel yığını)" "dnf protected packages (panel stack)")" "test -s /etc/dnf/protected.d/nonepanel.conf"
systemctl is-active -q cockpit.socket && meh "$(t 'cockpit açık (kullanılmıyorsa' 'cockpit is on (if unused'): systemctl disable --now cockpit.socket; firewall-cmd --permanent --remove-service=cockpit)"
sshd -T 2>/dev/null | grep -qi '^permitrootlogin yes' && meh "$(t 'SSH root parolayla girişe açık — panelde Güvenlik → SSH ayarları: anahtar ekle ya da üret, sonra root girişini "Yalnızca SSH anahtarıyla" yap' 'SSH allows root login with a password — in the panel, Security → SSH settings: add or generate a key, then set root login to "SSH key only"')"

sec "$(t 'Disk' 'Disk')"
chk "$(t "/home kotası (kullanıcı + proje)" "/home quota (user + project)")" "findmnt -no OPTIONS /home | grep -q usrquota && findmnt -no OPTIONS /home | grep -q prjquota"

printf '\n%s%d %s, %d %s%s\n' "$B" "$F" "$(t sorun 'problem(s)')" "$W" "$(t uyarı 'warning(s)')" "$N"
[ $F -eq 0 ]
