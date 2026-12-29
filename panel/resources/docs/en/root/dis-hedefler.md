---
title: Remote backup (Google Drive / OneDrive)
section: Backups
order: 71
routes: backup.remote
summary: Sending encrypted backups to Google Drive or OneDrive and restoring from there.
---
Encrypts backups before they leave the server and sends them to a Google Drive or OneDrive account. Only the changed part is sent each time; even if the server is lost completely, your backup stays in the cloud.

An [app registration](uygulama-kayitlari) must be done once first. If it isn't done, the page points you to the guide.

## Adding a destination

1. **Add destination** → choose the service: **Google Drive** (NonePanel only sees the "NonePanel" folder it creates) or **OneDrive** (only its own app folder).
2. **Connect**. A code is shown:
   1. Copy the code.
   2. **Open Google** / **Open Microsoft**; the sign-in page opens in a new tab.
   3. Sign in with the account the backups should go to, paste the code and allow access.
   4. Come back to this window; the connection completes by itself. The code is valid for a few minutes.

   Your password is never typed into the panel.
3. **Backup settings:** folder name, schedule, retention, scope. If you are moving to a new server, choose **I already have a backup in this folder; connect to it** and enter the old folder name and the encryption key you saved.
4. **Connect and create**.
5. **Save the encryption key** screen: backups are encrypted with this key; not even Google or Microsoft can see inside. If the server is lost completely, this key is the **only way** to open the backup; if it is lost the backup can't be opened. **Copy** or **Download as file**, save it in your password manager, tick "I saved the key somewhere safe" → **Finish**. This screen is never shown again.

## Encrypted or unencrypted?

When adding a destination, **How should backups be stored?** has two answers:

- **Encrypted (recommended):** backups are encrypted before they leave the server; nobody, including Google or Microsoft, can see inside. Only the changed part is sent each time. Opening them needs the encryption key: if the key is lost, the backup can't be opened.
- **Unencrypted:** each backup is sent as a full archive named `<folder>/<account>/<date-time>.tar.gz` (containing `meta/`, `db/` and `home/<account>/`). You can download and open it without NonePanel; there is no key to lose. On the other hand, anyone with access to the cloud account (including a stolen session or a shared folder) can read the files, databases, emails and the passwords in configuration files. You are asked to confirm the risk; protect the cloud account with two-step verification. Since every backup is a full archive, it takes more space than the encrypted option.

An unencrypted destination's card shows an **unencrypted** label and has no **Encryption key** button. Retention (daily, weekly, monthly) works the same for both. When restoring, an unencrypted archive is first downloaded to the server, then opened.

## Destination card

- **Schedule** (Every day at a time / Manual only), **Retention** (daily / weekly / monthly), **Scope** (All accounts, server settings), **Last backup**, total size in the cloud.
- **Back up now.**
- **Backups and restore:** the backups in the cloud with date, contents and size. **Restore**: Everything / Files only (folder) / Single database. The rules are the same as for local backups.
- **Settings:** schedule, retention, scope.
- **Encryption key:** your panel password or a verification code is asked to show the key again.
- **Show log.**
- **Remove:** the connection and the access data on the server are deleted; no new backups are sent. Backups in the cloud are not deleted; you can delete them there by hand or reconnect with the encryption key.

Destinations connected by customers themselves appear with a "customer: username" label. The customer needs the **Own Drive / OneDrive backup** feature in their package.
