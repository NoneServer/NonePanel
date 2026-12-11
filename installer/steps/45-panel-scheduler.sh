#!/usr/bin/env bash
# Panelin zamanlanmış işleri (Laravel schedule:run) için systemd zamanlayıcısı: süresi dolan hesaplar,
# bildirim taraması vb. Panel kullanıcısıyla (nonepanel) çalışır; root yetkisi gereken her iş NoneCore'a gider.
set -euo pipefail
log() { printf '[scheduler] %s\n' "$*"; }
[[ $EUID -eq 0 ]] || { echo "root olarak çalıştırın" >&2; exit 1; }
PHP=$(command -v php84)
cat > /etc/systemd/system/nonepanel-scheduler.service <<U
[Unit]
Description=NonePanel zamanlanmış işleri
After=network.target mariadb.service nonecore.service

[Service]
Type=oneshot
User=nonepanel
Group=nonepanel
WorkingDirectory=/opt/nonepanel/panel
ExecStart=${PHP} artisan schedule:run --no-interaction
NoNewPrivileges=yes
PrivateTmp=yes
ProtectSystem=full
ProtectHome=yes
U
cat > /etc/systemd/system/nonepanel-scheduler.timer <<'U'
[Unit]
Description=NonePanel zamanlanmış işleri (her dakika)

[Timer]
OnCalendar=*-*-* *:*:00
AccuracySec=5s
Persistent=true

[Install]
WantedBy=timers.target
U
systemctl daemon-reload
systemctl enable --now nonepanel-scheduler.timer >/dev/null
log "tamam: $(systemctl is-active nonepanel-scheduler.timer)"
