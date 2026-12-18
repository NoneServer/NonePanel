---
title: MySQL databases and users
section: Databases
order: 60
routes: mysql.databases, mysql.users
summary: Creating MariaDB databases and users for accounts, granting privileges, changing passwords and deleting.
---
The server's MySQL-compatible database is MariaDB. The page has two tabs: **Databases** and **Database users**. Filter with **Account** at the top and **Search by name**.

Rules:

- Every database and user name starts with the account's username (e.g. `alpha_wordpress`).
- Users can only connect to their own account's databases.
- Users can only connect from this server (localhost). To connect from outside: [Remote access](mysql-sunucu).
- The account's database limit (MySQL + PostgreSQL combined) is set in [Features](ozellikler).

## Creating a database

1. **New database**, choose the **Account**.
2. **Database name:** lowercase letters, digits and `_` (max 32 characters). The account prefix is added automatically.
3. **Create a user with the same name and grant full access:** recommended for single apps like WordPress.
4. **Create**. The **Connection details** (server, database, user, password) are shown **only once**; save them.

In the application's settings use `localhost` as the server (host).

## List

Each database shows its table count, size and the users who can connect (with their privileges). **orphaned**: the name doesn't match any account (e.g. created by hand).

- Click a user's privilege to change it.
- **Link user:** grant an existing user access to this database.
- **Delete:** a full backup is taken first and kept in [Quarantine](karantina); if the backup fails nothing is deleted. Type the database name exactly to confirm. The button shows "Backing up…".

## Users

**New user**: **Account** and **Username** (lowercase letters, digits, underscore). A strong password is generated and shown once.

On a user's row:

- **Grant / Change privilege:** choose database and privilege:
  - **Full access:** for applications (WordPress, Laravel, e-commerce). GRANT (passing privileges to other users) is never given.
  - **Read-only:** for reporting, backups or pulling data; can't change anything.
  - **Custom:** only the privileges you tick.
  - **Revoke access:** the user can no longer connect to this database; the user and data are not deleted.
- **Generate new password:** shown once. Update the config file of sites using this user (e.g. `wp-config.php`).
- **Delete:** the user is deleted; databases and data remain. Sites connecting with this user stop working.

To manage a database in the browser: [phpMyAdmin](mysql-sunucu).
