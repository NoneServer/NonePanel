#!/bin/sh
# NonePanel tek komutla kurulum (CWP tarzı). https://nonepanel.noneserver.com/install.sh adresinden dağıtılır
# (GitHub Pages, depodaki site/ klasörü):
#
#   cd /usr/local/src
#   curl -fsSLO https://nonepanel.noneserver.com/install.sh
#   sh install.sh
#
# Ne yapar: sistemi denetler (root, AlmaLinux 10, x86_64), son paketi indirir, SHA-256 özetini
# doğrular, /usr/local/src/nonepanel-<sürüm> altına açar ve paketteki installer/install.sh'ı çalıştırır.
# Ek seçenekler install.sh'a geçer (--yes, --from=40 …).
#
# Ortam değişkenleri:
#   NP_BASE   indirme adresi (varsayılan: GitHub son sürüm). Örn. NP_BASE=https://noneserver.com/dl
#   NP_FILE   indirmeden, sunucudaki yerel paketi kullan (örn. NP_FILE=/root/nonepanel.tar.gz)
#
# Not: Faz 7'de kurulum imzalı RPM deposuna geçecek (karar #19); o zamana kadar bütünlük SHA-256 ile denetlenir.
set -eu

NP_BASE=${NP_BASE:-https://github.com/NoneServer/NonePanel/releases/latest/download}
DIR=/usr/local/src
B=$(printf '\033[1m'); R=$(printf '\033[31m'); G=$(printf '\033[32m'); N=$(printf '\033[0m')
[ -t 1 ] || { B=; R=; G=; N=; }
die() { printf '%sHATA:%s %s\n' "$R" "$N" "$*" >&2; exit 1; }
say() { printf '%s==>%s %s\n' "$B" "$N" "$*"; }

[ "$(id -u)" -eq 0 ] || die "root olarak çalıştır (sudo -i)."
[ -r /etc/os-release ] || die "/etc/os-release okunamadı."
. /etc/os-release
case "${ID:-}:${VERSION_ID:-}" in
  almalinux:10*) ;;
  *) die "NonePanel yalnızca AlmaLinux 10'a kurulur (bu sistem: ${PRETTY_NAME:-bilinmiyor})." ;;
esac
[ "$(uname -m)" = x86_64 ] || die "Yalnızca x86_64 desteklenir (bu sistem: $(uname -m))."
command -v curl >/dev/null 2>&1 || dnf -y -q install curl >/dev/null || die "curl kurulamadı."
command -v tar >/dev/null 2>&1 || dnf -y -q install tar >/dev/null || die "tar kurulamadı."
command -v sha256sum >/dev/null 2>&1 || die "sha256sum yok (coreutils)."

mkdir -p "$DIR"
TMP=$(mktemp -d "$DIR/nonepanel-get.XXXXXX")
trap 'rm -rf "$TMP"' EXIT INT TERM

if [ -n "${NP_FILE:-}" ]; then
  [ -f "$NP_FILE" ] || die "$NP_FILE bulunamadı."
  say "Yerel paket kullanılıyor: $NP_FILE"
  cp "$NP_FILE" "$TMP/nonepanel.tar.gz"
  if [ -f "$NP_FILE.sha256" ]; then cp "$NP_FILE.sha256" "$TMP/nonepanel.tar.gz.sha256"; fi
else
  say "Paket indiriliyor: $NP_BASE"
  curl -fL --retry 3 --proto '=https' --tlsv1.2 -o "$TMP/nonepanel.tar.gz" "$NP_BASE/nonepanel.tar.gz" || die "Paket indirilemedi."
  curl -fsSL --retry 3 --proto '=https' --tlsv1.2 -o "$TMP/nonepanel.tar.gz.sha256" "$NP_BASE/nonepanel.tar.gz.sha256" || die "Özet dosyası indirilemedi."
fi

if [ -f "$TMP/nonepanel.tar.gz.sha256" ]; then
  WANT=$(awk '{print $1; exit}' "$TMP/nonepanel.tar.gz.sha256")
  HAVE=$(sha256sum "$TMP/nonepanel.tar.gz" | awk '{print $1}')
  [ -n "$WANT" ] && [ "$WANT" = "$HAVE" ] || die "SHA-256 tutmuyor; paket bozuk ya da değiştirilmiş. Kurulum durduruldu."
  say "SHA-256 doğrulandı ${G}✔${N}"
else
  [ -n "${NP_FILE:-}" ] || die "Özet dosyası yok."
  printf '%sUYARI:%s %s.sha256 yok; yerel paket doğrulanmadan kullanılıyor.\n' "$R" "$N" "$NP_FILE"
fi

# paket içeriği yalnızca tek üst klasör olmalı (yol dışına yazma girişimi olmasın)
TOP=$(tar tzf "$TMP/nonepanel.tar.gz" | awk -F/ '{print $1}' | sort -u)
[ "$(printf '%s\n' "$TOP" | wc -l)" -eq 1 ] || die "Paket yapısı beklenmedik."
case "$TOP" in nonepanel-*) ;; *) die "Paket yapısı beklenmedik: $TOP" ;; esac
tar tzf "$TMP/nonepanel.tar.gz" | grep -q '\.\./' && die "Paket yapısı beklenmedik (..)."

rm -rf "${DIR:?}/$TOP"
tar -C "$DIR" -xzf "$TMP/nonepanel.tar.gz"
say "Açıldı: $DIR/$TOP ($(cat "$DIR/$TOP/VERSION" 2>/dev/null || echo ?))"

rm -rf "$TMP"; trap - EXIT INT TERM
cd "$DIR/$TOP"
exec bash ./installer/install.sh "$@"
