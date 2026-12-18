---
title: Consistency check
section: Server
order: 96
routes: server.reconcile
summary: Comparing account records with the server and repairing what was broken outside the panel.
---
Account records are compared with the server: files deleted outside the panel, broken permissions, stopped services, removed rules. It also runs automatically every 10 minutes; if there are problems a warning appears on the [Overview](genel-bakis).

## Results

Problems are grouped as **Server-wide** and per account. Each problem's severity: **critical**, **warning**, **info**. The **Last check** time is shown. With no problems: "Everything matches the records".

Example problems: an account's PHP-FPM service stopped, a site's folder missing, a vhost file deleted, the disk quota removed, a firewall rule missing, a broken SELinux label, a certificate file missing.

## Repairing

- **Repair:** fixes one problem.
- **Repair all:** fixes all repairable problems.
- **Check again:** runs the check now.

**Repair** regenerates the file or setting from the account record and restarts services if needed. Manual changes in that file are lost. Problems marked **needs manual review** are left alone; inspect them on the server yourself.

If a leftover file has to be removed, the repair doesn't delete it but moves it to [Quarantine](karantina).
