---
title: SSL certificates
section: Domains and sites
order: 31
routes: domains.ssl
summary: Free certificates from Let's Encrypt, AutoSSL, wildcard certificates, uploading your own certificate and HTTPS redirect.
---
Every site can get a free certificate from Let's Encrypt; it is valid for 90 days and renews itself 30 days before expiry. You can also upload a certificate you bought.

This page manages the sites' certificates. The certificate of the panel's own address (ports 4643 / 4644) is on the [Hostname](sunucu-ayarlari) page.

## SSL settings (do this first)

Before getting certificates, open **SSL settings** at the top:

- **Provider:**
  - **Let's Encrypt:** real, free certificates trusted by browsers. Normally choose this.
  - **Let's Encrypt staging:** for testing; browsers don't trust it but there are no rate limits.
  - **Custom ACME server:** an internal CA or another provider. Needs the **ACME directory URL** and an optional **Trusted CA file**.
- **AutoSSL:** when on (the default), domains without a certificate get one automatically as soon as they point to this server (see below).
- **Email:** the provider sends important notices and expiry warnings here. **Required.** If it was never set, the admin's email address is filled in when the first account or domain is added; you can change it here.

These settings are shared by all accounts.

## AutoSSL

When an account or domain is added, when an account's IP changes, and every hour, every domain without a certificate is checked:

- If the domain points to this server (for Let's Encrypt, according to public DNS) a certificate is issued within a few minutes; `www` is included if it points here too.
- If it doesn't, Let's Encrypt isn't contacted at all (no rate limit is wasted) and the row shows **AutoSSL is waiting**. Once DNS propagates the certificate is issued automatically.
- If Let's Encrypt rejects it, the error is shown on the row and the domain is retried after 6 hours.
- AutoSSL leaves alone any domain whose certificate you **removed** by hand; press **Get from Let's Encrypt** to get one again.
- Suspended accounts are skipped. To turn it off, untick **SSL settings → AutoSSL**.

## List and filters

Filters: **All**, **Without certificate**, **Expiring soon**, **Problems**. **Search domains** finds a single site.

Certificate states:

| State | Meaning |
|---|---|
| Valid · n days | Certificate present, valid for n days. |
| n days left | Close to expiry; it will renew if auto-renew is on. |
| No certificate | The site only opens over HTTP; browsers show "not secure". |
| Expired | The certificate is invalid; renew it. |
| Renewal failed | The last automatic renewal failed; read the error on the **Last attempt** line. |
| Certificate file missing | The record exists but the file is missing on disk; get it again. |
| Wildcard certificate (domain) | The subdomain uses the wildcard certificate instead of its own. |

The certificate type is shown as **Automatic (ACME)** or **Uploaded certificate**.

## Getting a certificate from Let's Encrypt

1. On the site's row press **Get from Let's Encrypt**.
2. The dialog lists the prerequisites:
   - The domain's DNS record (A / AAAA) must point to this server; this is checked first.
   - Port 80 must be reachable from the internet (validation happens over it).
   - If the `www` record doesn't point to this server it is left out of the certificate automatically.
3. **Get certificate**. "Getting…" can take up to a minute. When done the expiry date is shown.

If it fails, DNS usually hasn't propagated yet or port 80 is closed ([Firewall](guvenlik-duvari)).

### Wildcard certificate

Primary domains have a **wildcard certificate** (`*.example.com`) option. It covers all subdomains with one certificate; subdomains without their own certificate use it.

- It is obtained with DNS validation: the domain's DNS must be **on this server** (or on a connected [Cloudflare](cloudflare) zone).
- Port 80 and an A record are not needed.
- It can take 1–3 minutes.

## Certificate options

- **Redirect to HTTPS:** sends visitors arriving over HTTP to HTTPS. Recommended after getting a certificate.
- **Auto-renew:** Let's Encrypt certificates only. If you turn it off you must renew yourself.
- **Renew:** renews the certificate now.

## Uploading your own certificate

Press **Upload certificate** and paste in PEM format:

- **Certificate (CRT)**
- **Private key (KEY)**
- **Intermediate certificates (CA bundle)** — optional but required by most providers.

Uploaded certificates are not renewed automatically; upload a new one before it expires.

## Removing a certificate

**Remove certificate**: the site is served over HTTP only. If HTTPS redirect was on, visitors' browsers may refuse to open the site for a while (because of HSTS); getting a certificate again is better than removing it.

## Your own certificate (paid, OV, EV)

If you buy a certificate from another provider (organization-validated OV, EV or wildcard), click **Your own certificate (CSR)** on the site's row:

1. **Create CSR:** enter the country code (TR), state, city and, for OV/EV, the organization name. Copy the CSR and give it to the certificate provider. The private key is generated on the server and never leaves it.
2. **Install the certificate:** paste the certificate (.crt) and the intermediate certificates (CA bundle) from the provider and click **Install certificate**. If you created the CSR in the panel, no key is needed. If you already have the certificate and its key, skip step 1 and paste the key too.

This certificate doesn't renew automatically; before it expires, get a new one from the provider and install it the same way.
