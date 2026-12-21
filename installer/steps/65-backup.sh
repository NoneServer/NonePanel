#!/usr/bin/env bash
# Adım 65 — yedekleme araçları (karar #86).
# tar/sqlite3 sunucu içi yedek için; restic (şifreli, artımlı) ve rclone (Drive, OneDrive, SMB, S3…)
# dış yedek hedefleri için. Yedek dizini (/backup) ilk yedekte NoneCore tarafından 0700 açılır.
set -euo pipefail

dnf -y -q install tar sqlite restic rclone >/dev/null
install -d -m 0711 /var/lib/nonepanel
echo "yedekleme araçları: restic $(restic version 2>/dev/null | awk '{print $2}'), rclone $(rclone version 2>/dev/null | awk 'NR==1{print $2}')"
