---
title: Terminal and ready commands
section: Tools
order: 101
routes: terminal.index
summary: Account shell or root shell in the browser; ready commands for status, troubleshooting and recovery.
---
A command line in the browser. Two kinds of shell can be opened:

- **Account shell:** choose an **Account** at the top, **Connect**. It runs as that account's user, locked to its folder: other accounts and server files are invisible, system files can't be changed; memory, processes and time are limited.
- **Server (root) shell:** full rights over the whole server. Opening it asks for the code from your authenticator app; opening is written to the [audit log](audit).

What you type is not recorded. After 30 minutes without activity the session closes. **Disconnect** ends the session.

## Ready commands

The **Ready commands** list on the right groups frequently needed commands. Click a command and it is typed into the terminal; **you press Enter to run it** (so you can read and edit it first). Commands labelled **changes things** make changes on the server. In commands containing `{hesap}` the account selected at the top is filled in. If the terminal isn't connected, the command is copied to the clipboard.

| Category | Examples |
|---|---|
| Status | Overview (load, memory, disk), failed services, top CPU/memory users, listening ports, time sync, NoneCore status. |
| Web server and PHP | `nginx -t`, safely reloading nginx, nginx error log, the account's site and PHP errors, IPs sending the most requests, PHP-FPM status, restarting the panel's PHP-FPM. |
| Database | MariaDB status, running queries, largest databases, MariaDB log. |
| Disk | Largest accounts, log folder size, inode usage, shrinking the system journal, clearing the package cache. |
| Network and security | Firewall rules, last logins, failed SSH attempts, open HTTPS connections, SELinux denials. |
| Recovery | Does the server match the records / fix mismatches (`nonecore call system.reconcile`), unblocking an IP, restarting NoneCore, repairing an account's file labels (SELinux), pending security updates. |
| Account | Runs in the account shell: folder sizes, PHP errors, PHP files changed in the last hour, PHP version, WordPress status and cache flush (`wp`), Composer, Git status. |

## Common situations

- **Site shows a 500 error:** "Account's PHP errors".
- **Site shows a 403:** "Repair account file permissions", then "Account's site errors".
- **Panel actions don't respond:** "NoneCore status", then "Restart NoneCore" if needed.
- **Disk full:** "Largest accounts", "Log folder size", "Shrink the system journal".
