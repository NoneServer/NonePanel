#!/usr/bin/env bash
# NonePanel installer adımı: NoneCore için yerel PKI.
#   ca.crt/ca.key        → yerel sertifika otoritesi (10 yıl)
#   node.crt/node.key    → bu sunucunun NoneCore sertifikası (hostname + IP SAN)
#   panel.crt/panel.key  → panelin istemci sertifikası (CN=nonepanel-panel)
# İdempotent: dosyalar varsa dokunmaz. Anahtarlar 0600 root.
# NOT: Standalone modda CA bu sunucuda kalır. Node modunda CA merkezi panelde olacak (Faz 0 sonrası).
set -euo pipefail
PKI=/etc/nonepanel/pki
log() { printf '[nonecore-pki] %s\n' "$*"; }

[ "$(id -u)" -eq 0 ] || { echo "root gerekli" >&2; exit 1; }
command -v openssl >/dev/null || dnf -y -q install openssl
install -d -m 0700 -o root -g root "$PKI"
umask 077
cd "$PKI"

FQDN=$(hostname -f)
PRIMARY_IP=$(ip -4 route get 1.1.1.1 | awk '{for(i=1;i<=NF;i++) if($i=="src") print $(i+1)}')

if [ ! -f ca.key ]; then
  openssl genpkey -algorithm ED25519 -out ca.key
  openssl req -x509 -new -key ca.key -days 3650 -subj "/O=NonePanel/CN=NonePanel Local CA ($FQDN)" \
    -addext "basicConstraints=critical,CA:TRUE,pathlen:0" -addext "keyUsage=critical,keyCertSign,cRLSign" -out ca.crt
  log "CA oluşturuldu"
else log "CA mevcut, atlanıyor"; fi

issue() { # ad cn eku san
  local name=$1 cn=$2 eku=$3 san=$4
  [ -f "$name.crt" ] && { log "$name sertifikası mevcut, atlanıyor"; return; }
  openssl genpkey -algorithm ED25519 -out "$name.key"
  openssl req -new -key "$name.key" -subj "/O=NonePanel/CN=$cn" -out "$name.csr"
  local ext; ext=$(mktemp)
  printf 'basicConstraints=critical,CA:FALSE\nkeyUsage=critical,digitalSignature\nextendedKeyUsage=%s\n' "$eku" > "$ext"
  [ -n "$san" ] && printf 'subjectAltName=%s\n' "$san" >> "$ext"
  openssl x509 -req -in "$name.csr" -CA ca.crt -CAkey ca.key -CAcreateserial -days 825 -extfile "$ext" -out "$name.crt"
  rm -f "$name.csr" "$ext"
  log "$name sertifikası oluşturuldu (CN=$cn)"
}

issue node  "$FQDN"           serverAuth "DNS:$FQDN,DNS:localhost,IP:127.0.0.1${PRIMARY_IP:+,IP:$PRIMARY_IP}"
issue panel "nonepanel-panel" clientAuth ""

chmod 0600 ./*.key; chmod 0644 ./*.crt
restorecon -R "$PKI" 2>/dev/null || true
openssl verify -CAfile ca.crt node.crt panel.crt
