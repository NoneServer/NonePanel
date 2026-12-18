---
title: Scheduled tasks (root cron)
section: Server
order: 94
routes: server.cron
summary: Commands that run as root on the server at set times.
---
Commands that run **as root** on the server at set times (cron). For backup, cleanup or maintenance scripts. The command runs as root; add only commands you trust.

Customers' own tasks are separate: they live in the customer panel and run as the account user inside the cage.

## Adding a task

1. **Add task**.
2. **When?**
   - **Every few minutes** → every how many minutes.
   - **Every hour** → which minute of the hour.
   - **Every day** → time.
   - **Every week** → day and time.
   - **Every month** → day of the month (1–28 so it runs every month) and time.
   - **Custom cron expression** → `minute hour day month weekday` (e.g. `30 2 * * 1-5` = weekdays at 02:30). `@reboot` runs every time the server boots.
3. **Command:** must be a single line and can't contain `%`; if needed put the command in a script file (e.g. `/usr/local/bin/backup.sh`).
4. **Label** (optional, e.g. "Night backup"), verification code → **Add**.

## List

Each task shows its time (in readable form, e.g. "Weekdays at 02:30"), command and label. **Stop / Enable** turns a task off and on without deleting it; **Delete** removes it.

**System tasks:** tasks installed by packages (`/etc/cron.d`); read-only, shown for information.
