---
title: DNS records
section: Sites
order: 25
routes: u.dns, u.dns.zone
summary: Editing your domains' DNS records: email, verification codes, subdomains.
---
Your domains' DNS records: email (MX, SPF, DKIM), Google or Microsoft verification codes, pointing subdomains to other servers. Changes spread within a few minutes.

The list shows each domain's record count. **Edit records** opens the zone. If it says "This domain's DNS is not hosted on this server", the records are managed at your registrar (or another DNS service).

## Nameserver check

When a zone opens, the nameservers the domain uses on the internet are checked:

- **The domain uses this server:** the records here are in effect.
- **The domain uses other nameservers:** the records here have no effect. Set the nameservers shown at your registrar; it can take a few hours to spread.

## Adding and editing records

**Add record** or a record's **Edit** button:

- **Name:** `@` is the domain itself; a name like `www` or `mail` means a sub-name.
- **Type**, **Value** (one value per line), **TTL**.

| Type | For |
|---|---|
| A / AAAA | The name's IPv4 / IPv6 address. |
| CNAME | This name becomes an alias of another name. No other record can share the name. |
| MX | Which server receives email: `priority server`. |
| TXT | SPF, DKIM, DMARC, verification codes. |
| SRV | A service's server: `priority weight port target`. |
| CAA | Which organisations may issue SSL certificates. |
| NS | To delegate a subdomain to other DNS servers. |

The domain's own SOA and NS records are locked.

## Preset records

Writes the records a service needs in one click: **Google Workspace (Gmail)**, **Microsoft 365 (Outlook)**, **Yandex 360**, **This server's email**, **Only Let's Encrypt may issue certificates (CAA)**. They replace older records with the same name and type; SPF is merged.

> If you change your site's A record, your site points to another server. Don't change it unless you are sure.
