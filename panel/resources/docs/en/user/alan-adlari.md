---
title: Domains and SSL
section: Sites
order: 20
routes: u.domains
summary: Adding addon domains and subdomains, folders, removing; free SSL certificates and HTTPS redirect.
---
Your primary domain, addon domains and subdomains. Each is served from its own folder. The limits of your package are shown at the top (e.g. "Addon domains: 1 / 3 · Subdomains: 2 / 10"); if they are full, contact your hosting provider.

## Adding an addon domain

1. **Add domain**.
2. **Domain** (e.g. `example.com`; for internationalised domains use punycode `xn--…`).
3. **Also serve with www** (recommended).
4. **Folder:** leave empty to create one automatically, or choose a folder such as `public_html/blog`. If the folder exists its files are kept.
5. **Save**.

The domain's DNS records must point to this server: at the company where you registered the domain, set this server's nameservers (your provider gives you these).

## Adding a subdomain

**Add subdomain**: choose the domain and type the prefix (e.g. `blog` → `blog.example.com`). Only lowercase letters, digits and hyphens; it can't start or end with a hyphen. `www` can't be added as a subdomain. Folder choice works as for addon domains.

## Editing and removing

- **Edit:** changes the folder. The site is served from the new folder; old files are not moved or deleted.
- **Remove:** the site goes offline. Type the domain to confirm. If you tick **Also remove its folder**, the folder is kept in quarantine for a while and then deleted; otherwise the files stay in your account.

The primary domain can't be removed. If you see a **folder missing** label the site's folder was deleted; create it again or contact your provider.

## SSL certificate

Each domain's row shows its SSL state.

- **No SSL certificate:** the site only opens with `http://` and browsers say "not secure". **Get free SSL** → a free certificate from Let's Encrypt is obtained (a few seconds) and renewed automatically before it expires. The domain's DNS record must point to this server. A **for www too** option is available. If AutoSSL is on for the server (the default), the certificate is issued automatically as soon as the domain points here; you don't need to press the button.
- **Wildcard certificate (\*.domain):** covers all subdomains. The domain's DNS must be on this server; it can take 1–3 minutes.
- With a certificate: expiry date, **Redirect to HTTPS** (recommended; sends HTTP visitors to HTTPS), **Auto-renew**, **Renew**, **Remove**.
- If a subdomain says it is "protected by the wildcard certificate", it doesn't need its own; if you want one, **Get its own certificate**.

If a certificate can't be obtained, DNS usually doesn't point to this server yet; wait a few hours and try again.

## Your own certificate (paid, OV, EV)

If you buy a certificate from another provider (organization-validated OV, EV or wildcard), click **Your own certificate** on the domain's row:

1. **Create CSR:** enter the country code (TR), state, city and, for OV/EV, the organization name. Copy the CSR and give it to the certificate provider. The private key is generated on the server and never leaves it.
2. **Install the certificate:** paste the certificate (.crt) and the intermediate certificates (CA bundle) from the provider and click **Install certificate**. If you created the CSR in the panel, no key is needed. If you already have the certificate and its key, skip step 1 and paste the key too.

This certificate doesn't renew automatically; before it expires, get a new one from the provider and install it the same way.
