---
title: Overview (home page)
section: Getting started
order: 11
routes: dashboard
summary: Current server state, running jobs, updates, services, network and recent actions.
---
The Overview opens when you sign in. It shows the current state of the server on one screen and refreshes itself every few seconds (**live · 5 s**).

## Alerts at the top

If something is wrong, a colored strip appears at the top; click it to go to the relevant page:

- **PHP x is not on the server, but n accounts use it:** a PHP version was removed or broken, and sites using it cannot run PHP. Click to reinstall it or move the accounts to another version ([PHP](php)).
- **The hostname doesn't point to this server in DNS:** the hostname (e.g. `srv.example.com`) doesn't resolve to this server's IP on the internet; the panel won't open with the hostname, no SSL can be issued for it, and mail may land in spam. The check uses public DNS servers. If the domain's zone is on this server, **Add the record** adds the A record in one click; otherwise it says where to create it and with which IP. **Check again** refreshes the result right away. Zones created from now on get the hostname's record automatically.
- **n items on the server don't match the records:** a file, permission or service was changed outside the panel (e.g. by hand over SSH). Details and **Repair** in [Consistency check](tutarlilik).

## Running jobs

Background jobs (system update, malware scan, component or PHP install, backup, restore…) appear here with a progress bar. **Details** opens the related page. An empty list means nothing is running.

## Server health and pulse

- **CPU, memory, disk:** usage percentages. The disk row shows whether quotas are on.
- **Load average (1 · 5 · 15 min):** judged against the number of cores and shown as **Good** or **Busy**. If load stays above the core count, the server can't keep up.

## Server and system information

Hostname, main IP, shared IP, nameservers, **your IP**, your last login (from the same IP or not), distribution, kernel, platform (physical server / virtual machine), CPU, uptime and time zone. If a field says "Not set", complete it on its settings page.

## Updates

- **Check now:** looks for pending system packages.
- If updates are pending, the count and how many are security updates are shown. If there is a kernel update, a **Reboot will be required** note appears.
- **Security only:** installs only security updates (recommended, do it regularly).
- **Update all:** updates all packages.
- Both ask for confirmation and a two-factor code and run in the background; you are notified when done. If it fails you are asked to check with `journalctl` on the server.

Package list and update history: [System updates](guncellemeler).

## Services

Services are grouped (web, PHP, database, DNS, FTP, security…). Each service's state: **running**, **starting**, **stopping**, **error**, **stopped**.

- **Restart / Stop / Start** ask for confirmation; the dialog says what stopping that service affects (e.g. "sites will not respond for a moment").
- When the web server (nginx), PHP-FPM or NoneCore is restarted, the action runs in the background; a status strip appears under the service and the result is reported once the service is back up.
- Services marked **Locked** (the ones the panel itself runs on) cannot be stopped, only restarted.
- Detailed service management: [Services and components](servisler).

## Server is live

The card next to the services shows the server's state live. The server sits in the middle and each installed service orbits it as a dot: web and PHP on the inner ring, database, DNS, FTP and email in the middle, system services outside.

- **Dot color:** green running, red (blinking) stopped, gray deliberately disabled. **Dot size** shows the memory the service uses.
- **Rotation speed** grows with CPU load; the center ring turns yellow above 60% and red above 85%.
- **Small moving dots** are network traffic (incoming and outgoing in different colors); more traffic, more dots.
- **The wave from the center** appears each time NoneCore answers, every 5 seconds. Without an answer the motion stops, everything turns gray and the title becomes **Server not responding**.
- Hover a dot to see the service's name, memory and how long it has been running. Uptime, CPU and network values are below.

## MariaDB

Database server status: number of databases and connections, queries per second, InnoDB buffer pool usage, slow queries since start. If slow queries grow quickly, look at the sites' queries ([MySQL server](mysql-sunucu)).

## Network

- **In / out** current traffic (Mbit/s) and total traffic since boot.
- **Listening ports:** every service listening on the server, either "reachable only from inside the server" (local) or "reachable from outside (if the firewall allows)".
- The **Firewall** row shows whether the firewall is on and how many allow rules there are ([Firewall](guvenlik-duvari)).

## Recent actions

The latest actions from the panel, the assistant, the API or the command line: time, action, channel and result (**success**, **rejected**). Everything: [Audit log](audit).
