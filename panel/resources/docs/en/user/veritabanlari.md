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

## Deleting a database

**Delete**: a backup is taken first and kept on the server. Type the database name to confirm.

## phpMyAdmin

The **phpMyAdmin** button manages your databases in the browser. It opens with one click, without a password and with only your own databases. If phpMyAdmin is off in your package, the button isn't shown.

If you need to connect from your own computer, your hosting provider can allow your IP address.
