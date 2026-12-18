---
title: Firewall, block list and allow list
section: Security
order: 80
routes: security.firewall, security.block, security.allow
summary: Opening and closing ports, blocking IP addresses or adding them to the trusted list.
---
The server's firewall (firewalld) decides which ports can be reached from outside. Every port not in the list is closed. The page's tabs: **Firewall**, **Block list**, **Allow list**.

If the firewall isn't running a notice appears; start it on [Services](servisler).

## Open services and ports

- **Open services:** standard services opened by the installer (web 80/443, panel 4643, customer panel 4644, DNS 53, FTP…). The **SSH port** is changed in [SSH settings](ssh). Don't close ports marked "Closing this loses access to the server".
- **Open ports:** ports you opened; **open to everyone** or only to an IP/network.

### Opening a port

1. **Open port**.
2. **Port or range** (e.g. `3000` or `8000-8010`), **Protocol** (TCP/UDP).
3. **Only for this IP or network** (empty means everyone).
4. **Note** (e.g. "Node.js app") → **Open**.

Opening a port only allows it through the firewall; a program must be listening on that port. Don't open database ports (3306, 5432) here; use the [Remote access](mysql-sunucu) page.

**Close** closes the port.

## Block list

Every connection from these addresses is dropped: sites, panel, SSH, email. Their open sessions are cut immediately too.

**Add addresses**:

- **IP addresses or networks:** one per line (commas also work). A single IP or network; widest IPv4 /8, IPv6 /32. At most 500 addresses at once.
- **Duration:** a timed block is removed automatically when it expires; or **permanent**.
- **Note** (e.g. "bot trying to log in"), verification code → **Add**.

Entries labelled **automatic** were added by [Auto-ban](otomatik-engelleme). **Search IP or note**, **Remove** (several can be selected and removed at once).

> Don't add the IP you are connecting from to the block list; you would lose access to the panel.

## Allow list

These addresses are never stopped by the firewall: they can reach every port and are exempt from the SSH brute-force limit and auto-ban. Add only **static** addresses you trust (e.g. office, backup server). Don't add dynamic home IPs; the address may be handed to someone else. Adding works like the block list.

To block access to a single site only, use **Blocked IPs** in [Web server rules](kurallar); to block by country, use [Country blocking](ulke-engelleme).
