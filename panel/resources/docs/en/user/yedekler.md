---
title: Backups and restore
section: Backups
order: 60
routes: u.backups
summary: Restoring or downloading your files and databases from the server's backups.
---
Your account's files and databases are kept together in the server's backups. If something goes wrong you can bring back the whole site, just one folder or a single database.

The **Server backup** box at the top shows when the server's own backup runs (e.g. "Every day 03:00") and retention (number of daily, weekly, monthly copies). Only your hosting provider can turn this backup on or off; there is no setting for you.

- If it says "Not taken on this server" or "Your account is not included in server backups", contact your hosting provider. Meanwhile you can take [your own Drive / OneDrive backup](bulut-yedek).
- If it says "Your package doesn't include self-service restore", you can see and download backups, but contact your provider to restore.

## Backup list

Each backup shows its date, type (**Daily**, **Weekly**, **Monthly**, **Manual**), state, file size and databases. **Download** downloads the archive to your computer.

## Restoring

1. Press **Restore** on a backup.
2. What to restore:
   - **Everything:** all files and all databases.
   - **Files only:** all or a single **Folder** (e.g. `public_html/wp-content`).
   - **Single database.**
3. Tick "I understand the current content will be overwritten" and start.

Files from the backup **overwrite** the current ones; new files not in the backup are not deleted. The current state of a database being restored is set aside first. The job runs in the background; you are told when it is done, and if it fails use **Show log**.
