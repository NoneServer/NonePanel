---
title: MySQL server (processes, remote access, settings, phpMyAdmin)
section: Databases
order: 61
routes: mysql.processes, mysql.remote, mysql.settings, mysql.phpmyadmin
summary: Running queries, permission to connect from outside, performance profiles and phpMyAdmin.
---
## Process list

Clients connected to MariaDB and running queries. If a long-running query slows a site down you can stop it here.

- At the top: **Total connections**, **Running**, **Idle**, **Queries over 10 s**.
- **Follow live** refreshes the list every 3 seconds.
- Search by **User, database or query**. **Show idle** and **Show system connections** options.
- **Stop query:** the running query stops, the connection stays open; unfinished writes are rolled back.
- **Close connection:** the connection is closed; the site may not finish its current request.

## Remote access

Allows a database user to connect from another computer (a desktop SQL tool, another server). Access is opened only for the IP or network you enter; the firewall blocks everyone else. Sites connect from inside the server, so this is usually not needed.

Customers can also allow specific IPs (at most /16) themselves under **Databases → Remote access** in their panel; the number is limited by the package feature **Remote database access (IP)** (0 turns it off). Rules added by customers also appear in this list. Only you can grant **Anywhere** access.

State at the top:

- **MariaDB is reachable only from inside the server:** no permissions. When you add the first one, MariaDB starts accepting outside connections (a short restart happens).
- **MariaDB accepts outside connections (3306):** only the listed addresses are allowed. When you remove the last permission, MariaDB is reachable only from inside again.

**Add permission**:

1. Choose the **Account** and **Database user**.
2. **Where can it connect from?**
   - **Specific IP or network:** a single IPv4 address or network (widest /8). Enter the public IP of the computer that will connect; home connections' addresses can change over time. The number of IPs per account comes from the package.
   - **Anywhere:** port 3306 is opened to the whole internet; bots start trying the password within minutes. Only if really necessary, preferably with a separate low-privilege user. You must confirm the risk. At most 120 new connections per minute per IP are accepted.
3. **Give the user a new, strong password** (recommended; sites using the old password must be updated).
4. **Duration:** when it expires the permission is removed and open connections are closed.
5. **Note** (e.g. "office computer"), verification code, **Allow**.

The user connects from that address with the same password and privileges. If the list says "missing on server", remove the permission and add it again. If remote access is off in the account's package, turn it on in [Features](ozellikler).

## Settings and performance profiles

MariaDB's memory and connection settings. Profiles are calculated from the server's RAM:

| Profile | When |
|---|---|
| Light | A few small sites; most RAM is left to PHP. |
| Balanced | Most servers: WordPress and mid-size e-commerce sites. |
| Heavy database | Large databases, many queries; disk flush once a second. |
| Custom | Set the values yourself. Settings left empty use MariaDB's default. |

Indicators: uptime, connections (now / max), **Buffer hit rate** (below 99% a larger buffer pool may help), **Temporary tables on disk** (if high, raise the temporary table limits), slow queries. Each setting shows the value currently running.

**Save and restart**: the database is unavailable for a few seconds; sites may show errors meanwhile. If it doesn't start with the new settings, the old ones are restored.

## phpMyAdmin

For managing databases in the browser.

- **Open on an account's row:** creates a temporary 2-hour database user for that account and signs in to phpMyAdmin without a password; it only sees that account's databases.
- **Sign in with username and password:** with a database user's own credentials.
- **Open as administrator (All databases):** every database and user on the server. A temporary 1-hour user; asks for a two-factor code. The approval is valid for 2 minutes and one sign-in. This session can change every customer's databases; use it carefully.

phpMyAdmin only opens from the panel address and while signed in to the panel; it is not published on the sites' addresses. The MariaDB root password is never used. The number of open sessions is shown on the page.
