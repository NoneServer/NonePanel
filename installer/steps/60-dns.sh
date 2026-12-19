#!/usr/bin/env bash
# DNS sunucusu (karar #32, #81): PowerDNS Authoritative, SQLite arka ucu (MariaDB'den bağımsız: veritabanı
# çökse de alan adları çözülür). Yalnızca yetkili sunucu (özyinelemeli sorgu yok). Yönetim API'si yalnızca
# 127.0.0.1:8081 — ona yalnızca NoneCore bağlanır (hesap kullanıcılarının yerel 8081 erişimi nftables ile kapalı).
set -euo pipefail
log() { echo "[60-dns] $*"; }

log "paketler"
dnf -y -q install pdns pdns-backend-sqlite sqlite >/dev/null

DB=/var/lib/pdns/pdns.sqlite3
install -d -m 0750 -o pdns -g pdns /var/lib/pdns
if [ ! -s "$DB" ]; then
  log "veritabanı şeması"
  SCHEMA=$(rpm -ql pdns-backend-sqlite | grep -E '/schema\.sqlite3\.sql$' | head -1)
  [ -n "$SCHEMA" ] || { echo "sqlite şeması bulunamadı" >&2; exit 1; }
  sqlite3 "$DB" < "$SCHEMA"
  chown pdns:pdns "$DB"; chmod 0640 "$DB"
fi
restorecon -R /var/lib/pdns 2>/dev/null || true

log "yapılandırma"
CONF=/etc/pdns/pdns.conf
KEYF=/etc/nonepanel/pdns-api.key
install -d -m 0711 /etc/nonepanel
if [ ! -s "$KEYF" ]; then
  head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n' > "$KEYF"
  chmod 0600 "$KEYF"
fi
KEY=$(cat "$KEYF")
if ! grep -q 'NonePanel' "$CONF" 2>/dev/null; then
  [ -f "$CONF" ] && cp -a "$CONF" "$CONF.rpm-orig"
fi
cat > "$CONF" <<C
# NonePanel tarafından üretildi (installer/steps/60-dns.sh). Elle değiştirmeyin; yeniden kurulumda yazılır.
launch=gsqlite3
gsqlite3-database=$DB
gsqlite3-dnssec=yes
local-address=0.0.0.0, ::
local-port=53
# yalnızca yetkili sunucu. Bölge aktarımı (AXFR) yalnızca bölge başına izin verilen ikincil
# sunuculara (ALLOW-AXFR-FROM, panelde DNS → İkincil DNS); genel izin yalnızca yerel
disable-axfr=no
allow-axfr-ips=127.0.0.1,::1
primary=yes
default-ttl=3600
# sürüm bilgisi ve üreticinin güvenlik yoklaması kapalı
version-string=anonymous
# id.server sorgusu sunucu adını vermesin (saldırı testi 2, D1)
server-id=disabled
security-poll-suffix=
# yönetim API'si: yalnızca sunucunun içinden
api=yes
api-key=$KEY
webserver=yes
webserver-address=127.0.0.1
webserver-port=8081
webserver-allow-from=127.0.0.1,::1
loglevel=4
C
chown root:pdns "$CONF"; chmod 0640 "$CONF"

log "servis"
systemctl enable --now pdns >/dev/null
systemctl restart pdns
for i in $(seq 1 20); do
  curl -fs -H "X-API-Key: $KEY" http://127.0.0.1:8081/api/v1/servers/localhost >/dev/null && break
  sleep 0.5
done
curl -fs -H "X-API-Key: $KEY" http://127.0.0.1:8081/api/v1/servers/localhost >/dev/null || { echo "PowerDNS API yanıt vermiyor" >&2; exit 1; }

log "güvenlik duvarı (53/tcp+udp)"
if systemctl is-active -q firewalld; then
  firewall-cmd -q --permanent --add-service=dns && firewall-cmd -q --reload
fi
log "tamam"
