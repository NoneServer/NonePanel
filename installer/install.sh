#!/usr/bin/env bash
# NonePanel kurulumu (Faz 1 — test kurulumu). Paket (bundle) klasöründen root olarak çalıştırılır:
#   tar xzf nonepanel-<sürüm>.tar.gz && cd nonepanel-<sürüm> && ./installer/install.sh
# Seçenekler:
#   --yes                 soru sormaz (uyarılarda devam eder, yönetici oluşturmayı atlar)
#   --ignore-preflight    preflight FAIL'lerine rağmen devam eder (yalnızca test ortamı için)
#   --from=<adım>         belirtilen adımdan başlar (ör. --from=40); adımlar idempotenttir, baştan çalıştırmak da güvenlidir
# Her adım idempotenttir. Çıktı /var/log/nonepanel/install-<zaman>.log dosyasına da yazılır.
set -euo pipefail
[[ $EUID -eq 0 ]] || { echo "root olarak çalıştırın" >&2; exit 1; }

ROOT=$(cd "$(dirname "$0")/.." && pwd)
YES=0; IGNORE_PF=0; FROM=0
for a in "$@"; do
  case $a in
    --yes) YES=1 ;;
    --ignore-preflight) IGNORE_PF=1 ;;
    --from=*) FROM=${a#--from=} ;;
    -h|--help) sed -n 2,9p "$0"; exit 0 ;;
    *) echo "bilinmeyen seçenek: $a" >&2; exit 2 ;;
  esac
done

install -d -m 0750 /var/log/nonepanel
LOG=/var/log/nonepanel/install-$(date +%Y%m%d-%H%M%S).log
exec > >(tee -a "$LOG") 2>&1
VER=$(cat "$ROOT/VERSION" 2>/dev/null || echo dev)
B=$'\e[1m'; G=$'\e[32m'; R=$'\e[31m'; N=$'\e[0m'; [ -t 1 ] || { B=; G=; R=; N=; }
step() { printf '\n%s==> %s%s\n' "$B" "$*" "$N"; }
trap 'printf "\n%sKurulum %s. satırda durdu.%s Günlük: %s\nDüzeltip aynı komutu yeniden çalıştırabilirsin (adımlar idempotent).\n" "$R" "$LINENO" "$N" "$LOG"' ERR
run_step() { # numara dosya
  local n=$1 f=$2
  if [ "$n" -lt "$FROM" ]; then echo "atlandı: $f"; return; fi
  step "$f"
  bash "$ROOT/installer/steps/$f"
}

printf '%sNonePanel %s kurulumu%s — %s\n' "$B" "$VER" "$N" "$(hostname -f 2>/dev/null || hostname)"

# ------------------------------------------------------------------ 0. preflight
UPGRADE=0; [ -f /etc/nonepanel/nonecore.json ] && UPGRADE=1
if [ "$FROM" -le 0 ]; then
  step "Ön kontrol"
  [ $UPGRADE -eq 1 ] && echo "Mevcut NonePanel kurulumu bulundu: güncelleme olarak devam edilecek (veriler korunur)."
  trap - ERR
  PF=0; PF_OUT=$(bash "$ROOT/installer/preflight.sh" 2>&1) || PF=$?
  trap 'printf "\n%sKurulum %s. satırda durdu.%s Günlük: %s\nDüzeltip aynı komutu yeniden çalıştırabilirsin (adımlar idempotent).\n" "$R" "$LINENO" "$N" "$LOG"' ERR
  BLOCK=""
  if [ $PF -ne 0 ]; then
    # Kabul edilebilir FAIL'ler: /home kotası kapalı (10-home-quota açar), güncellemede "kurulu panel: /opt/nonepanel"
    BLOCK=$(printf '%s\n' "$PF_OUT" | sed 's/\x1b\[[0-9;]*m//g' | grep '\[FAIL\]' | grep -v 'kotası kapalı' || true)
    [ $UPGRADE -eq 1 ] && BLOCK=$(printf '%s\n' "$BLOCK" | grep -v 'Kurulu panel bulundu: /opt/nonepanel$' || true)
  fi
  # kurulumun kendisinin düzelteceği FAIL'lerde "kurulum yapılamaz" yazmasın
  if [ -z "$BLOCK" ]; then echo "$PF_OUT" | sed 's/ — kurulum yapılamaz\./ — kurulum bunları kendisi düzeltecek./'; else echo "$PF_OUT"; fi
  if [ $PF -ne 0 ]; then
    if [ -z "$BLOCK" ]; then echo "Kalan uyarılar kurulumu engellemiyor; devam."
    elif [ $IGNORE_PF -eq 1 ]; then echo "UYARI: preflight hatalarına rağmen devam ediliyor (--ignore-preflight)"
    else echo "Preflight başarısız:"; echo "$BLOCK"; echo "Sorunları düzeltip tekrar çalıştır (yalnızca test için: --ignore-preflight)."; exit 1; fi
  fi
fi

# ------------------------------------------------------------------ 1. çekirdek (RPM'in yaptığı iş)
if [ "$FROM" -le 1 ]; then
  step "NoneCore ve nonepanel komutu"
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
fi

run_step 10 10-home-quota.sh
opts=$(findmnt -no OPTIONS /home)
if [[ ",$opts," != *,usrquota,* || ",$opts," != *,prjquota,* ]]; then
  printf '\n%s/home kotası yeniden başlatmadan sonra açılacak.%s\n' "$B" "$N"
  echo "Sunucuyu yeniden başlat, sonra aynı klasörde:  ./installer/install.sh --from=20"
  exit 0
fi
run_step 20 20-nonecore-pki.sh
if [ "$FROM" -le 20 ]; then systemctl enable --now nonecore >/dev/null 2>&1; systemctl restart nonecore; fi
run_step 30 30-panel-stack.sh

# ------------------------------------------------------------------ 35. panel kodu
if [ "$FROM" -le 35 ]; then
  step "Panel kodu (/opt/nonepanel/panel)"
  install -d -m 0755 /opt/nonepanel/panel
  # .env ve storage sunucuya özeldir; üzerine yazılmaz
  rsync -a --delete --exclude=.env --exclude=storage/ --exclude=bootstrap/cache/ --exclude=node_modules/ --exclude=vendor/ \
    "$ROOT/panel/" /opt/nonepanel/panel/
  for d in storage/app/public storage/framework/cache/data storage/framework/sessions storage/framework/views storage/logs bootstrap/cache; do
    install -d /opt/nonepanel/panel/$d
  done
  bash "$ROOT/installer/dev-deploy-panel.sh"
fi

run_step 40 40-accounts.sh
run_step 45 45-panel-scheduler.sh
run_step 50 50-ssl.sh
run_step 55 55-phpmyadmin.sh
run_step 60 60-dns.sh
run_step 65 65-backup.sh

step "NoneCore yeniden başlatılıyor (hesap altyapısı ve vhost'lar yüklensin)"
systemctl restart nonecore; sleep 1; systemctl is-active -q nonecore

# ------------------------------------------------------------------ doğrulama
step "Doğrulama"
VF=0; bash "$ROOT/installer/verify.sh" || VF=$?   # ERR tuzağı "kurulum durdu" demesin; sonuç aşağıda bildirilir

# ------------------------------------------------------------------ yönetici
USERS=$(cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan tinker --execute='echo App\Models\User::count();' 2>/dev/null | tail -1)
if [ "${USERS:-0}" = "0" ]; then
  if [ $YES -eq 0 ] && [ -t 0 ]; then
    step "Panel yöneticisi"
    (cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan panel:admin-create)
  else
    echo "Yönetici oluşturmak için: cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan panel:admin-create"
  fi
fi

IP=$(ip -4 route get 1.1.1.1 | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}')
printf '\n%s%sNonePanel kuruldu.%s\n' "$B" "$G" "$N"
echo "  Panel:   https://$IP:4643   (sertifika NonePanel Web CA ile imzalı; tarayıcıya /etc/nonepanel/pki/web-ca.crt eklenebilir)"
echo "  Durum:   nonepanel status"
echo "  Günlük:  $LOG"
[ $VF -eq 0 ] || echo "  ${R}Doğrulamada sorun var; yukarıdaki [FAIL] satırlarına bak.${N}"
exit $VF
