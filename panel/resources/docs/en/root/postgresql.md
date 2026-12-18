---
title: PostgreSQL
section: Databases
order: 62
routes: pg.index
summary: PostgreSQL databases and users for accounts, privileges, connection details.
---
PostgreSQL is an optional component. If it isn't installed a notice appears: install PostgreSQL from [Components](servisler). NoneCore configures it securely: `127.0.0.1` only, SCRAM passwords. For customers to use it, the **PostgreSQL databases** feature must be on in the package; the database limit is shared with MySQL.

The server is open only to sites and applications on this server; each account sees only its own databases. Databases are included in [backups](yedekleme).

Choose the **Account** at the top.

## Creating a database

1. **New database**.
2. **Name:** lowercase letters, digits and `_` (max 32 characters). The account prefix is added automatically.
3. **Also create a full-privilege user with the same name** (recommended). The password is generated automatically and shown **once**.
4. **Create**.

## Users

**New user**: **Name**, **Password** (**Generate a new password**), optional **Database to give full privileges on**.

- **Change password:** a forgotten password can't be shown; set a new one.
- **Delete:** open connections with this user are closed; sites using it can't connect.
- **Login disabled** label: the user's login is disabled (e.g. the account is suspended).

## Privileges

The database's **Privileges** button, for each user: **Full access**, **Read-only** or **No access**.

- Users with full privileges create tables with shared ownership: another full-privilege user on the same database can change them too.
- A read-only user only reads (including tables created later).
- Trusted extensions (`pgcrypto`, `uuid-ossp`, `hstore`, `citext`…) can be enabled by a full-privilege user with `CREATE EXTENSION`.

## Connection details

The **Connection details** box on the page: **Server** `127.0.0.1`, **Port** `5432` and an example connection URL.

- Remote (outside the server) connections are closed; use an SSH tunnel if needed.
- For PHP sites to connect, install the `pgsql` extension from [PHP → Extensions](php).

## Deleting

**Delete**: a dump is taken first and kept in [Quarantine](karantina). Users are not deleted; only their privileges on this database are removed. Type the full name to confirm.
