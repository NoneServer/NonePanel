#!/usr/bin/env bash
# NonePanel preflight — kurulumdan önce sunucunun uygunluğunu kontrol eder.
# Sistemde HİÇBİR DEĞİŞİKLİK yapmaz, sadece okur.
# Çıkış kodu: 0 = kurulabilir, 1 = en az bir FAIL var.
# Dil: NP_LANG=en ile İngilizce (kurulum betiği seçilen dili geçirir).
set -u

MIN_RAM_MB=2048; REC_RAM_MB=4096
MIN_ROOT_FREE_GB=10
FAILS=0; WARNS=0
L=${NP_LANG:-tr}
t() { if [ "$L" = en ]; then printf '%s' "$2"; else printf '%s' "$1"; fi; }
# kurulum betiği (NP_TAGS=1) satırları dilden bağımsız tanısın diye sona [etiket] ekler
tg() { [ "${NP_TAGS:-0}" = 1 ] && printf ' [%s]' "$1"; }

if [ -t 1 ]; then G=$'\e[32m'; Y=$'\e[33m'; R=$'\e[31m'; B=$'\e[1m'; N=$'\e[0m'; else G=; Y=; R=; B=; N=; fi
pass() { printf '  %s[PASS]%s %s\n' "$G" "$N" "$1"; }
warn() { printf '  %s[WARN]%s %s\n' "$Y" "$N" "$1"; [ -n "${2:-}" ] && printf '         → %s\n' "$2"; WARNS=$((WARNS+1)); }
fail() { printf '  %s[FAIL]%s %s\n' "$R" "$N" "$1"; [ -n "${2:-}" ] && printf '         → %s\n' "$2"; FAILS=$((FAILS+1)); }
section() { printf '\n%s%s%s\n' "$B" "$1" "$N"; }

printf '%sNonePanel Preflight%s — %s\n' "$B" "$N" "$(date '+%Y-%m-%d %H:%M:%S')"

# ---------------------------------------------------------------- Sistem
section "$(t Sistem System)"
[ "$(id -u)" -eq 0 ] && pass "$(t 'root olarak çalışıyor' 'running as root')" || fail "$(t 'root yetkisi gerekli' 'root is required')" "$(t 'sudo ile çalıştırın' 'run it with sudo')"

if [ -r /etc/os-release ]; then
  . /etc/os-release
  if [ "${ID:-}" = "almalinux" ] && [ "${VERSION_ID%%.*}" = "10" ]; then
    pass "$(t 'İşletim sistemi' 'Operating system'): ${PRETTY_NAME}"
  else
    fail "$(t 'Desteklenmeyen işletim sistemi' 'Unsupported operating system'): ${PRETTY_NAME:-?}" "$(t 'AlmaLinux 10 gerekli' 'AlmaLinux 10 is required')"
  fi
else
  fail "$(t '/etc/os-release okunamadı' 'cannot read /etc/os-release')"
fi

ARCH=$(uname -m)
[ "$ARCH" = "x86_64" ] && pass "$(t Mimari Architecture): x86_64" || fail "$(t 'Desteklenmeyen mimari' 'Unsupported architecture'): $ARCH"

if grep -qw avx2 /proc/cpuinfo; then CPU_LEVEL=v3; else CPU_LEVEL=v2; fi
KREL=$(uname -r)
pass "$(t 'CPU seviyesi' 'CPU level'): x86-64-${CPU_LEVEL} (kernel: ${KREL})"
if [ "$CPU_LEVEL" = "v2" ] && [[ "$KREL" != *x86_64_v2* ]]; then
  warn "$(t 'CPU v2 ama kernel v2 build değil' 'CPU is v2 but the kernel is not a v2 build')" "$(t 'x86_64_v2 ISO ile kurulum önerilir' 'installing from the x86_64_v2 ISO is recommended')"
fi

NPROC=$(nproc)
[ "$NPROC" -ge 2 ] && pass "$(t 'CPU çekirdek' 'CPU cores'): $NPROC" || warn "$(t 'CPU çekirdek' 'CPU cores'): $NPROC" "$(t 'En az 2 önerilir' 'at least 2 recommended')"

RAM_MB=$(awk '/MemTotal/ {print int($2/1024)}' /proc/meminfo)
if   [ "$RAM_MB" -lt "$MIN_RAM_MB" ]; then fail "RAM: ${RAM_MB} MB" "$(t "En az ${MIN_RAM_MB} MB gerekli" "at least ${MIN_RAM_MB} MB required")"
elif [ "$RAM_MB" -lt "$REC_RAM_MB" ]; then warn "RAM: ${RAM_MB} MB" "$(t "${REC_RAM_MB} MB önerilir" "${REC_RAM_MB} MB recommended")"
else pass "RAM: ${RAM_MB} MB"; fi

ROOT_FREE_GB=$(df -BG --output=avail / | tail -1 | tr -dc '0-9')
[ "$ROOT_FREE_GB" -ge "$MIN_ROOT_FREE_GB" ] && pass "$(t '/ boş alan' 'free on /'): ${ROOT_FREE_GB} GB" \
  || fail "$(t '/ boş alan' 'free on /'): ${ROOT_FREE_GB} GB" "$(t "En az ${MIN_ROOT_FREE_GB} GB gerekli" "at least ${MIN_ROOT_FREE_GB} GB required")"

[ "$(stat -fc %T /sys/fs/cgroup)" = "cgroup2fs" ] && pass "$(t 'cgroups v2 aktif' 'cgroups v2 active')" \
  || fail "$(t 'cgroups v2 aktif değil' 'cgroups v2 not active')" "$(t 'Kaynak izolasyonu için gerekli' 'required for resource isolation')"

# ---------------------------------------------------------------- Kimlik
section "$(t 'Kimlik ve ağ' 'Identity and network')"
FQDN=$(hostname -f 2>/dev/null || hostname)
if [[ "$FQDN" == *.*.* ]]; then pass "Hostname FQDN: $FQDN"
else fail "$(t 'Hostname FQDN değil' 'Hostname is not an FQDN'): $FQDN" "$(t 'Örn: hostnamectl set-hostname node1.ornek.com' 'e.g. hostnamectl set-hostname node1.example.com')"; fi

if ip route show default | grep -q .; then pass "$(t 'Varsayılan ağ geçidi' 'Default gateway'): $(ip route show default | awk '{print $3; exit}')"
else fail "$(t 'Varsayılan ağ geçidi yok' 'No default gateway')"; fi

PRIMARY_IP=$(ip -4 route get 1.1.1.1 2>/dev/null | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}')
if [ -n "$PRIMARY_IP" ]; then
  if ip -4 addr show | grep -q "inet ${PRIMARY_IP}/.*dynamic"; then
    warn "$(t 'Ana IP DHCP ile alınmış' 'Main IP comes from DHCP'): $PRIMARY_IP" "$(t 'Sunucuda statik IP önerilir' 'a static IP is recommended on a server')"
  else pass "$(t 'Ana IP (statik)' 'Main IP (static)'): $PRIMARY_IP"; fi
fi

if getent ahosts repo.almalinux.org >/dev/null 2>&1; then pass "$(t 'DNS çözümleme çalışıyor' 'DNS resolution works')"
else fail "$(t 'DNS çözümleme çalışmıyor' 'DNS resolution does not work')" "$(t '/etc/resolv.conf kontrol edin' 'check /etc/resolv.conf')"; fi

if ip -6 addr show scope global 2>/dev/null | grep -q inet6; then pass "$(t 'IPv6 global adres mevcut' 'global IPv6 address present')"
else warn "$(t 'IPv6 global adres yok' 'No global IPv6 address')" "$(t 'IPv6 sonra eklenebilir, panel destekler' 'IPv6 can be added later; the panel supports it')"; fi

# ---------------------------------------------------------------- Güvenlik
section "$(t Güvenlik Security)"
SEL=$(getenforce 2>/dev/null || echo "-")
case "$SEL" in
  Enforcing) pass "SELinux: Enforcing" ;;
  Permissive) warn "SELinux: Permissive" "$(t 'Enforcing önerilir' 'Enforcing is recommended')" ;;
  *) fail "SELinux: $SEL" "$(t 'NonePanel SELinux enforcing ile tasarlandı' 'NonePanel is designed for SELinux enforcing')" ;;
esac

systemctl is-active -q firewalld && pass "$(t 'firewalld aktif' 'firewalld active')" || warn "$(t 'firewalld aktif değil' 'firewalld not active')" "$(t 'Kurulum sırasında yapılandırılacak' 'it is configured during installation')"
systemctl is-active -q chronyd  && pass "$(t 'chronyd (saat senkronizasyonu) aktif' 'chronyd (time sync) active')" || warn "$(t 'chronyd aktif değil' 'chronyd not active')" "systemctl enable --now chronyd"

# ---------------------------------------------------------------- Disk / kota
# Not: kurulum betiği kota FAIL satırlarını (etiket: quota) kendisi düzelttiği için ayıklar
section "$(t 'Disk ve kota' 'Disk and quota')"
HOME_SRC=$(findmnt -no SOURCE /home 2>/dev/null || true)
if [ -z "$HOME_SRC" ]; then
  fail "$(t '/home ayrı bir bölüm değil' '/home is not a separate partition')" "$(t 'Kota için /home ayrı XFS bölüm olmalı' '/home must be a separate XFS partition for quotas')"
else
  HOME_FS=$(findmnt -no FSTYPE /home)
  HOME_OPTS=$(findmnt -no OPTIONS /home)
  [ "$HOME_FS" = "xfs" ] && pass "$(t '/home ayrı bölüm, XFS' '/home separate partition, XFS') ($HOME_SRC)" || fail "$(t '/home dosya sistemi' '/home file system'): $HOME_FS" "$(t 'XFS gerekli' 'XFS is required')"
  if [[ ",$HOME_OPTS," == *,usrquota,* || ",$HOME_OPTS," == *,uquota,* ]]; then pass "$(t '/home kullanıcı kotası açık' '/home user quota on')"
  else fail "$(t '/home kullanıcı kotası kapalı' '/home user quota off')$(tg quota)" "$(t "fstab'a uquota,pquota ekleyip /home yeniden bağlanmalı (installer yapacak)" "add uquota,pquota to fstab and remount /home (the installer does this)")"; fi
  if [[ ",$HOME_OPTS," == *,prjquota,* || ",$HOME_OPTS," == *,pquota,* ]]; then pass "$(t '/home proje kotası açık' '/home project quota on')"
  else fail "$(t '/home proje kotası kapalı' '/home project quota off')$(tg quota)" "$(t "fstab'a pquota eklenmeli" "pquota must be added to fstab")"; fi
fi

# ---------------------------------------------------------------- Temiz sunucu
section "$(t 'Temiz sunucu' 'Clean server')"
FOUND_PANEL=""
for p in /usr/local/cwpsrv /usr/local/cpanel /usr/local/psa /usr/local/directadmin /usr/local/hestia /usr/local/vesta /usr/local/CyberCP /opt/nonepanel; do
  [ -e "$p" ] && FOUND_PANEL="$FOUND_PANEL $p"
done
[ -z "$FOUND_PANEL" ] && pass "$(t 'Başka kontrol paneli yok' 'No other control panel')" || fail "$(t 'Kurulu panel bulundu' 'Installed panel found'):$FOUND_PANEL$(tg panel)" "$(t 'Temiz bir sunucu gerekli' 'a clean server is required')"

CONFLICT_PKGS=""
for pkg in httpd nginx mariadb-server mysql-server postfix dovecot bind pdns php-fpm; do
  rpm -q "$pkg" >/dev/null 2>&1 && CONFLICT_PKGS="$CONFLICT_PKGS $pkg"
done
[ -z "$CONFLICT_PKGS" ] && pass "$(t 'Çakışan servis paketi yok' 'No conflicting service packages')" || warn "$(t 'Önceden kurulu paketler' 'Preinstalled packages'):$CONFLICT_PKGS$(tg pkgs)" "$(t 'Installer bunları yeniden yapılandıracak; yedek alın' 'the installer will reconfigure them; take a backup')"

BUSY_PORTS=""
for port in 80 443 53 25 3306; do
  ss -Hltn "sport = :$port" | grep -q . && BUSY_PORTS="$BUSY_PORTS $port"
done
[ -z "$BUSY_PORTS" ] && pass "$(t '80/443/53/25/3306 portları boş' 'ports 80/443/53/25/3306 free')" || warn "$(t 'Kullanımdaki portlar' 'Ports in use'):$BUSY_PORTS$(tg ports)"

# ---------------------------------------------------------------- Sonuç
printf '\n%s%s%s ' "$B" "$(t 'Sonuç:' 'Result:')" "$N"
if [ "$FAILS" -gt 0 ]; then
  printf '%s%d FAIL%s, %d WARN — %s\n' "$R" "$FAILS" "$N" "$WARNS" "$(t 'kurulum yapılamaz.' 'cannot install.')"; exit 1
else
  printf '%s%s%s (%d WARN).\n' "$G" "$(t Kurulabilir 'Ready to install')" "$N" "$WARNS"; exit 0
fi
