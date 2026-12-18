---
title: Secondary DNS
section: DNS and network
order: 42
routes: dns.secondary
summary: Keeping a copy of your zones on another DNS server to survive outages.
---
If a copy of your zones is kept on another DNS server, the domains keep resolving even when this server is down. The servers you list here can pull the zones from this server (zone transfer) and are notified on every change.

## Setup

1. **Add server**: the secondary server's **IP address** and an optional **Note** (e.g. "ns3 — second server").
2. **Save and apply**. Zones are opened to the secondary servers and a notification is sent.

On the secondary server:

- It must be able to reach port **53/TCP** on this server (open in the [Firewall](guvenlik-duvari)).
- Add the secondary server's name (e.g. `ns3.example.com`) to the [nameserver settings](dns) and also set it as a nameserver at the registrar.
- On the secondary server, define the zones as "slave/secondary" pulling from this server's IP.

New zones are opened to secondary servers automatically. Transfers are allowed only to the IPs you list. If you remove all servers and save, secondary DNS is turned off and transfer permissions are removed.
