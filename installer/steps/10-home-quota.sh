#!/usr/bin/env bash
# NonePanel installer adımı: /home için XFS kullanıcı + proje kotasını açar.
# İdempotent: zaten açıksa hiçbir şey yapmaz. Hata olursa fstab'ı geri yükler.
set -euo pipefail

MNT=/home
log()  { printf '[home-quota] %s\n' "$*"; }
die()  { printf '[home-quota] HATA: %s\n' "$*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "root yetkisi gerekli"
findmnt -n "$MNT" >/dev/null || die "$MNT ayrı bir bölüm değil"
[ "$(findmnt -no FSTYPE "$MNT")" = "xfs" ] || die "$MNT XFS değil"

opts=$(findmnt -no OPTIONS "$MNT")
if [[ ",$opts," == *,usrquota,* && ",$opts," == *,prjquota,* ]]; then
  log "kota zaten açık, atlanıyor"; exit 0
fi

grep -Eq "^[^#][^[:space:]]*[[:space:]]+${MNT}[[:space:]]" /etc/fstab || die "fstab'da $MNT satırı yok"

backup="/etc/fstab.bak-nonepanel-$(date +%Y%m%d%H%M%S)"
cp -a /etc/fstab "$backup"
log "fstab yedeği: $backup"

restore() {
  log "geri alınıyor..."
  cp -a "$backup" /etc/fstab; systemctl daemon-reload
  findmnt -n "$MNT" >/dev/null || mount "$MNT" || true
}
trap 'restore' ERR

awk -v m="$MNT" '
  $1 !~ /^#/ && $2 == m {
    n = split($4, a, ","); s = $4
    has_u = has_p = 0
    for (i = 1; i <= n; i++) { if (a[i] ~ /^(uquota|usrquota)$/) has_u = 1; if (a[i] ~ /^(pquota|prjquota)$/) has_p = 1 }
    if (!has_u) s = s ",uquota"; if (!has_p) s = s ",pquota"
    $4 = s
  } { print }' OFS='\t' /etc/fstab > /etc/fstab.nonepanel.new
mv /etc/fstab.nonepanel.new /etc/fstab
restorecon /etc/fstab 2>/dev/null || true
systemctl daemon-reload
log "fstab güncellendi: $(grep -E "[[:space:]]${MNT}[[:space:]]" /etc/fstab)"

if fuser -sm "$MNT" 2>/dev/null; then
  trap - ERR
  log "UYARI: $MNT kullanımda, yeniden bağlanamadı. Kota bir sonraki açılışta aktif olacak (reboot gerekli)."
  exit 2
fi

umount "$MNT"
mount "$MNT"

state=$(xfs_quota -x -c state "$MNT")
grep -A2 "^User quota state"    <<<"$state" | grep -q "Enforcement: ON" || false
grep -A2 "^Project quota state" <<<"$state" | grep -q "Enforcement: ON" || false
trap - ERR
log "kullanıcı + proje kotası aktif ✔"
