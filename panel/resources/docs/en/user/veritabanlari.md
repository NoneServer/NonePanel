---
title: MySQL databases and phpMyAdmin
section: Databases
order: 30
routes: u.databases, u.pma
summary: Creating MariaDB databases and users, granting access, passwords, deleting and phpMyAdmin.
---
Your MariaDB (MySQL-compatible) databases and users. Names start with your account's prefix (e.g. `account_wordpress`). When connecting from your site the server name is **localhost**. The top shows how many databases you use and your limit.

## Creating a database

1. **Create database**.
2. **Name:** lowercase letters, digits and `_` (max 32 characters).
3. **Also create a user with the same name and grant full access** — recommended for single apps like WordPress.
4. **Save**. The **Connection details** (server, database, user, password) are shown **once**; copy them.

## Users and access

- **Add user:** **Username**; a strong password is generated and shown once.
- **Grant user access** (on the database row): choose the user and access level:
  - **Full access (for sites)**
  - **Read-only (reporting)**
  - **Revoke access:** the user can no longer connect to this database.
- **New password:** shown once. Update the config file of the site using this user (e.g. `wp-config.php`).
- **Delete user:** sites connecting with this user stop working.

## Import and export

- **Export:** the whole database is saved to the `backups` folder as `.sql.gz` (e.g. `backups/account_wp-20261220-101500.sql.gz`). Download it from the [File manager](dosya-yoneticisi); the file counts toward your disk quota.
- **Import:** loads a `.sql` or `.sql.gz` dump into the database. Upload the file to your account first with the File manager or SFTP (e.g. into `backups`); the dialog lists files in `backups` and `public_html`. Tables with the same names are replaced by the dump's; export first if you're not sure.
- The import runs as your database user with full rights on that database; the dump can't touch other databases. You need to grant a user access to the database first.

## Deleting a database

**Delete**: a backup is taken first and kept on the server. Type the database name to confirm.

## phpMyAdmin

The **phpMyAdmin** button manages your databases in the browser. It opens with one click, without a password and with only your own databases. If phpMyAdmin is off in your package, the button isn't shown.

## Remote access

To connect to your database from outside the server (e.g. HeidiSQL or DBeaver on your computer, or an app on another server), allow the source IP address in the **Remote access** section.

- **Add rule:** choose the database user, the IP address or network (at most /16, IPv4 only), the duration (1 hour, 1 day, 7 days, 30 days or no limit) and an optional note.
- **Allow this computer's IP:** fills in the address you're connected to the panel from.
- To connect, use the IP shown in the section as the server address, `3306` as the port, and the database user's name and password.
- Your package sets how many rules you can have (the counter is shown in the section). Opening to everyone (anywhere) isn't possible; your provider can do it if needed.
- Expired rules are removed automatically. **Remove** takes a rule away at once and closes open connections from that address.
- Your home internet IP may change; if you can't connect, update the rule with your new IP.


## Detailed privileges

**Grant user** or clicking a user badge under a database opens the privileges window. The presets are **Full access**, **Read only**, **Custom** and **Remove access**; below them every privilege (Data, Structure, Advanced) is listed with a description. Tick boxes to choose privileges one by one; if your selection doesn't match a preset it becomes **Custom**. Privileges apply to that database only; the user can never reach other databases, server settings or the right to grant privileges to others (GRANT).
