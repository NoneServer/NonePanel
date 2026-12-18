---
title: My Drive / OneDrive backup
section: Backups
order: 61
routes: u.backups.remote
summary: Backing up your account encrypted to your own Google Drive or OneDrive and restoring from there.
---
Sends your account's files and databases to your own Google Drive or OneDrive, encrypted before they leave the server. Only the changed part is sent each time; the backup sits in your own cloud space.

If it says "Your hosting provider hasn't enabled Google Drive / OneDrive yet", your provider needs to do a one-time setup.

## Connecting

1. **Add destination** → **Google Drive** or **OneDrive**. NonePanel only sees the folder it creates.
2. **Connect**: a code is shown. Copy it → **Open Google** / **Open Microsoft** → sign in with the account the backups should go to, paste the code, allow → come back to this window. Your password is never typed into the panel.
3. **Backup settings:** folder name, schedule, retention. If you moved from another server, choose **I already have a backup in this folder; connect to it** and enter the old encryption key.
4. **Connect and create**.
5. **Save the encryption key:** backups are encrypted with this key; not even Google or Microsoft can see inside. It is the **only way** to open the backup on another server. **Copy** or **Download as file**, keep it somewhere safe → tick the box → **Finish**. This screen is never shown again.

## Using it

The destination card shows the schedule, retention, last backup and size in the cloud.

- **Back up now.**
- **Backups and restore:** the backups in the cloud. **Restore**: Everything / Files only (folder) / Single database.
- **Settings**, **Encryption key** (your panel password or verification code is asked to show it again), **Show log**.
- **Remove:** the connection is deleted and no new backups are sent. Backups in the cloud are not deleted.
