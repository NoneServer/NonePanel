#!/bin/sh
# NonePanel tek komutla kurulum (CWP tarzı). https://nonepanel.noneserver.com/install.sh adresinden dağıtılır
# (GitHub Pages, depodaki site/ klasörü):
#
#   cd /usr/local/src
#   curl -fsSLO https://nonepanel.noneserver.com/install.sh
#   sh install.sh
#
# Ne yapar: sistemi denetler (root, AlmaLinux 10, x86_64), imzalı sürüm bildirimini (nonepanel.json + .sig)
# indirip bu betiğe gömülü NonePanel yayın anahtarıyla doğrular (openssl, Ed25519), bildirimdeki paketi indirir,
# boyut ve SHA-256 özetini karşılaştırır, /usr/local/src/nonepanel-<sürüm> altına açar ve paketteki
# installer/install.sh'ı çalıştırır. İmza ya da özet tutmazsa hiçbir şey kurulmaz (karar #126).
# Ek seçenekler install.sh'a geçer (--yes, --from=40 …).
#
# Ortam değişkenleri:
#   NP_BASE   sürüm bildiriminin adresi (varsayılan: GitHub son sürüm). Örn. NP_BASE=https://ayna.ornek.com/nonepanel
#   NP_FILE   indirmeden, sunucudaki yerel paketi kullan (örn. NP_FILE=/root/nonepanel-0.2.0.tar.gz); yanında
#             nonepanel.json ve nonepanel.json.sig varsa imza yine denetlenir, yoksa uyarıyla devam edilir.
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

command -v openssl >/dev/null 2>&1 || dnf -y -q install openssl >/dev/null || die "openssl kurulamadı."

# >>> NP_KEYS
NP_KEYS='-----BEGIN PUBLIC KEY-----
MCowBQYDK2VwAyEAcW6fa2rancNEcbKwe9a2XQQjbXkA6N5hJTxsCE18ax4=
-----END PUBLIC KEY-----
-----BEGIN PUBLIC KEY-----
MCowBQYDK2VwAyEAvaBDLk42SibFOKcKlvQGiitNNoV6UzI4qvoWVDrerlc=
-----END PUBLIC KEY-----
'
# <<< NP_KEYS

mkdir -p "$DIR"
TMP=$(mktemp -d "$DIR/nonepanel-get.XXXXXX")
trap 'rm -rf "$TMP"' EXIT INT TERM
get() { curl -fsSL --retry 3 --proto '=https' --proto-redir '=https' --tlsv1.2 -o "$2" "$1"; }

# verify_manifest: bildirimin imzasını gömülü anahtarlardan biriyle doğrular
verify_manifest() {
  [ -n "$NP_KEYS" ] || die "Bu betikte yayın anahtarı yok."
  sig=$(awk '$1=="np1" {print $3; exit}' "$TMP/nonepanel.json.sig")
  [ -n "$sig" ] || die "İmza dosyası tanınmadı."
  printf '%s' "$sig" | base64 -d > "$TMP/sig.bin" 2>/dev/null || die "İmza dosyası bozuk."
  printf '%b' "$NP_KEYS" | awk -v d="$TMP" '/BEGIN PUBLIC KEY/ {n++} {print > (d "/key" n ".pem")}'
  for k in "$TMP"/key*.pem; do
    if openssl pkeyutl -verify -pubin -inkey "$k" -rawin -in "$TMP/nonepanel.json" -sigfile "$TMP/sig.bin" >/dev/null 2>&1; then
      return 0
    fi
  done
  return 1
}
field() { sed -n "s/^ *\"$1\": *\"\{0,1\}\([^\",]*\)\"\{0,1\},\{0,1\} *$/\1/p" "$TMP/nonepanel.json" | head -1; }

if [ -n "${NP_FILE:-}" ]; then
  [ -f "$NP_FILE" ] || die "$NP_FILE bulunamadı."
  say "Yerel paket kullanılıyor: $NP_FILE"
  cp "$NP_FILE" "$TMP/nonepanel.tar.gz"
  D=$(dirname "$NP_FILE")
  if [ -f "$D/nonepanel.json" ] && [ -f "$D/nonepanel.json.sig" ]; then
    cp "$D/nonepanel.json" "$D/nonepanel.json.sig" "$TMP/"
  fi
else
  say "Sürüm bilgisi indiriliyor: $NP_BASE"
  get "$NP_BASE/nonepanel.json" "$TMP/nonepanel.json" || die "Sürüm bilgisi indirilemedi."
  get "$NP_BASE/nonepanel.json.sig" "$TMP/nonepanel.json.sig" || die "İmza indirilemedi."
fi

if [ -f "$TMP/nonepanel.json" ]; then
  verify_manifest || die "İmza doğrulanamadı; sürüm bilgisi NonePanel tarafından imzalanmamış ya da değiştirilmiş. Kurulum durduruldu."
  say "İmza doğrulandı ${G}✔${N} (NonePanel $(field version))"
  [ "$(field product)" = nonepanel ] || die "Sürüm bilgisi bu ürüne ait değil."
  WANT=$(field sha256); SIZE=$(field size); URL=$(field url)
  printf '%s' "$WANT" | grep -Eq '^[0-9a-f]{64}$' || die "Sürüm bilgisinde özet yok."
  if [ -z "${NP_FILE:-}" ]; then
    case "$URL" in https://*) ;; *) die "Paket adresi https değil." ;; esac
    say "Paket indiriliyor: $URL"
    curl -fL --retry 3 --proto '=https' --proto-redir '=https' --tlsv1.2 -o "$TMP/nonepanel.tar.gz" "$URL" || die "Paket indirilemedi."
  fi
  HAVE=$(sha256sum "$TMP/nonepanel.tar.gz" | awk '{print $1}')
  [ "$WANT" = "$HAVE" ] || die "SHA-256 tutmuyor; paket bozuk ya da değiştirilmiş. Kurulum durduruldu."
  [ "$(wc -c < "$TMP/nonepanel.tar.gz")" = "$SIZE" ] || die "Paket boyutu tutmuyor."
  say "Paket doğrulandı ${G}✔${N}"
else
  printf '%sUYARI:%s yerel paketin yanında imzalı sürüm bilgisi (nonepanel.json + .sig) yok; doğrulanmadan kuruluyor.\n' "$R" "$N"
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
