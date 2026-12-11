#!/usr/bin/env bash
# NonePanel kurulum doğrulaması — sistemde değişiklik yapmaz. Kurulumdan sonra ya da sorun ararken çalıştırılır.
# Çıkış: 0 = her şey yerinde, 1 = en az bir FAIL.
set -u
F=0; W=0
if [ -t 1 ]; then G=$'\e[32m'; Y=$'\e[33m'; R=$'\e[31m'; B=$'\e[1m'; N=$'\e[0m'; else G=; Y=; R=; B=; N=; fi
ok()   { printf '  %s[ OK ]%s %s\n' "$G" "$N" "$1"; }
bad()  { printf '  %s[FAIL]%s %s\n' "$R" "$N" "$1"; F=$((F+1)); }
meh()  { printf '  %s[WARN]%s %s\n' "$Y" "$N" "$1"; W=$((W+1)); }
chk()  { if eval "$2" >/dev/null 2>&1; then ok "$1"; else bad "$1"; fi; }
sec()  { printf '\n%s%s%s\n' "$B" "$1" "$N"; }

sec "Servisler"
for u in nonecore nginx mariadb php84-php-fpm pdns firewalld chronyd sshd; do
  chk "$u çalışıyor ve açılışta başlıyor" "systemctl is-active -q $u && systemctl is-enabled -q $u"
done
chk "panel zamanlayıcısı (nonepanel-scheduler.timer)" "systemctl is-active -q nonepanel-scheduler.timer && systemctl is-enabled -q nonepanel-scheduler.timer"
chk "nonepanel-nft.service açılışta (hesap ağ kuralları)" "systemctl is-enabled -q nonepanel-nft.service"
chk "nonepanel-accounts.target" "systemctl cat nonepanel-accounts.target"
chk "hesap PHP-FPM şablonu (nonepanel-fpm@.service)" "systemctl cat nonepanel-fpm@.service"
chk "DNS yönetim API'si yalnızca 127.0.0.1:8081" "curl -fs -H \"X-API-Key: $(cat /etc/nonepanel/pdns-api.key 2>/dev/null)\" http://127.0.0.1:8081/api/v1/servers/localhost && ! ss -ltn | grep -E '(0\.0\.0\.0|\[::\]|\*):8081 '"

sec "NoneCore"
chk "socket yanıt veriyor" "curl -sf --max-time 5 --unix-socket /run/nonecore/nonecore.sock http://nc/v1/op -d '{\"op\":\"system.info\",\"request_id\":\"$(cat /proc/sys/kernel/random/uuid)\",\"params\":{}}' | grep -q '\"ok\":true'"
chk "mTLS yalnızca 127.0.0.1:7443" "ss -Htln | awk '{print \$4}' | grep -qx '127.0.0.1:7443'"
chk "birim AF_PACKET izinli (IP çakışma denetimi)" "systemctl show -p RestrictAddressFamilies nonecore | grep -q AF_PACKET"
chk "ağ kuralları yüklü (inet nonepanel)" "nft list table inet nonepanel"
chk "audit günlüğü yazılabilir" "test -f /var/log/nonepanel/audit.jsonl"
chk "panel istemci sertifikası" "test -r /etc/nonepanel/panel/panel.crt && test -r /etc/nonepanel/panel/panel.key"

sec "Panel"
chk "https://127.0.0.1:4643 yanıt veriyor" "curl -sk -o /dev/null -w '%{http_code}' https://127.0.0.1:4643/login | grep -q 200"
chk ".env 0640 root:nonepanel" "[ \"\$(stat -c '%a %U:%G' /opt/nonepanel/panel/.env)\" = '640 root:nonepanel' ]"
chk "kod panel kullanıcısınca yazılamaz" "! sudo -u nonepanel test -w /opt/nonepanel/panel/app"
chk "veritabanı göçleri tamam" "cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan migrate:status --no-ansi | grep -q Ran && ! (sudo -u nonepanel php84 artisan migrate:status --no-ansi | grep -q Pending)"
chk "derlenmiş arayüz (public/build)" "test -f /opt/nonepanel/panel/public/build/manifest.json"
if (cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan tinker --execute='echo App\Models\User::count();' 2>/dev/null | tail -1 | grep -qx 0); then
  meh "henüz panel yöneticisi yok (sudo -u nonepanel php84 artisan panel:admin-create)"
else ok "panel yöneticisi var"; fi

sec "Web"
chk "nginx yapılandırması geçerli" "nginx -t -q"
chk "80 varsayılan sunucusu (tanımsız alan adı → 404)" "[ \"\$(curl -s -o /dev/null -w '%{http_code}' -H 'Host: np-verify.invalid' http://127.0.0.1/)\" = 404 ]"
chk "443 tanımsız SNI reddediliyor" "! curl -sk --max-time 5 --resolve np-verify.invalid:443:127.0.0.1 https://np-verify.invalid/ -o /dev/null"
chk "ACME doğrulama klasörü" "test -d /var/lib/nonepanel/acme-challenge && ls -Zd /var/lib/nonepanel/acme-challenge | grep -q httpd_sys_content_t"
chk "sertifika klasörü cert_t" "ls -Zd /etc/nonepanel/ssl | grep -q cert_t"
chk "vhost klasörü dahil" "grep -q /etc/nginx/nonepanel/vhosts /etc/nginx/conf.d/nonepanel-vhosts.conf"
chk "web terminali: bubblewrap kurulu" "test -x /usr/bin/bwrap"
chk "web terminali: NoneCore 127.0.0.1:7444'te" "ss -ltn | grep -q '127.0.0.1:7444'"
chk "web terminali: panellerde yönlendirme" "test -f /etc/nginx/nonepanel/panel.d/terminal.conf -a -f /etc/nginx/nonepanel/user.d/terminal.conf"

sec "Güvenlik"
chk "SELinux enforcing" "[ \"\$(getenforce)\" = Enforcing ]"
chk "SELinux modülü nonepanel yüklü" "semodule -l | grep -qx nonepanel"
chk "httpd_enable_homedirs açık" "getsebool httpd_enable_homedirs | grep -q on"
chk "güvenlik duvarı: http, https, 4643" "firewall-cmd --list-services | grep -qw http && firewall-cmd --list-services | grep -qw https && firewall-cmd --list-ports | grep -q 4643/tcp"
chk "MariaDB yalnızca 127.0.0.1" "! ss -Htln | awk '{print \$4}' | grep -E '(^|[^0-9.])(0\\.0\\.0\\.0|\\*|\\[::\\]):3306$'"
chk "SFTP kafesi (sshd Match Group nonepanel-users)" "sshd -T -C user=np-verify,host=x,addr=127.0.0.1 2>/dev/null | grep -qi '^denygroups.*nonepanel-nosftp' || grep -rqs 'nonepanel-users' /etc/ssh/sshd_config.d/"
chk "dnf korumalı paketler (panel yığını)" "test -s /etc/dnf/protected.d/nonepanel.conf"
systemctl is-active -q cockpit.socket && meh "cockpit açık (kullanılmıyorsa: systemctl disable --now cockpit.socket; firewall-cmd --permanent --remove-service=cockpit)"
sshd -T 2>/dev/null | grep -qi '^permitrootlogin yes' && meh "SSH root parolayla girişe açık — panelde Güvenlik → SSH ayarları: anahtar ekle ya da üret, sonra root girişini \"Yalnızca SSH anahtarıyla\" yap"

sec "Disk"
chk "/home kotası (kullanıcı + proje)" "findmnt -no OPTIONS /home | grep -q usrquota && findmnt -no OPTIONS /home | grep -q prjquota"

printf '\n%s%d sorun, %d uyarı%s\n' "$B" "$F" "$W" "$N"
[ $F -eq 0 ]
