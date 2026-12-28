#!/usr/bin/env bash
# NonePanel kurulumu. Paket (bundle) klasöründen root olarak çalıştırılır:
#   tar xzf nonepanel-<sürüm>.tar.gz && cd nonepanel-<sürüm> && ./installer/install.sh
# Seçenekler:
#   --yes                   soru sormaz (uyarılarda devam eder; ilk kurulumda varsayılan bileşenler, yönetici sonra)
#   --components=a,b|none   kurulacak bileşenler (mail, ftp, waf, clamav, postgresql, apache, python, imagemagick, wpcli)
#   --ns=yes|no             sunucunun alan adı için ad sunucularını (ns1/ns2.<alan adı>) ve bölgeyi bu sunucuda kur
#   --lang=tr|en            kurulum ekranının ve panelin varsayılan dili (sorulmazsa: tr; ilk kurulumda sorulur)
#   --plain                 süslü ekran yerine düz çıktı (her şey ekranda)
#   --ignore-preflight      preflight FAIL'lerine rağmen devam eder (yalnızca test ortamı için)
#   --from=<adım>           belirtilen adımdan başlar (ör. --from=40); adımlar idempotenttir, baştan çalıştırmak da güvenlidir
# Her adım idempotenttir. Çıktının tamamı /var/log/nonepanel/install-<zaman>.log dosyasına yazılır.
# Güncellemede (mevcut kurulum) soru sorulmaz, bileşenlere dokunulmaz, yönetici oluşturulmaz.
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "root olarak çalıştırın / run as root" >&2; exit 1; }

ROOT=$(cd "$(dirname "$0")/.." && pwd)
YES=0; IGNORE_PF=0; FROM=0; PLAIN=0; COMPS_ARG=""; NS_ARG=""; LANG_ARG=""
for a in "$@"; do
  case $a in
    --yes) YES=1 ;;
    --plain) PLAIN=1 ;;
    --ignore-preflight) IGNORE_PF=1 ;;
    --from=*) FROM=${a#--from=} ;;
    --components=*) COMPS_ARG=${a#--components=} ;;
    --ns=*) NS_ARG=${a#--ns=} ;;
    --lang=*) LANG_ARG=${a#--lang=} ;;
    -h|--help) sed -n 2,13p "$0"; exit 0 ;;
    *) echo "unknown option / bilinmeyen seçenek: $a" >&2; exit 2 ;;
  esac
done

# NoneCore'un servis ortamında (panelden güncelleme) ve systemd-run altında HOME yoktur; composer ister
export HOME=${HOME:-/root}
install -d -m 0750 /var/log/nonepanel
LOG=/var/log/nonepanel/install-$(date +%Y%m%d-%H%M%S).log
: >"$LOG"; chmod 0640 "$LOG"
VER=$(cat "$ROOT/VERSION" 2>/dev/null || echo dev)
UPGRADE=0; [ -f /etc/nonepanel/nonecore.json ] && UPGRADE=1
FANCY=0; [ $PLAIN -eq 0 ] && [ -t 0 ] && [ -t 1 ] && FANCY=1
# Dil: --lang; güncellemede panelin varsayılan dili; ilk kurulumda terminalde sorulur
NP_LANG=tr
case $LANG_ARG in en|EN|english) NP_LANG=en ;; tr|TR) NP_LANG=tr ;; "")
  if [ $UPGRADE -eq 1 ]; then
    [ "$(mysql -N -B nonepanel -e "SELECT JSON_UNQUOTE(value) FROM settings WHERE \`key\`='panel.locale'" 2>/dev/null </dev/null || true)" = en ] && NP_LANG=en
  elif [ $FANCY -eq 1 ] && [ $YES -eq 0 ]; then
    d=1; [[ ${LANG:-} == tr* ]] || d=2
    printf '\n  Dil / Language:  1) Türkçe   2) English   [%s]: ' "$d"
    IFS= read -r a </dev/tty || a=""
    [ "${a:-$d}" = 2 ] && NP_LANG=en
  fi ;;
  *) echo "--lang=tr|en" >&2; exit 2 ;;
esac
export NP_LANG
. "$ROOT/installer/lib/ui.sh"
ui_init "$LOG" "$FANCY"
T_START=$(date +%s)

# ------------------------------------------------------------------ sunucunun adı ve IP'si
# hostname -f alan adı DNS'te henüz çözülmüyorsa her çağrıda zaman aşımını bekler; sunucunun kendi adını
# /etc/hosts'a yazmak bunu önler (yalnızca ad orada yoksa, yedek alınarak).
FQDN=$(hostnamectl --static 2>/dev/null || true); [ -n "$FQDN" ] || FQDN=$(hostname)
IP=$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}' || true)
if [[ $FQDN == *.* ]] && [ -n "$IP" ] && ! awk -v h="$FQDN" '$1 !~ /^#/ {for (i = 2; i <= NF; i++) if ($i == h) f = 1} END {exit !f}' /etc/hosts; then
  cp -a /etc/hosts "/etc/hosts.bak-nonepanel-$(date +%Y%m%d%H%M%S)"
  printf '%s\t%s %s\n' "$IP" "$FQDN" "${FQDN%%.*}" >>/etc/hosts
  echo "/etc/hosts: $IP $FQDN"
fi

ui_banner "$VER" "$FQDN" "${IP:-?}" "$([ $UPGRADE -eq 1 ] && t güncelleme update || t "yeni kurulum" "new install")"

stop() { # mesaj
  ui ""
  ui "  ${C_R}${C_B}$(t "Kurulum durdu." "Installation stopped.")${C_N} $*"
  ui "  $(t "Günlük" "Log"): $LOG"
  ui "  $(t "Sorunu giderip aynı komutu yeniden çalıştırabilirsin; tamamlanmış adımlar yeniden yapılsa da zarar vermez." "Fix the problem and run the same command again; completed steps are safe to repeat.")"
  exit 1
}

# ------------------------------------------------------------------ 0. ön kontrol
if [ "$FROM" -le 0 ]; then
  ui_section "$(t "Ön kontrol" "Preflight")"
  PF=0; PF_OUT=$(NP_TAGS=1 bash "$ROOT/installer/preflight.sh" 2>&1 </dev/null) || PF=$?
  PF_OUT=$(printf '%s\n' "$PF_OUT" | sed 's/\x1b\[[0-9;]*m//g')
  printf '%s\n' "$PF_OUT" >>"$LOG"
  BLOCK=""
  if [ $PF -ne 0 ]; then
    # kurulumun kendisinin düzelttiği FAIL'ler: /home kotası kapalı; güncellemede "kurulu panel: /opt/nonepanel"
    BLOCK=$(printf '%s\n' "$PF_OUT" | grep '\[FAIL\]' | grep -v '\[quota\]$' || true)
    [ $UPGRADE -eq 1 ] && BLOCK=$(printf '%s\n' "$BLOCK" | grep -v ': /opt/nonepanel \[panel\]$' || true)
  fi
  NPASS=$(printf '%s\n' "$PF_OUT" | grep -c '\[PASS\]' || true)
  ui "    ${C_G}✔${C_N} $NPASS $(t "denetim geçti" "checks passed")"
  # uyarılar ve kurulumun düzelteceği eksikler (açıklama satırlarıyla)
  PF_SHOW=$(printf '%s\n' "$PF_OUT" | awk -v up="$UPGRADE" '/\[(WARN|FAIL)\]/ {p = 1; if (up == 1 && ($0 ~ /\[(ports|panel|pkgs)\]$/)) {p = 0; next} print; next} /^ +→/ && p {print; next} {p = 0}')
  { printf '%s\n' "$PF_SHOW" | grep -v '^$' || true; } | while IFS= read -r l; do
    m=${l#*\] }; m=${m% \[*\]}
    case $l in
      *'[WARN]'*) ui "    ${C_Y}!${C_N} $m"; q=0 ;;
      *'[quota]') ui "    ${C_C}•${C_N} $m ${C_D}($(t "kurulum açacak" "the installer turns it on"))${C_N}"; q=1 ;;
      *'[FAIL]'*) ui "    ${C_R}✘${C_N} $m"; q=0 ;;
      *→*) [ "${q:-0}" = 1 ] || ui "      ${C_D}${l#*→ }${C_N}" ;;
    esac
  done
  if [ -n "$BLOCK" ]; then
    if [ $IGNORE_PF -eq 1 ]; then ui "    ${C_Y}$(t "Ön kontrol hatalarına rağmen devam ediliyor" "Continuing despite preflight failures") (--ignore-preflight)${C_N}"
    else stop "$(t "Yukarıdaki ✘ satırlarını düzelt." "Fix the ✘ lines above.")"; fi
  fi
fi

# ------------------------------------------------------------------ bileşenler ve yönetici (sorular başta)
COMP_KEYS=(mail ftp waf clamav postgresql apache python imagemagick wpcli)
COMP_TITLE=("$(t "E-posta (Postfix, Dovecot, Rspamd, Roundcube)" "Email (Postfix, Dovecot, Rspamd, Roundcube)")" "$(t "FTP sunucusu (Pure-FTPd, yalnızca FTPS)" "FTP server (Pure-FTPd, FTPS only)")" "$(t "Web güvenlik duvarı (ModSecurity + OWASP CRS)" "Web application firewall (ModSecurity + OWASP CRS)")"
  "$(t "ClamAV virüs tarayıcı" "ClamAV virus scanner")" "PostgreSQL" "$(t "Apache uyumluluk modu (.htaccess)" "Apache compatibility mode (.htaccess)")" "$(t "Ek Python sürümleri (3.13, 3.14)" "Extra Python versions (3.13, 3.14)")" "ImageMagick" "WP-CLI")
COMP_NOTE=("" "" "$(t "derlenir, 5–10 dk" "compiled, 5–10 min")" "$(t "~1 GB bellek" "~1 GB memory")" "" "" "" "" "")
COMP_ON=(1 1 1 0 0 0 0 0 0)
ADMIN_NAME=""; ADMIN_EMAIL=""; ADMIN_PASS=""
if [ $UPGRADE -eq 1 ]; then
  COMP_ON=(0 0 0 0 0 0 0 0 0)          # güncelleme bileşen kurmaz
elif [ -n "$COMPS_ARG" ]; then
  COMP_ON=(0 0 0 0 0 0 0 0 0)
  if [ "$COMPS_ARG" != none ]; then
    for k in ${COMPS_ARG//,/ }; do
      f=0
      for i in "${!COMP_KEYS[@]}"; do [ "${COMP_KEYS[i]}" = "$k" ] && COMP_ON[i]=1 && f=1; done
      [ $f -eq 1 ] || stop "$(t "bilinmeyen bileşen" "unknown component"): $k"
    done
  fi
elif [ $FANCY -eq 1 ] && [ $YES -eq 0 ] && [ "$FROM" -le 0 ]; then
  ui_section "$(t "Kurulacak bileşenler" "Components to install")"
  ui "    ${C_D}$(t "Hepsi sonradan da Servisler → Bileşenler'den kurulup kaldırılabilir." "All of them can also be installed or removed later under Services → Components.")${C_N}"
  ui ""
  ui_checklist
fi

# Ad sunucuları: sunucunun adı srv.ornek.com gibiyse ornek.com bölgesi, ns1/ns2.ornek.com ve srv kaydı bu sunucuda
DOM=""; [ "$(printf '%s' "$FQDN" | tr -cd . | wc -c)" -ge 2 ] && DOM=${FQDN#*.}
NS_SETUP=0
case $NS_ARG in yes|evet|e) NS_SETUP=1 ;; esac
if [ $UPGRADE -eq 0 ] && [ -n "$DOM" ] && [ -z "$NS_ARG" ] && [ $FANCY -eq 1 ] && [ $YES -eq 0 ] && [ "$FROM" -le 0 ]; then
  ui_section "$(t "Ad sunucuları (DNS)" "Nameservers (DNS)")"
  ui "    $(t "$DOM alan adının DNS'i bu sunucuda olsun mu? Evet dersen:" "Should the DNS of $DOM live on this server? If yes:")"
  ui "      • ${C_B}$DOM${C_N} $(t "bölgesi açılır;" "zone is created;") ${C_B}$FQDN${C_N}, ${C_B}ns1.$DOM${C_N} $(t "ve" "and") ${C_B}ns2.$DOM${C_N} → $IP"
  ui "      • $(t "müşteri alan adları da ns1/ns2.$DOM ile bu sunucuyu gösterir" "customer domains point to this server with ns1/ns2.$DOM")"
  ui "    ${C_D}$(t "Alan adının DNS'ini başka yerde (ör. kayıt firması, Cloudflare) yönetiyorsan Hayır de; ne yapacağın sonda yazar." "If the domain's DNS is managed elsewhere (registrar, Cloudflare…), say no; the summary at the end tells you what to do.")${C_N}"
  a=""; ui_ask "$(t "Bu sunucu ad sunucusu olsun mu? [E/h]" "Should this server be a nameserver? [Y/n]")" a
  case ${a,,} in h|hayır|hayir|n|no) NS_SETUP=0 ;; *) NS_SETUP=1 ;; esac
fi

if [ $UPGRADE -eq 0 ] && [ $FANCY -eq 1 ] && [ $YES -eq 0 ]; then
  ui_section "$(t "Panel yöneticisi" "Panel admin")"
  ui "    ${C_D}$(t "Bilgiler şimdi alınır, yönetici kurulumun sonunda açılır; sonrasında başında beklemen gerekmez." "The details are taken now and the admin is created at the end; you don't need to stay at the screen.")${C_N}"
  while [ -z "$ADMIN_NAME" ]; do ui_ask "$(t "Ad soyad" "Full name")" ADMIN_NAME; done
  while :; do
    ui_ask "$(t "E-posta (giriş adı)" "Email (sign-in name)")" ADMIN_EMAIL
    [[ $ADMIN_EMAIL =~ ^[^@[:space:]]+@[^@[:space:]]+\.[^@[:space:]]+$ ]] && break
    ui "      ${C_R}$(t "geçerli bir e-posta adresi yaz" "enter a valid email address")${C_N}"
  done
  while :; do
    ui_ask "$(t "Parola (en az 12 karakter, harf ve rakam)" "Password (at least 12 characters, letters and digits)")" ADMIN_PASS 1
    if [ ${#ADMIN_PASS} -lt 12 ] || [ ${#ADMIN_PASS} -gt 128 ] || ! [[ $ADMIN_PASS =~ [[:alpha:]] ]] || ! [[ $ADMIN_PASS =~ [0-9] ]] || [[ $ADMIN_PASS == *:* ]]; then
      ui "      ${C_R}$(t "en az 12, en çok 128 karakter; en az bir harf ve bir rakam; iki nokta (:) olmasın" "12 to 128 characters; at least one letter and one digit; no colon (:)")${C_N}"; continue
    fi
    P2=""; ui_ask "$(t "Parola (tekrar)" "Password (again)")" P2 1
    [ "$ADMIN_PASS" = "$P2" ] && break
    ui "      ${C_R}$(t "parolalar aynı değil" "passwords don't match")${C_N}"
  done
  P2=""
fi

# ------------------------------------------------------------------ adımlar
core_bin() {
  dnf -y -q install openssl xfsprogs psmisc iproute NetworkManager policycoreutils policycoreutils-python-utils curl rsync tar iputils >/dev/null
  install -m 0755 "$ROOT/core/bin/nonecore" /usr/bin/nonecore.new && mv -f /usr/bin/nonecore.new /usr/bin/nonecore
  install -m 0755 "$ROOT/core/bin/nonepanel" /usr/bin/nonepanel
  install -d -m 0755 /usr/libexec/nonepanel/steps /usr/share/nonepanel   # nginx bu klasördeki sayfalara erişir; NoneCore oluşturursa 0700 kalır
  install -m 0755 "$ROOT/installer/preflight.sh" /usr/libexec/nonepanel/preflight.sh
  install -m 0755 "$ROOT"/installer/steps/*.sh /usr/libexec/nonepanel/steps/
  install -m 0644 "$ROOT/packaging/systemd/nonecore.service" /usr/lib/systemd/system/nonecore.service
  install -m 0644 "$ROOT/packaging/systemd/80-nonepanel.preset" /usr/lib/systemd/system-preset/80-nonepanel.preset
  install -d -m 0711 /etc/nonepanel; install -d -m 0700 /etc/nonepanel/pki
  [ -f /etc/nonepanel/nonecore.json ] || install -m 0640 "$ROOT/packaging/nonecore.json.example" /etc/nonepanel/nonecore.json
  install -d -m 0750 /var/log/nonepanel
  restorecon -R /usr/bin/nonecore /usr/bin/nonepanel /usr/libexec/nonepanel /etc/nonepanel 2>/dev/null || true
  systemctl daemon-reload
}
step_file() { bash "$ROOT/installer/steps/$1"; }
pki_and_start() { bash "$ROOT/installer/steps/20-nonecore-pki.sh"; systemctl enable --now nonecore >/dev/null 2>&1; systemctl restart nonecore; }
panel_code() {
  install -d -m 0755 /opt/nonepanel/panel
  # .env ve storage sunucuya özeldir; üzerine yazılmaz
  rsync -a --delete --exclude=.env --exclude=storage/ --exclude=bootstrap/cache/ --exclude=node_modules/ --exclude=vendor/ \
    "$ROOT/panel/" /opt/nonepanel/panel/
  for d in storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
    install -d /opt/nonepanel/panel/$d
  done
  bash "$ROOT/installer/dev-deploy-panel.sh"
  # ilk kurulumda seçilen dil panelin varsayılan dili olur (sonra Görünüm'den değişir)
  if [ $UPGRADE -eq 0 ]; then
    (cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan tinker --execute="App\\Models\\Setting::put('panel.locale', '$NP_LANG');" </dev/null >/dev/null)
  fi
}
core_restart() { systemctl restart nonecore; sleep 1; systemctl is-active -q nonecore; }
component() { /usr/bin/nonecore component-setup "$1" install; }
ncop() { # işlem json → NoneCore yanıtı (yerel soket, root)
  curl -sS --max-time 90 --unix-socket /run/nonecore/nonecore.sock http://nc/v1/op \
    -d "{\"op\":\"$1\",\"request_id\":\"$(cat /proc/sys/kernel/random/uuid)\",\"params\":$2}"
}
dns_setup() {
  local r
  r=$(ncop dns.zone.create "{\"zone\":\"$DOM\",\"ip\":\"$IP\"}"); echo "$r"
  [[ $r == *'"ok":true'* || $r == *'zaten var'* ]] || return 1
  r=$(ncop dns.rrset.set "{\"zone\":\"$DOM\",\"name\":\"$FQDN\",\"type\":\"A\",\"ttl\":3600,\"records\":[\"$IP\"]}"); echo "$r"
  [[ $r == *'"ok":true'* ]]
}

# Adım listesi: numara|başlık|komut (numara --from için)
STEPS=(
  "1|$(t "NoneCore ve nonepanel komutu" "NoneCore and the nonepanel command")|core_bin"
  "10|$(t "Disk kotası (/home)" "Disk quota (/home)")|step_file 10-home-quota.sh"
  "20|$(t "NoneCore sertifikaları ve servis" "NoneCore certificates and service")|pki_and_start"
  "30|$(t "Panel yığını (nginx, PHP, MariaDB)" "Panel stack (nginx, PHP, MariaDB)")|step_file 30-panel-stack.sh"
  "35|$(t "Panel kodu" "Panel code")|panel_code"
  "40|$(t "Hesap altyapısı (yalıtım, PHP havuzları)" "Account infrastructure (isolation, PHP pools)")|step_file 40-accounts.sh"
  "45|$(t "Panel zamanlayıcısı" "Panel scheduler")|step_file 45-panel-scheduler.sh"
  "50|$(t "SSL altyapısı" "SSL infrastructure")|step_file 50-ssl.sh"
  "55|phpMyAdmin|step_file 55-phpmyadmin.sh"
  "60|$(t "DNS sunucusu (PowerDNS)" "DNS server (PowerDNS)")|step_file 60-dns.sh"
  "65|$(t "Yedekleme" "Backups")|step_file 65-backup.sh"
  "68|$(t "SSH giriş ekranı" "SSH login screen")|step_file 68-motd.sh"
  "70|$(t "NoneCore yeniden başlatılıyor" "Restarting NoneCore")|core_restart"
)
[ $NS_SETUP -eq 1 ] && STEPS+=("75|DNS: $(t "$DOM bölgesi, $FQDN ve ns1/ns2" "$DOM zone, $FQDN and ns1/ns2")|dns_setup")
for i in "${!COMP_KEYS[@]}"; do
  [ "${COMP_ON[i]}" = 1 ] && STEPS+=("80|$(t "Bileşen" "Component"): ${COMP_TITLE[i]}|component ${COMP_KEYS[i]}")
done
UI_TOTAL=0
for s in "${STEPS[@]}"; do [ "${s%%|*}" -ge "$FROM" ] && UI_TOTAL=$((UI_TOTAL + 1)); done

ui_section "$(t "Kurulum" "Installation")"
ui "    ${C_D}$(t "Ayrıntılar" "Details"): $LOG${C_N}"
ui ""
COMP_FAILED=()
for s in "${STEPS[@]}"; do
  n=${s%%|*}; rest=${s#*|}; title=${rest%%|*}; cmd=${rest#*|}
  [ "$n" -ge "$FROM" ] || continue
  if [ "$n" = 80 ]; then
    # bileşen hatası kurulumu durdurmaz; panelden yeniden denenebilir
    ui_run "$title" $cmd || COMP_FAILED+=("$title")
    continue
  fi
  if [ "$n" = 75 ]; then
    ui_run "$title" $cmd || { NS_SETUP=2; ui "    ${C_Y}$(t "DNS bölgesi açılamadı; panelden DNS → Bölgeler'den açabilirsin." "The DNS zone couldn't be created; create it in the panel under DNS → Zones.")${C_N}"; }
    continue
  fi
  ui_run "$title" $cmd || stop "$(t "Hatalı adım" "Failed step"): $title"
  if [ "$n" = 10 ]; then
    opts=$(findmnt -no OPTIONS /home)
    if [[ ",$opts," != *,usrquota,* || ",$opts," != *,prjquota,* ]]; then
      ui ""
      ui "  ${C_Y}${C_B}$(t "/home kotası yeniden başlatmadan sonra açılacak." "The /home quota will be enabled after a reboot.")${C_N}"
      ui "  $(t "Sunucuyu yeniden başlat, sonra aynı klasörde" "Reboot the server, then in the same folder"):  ./installer/install.sh --from=20 --lang=$NP_LANG"
      exit 0
    fi
  fi
done

# ------------------------------------------------------------------ doğrulama
ui_section "$(t "Doğrulama" "Verification")"
VF=0; VF_OUT=$(bash "$ROOT/installer/verify.sh" 2>&1 </dev/null) || VF=$?
VF_OUT=$(printf '%s\n' "$VF_OUT" | sed 's/\x1b\[[0-9;]*m//g')
printf '%s\n' "$VF_OUT" >>"$LOG"
NOK=$(printf '%s\n' "$VF_OUT" | grep -c '\[ OK \]' || true)
ui "    ${C_G}✔${C_N} $NOK $(t "denetim geçti" "checks passed")"
{ printf '%s\n' "$VF_OUT" | grep -E '\[(WARN|FAIL)\]' || true; } | while IFS= read -r l; do
  case $l in *'[WARN]'*) ui "    ${C_Y}!${C_N} ${l#*\] }" ;; *) ui "    ${C_R}✘${C_N} ${l#*\] }" ;; esac
done

# ------------------------------------------------------------------ yönetici
# panel veritabanına root olarak soket üzerinden bakılır (tinker terminalde soru ekranı açabiliyor)
admins() { mysql -N -B nonepanel -e 'SELECT COUNT(*) FROM users' 2>/dev/null </dev/null || echo "?"; }
first_admin() { mysql -N -B nonepanel -e 'SELECT email FROM users ORDER BY id LIMIT 1' 2>/dev/null </dev/null || true; }
ADMIN_MADE=""
if [ "$(admins)" = "0" ]; then
  if [ -n "$ADMIN_PASS" ]; then
    out=$(cd /opt/nonepanel/panel && printf '%s\n' "$ADMIN_PASS" | sudo -u nonepanel php84 artisan panel:admin-create --no-interaction --name="$ADMIN_NAME" --email="$ADMIN_EMAIL" --password-stdin 2>&1) && ADMIN_MADE=$ADMIN_EMAIL
    ADMIN_PASS=""
    if [ -z "$ADMIN_MADE" ]; then
      ui ""
      ui "    ${C_Y}$(t "Yönetici açılamadı:" "Couldn't create the admin:")${C_N} $(printf '%s' "$out" | sed 's/\x1b\[[0-9;]*m//g' | grep -v '^\s*$' | tail -1)"
      ui "    $(t "Bilgileri yeniden gir:" "Enter the details again:")"
    fi
  fi
  if [ -z "$ADMIN_MADE" ] && [ $YES -eq 0 ] && [ -t 0 ]; then
    ui_section "$(t "Panel yöneticisi" "Panel admin")"
    # soru ekranı günlüğe değil, doğrudan terminale
    if (cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan panel:admin-create </dev/tty >&3 2>&4); then
      ADMIN_MADE=$(first_admin)
    fi
  fi
fi
if [ -z "$ADMIN_MADE" ] && [ "$(admins)" != "0" ]; then ADMIN_MADE=$(first_admin); fi

# ------------------------------------------------------------------ özet
PP=$(sed -n 's/.*listen[[:space:]]\+\([0-9]\+\)[[:space:]]\+ssl.*/\1/p' /etc/nginx/conf.d/nonepanel.conf 2>/dev/null | head -1 || true); PP=${PP:-4643}
CP=4644
DNS_OK=0
if [[ $FQDN == *.* ]]; then
  r=$(curl -fsS --max-time 5 "https://dns.google/resolve?name=$FQDN&type=A" 2>/dev/null || true)
  [[ $r == *"\"data\":\"$IP\""* ]] && DNS_OK=1
fi
# alan adı yetkisi (kayıt firmasındaki ad sunucuları) ve ters DNS
DELEG=""; PUBNS=""
if [ -n "$DOM" ] && [ $NS_SETUP -eq 1 ]; then
  r=$(ncop dns.check "{\"zone\":\"$DOM\"}" 2>/dev/null || true)
  [[ $r == *'"delegated":true'* ]] && DELEG=1 || DELEG=0
  PUBNS=$(printf '%s' "$r" | grep -o '"public_ns":\[[^]]*\]' | sed 's/"public_ns":\[//; s/\]//; s/"//g; s/,/, /g' || true)
fi
REV=$(printf '%s' "$IP" | awk -F. '{print $4"."$3"."$2"."$1".in-addr.arpa"}')
PTR=$(curl -fsS --max-time 5 "https://dns.google/resolve?name=$REV&type=PTR" 2>/dev/null | grep -o '"data":"[^"]*"' | head -1 | sed 's/"data":"//; s/\.*"$//' || true)
CA_FP=$(openssl x509 -noout -fingerprint -sha256 -in /etc/nonepanel/pki/web-ca.crt 2>/dev/null | cut -d= -f2 | cut -c1-23 || true)
DUR=$(ui_dur $(($(date +%s) - T_START)))
INST=()
for i in "${!COMP_KEYS[@]}"; do
  [ "${COMP_ON[i]}" = 1 ] || continue
  tt=${COMP_TITLE[i]%% (*}
  if printf '%s\n' "${COMP_FAILED[@]:-}" | grep -qF "${COMP_TITLE[i]}"; then INST+=("$tt ✘"); else INST+=("$tt ✔"); fi
done

summary() { # renkli/renksiz aynı içerik
  local w="$C_B" n="$C_N" d="$C_D" g="$C_G" y="$C_Y" r="$C_R"
  echo ""
  local c=$g head="✔  NonePanel $VER $([ $UPGRADE -eq 1 ] && t güncellendi updated || t kuruldu installed)"
  if [ $VF -ne 0 ]; then c=$y; head="!  NonePanel $VER $(t "kuruldu, doğrulamada sorun var" "installed, verification found problems")"; fi
  local inner=69 txt="  $head   $DUR" len
  len=$(printf '%s' "$txt" | LC_ALL=C.UTF-8 wc -m)
  local pad=$((inner - len)); [ $pad -lt 1 ] && pad=1
  echo "  ${c}${w}╭$(printf '─%.0s' $(seq 1 $inner))╮${n}"
  echo "  ${c}${w}│${n}  ${c}${w}$head${n}   ${d}$DUR${n}$(printf '%*s' $pad '')${c}${w}│${n}"
  echo "  ${c}${w}╰$(printf '─%.0s' $(seq 1 $inner))╯${n}"
  echo ""
  echo "  ${w}$(t "Yönetim paneli   " "Admin panel      ")${n}https://$IP:$PP"
  if [[ $FQDN == *.* ]]; then
    if [ $DNS_OK -eq 1 ]; then echo "                   https://$FQDN:$PP  ${d}($(t "alan adı bu sunucuyu gösteriyor" "the name points to this server"))${n}"
    else echo "                   https://$FQDN:$PP  ${d}($(t "alan adı DNS'te bu sunucuyu gösterince" "once the name points to this server in DNS"))${n}"; fi
  fi
  echo "  ${w}$(t "Müşteri paneli   " "Customer panel   ")${n}https://$IP:$CP  ${d}($(t "müşteriler kendi alan adlarıyla da girer" "customers can also use their own domain"): https://$(t "alanadi.com" "example.com"):$CP)${n}"
  [ -n "$ADMIN_MADE" ] && echo "  ${w}$(t "Yönetici         " "Admin            ")${n}$ADMIN_MADE  ${d}($(t "ilk girişte iki adımlı doğrulama kurulur" "two-factor authentication is set up at first sign-in"))${n}"
  [ -z "$ADMIN_MADE" ] && echo "  ${w}$(t "Yönetici         " "Admin            ")${n}${y}$(t "henüz yok:" "none yet:")${n} cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan panel:admin-create"
  echo "  ${w}$(t "MySQL root       " "MySQL root       ")${n}$(t "parolasız; sunucuda root olarak" "no password; as root on the server just type") ${w}mysql${n} $(t "yazman yeterli" "") ${d}($(t "unix_socket, ağdan erişilemez" "unix_socket, not reachable over the network"))${n}"
  echo "  ${w}$(t "phpMyAdmin       " "phpMyAdmin       ")${n}$(t "panelden tek tıkla, ayrı parola gerekmez" "one click from the panel, no separate password")"
  echo "  ${w}$(t "Sunucu root      " "Server root      ")${n}$(t "işletim sistemi kurulumunda verdiğin parola" "the password you set when installing the OS") ${d}($(t "NonePanel değiştirmez, kaydetmez" "NonePanel doesn't change or store it"))${n}"
  [ ${#INST[@]} -gt 0 ] && echo "  ${w}$(t "Bileşenler       " "Components       ")${n}${INST[*]}"
  [ ${#COMP_FAILED[@]} -gt 0 ] && echo "                   ${y}$(t "kurulamayanları panelden yeniden dene: Servisler → Bileşenler" "retry the failed ones in the panel: Services → Components")${n}"
  if openssl x509 -noout -issuer -in /etc/nonepanel/panel/web.crt 2>/dev/null | grep -qi nonepanel; then
    echo "  ${w}$(t "Sertifika        " "Certificate      ")${n}$(t "panel kendi imzalı sertifikayla açılır; tarayıcı bir kez uyarır" "the panel starts with its own certificate; the browser warns once") ${d}(Web CA: $CA_FP…)${n}"
  fi
  echo ""
  if [ $UPGRADE -eq 0 ] && [[ $FQDN == *.* ]]; then
    echo "  ${w}$(t "DNS — yapman gerekenler" "DNS — what's left to do")${n}"
    if [ $NS_SETUP -eq 1 ]; then
      echo "    ${g}✔${n} $(t "Sunucuda: $DOM bölgesi;" "On the server: $DOM zone;") $FQDN, ns1.$DOM, ns2.$DOM → $IP"
      if [ "$DELEG" = 1 ]; then
        echo "    ${g}✔${n} $(t "Kayıt firması: $DOM ad sunucuları bu sunucuyu gösteriyor" "Registrar: $DOM's nameservers point to this server")"
      else
        echo "    ${y}!${n} $(t "Alan adının kayıt firmasında (bir kez):" "At the domain's registrar (once):")"
        echo "        1. $(t "Ana bilgisayar / glue kaydı" "Host / glue records"): ${w}ns1.$DOM${n} → $IP $(t "ve" "and") ${w}ns2.$DOM${n} → $IP"
        echo "        2. $(t "Alan adının ad sunucuları" "The domain's nameservers"): ${w}ns1.$DOM${n}, ${w}ns2.$DOM${n}"
        [ -n "$PUBNS" ] && echo "        ${d}$(t "şu an görünen" "currently"): $PUBNS${n}"
        echo "        ${d}$(t "Yayılması 15 dk – 48 saat sürer. Durum: panelde DNS → $DOM → Denetle" "It takes 15 min – 48 hours to spread. Status: in the panel DNS → $DOM → Check")${n}"
      fi
    elif [ "$NS_SETUP" = 2 ]; then
      echo "    ${y}!${n} $(t "$DOM bölgesi açılamadı: panelde DNS → Bölgeler → Yeni bölge ($DOM), sonra $FQDN için A kaydı → $IP" "The $DOM zone couldn't be created: in the panel DNS → Zones → New zone ($DOM), then an A record for $FQDN → $IP")"
    else
      echo "    ${y}!${n} $(t "$FQDN için, $DOM alan adının DNS'i nerede yönetiliyorsa orada" "For $FQDN, wherever the DNS of $DOM is managed, create an") ${w}$(t "A kaydı" "A record")${n} $(t "aç" ""): ${w}${FQDN%%.*}${n} → $IP"
      echo "        ${d}$(t "Müşteri alan adlarını bu sunucuya yönlendirmek için ad sunucusu kullanacaksan sonra: DNS → Ad sunucuları" "If customer domains will use this server as nameserver, set it later: DNS → Nameservers")${n}"
    fi
    if [ "$PTR" = "$FQDN" ]; then
      echo "    ${g}✔${n} $(t "Ters DNS" "Reverse DNS") (PTR): $IP → $FQDN"
    else
      echo "    ${y}!${n} $(t "Ters DNS" "Reverse DNS") (PTR): $(t "sunucu firmandan" "ask your server provider for") ${w}$IP → $FQDN${n} $(t "kaydını iste" "") ${d}($(t "e-postaların spama düşmemesi için; şu an" "so email doesn't land in spam; now"): ${PTR:-$(t "yok" "none")})${n}"
    fi
    echo ""
  fi
  if [ $UPGRADE -eq 0 ]; then
    echo "  ${w}$(t "Sıradaki adımlar" "Next steps")${n}"
    echo "    1. $(t "Panele gir, iki adımlı doğrulamayı kur." "Sign in to the panel and set up two-factor authentication.")"
    echo "    2. $(t "Yukarıdaki DNS adımlarını tamamla." "Complete the DNS steps above.")"
    echo "    3. $(t "$FQDN bu sunucuyu gösterince: panelde Sunucu adı → Let's Encrypt sertifikası." "Once $FQDN points to this server: in the panel Server name → Let's Encrypt certificate.")"
    echo "    4. $(t "Güvenlik → SSH: anahtar ekle, root girişini \"Yalnızca SSH anahtarıyla\" yap." "Security → SSH: add a key, set root login to \"SSH key only\".")"
    echo ""
  fi
  echo "  ${d}$(t "Durum" "Status"): nonepanel status   ·   $(t "Kılavuz" "Guide"): https://nonepanel.noneserver.com/$(t "kilavuz/" "en/guide/")${n}"
  echo "  ${d}$(t "Günlük" "Log"): $LOG${n}"
  [ $UPGRADE -eq 0 ] && echo "  ${d}$(t "Bu özet" "This summary"): /root/nonepanel-kurulum.txt${n}"
  echo ""
}
summary | while IFS= read -r l; do ui "$l"; done
if [ $UPGRADE -eq 0 ]; then
  ( C_B=; C_D=; C_G=; C_R=; C_Y=; C_C=; C_N=; summary ) >/root/nonepanel-kurulum.txt
  chmod 0600 /root/nonepanel-kurulum.txt
fi
exit $VF
