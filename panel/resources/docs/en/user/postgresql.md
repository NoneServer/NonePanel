---
title: PostgreSQL
section: Databases
order: 31
routes: u.pg
summary: PostgreSQL databases and users, access levels and connection details.
---
Your PostgreSQL databases and users. The database is only open to sites and applications on this server and is included in backups. The database limit is shared with MySQL. If it says "PostgreSQL is not installed on this server", contact your hosting provider.

## Creating a database

1. **New database**, **Name** (lowercase letters, digits, `_`; the account prefix is added).
2. **Also create a full-privilege user with the same name** (recommended).
3. **Create**. The password is shown **once**; copy it.

## Users and access

- **New user:** name, password (**Generate a new password**), optional database to give full privileges on.
- The database's **Privileges** button: for each user **Full access**, **Read-only** or **No access**.
- **Change password:** a forgotten password can't be shown; set a new one.
- **Delete:** the user's open connections are closed.

Full-privilege users create tables with shared ownership. A read-only user only reads. Extensions such as `pgcrypto`, `uuid-ossp`, `hstore`, `citext` can be enabled by a full-privilege user with `CREATE EXTENSION`.

## Connection details

**Server** `127.0.0.1`, **Port** `5432`. Remote connections are closed; use an SSH tunnel if needed. For PHP sites the `pgsql` extension must be installed on the server; if it isn't, contact your provider.

## Deleting

**Delete**: a dump is taken first and kept on the server. Type the full name to confirm.
