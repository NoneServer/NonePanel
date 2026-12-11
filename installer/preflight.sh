#!/usr/bin/env bash
# NonePanel preflight — kurulumdan önce sunucunun uygunluğunu kontrol eder.
# Sistemde HİÇBİR DEĞİŞİKLİK yapmaz, sadece okur.
# Çıkış kodu: 0 = kurulabilir, 1 = en az bir FAIL var.
set -u

MIN_RAM_MB=2048; REC_RAM_MB=4096
MIN_ROOT_FREE_GB=10
FAILS=0; WARNS=0

if [ -t 1 ]; then G=$'\e[32m'; Y=$'\e[33m'; R=$'\e[31m'; B=$'\e[1m'; N=$'\e[0m'; else G=; Y=; R=; B=; N=; fi
pass() { printf '  %s[PASS]%s %s\n' "$G" "$N" "$1"; }
warn() { printf '  %s[WARN]%s %s\n' "$Y" "$N" "$1"; [ -n "${2:-}" ] && printf '         → %s\n' "$2"; WARNS=$((WARNS+1)); }
fail() { printf '  %s[FAIL]%s %s\n' "$R" "$N" "$1"; [ -n "${2:-}" ] && printf '         → %s\n' "$2"; FAILS=$((FAILS+1)); }
section() { printf '\n%s%s%s\n' "$B" "$1" "$N"; }

printf '%sNonePanel Preflight%s — %s\n' "$B" "$N" "$(date '+%Y-%m-%d %H:%M:%S')"

# ---------------------------------------------------------------- Sistem
section "Sistem"
[ "$(id -u)" -eq 0 ] && pass "root olarak çalışıyor" || fail "root yetkisi gerekli" "sudo ile çalıştırın"

if [ -r /etc/os-release ]; then
  . /etc/os-release
  if [ "${ID:-}" = "almalinux" ] && [ "${VERSION_ID%%.*}" = "10" ]; then
    pass "İşletim sistemi: ${PRETTY_NAME}"
  else
    fail "Desteklenmeyen işletim sistemi: ${PRETTY_NAME:-bilinmiyor}" "AlmaLinux 10 gerekli"
  fi
else
  fail "/etc/os-release okunamadı"
fi

ARCH=$(uname -m)
[ "$ARCH" = "x86_64" ] && pass "Mimari: x86_64" || fail "Desteklenmeyen mimari: $ARCH"

if grep -qw avx2 /proc/cpuinfo; then CPU_LEVEL=v3; else CPU_LEVEL=v2; fi
KREL=$(uname -r)
pass "CPU seviyesi: x86-64-${CPU_LEVEL} (kernel: ${KREL})"
if [ "$CPU_LEVEL" = "v2" ] && [[ "$KREL" != *x86_64_v2* ]]; then
  warn "CPU v2 ama kernel v2 build değil" "x86_64_v2 ISO ile kurulum önerilir"
fi

NPROC=$(nproc)
[ "$NPROC" -ge 2 ] && pass "CPU çekirdek: $NPROC" || warn "CPU çekirdek: $NPROC" "En az 2 önerilir"

RAM_MB=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
if   [ "$RAM_MB" -lt "$MIN_RAM_MB" ]; then fail "RAM: ${RAM_MB} MB" "En az ${MIN_RAM_MB} MB gerekli"
elif [ "$RAM_MB" -lt "$REC_RAM_MB" ]; then warn "RAM: ${RAM_MB} MB" "${REC_RAM_MB} MB önerilir"
else pass "RAM: ${RAM_MB} MB"; fi

ROOT_FREE_GB=$(df -BG --output=avail / | tail -1 | tr -dc '0-9')
[ "$ROOT_FREE_GB" -ge "$MIN_ROOT_FREE_GB" ] && pass "/ boş alan: ${ROOT_FREE_GB} GB" \
  || fail "/ boş alan: ${ROOT_FREE_GB} GB" "En az ${MIN_ROOT_FREE_GB} GB gerekli"

[ "$(stat -fc %T /sys/fs/cgroup)" = "cgroup2fs" ] && pass "cgroups v2 aktif" \
  || fail "cgroups v2 aktif değil" "Kaynak izolasyonu için gerekli"

# ---------------------------------------------------------------- Kimlik
section "Kimlik ve ağ"
FQDN=$(hostname -f 2>/dev/null || hostname)
if [[ "$FQDN" == *.*.* ]]; then pass "Hostname FQDN: $FQDN"
else fail "Hostname FQDN değil: $FQDN" "Örn: hostnamectl set-hostname node1.ornek.com"; fi

if ip route show default | grep -q .; then pass "Varsayılan ağ geçidi: $(ip route show default | awk '{print $3; exit}')"
else fail "Varsayılan ağ geçidi yok"; fi

PRIMARY_IP=$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}')
if [ -n "$PRIMARY_IP" ]; then
  if ip -4 addr show | grep -q "inet ${PRIMARY_IP}/.*dynamic"; then
    warn "Ana IP DHCP ile alınmış: $PRIMARY_IP" "Sunucuda statik IP önerilir"
  else pass "Ana IP (statik): $PRIMARY_IP"; fi
fi

if getent ahosts repo.almalinux.org >/dev/null 2>&1; then pass "DNS çözümleme çalışıyor"
else fail "DNS çözümleme çalışmıyor" "/etc/resolv.conf kontrol edin"; fi

if ip -6 addr show scope global 2>/dev/null | grep -q inet6; then pass "IPv6 global adres mevcut"
else warn "IPv6 global adres yok" "IPv6 sonra eklenebilir, panel destekler"; fi

# ---------------------------------------------------------------- Güvenlik
section "Güvenlik"
SEL=$(getenforce 2>/dev/null || echo Yok)
case "$SEL" in
  Enforcing) pass "SELinux: Enforcing" ;;
  Permissive) warn "SELinux: Permissive" "Enforcing önerilir" ;;
  *) fail "SELinux: $SEL" "NonePanel SELinux enforcing ile tasarlandı" ;;
esac

systemctl is-active -q firewalld && pass "firewalld aktif" || warn "firewalld aktif değil" "Kurulum sırasında yapılandırılacak"
systemctl is-active -q chronyd  && pass "chronyd (saat senkronizasyonu) aktif" || warn "chronyd aktif değil" "systemctl enable --now chronyd"

# ---------------------------------------------------------------- Disk / kota
section "Disk ve kota"
HOME_SRC=$(findmnt -no SOURCE /home 2>/dev/null || true)
if [ -z "$HOME_SRC" ]; then
  fail "/home ayrı bir bölüm değil" "Kota için /home ayrı XFS bölüm olmalı"
else
  HOME_FS=$(findmnt -no FSTYPE /home)
  HOME_OPTS=$(findmnt -no OPTIONS /home)
  [ "$HOME_FS" = "xfs" ] && pass "/home ayrı bölüm, XFS ($HOME_SRC)" || fail "/home dosya sistemi: $HOME_FS" "XFS gerekli"
  if [[ ",$HOME_OPTS," == *,usrquota,* || ",$HOME_OPTS," == *,uquota,* ]]; then pass "/home kullanıcı kotası açık"
  else fail "/home kullanıcı kotası kapalı" "fstab'a uquota,pquota ekleyip /home yeniden bağlanmalı (installer yapacak)"; fi
  if [[ ",$HOME_OPTS," == *,prjquota,* || ",$HOME_OPTS," == *,pquota,* ]]; then pass "/home proje kotası açık"
  else fail "/home proje kotası kapalı" "fstab'a pquota eklenmeli"; fi
fi

# ---------------------------------------------------------------- Temiz sunucu
section "Temiz sunucu"
FOUND_PANEL=""
for p in /usr/local/cwpsrv /usr/local/cpanel /usr/local/psa /usr/local/directadmin /usr/local/hestia /usr/local/vesta /usr/local/CyberCP /opt/nonepanel; do
  [ -e "$p" ] && FOUND_PANEL="$FOUND_PANEL $p"
done
[ -z "$FOUND_PANEL" ] && pass "Başka kontrol paneli yok" || fail "Kurulu panel bulundu:$FOUND_PANEL" "Temiz bir sunucu gerekli"

CONFLICT_PKGS=""
for pkg in httpd nginx mariadb-server mysql-server postfix dovecot bind pdns php-fpm; do
  rpm -q "$pkg" >/dev/null 2>&1 && CONFLICT_PKGS="$CONFLICT_PKGS $pkg"
done
[ -z "$CONFLICT_PKGS" ] && pass "Çakışan servis paketi yok" || warn "Önceden kurulu paketler:$CONFLICT_PKGS" "Installer bunları yeniden yapılandıracak; yedek alın"

BUSY_PORTS=""
for port in 80 443 53 25 3306; do
  ss -Hltn "sport = :$port" | grep -q . && BUSY_PORTS="$BUSY_PORTS $port"
done
[ -z "$BUSY_PORTS" ] && pass "80/443/53/25/3306 portları boş" || warn "Kullanımdaki portlar:$BUSY_PORTS"

# ---------------------------------------------------------------- Sonuç
printf '\n%sSonuç:%s ' "$B" "$N"
if [ "$FAILS" -gt 0 ]; then
  printf '%s%d FAIL%s, %d WARN — kurulum yapılamaz.\n' "$R" "$FAILS" "$N" "$WARNS"; exit 1
else
  printf '%sKurulabilir%s (%d WARN).\n' "$G" "$N" "$WARNS"; exit 0
fi
