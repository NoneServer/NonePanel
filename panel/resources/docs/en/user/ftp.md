---
title: FTP accounts
section: Files
order: 41
routes: u.ftp
summary: Creating FTP users locked to a single folder.
---
An FTP account is locked to one folder and only sees that folder (e.g. to give a designer access to `public_html/theme` only). Files are written as your account's files and count toward your disk quota. For yourself use **SFTP** (details on the [Overview](baslangic)); FTP is only for old programs that don't support SFTP.

If it says "FTP is not available right now" or "The FTP server is not installed", contact your hosting provider.

## Connection details

**Server**, **Port** (21), **Encryption** and **Passive ports** are shown on the page. In FileZilla: Encryption "Require explicit FTP over TLS", transfer mode "Passive". The server shown is the account's **domain** (it must point to this server). If the domain has an SSL certificate (SSL page), the FTP connection uses that certificate too and there's no prompt. Without one you're asked to accept the certificate the first time ("Always trust this certificate"); to avoid the prompt, connect with the server name shown on the page.

## Adding an FTP account

1. **Add FTP account**.
2. **Username** (joined with your account name).
3. **Folder (relative to home):** empty means your whole home folder. The folder must exist.
4. **Password:** at least 10 characters (**Generate a new password**). Not stored in the panel.
5. **Save**. The details are shown once.

Row buttons: **Folder**, **New password**, **Delete** (this account can no longer connect; files are not deleted). How many FTP accounts you can create depends on your package.
