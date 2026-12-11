#!/usr/bin/env bash
# Derleme sunucusunda (AlmaLinux 10) çalışır.
#   build-rpm.sh <çalışma-dizini>
# Çalışma dizini: src/ (kaynak dosyalar), spec/ (spec'ler), keys/ (imza anahtarı)
# Çıktı: <çalışma-dizini>/out/el10/{x86_64,noarch}, imzalı RPM'ler + imzalı repo metadata.
set -euo pipefail
W=$(realpath "$1"); SRC=$W/src; SPEC=$W/spec; KEYS=$W/keys; OUT=$W/out/el10
KEY_NAME="NonePanel Dev Signing Key"
log() { printf '[build-rpm] %s\n' "$*"; }

need=()
for p in rpm-build rpm-sign createrepo_c systemd-rpm-macros gnupg2; do rpm -q "$p" >/dev/null 2>&1 || need+=("$p"); done
[ ${#need[@]} -eq 0 ] || { log "araçlar kuruluyor: ${need[*]}"; dnf -y -q install "${need[@]}" >/dev/null; }

export GPG_TTY=$(tty 2>/dev/null || echo /dev/null)
export GNUPGHOME=$(mktemp -d); chmod 700 "$GNUPGHOME"; trap 'gpgconf --kill all >/dev/null 2>&1; rm -rf "$GNUPGHOME"' EXIT
mkdir -p "$KEYS"
if [ -f "$KEYS/nonepanel-dev-signing.asc" ]; then
  gpg --batch -q --import "$KEYS/nonepanel-dev-signing.asc"
  log "imza anahtarı içe aktarıldı"
else
  log "imza anahtarı yok, yeni DEV anahtarı üretiliyor (RSA 4096)"
  gpg --batch -q --pinentry-mode loopback --passphrase '' \
      --quick-gen-key "$KEY_NAME <packages@noneserver.com>" rsa4096 sign 3y
  gpg --batch -q --pinentry-mode loopback --passphrase '' --armor --export-secret-keys "$KEY_NAME" > "$KEYS/nonepanel-dev-signing.asc"
  chmod 600 "$KEYS/nonepanel-dev-signing.asc"
fi
gpg --armor --export "$KEY_NAME" > "$SRC/RPM-GPG-KEY-nonepanel"
FPR=$(gpg --with-colons --fingerprint "$KEY_NAME" | awk -F: '/^fpr/{print $10; exit}')
log "anahtar parmak izi: $FPR"

DEVREL=".dev$(date -u +%Y%m%d%H%M)"
TOP=$(mktemp -d)
for s in "$SPEC"/*.spec; do
  log "derleniyor: $(basename "$s")"
  rpmbuild -bb -D "_topdir $TOP" -D "_sourcedir $SRC" -D "devrel $DEVREL" --quiet "$s"
done

rm -rf "$W/out"; mkdir -p "$OUT"
cp -r "$TOP"/RPMS/* "$OUT"/
# noarch paketler mimari reposunda da bulunmalı ($basearch = x86_64)
[ -d "$OUT/noarch" ] && mkdir -p "$OUT/x86_64" && cp "$OUT"/noarch/*.rpm "$OUT/x86_64/"
rm -rf "$TOP"
log "imzalanıyor"
rpmsign --addsign -D "_gpg_name $KEY_NAME" -D "_gpg_path $GNUPGHOME" "$OUT"/*/*.rpm >/dev/null

for arch in "$OUT"/*/; do
  createrepo_c -q "$arch"
  gpg --batch -q --yes --pinentry-mode loopback --passphrase '' --detach-sign --armor \
      -u "$KEY_NAME" "$arch/repodata/repomd.xml"
done
cp "$SRC/RPM-GPG-KEY-nonepanel" "$W/out/"

log "doğrulama:"
rpmkeys --import "$SRC/RPM-GPG-KEY-nonepanel" >/dev/null 2>&1 || true
for r in "$OUT"/*/*.rpm; do printf '  %s  ' "$(basename "$r")"; rpm -K "$r" | sed 's/.*: //'; done
