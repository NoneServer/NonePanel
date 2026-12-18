---
title: DNS zones, records and nameservers
section: DNS and network
order: 40
routes: dns.zones, dns.zone, dns.nameservers, dns.templates
summary: Hosting domain DNS on this server, editing records, preset records, nameserver and template settings.
---
NonePanel's DNS server (PowerDNS) can answer for your domains. For the records here to take effect, the domain must use this server's nameservers at the company where it was registered.

If the DNS server isn't running a notice appears; start `pdns` on the [Services](servisler) page.

## First setup: nameservers

**Nameserver settings** tab (the **Settings** button on the DNS zones page goes there too):

1. **Nameservers:** the names and IPs this server uses in DNS, e.g. `ns1.example.com` and `ns2.example.com`. Add more with **Add nameserver**.
2. **Responsible email (SOA):** address for DNS issues; empty means `hostmaster@<domain>`.
3. **Default TTL (seconds):** how long records are cached; 3600 (1 hour) suits most cases.
4. **Create the DNS zone automatically when an account or addon domain is created:** recommended. When a subdomain is added, an A record is added to the parent zone too; removed when it is deleted.
5. **Save**.

To make the nameservers work:

1. If the nameserver names are under your own domain (e.g. `ns1.example.com`), register this server's IP for ns1 and ns2 in the **Child nameserver / Glue record** section of the company where you registered `example.com`.
2. In `example.com`'s zone, A records for `ns1` and `ns2` must point to this server's IP (if the zone is here, add the records).
3. When customers set these names as nameservers for their domains, the records are answered by this server.

> If both nameservers point to the same IP, the domains won't resolve when the server is down. Add a second server as [Secondary DNS](ikincil-dns) for that.

## Record template

**Record template** tab: the records written when a new account, addon domain or DNS zone is created (by default: A, www, mail, MX, SPF, DMARC). Rows have **Type**, **Name**, **Value** and **TTL** (0 = default TTL). **Add row**, **Restore defaults**, **Save**. Existing zones are not changed.

## DNS zones

Domains this server answers for. The nameservers are repeated at the top.

- **Search domain or account.**
- Each zone shows the account (or **not linked to an account**), serial and record count. **Records** opens the zone.
- **Account domains without a zone:** domains created while automatic creation was off. Click to create the zone from the template.
- **Add zone:** you can add a zone for a domain without an account too. **Domain** and an optional **IP address** (empty means the account's or the server's IP).
- **Delete:** type the domain exactly to confirm. The records are backed up on the server.

## A zone's records

When you open a zone, a **nameserver check** runs at the top:

- **The domain uses this server:** all good.
- **The domain uses other nameservers; the records here have no effect:** set the names shown at the domain's registrar. It can take a few hours to propagate. **Check again**.
- **The domain wasn't found on the internet or has no nameservers.**

### Adding and editing records

**Add record** or a record's **Edit** button:

- **Name:** `@` is the domain itself; a name like `www` means a sub-name. A name ending with a dot is a full name.
- **Type** and **Value** (one value per line; a name and type can have several values), **TTL**.

| Type | For |
|---|---|
| A | IPv4 address of the domain or sub-name. |
| AAAA | IPv6 address. |
| CNAME | This name becomes an alias of another name (e.g. www → domain). No other record can share the name. |
| MX | Which server receives email: `priority server`. Lower numbers are tried first. |
| TXT | Free text: SPF, DKIM, DMARC, domain verification codes. Each line is a separate TXT record. |
| SRV | A service's server: `priority weight port target`. The name includes the service and protocol (e.g. `_sip._tcp`). |
| CAA | Which organisations may issue SSL certificates for this domain: `flag tag value`. |
| NS | To delegate a subdomain to other DNS servers. The domain's own NS records come from the nameserver settings and can't be edited here. |

SOA and the domain's own NS records are locked as "managed in nameserver settings".

### Preset records

Writes the records a service needs in one click: **Google Workspace (Gmail)**, **Microsoft 365 (Outlook)**, **Yandex 360**, **This server's email**, **Only Let's Encrypt may issue certificates (CAA)**. They replace older records with the same name and type; SPF is merged (existing permissions are kept).

### Rebuild from template

All records are deleted and the template's default records are written. Old records are backed up on the server. Records you added by hand (e.g. Google verification, DKIM) must be added again.

### Zones connected to Cloudflare

If the zone is connected to [Cloudflare](cloudflare) it is shown at the top; every change here is sent to Cloudflare within seconds. On A, AAAA and CNAME records click to toggle **Proxied** (orange cloud) / **DNS only**.
