---
title: Scheduled tasks (cron)
section: Applications
order: 52
routes: u.cron
summary: Commands that run automatically at times you set.
---
Commands that run automatically at times you set (cron). Tasks run as your account's user within your package's resource limits. A task runs for at most 1 hour. Output is appended to `logs/cron.log` (**Open in file manager**).

## Adding a task

1. **Add task**.
2. **Name** (optional, e.g. "WordPress cron").
3. **How often:** Every minute, Every 5 minutes, Every 15 minutes, Every hour on the hour, Daily at 03:00, Mondays at 03:00, 1st of each month at 03:00, or **Custom (cron expression)**: minute, hour, day of month, month, day of week (e.g. `30 2 * * *` = every day at 02:30). Times are in server time.
4. **Command:** runs in your account's folder. Example: `php ~/public_html/wp-cron.php`.
5. **Save**.

## List

Each task shows its time, command and **Last run** (successful or exit code, duration). Buttons: **Run now**, **Stop / Enable**, **Edit**, **Delete** (old output in the log is not deleted).
