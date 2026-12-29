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

## Encrypted or unencrypted?

When adding a destination, **How should backups be stored?** has two answers:

- **Encrypted (recommended):** backups are encrypted before they leave the server; nobody, including Google or Microsoft, can see inside. Only the changed part is sent each time. Opening them needs the encryption key: if the key is lost, the backup can't be opened.
- **Unencrypted:** each backup is sent as a full archive named `<folder>/<account>/<date-time>.tar.gz` (containing `meta/`, `db/` and `home/<account>/`). You can download and open it without NonePanel; there is no key to lose. On the other hand, anyone with access to the cloud account (including a stolen session or a shared folder) can read the files, databases, emails and the passwords in configuration files. You are asked to confirm the risk; protect the cloud account with two-step verification. Since every backup is a full archive, it takes more space than the encrypted option.

An unencrypted destination's card shows an **unencrypted** label and has no **Encryption key** button. Retention (daily, weekly, monthly) works the same for both. When restoring, an unencrypted archive is first downloaded to the server, then opened.

## Using it

The destination card shows the schedule, retention, last backup and size in the cloud.

- **Back up now.**
- **Backups and restore:** the backups in the cloud. **Restore**: Everything / Files only (folder) / Single database.
- **Settings**, **Encryption key** (your panel password or verification code is asked to show it again), **Show log**.
- **Remove:** the connection is deleted and no new backups are sent. Backups in the cloud are not deleted.
