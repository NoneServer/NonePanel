---
title: Power, time and hostname
section: Server
order: 93
routes: server.power, server.time, server.hostname
summary: Restarting or shutting down the server (scheduled), time zone and NTP, hostname.
---
## Power management

Restart or shut down the server, now or at a later time. The page shows the last boot time and uptime.

- **Reboot…:** after a kernel update or for troubleshooting. Sites are unreachable for 1–2 minutes.
- **Shut down…:** the server turns off completely. **It can't be turned back on from the panel;** you must start it from the virtualisation or data centre panel.

In the dialog:

- **When?** **Now**, **In minutes** (e.g. 5 min, 1 h) or **At a specific time** (server time; at least 1 minute, at most 31 days ahead).
- **Announcement:** shown to users on SSH (e.g. "Maintenance: kernel update"). Only letters, digits, spaces and `. , : ! ? ( ) -`.
- Two-factor code.

If a system update is running a warning appears; waiting for it to finish is recommended.

A scheduled action is shown on the page and in the top bar; **Cancel** calls it off. For an immediate action a countdown is shown. After a restart the server usually returns in 1–2 minutes; then refresh the page.

## Time and time zone

The server time; it must be correct for logs, scheduled tasks, SSL and 2FA codes.

- **Synchronization:** **in sync** / **not in sync**, **Offset** (seconds), **Stratum**.
- **Time zone:** choose → **Save**. The panel shows times in this zone too.
- **NTP servers:** **Default pool** (AlmaLinux's NTP pool) or **Custom servers** (one per line, at most 8; e.g. `time.cloudflare.com`, `pool.ntp.org`).
- **Sync now:** synchronises the time immediately.
- **Time sources:** servers used and their state (**in use**, **unreachable**).

> If your verification code isn't accepted, check your phone's time first, then the server's.

## Hostname

The server's full name. Used when sending email and in server certificates.

1. **New name:** a full name with at least three parts (e.g. `server1.example.com`). Don't use the domain itself (`example.com`).
2. **Change…** and confirm.

**DNS check** shows whether the name resolves to the server's IP. There must be a DNS A record pointing this name to the server's IP; for email, the IP's [reverse DNS (PTR)](ters-dns) record should point to this name too. Because the panel certificate also works with the IP address, changing the name doesn't affect access to the panel.
