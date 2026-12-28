---
title: FTP
section: Server
order: 91
routes: services.ftp
summary: FTP server setting (FTPS) and FTP users for accounts.
---
An FTP account is locked to one folder and only sees that folder. Files are written as the account's own files and count toward its disk quota. Use SFTP when possible; FTP is only for old programs.

If the FTP server isn't installed, install **FTP server** from [Components](servisler).

## Connection type (server setting)

- **FTPS only (recommended):** the password and files always travel encrypted.
- **FTP + FTPS:** for old programs that don't support encryption. With plain FTP the password and files cross the network unencrypted; someone on the same network can see them.

The page shows the connection details: **Server**, **Port** (21), **Encryption**, **Passive ports**. In FileZilla: Encryption "Require explicit FTP over TLS", transfer mode "Passive". The server shown is the account's **domain** (it must point to this server). If the domain has an SSL certificate (SSL page), the FTP connection uses that certificate too and there's no prompt. Without one you're asked to accept the certificate the first time ("Always trust this certificate"); to avoid the prompt, connect with the server name shown on the page.

## FTP accounts

1. **Select an account**. The account's FTP accounts and limit (e.g. 1 / 2) are shown. The limit comes from the package ([Features](ozellikler)).
2. **Add FTP account**:
   - **Username** (joined with the account name).
   - **Folder (relative to home):** empty means the whole home folder. The folder must exist.
   - **Password:** at least 10 characters; **Generate a new password**. Not stored in the panel, shown once.
3. **Save**. The **FTP details** dialog shows the user and password once.

Row buttons: **Folder** (change), **New password**, **Delete** (this FTP account can't connect any more; files in the folder are not deleted).

Customers can create their own FTP accounts too if the **FTP access** feature is on.
