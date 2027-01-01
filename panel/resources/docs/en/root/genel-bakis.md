---
title: Overview (home page)
section: Getting started
order: 11
routes: dashboard
summary: Health score and attention list, drag-and-drop cards, services, server (network and updates), watchdog, security, backup, disks and recent actions.
---
The Overview opens when you sign in. It shows the current state of the server on one screen and refreshes itself every few seconds (**live · 5 s**).

## Arranging the cards

Every section on the page is a card, and the layout is yours: your choices are saved to your account and don't affect other admins.

- **Move:** grab the dotted handle left of a card's title and drag it onto another card. Without a mouse, use **Move earlier / Move later** in the card's **⋯** menu.
- **Collapse:** the arrow in the title hides the card's content and keeps only the title; click again to expand.
- **Hide:** **⋯ → Hide card** removes the card from the page. Hidden cards are listed under the **Cards** button at the top right; bring them back with **Show**.
- **Restore default layout** (in the Cards menu) resets the order, hidden and collapsed cards.

## Server health and what needs attention

On the left is a **health score** from 0 to 100 (**Excellent**, **Good**, **Attention**, **Critical**). It drops for each item left in the list on the right: a critical item costs 20 points, a warning 8, an info item 2.

The list gathers everything you need to look at in one place, most important first, each with its own button:

- **Service is not running:** a service that should start at boot has stopped. **Start** or **Logs**. If the watchdog gave up, it says so.
- **PHP x is not on the server, but n accounts use it:** sites on that version cannot run PHP; reinstall it or move the accounts ([PHP](php)).
- **Disk filling up:** a disk is above 85% (critical: 95%).
- **n items on the server don't match the records:** files, permissions or services changed outside the panel ([Consistency check](tutarlilik)).
- **The hostname doesn't point to this server in DNS:** the hostname doesn't resolve to this server's IP on the internet; the panel won't open with the hostname, no SSL can be issued for it, and mail may land in spam. The check uses public DNS servers (1.1.1.1, 8.8.8.8); the server's own `/etc/hosts` is ignored. If the zone is on this server, **Add the record** adds the A record in one click; otherwise it says where to create it and with which IP. **Check again** refreshes the result right away.
- **The last backup failed, had warnings or is older than 2 days** ([Backup](yedekleme)).
- **Security updates pending:** **Install security updates** opens the confirmation.
- **Email sending is not set up:** no SMTP server has been entered; notification, welcome and order emails can't be sent ([Notifications](bildirimler)).
- **Reboot required**, **new NonePanel version**, **mail queue building up** (20 or more), **CPU / memory above 90%**.

Use an item's clock icon to hide it for **24 hours** or **7 days** (snooze). It comes back on its own when the time is up and doesn't count toward the score meanwhile. Snoozing only changes your view; notifications are still sent.

## Running jobs

While a background job runs (system update, malware scan, component or PHP install, backup, restore…), a card with a progress bar appears under the health card; it goes away by itself when the job ends. **Details** opens the related page.

The counts of accounts, domains, mailboxes, databases, processes and the mail queue are at the top right of the health card; click a number to open its page.

## Resources and pulse

- **CPU, memory, disk:** usage percentages. The disk row shows whether quotas are on.
- **Load average (1 · 5 · 15 min):** judged against the number of cores and shown as **Good** or **Busy**. If load stays above the core count, the server can't keep up.

## Server

Server information, network and updates are in one card:

- **Server information:** hostname, main IP, shared IP, nameservers, **your IP**, your last login (from the same IP or not), distribution, kernel, platform (physical server / virtual machine), CPU, uptime and time zone. The server's clock is shown in the title. If a field says "Not set", complete it on its settings page.
- **Network:** interface, speed and IP; current **in / out** traffic (Mbit/s); **listening ports** (hover to see "reachable only from inside the server" or "reachable from outside (if the firewall allows)"; local ones are tagged **local**); the **Firewall** row shows whether the firewall is on and how many allow rules it has ([Firewall](guvenlik-duvari)), and the total traffic since boot is at the bottom.
- **Updates:** pending package count, how many are security updates, a **reboot** tag if there is a kernel update, and the first few packages. **Check now** looks for pending packages. **Security only** installs only security updates (recommended, do it regularly); **Update all** updates every package. Both ask for confirmation and a two-factor code and run in the background; you are notified when done. Package list and history: [System updates](guncellemeler).

## Services

The card spans the full page width and shows services in four tabs: **System**, **Web and PHP**, **Database**, **Email**. Each tab shows how many services it has, and a tab with a failing service is marked. The tab you choose is remembered. The title shows how many services are running and how many are stopped. Each service's state: **running**, **starting**, **stopping**, **error**, **stopped**.

- **Restart / Stop / Start** ask for confirmation; the dialog says what stopping that service affects (e.g. "sites will not respond for a moment").
- When the web server (nginx), PHP-FPM or NoneCore is restarted, the action runs in the background; a status strip appears under the service and the result is reported once the service is back up.
- Services marked **Locked** (the ones the panel itself runs on) cannot be stopped, only restarted.
- Detailed service management: [Services and components](servisler).

## Server is live

The card shows the server's state live. A server icon sits in the middle (hover for the server name) and each installed service orbits it as a dot: web and PHP on the inner ring, database, DNS, FTP and email in the middle, system services outside.

- **Dot color:** green running, red (blinking) stopped, gray deliberately disabled. **Dot size** shows the memory the service uses.
- **Rotation speed** grows with CPU load; the center ring turns yellow above 60% and red above 85%.
- **Small moving dots** are network traffic (incoming and outgoing in different colors); more traffic, more dots.
- **The wave from the center** appears each time NoneCore answers, every 5 seconds. Without an answer the motion stops, everything turns gray and the title becomes **Server not responding**.
- Hover a dot to see the service's name, memory and how long it has been running. Uptime, CPU and network values are below.

## Watchdog

The watchdog is a small guard inside NoneCore. Every minute it checks the services that should start at boot; if it sees one that stopped unexpectedly (crashed) in two checks in a row, it restarts it and confirms it came back.

- It leaves services you stopped on purpose alone; it only handles those that stopped with an error.
- It tries a service at most **3 times** in an hour. If it still won't start, it gives up, alerts you (**Watchdog could not bring a service back**, also by email by default) and doesn't try again until the service is fixed by hand and running.
- Each successful recovery creates a **Watchdog restarted a crashed service** notification (in the panel only by default).
- It waits while a job such as an update or component install is running.
- The card shows how many services are watched, recoveries in the last 24 hours, given-up services and recent events. **Pause / Turn on watchdog** switches it off and on (for example during maintenance).

## Security

Failed SSH logins in the last 24 hours, temporarily (auto) and permanently blocked IPs, whether the firewall is on, your own two-factor status and pending security updates. Details in [Firewall](guvenlik-duvari), [Auto-ban](otomatik-engelleme) and [SSH](ssh).

## Maintenance and backup

When the last backup ran and how it ended, whether the scheduled backup is on (and its time), AutoSSL status, the installed NonePanel version (with the new version next to it if there is one) and the number of pending system packages.

## Top processes and disks

- **Top processes:** the 5 processes using the most CPU, with name and PID, user, CPU percent and memory.
- **Disks:** each partition on the server (`/`, `/boot`, `/home`…) with its own bar, device, file system and used / total space. Turns yellow at 85% and red at 95%.

## MariaDB

Database server status: number of databases and connections, queries per second, InnoDB buffer pool usage, slow queries since start. If slow queries grow quickly, look at the sites' queries ([MySQL server](mysql-sunucu)).

## Recent actions

Next to the MariaDB card. The latest actions from the panel, the assistant, the API or the command line: time, action, channel and result (**success**, **rejected**). Everything: [Audit log](audit).
