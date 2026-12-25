---
title: IP addresses
section: DNS and network
order: 45
routes: ips.index
summary: Adding IPs to the server, shared/dedicated IPs, assigning IPs to accounts and removing them.
---
The server's IP addresses are kept in a **pool**. By default accounts share the **main IP**. You can give an account its own (dedicated) IP.

| Type | Meaning |
|---|---|
| Main IP | The server's primary address. Always shared. |
| Shared | Can be used by several accounts. |
| Dedicated | Can be assigned to only one account. The site and the account's outbound connections use this IP. |

## List

Each IP shows its address, type, note and assigned accounts. Warnings:

- **not in pool:** configured on the server but not in the panel's pool. Add it with **Add to pool**.
- **missing on server:** in the pool but not configured on the server; the network settings may have been changed outside the panel.

## Adding an IP

1. **Add IP**.
2. **IP address**, **Prefix** (the length of the network your provider gave you, e.g. `/24`, `/29`, `/64` for IPv6; if unsure keep the same as the main IP), **Network interface**, optional **Note**.
3. **Add**. The address is first checked to see whether it is in use on the network ("Checking…"). It is added to the server permanently and the current connection isn't interrupted. If you enter an address already configured on the server, it is only added to the pool.

> If you are testing on a home or office network, don't enter an address used by another device; the check tries to catch this, but make sure.

## Editing type and note

**Edit**: shared / dedicated and the note. If you change the type, the site and outbound settings of accounts on this IP are regenerated immediately.

## Assigning accounts

1. On the IP's row press **Assign accounts**.
2. Select accounts. A dedicated IP allows only one account. A selected account on another IP is moved here; an unselected account goes back to the main IP. **Remove assignment (back to main IP)** is available too.
3. **Apply** (asks for a verification code).

**DNS:** if DNS is hosted on this server, A records in the account's zones that point to the old IP are switched to the new IP automatically (zones connected to Cloudflare are synced too). If DNS is elsewhere, update the records there; the site won't open on that IP until DNS points to it.

**Grace period:** even after DNS records change, caches on the internet keep pointing to the old IP for a while. So when an account moves to a dedicated IP, the site **keeps answering on the old address for 2 hours**, then only on the new IP. During that time visitors see the site (with its certificate) whichever IP they reach.

An IP can also be chosen when creating an account ([Accounts](hesaplar)).

## Removing an IP

**Remove**: the IP is removed from the pool and deleted from the server. If accounts are assigned to it, move them to another IP first. If the address is used for something else on the server, tick **Keep on the server, only remove from the pool**. The main IP can't be removed.
