---
title: Reverse DNS (PTR)
section: DNS and network
order: 43
routes: dns.ptr
summary: Checking and editing reverse records of IP addresses.
---
A reverse record (PTR) says which name an IP address belongs to. Mail servers look at the sending IP's reverse record; if there is none or it doesn't match the server's name, outgoing email lands in spam or is rejected.

When the page opens, the internet reverse records of the server's IPs are checked. For each IP:

- **Reverse record on the internet** and the state: **the name resolves to this IP** / **the name doesn't resolve to this IP**, **matches the server name** / **differs from the server name**, or **No reverse record**.
- Addresses labelled **private network** (like 192.168.x.x) have no reverse record on the internet.

**Check again** repeats the check.

## Fixing a reverse record

Reverse records are usually managed by **the provider that gave you the IP** (your server company). In their panel's "Reverse DNS / PTR" section, set the server's name (hostname, e.g. `server.example.com`) for the IP. That name must also point to the same IP with an A record.

The [Email](eposta) page also checks the reverse record of the IP mail is sent from and warns if there's a problem. If your provider won't set a reverse record, you can send email through a service such as Gmail, Brevo or Amazon SES with the [external SMTP](eposta) setting.

If the provider delegated the reverse zone of your IP block to this server, **Manage on this server** opens the reverse zone here, and **Edit** lets you type the **Reverse record name** and save.
