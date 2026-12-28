#!/usr/bin/env bash
# NonePanel installer adımı: SSH giriş ekranı (root ile SSH'tan girince sunucunun özeti).
# Yalnızca etkileşimli root SSH oturumunda görünür; müşteri kabuklarında, komutlu SSH'ta (ssh sunucu komut),
# scp/sftp'de ve panel terminalinde görünmez. Kapatmak için: touch /root/.hushlogin
# İdempotent; güncellemede yeniden yazılır.
set -euo pipefail

install -d -m 0755 /usr/libexec/nonepanel
cat >/usr/libexec/nonepanel/motd.sh <<'MOTD'
#!/usr/bin/env bash
# NonePanel SSH giriş ekranı (installer/steps/68-motd.sh yazar; elle değiştirme, güncellemede yenilenir).
# Hızlı olmalı: ağa çıkmaz, yalnızca yerel dosyalara ve servislere bakar.
L=tr
loc=$(timeout 1 mysql -N -B nonepanel -e "SELECT JSON_UNQUOTE(value) FROM settings WHERE \`key\`='panel.locale'" 2>/dev/null || true)
[ "$loc" = en ] && L=en
t() { if [ "$L" = en ]; then printf '%s' "$2"; else printf '%s' "$1"; fi; }
# etiket: kalın, karakter sayısına göre 10 sütuna tamamlanır (printf genişliği Türkçe harfleri bayt sayar)
lb() { local n; n=$(printf '%s' "$1" | LC_ALL=C.UTF-8 wc -m); printf '%s%s%s%*s' "$B" "$1" "$N" $((10 - n > 0 ? 10 - n : 1)) ''; }

if [ -t 1 ]; then
  B=$'\e[1m'; D=$'\e[2m'; G=$'\e[32m'; R=$'\e[31m'; Y=$'\e[33m'; M=$'\e[38;5;204m'; P=$'\e[38;5;141m'; N=$'\e[0m'
else B=; D=; G=; R=; Y=; M=; P=; N=; fi

FQDN=$(hostnamectl --static 2>/dev/null || hostname)
IP=$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}')
VER=$(/usr/bin/nonecore version 2>/dev/null | sed 's/^nonecore[[:space:]]*//')
LATEST=$(grep -o '"version": *"[^"]*"' /var/lib/nonepanel/selfupdate/latest.json 2>/dev/null | head -1 | sed 's/.*"\([^"]*\)"$/\1/')
PP=$(sed -n 's/.*listen[[:space:]]\+\([0-9]\+\)[[:space:]]\+ssl.*/\1/p' /etc/nginx/conf.d/nonepanel.conf 2>/dev/null | head -1); PP=${PP:-4643}

line="  ${D}──────────────────────────────────────────────────────────────────${N}"
echo ""
printf '  %s%sNone%s%sPanel%s %s   %s%s · %s%s\n' "$M" "$B" "$P" "$B" "$N" "${VER:-?}" "$B" "$FQDN" "${IP:-?}" "$N"
echo "$line"

if [ -n "$LATEST" ] && [ -n "$VER" ] && [ "$LATEST" != "$VER" ] && [ "$(printf '%s\n%s\n' "$VER" "$LATEST" | sort -V | tail -1)" = "$LATEST" ]; then
  printf '  %s%s %s\n' "$Y" "$(lb "$(t Güncelleme Update)")" "$(t "NonePanel $LATEST hazır — panelde Güncellemeler ya da: nonepanel update" "NonePanel $LATEST is available — Updates in the panel, or: nonepanel update")"
fi
printf '  %s https://%s:%s  %s(https://%s:%s)%s\n' "$(lb Panel)" "$FQDN" "$PP" "$D" "${IP:-?}" "$PP" "$N"
printf '  %s https://%s:4644\n' "$(lb "$(t Müşteri Customer)")" "$FQDN"

svcs=(nonecore nginx mariadb php84-php-fpm pdns firewalld)
[ -e /etc/nonepanel/mail/installed ] && svcs+=(postfix dovecot rspamd)
[ -x /usr/sbin/pure-ftpd ] && svcs+=(pure-ftpd)
down=()
for s in "${svcs[@]}"; do systemctl is-active -q "$s" || down+=("$s"); done
if [ ${#down[@]} -eq 0 ]; then
  printf '  %s %s●%s %s\n' "$(lb "$(t Servisler Services)")" "$G" "$N" "$(t "${#svcs[@]}/${#svcs[@]} çalışıyor" "${#svcs[@]}/${#svcs[@]} running")"
else
  printf '  %s %s● %s%s %s\n' "$(lb "$(t Servisler Services)")" "$R" "${down[*]}" "$N" "$(t "çalışmıyor — nonepanel status" "not running — nonepanel status")"
fi

disk=""
for m in / /home /backup; do
  [ "$m" = / ] || mountpoint -q "$m" 2>/dev/null || continue
  read -r pc used size < <(df -h --output=pcent,used,size "$m" 2>/dev/null | tail -1)
  c=""; p=${pc%\%}; [ "${p:-0}" -ge 90 ] && c=$R; [ "${p:-0}" -ge 80 ] && [ "${p:-0}" -lt 90 ] && c=$Y
  disk+="$m ${c}${pc}${N} ${D}(${used}/${size})${N}   "
done
printf '  %s %s\n' "$(lb Disk)" "$disk"

read -r _ mt mu _ < <(free -m | awk '/^Mem:/ {print $1, $2, $3}')
load=$(cut -d' ' -f1-3 /proc/loadavg)
up=$(uptime -p 2>/dev/null | sed 's/^up //')
[ "$L" = tr ] && up=$(printf '%s' "$up" | sed 's/weeks\?/hafta/; s/days\?/gün/; s/hours\?/saat/; s/minutes\?/dk/')
printf '  %s %s GB / %s GB   %s %s   %s %s\n' "$(lb "$(t Bellek Memory)")" \
  "$(awk -v x="$mu" 'BEGIN{printf "%.1f", x/1024}')" "$(awk -v x="$mt" 'BEGIN{printf "%.1f", x/1024}')" "$(t Yük Load)" "$load" "$(t "Açık:" "Up:")" "$up"

acc=$(getent group nonepanel-users 2>/dev/null | cut -d: -f4 | tr ',' '\n' | grep -c . || true)
printf '  %s %s\n' "$(lb "$(t Hesaplar Accounts)")" "${acc:-0}"
echo "$line"
printf '  %snonepanel status · nonepanel update · nonepanel help%s\n' "$D" "$N"
printf '  %s%s%s\n' "$D" "$(t "Bu ekranı kapatmak için: touch /root/.hushlogin" "To turn this screen off: touch /root/.hushlogin")" "$N"
echo ""
MOTD
chmod 0755 /usr/libexec/nonepanel/motd.sh

cat >/etc/profile.d/zz-nonepanel-motd.sh <<'HOOK'
# NonePanel SSH giriş ekranı (installer/steps/68-motd.sh). Yalnızca etkileşimli root SSH oturumu.
if [ "$(id -u)" = 0 ] && [ -n "${SSH_TTY:-}" ] && [ -t 1 ] && [ -z "${NONEPANEL_MOTD_SHOWN:-}" ] \
   && [ ! -e "${HOME:-/root}/.hushlogin" ] && [ -x /usr/libexec/nonepanel/motd.sh ]; then
  NONEPANEL_MOTD_SHOWN=1; export NONEPANEL_MOTD_SHOWN
  /usr/libexec/nonepanel/motd.sh 2>/dev/null || true
fi
HOOK
chmod 0644 /etc/profile.d/zz-nonepanel-motd.sh
restorecon /usr/libexec/nonepanel/motd.sh /etc/profile.d/zz-nonepanel-motd.sh 2>/dev/null || true
echo "[68-motd] SSH giriş ekranı kuruldu (kapatmak için: touch /root/.hushlogin)"
