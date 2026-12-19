---
title: Auto-ban
section: Security
order: 82
routes: security.autoban
summary: Temporarily block listing IP addresses that keep trying wrong passwords.
---
IP addresses that try wrong passwords repeatedly are added to the block list for a while; during that time they can't reach the server in any way. If the same IP tries again, the duration doubles each time. Addresses on the allow list and the server itself are never blocked.

Logins watched: **SSH / SFTP**, **Panel login** (root and customer panel, including API key attempts), **Email** (IMAP, POP3, SMTP submission login), **Webmail** and **FTP**. Each has its own limits.

## Status

On/off, the number of IPs blocked automatically right now and the number of IPs being watched.

## Settings

| Setting | Meaning |
|---|---|
| Auto-ban on | When off, attempts aren't counted; existing bans are lifted when they expire. |
| Failed attempts | How many wrong attempts lead to a ban (e.g. 5). |
| Within (minutes) | The window in which attempts are counted (e.g. 5 attempts in 10 minutes). |
| Ban duration (minutes) | The length of the first ban. |
| Double the duration for repeat offenders | 1 hour → 2 hours → 4 hours… (bans within 30 days are counted). |
| Longest ban (hours) | Doubling never exceeds this. |

**Save**.

## Recent events

Each event shows the IP, country (if the country database is downloaded), which login, which ban number, failed attempts and the username tried. For events that didn't lead to a ban the reason is given: **local address**, **the server's own address**, **allow listed**, **Cloudflare address**.

- **Unblock:** removes the IP from the block list immediately.
- **to the allow list:** adds the IP to the [Allow list](guvenlik-duvari) (only for static addresses you trust).

> If you blocked yourself by mistake, sign in to the panel from another network (e.g. your phone's mobile data) and press **Unblock**. If you can't reach the panel at all, run `nonecore call fw.block.remove '{"net":"YOUR-IP"}'` as root from the server console (your provider's web console). This command is also ready in [Terminal](terminal) → **Recovery**.
