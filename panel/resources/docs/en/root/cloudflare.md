---
title: Cloudflare
section: DNS and network
order: 44
routes: dns.cloudflare
summary: Connecting zones to Cloudflare, orange cloud, SSL mode, cache and real visitor IPs.
---
If you connect a domain to Cloudflare you keep managing the records here; every change is sent to Cloudflare automatically. You can route traffic through Cloudflare with the orange cloud and set the SSL mode and cache from here.

## 1. Adding an API token

Use a token with only the necessary permissions, not the Global API Key.

1. Open [dash.cloudflare.com/profile/api-tokens](https://dash.cloudflare.com/profile/api-tokens) → **Create Token** → **Create Custom Token** at the bottom → **Get started**.
2. Name: `NonePanel`. Add these lines under Permissions:
   - Zone → Zone → Read
   - Zone → DNS → Edit
   - Zone → Zone Settings → Edit
   - Zone → Cache Purge → Purge
   - Optional, to create new zones on Cloudflare from the panel: Zone → Zone → Edit and Account → Account Settings → Read
3. Zone Resources: **Include → All zones** (or only the domains you'll connect). Leave the rest → **Continue to summary** → **Create Token**.
4. In the panel press **Add key**: paste a **Name** and the **API token** → **Verify and add**. Cloudflare never shows the token again; on the server only root can read it.

## 2. Connecting a domain

1. **Connect domain**, choose the token. The list shows each domain's state (it can't be connected if there is no DNS zone on this server).
2. **Connect** (if the zone exists on Cloudflare) or **Create in Cloudflare and connect**.
3. Once connected the records here are sent to Cloudflare. Records on Cloudflare with the same name and type are replaced by the ones here; other records added by hand on Cloudflare are left alone.
4. Set Cloudflare's nameservers at the registrar (shown on the zone page). Until Cloudflare activates the domain the state is **pending**.

States: **active**, **pending**, **initializing**, **moved**, **deactivated**.

## Connected domain buttons

- **Sync now:** sends pending changes now. **Last sync** time and change count are shown.
- **Settings:**
  - **SSL/TLS mode:** Off, Flexible (HTTP to the server), Full, **Full (strict) — recommended**. If the server has a valid certificate (Let's Encrypt) choose "Full (strict)"; "Flexible" can cause redirect loops.
  - **Always use HTTPS:** HTTP requests are redirected to HTTPS at Cloudflare.
  - **Automatic HTTPS rewrites:** `http://` links on the page are changed to `https://` where possible.
  - **Minimum TLS version:** 1.2 recommended.
  - **Development mode:** bypasses the cache for 3 hours; to see design changes immediately.
  - **Purge cache:** deletes all copies on Cloudflare.
- **Disconnect:** syncing stops. Records on Cloudflare are not deleted; if the domain uses Cloudflare's nameservers, changes made here no longer take effect.

You toggle the orange cloud (proxy) per record on the zone's records page ([DNS](dns)).

## Real visitor IP

With the orange cloud on, requests to the site come from Cloudflare's addresses. With this setting on, the visitor's real IP appears in the sites' logs and in PHP (only the header from Cloudflare's own addresses is trusted; the address list is updated weekly). Country blocking also doesn't block Cloudflare edges on 80/443.

## Removing a token

**Remove token**: the token is deleted from the server. To revoke it on Cloudflare as well, delete it under Cloudflare → Profile → API Tokens.
