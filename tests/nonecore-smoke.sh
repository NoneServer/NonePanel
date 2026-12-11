#!/usr/bin/env bash
# NoneCore duman testi — sunucuda root olarak çalıştırılır.
# Kabul edilmesi gerekenler kabul, reddedilmesi gerekenler red mi?
set -u
P=/etc/nonepanel/pki; U=https://127.0.0.1:7443; F=0
ok()  { printf '  [PASS] %s\n' "$1"; }
bad() { printf '  [FAIL] %s\n' "$1"; F=$((F+1)); }
mtls() { curl -s -o /dev/null -w '%{http_code}' --cacert $P/ca.crt "$@" $U/v1/health 2>/dev/null; }

nonecore call system.info >/dev/null && ok "socket: system.info" || bad "socket: system.info"
nonecore call php.list    >/dev/null && ok "socket: php.list"    || bad "socket: php.list"
nonecore call system.exec '{"cmd":"id"}' 2>/dev/null | grep -q unknown_op && ok "bilinmeyen op reddedildi" || bad "bilinmeyen op KABUL EDİLDİ"
nonecore call system.info '{"x":1}' 2>/dev/null | grep -q invalid_params && ok "bilinmeyen parametre reddedildi" || bad "bilinmeyen parametre kabul edildi"
[ "$(mtls --cert $P/panel.crt --key $P/panel.key)" = 200 ] && ok "mTLS: panel sertifikası kabul" || bad "mTLS: panel sertifikası reddedildi"
[ "$(mtls)" = 000 ] && ok "mTLS: sertifikasız red" || bad "mTLS: sertifikasız KABUL"
[ "$(mtls --cert $P/node.crt --key $P/node.key)" = 000 ] && ok "mTLS: yanlış CN red" || bad "mTLS: yanlış CN KABUL"
T=$(mktemp -d); openssl genpkey -algorithm ED25519 -out $T/k 2>/dev/null; openssl req -x509 -new -key $T/k -days 1 -subj "/CN=nonepanel-panel" -out $T/c 2>/dev/null
[ "$(mtls --cert $T/c --key $T/k)" = 000 ] && ok "mTLS: sahte CA red" || bad "mTLS: sahte CA KABUL"; rm -rf $T
id nptest >/dev/null 2>&1 || useradd -M -s /sbin/nologin nptest 2>/dev/null
runuser -u nptest -- /usr/bin/nonecore call system.info >/dev/null 2>&1 && bad "root olmayan kullanıcı socket'e erişti" || ok "root olmayan kullanıcı socket'e erişemedi"
userdel nptest
B=$(head -c 70000 /dev/zero | tr '\0' a | curl -s --cacert $P/ca.crt --cert $P/panel.crt --key $P/panel.key -X POST --data-binary @- $U/v1/op)
grep -q too_large <<<"$B" && ok "büyük istek reddedildi" || bad "büyük istek kabul edildi"
grep -q '"op":"system.exec"' /var/log/nonepanel/audit.jsonl && ok "audit log reddedilenleri yazıyor" || bad "audit log yazılmıyor"
echo; [ $F -eq 0 ] && echo "Sonuç: tüm testler geçti" || { echo "Sonuç: $F test başarısız"; exit 1; }
