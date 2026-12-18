---
title: Web application firewall (WAF)
section: Security
order: 85
routes: security.waf
summary: Monitoring and blocking attacks on sites with ModSecurity and OWASP CRS, turning off false positives.
---
The WAF uses ModSecurity and the OWASP Core Rule Set to stop attacks on sites (SQL injection, XSS, path and command injection, scanner bots) in nginx. The panel ports are outside the WAF.

## Installation

If the WAF isn't installed, press **Install**. It is compiled from source on the server (5–10 minutes); build tools are removed afterwards and sites keep working meanwhile. After first install it runs in **detect only** mode: look at the logs for a few days, turn off false positives, then switch to blocking.

- **The WAF is temporarily off:** nginx couldn't load the WAF module (usually after an nginx update); sites are up. **Rebuild** fixes it.
- **New version available:** if a new ModSecurity or CRS version is out, **Update**.

## Global setting

- **Mode:**
  - **Off:** the WAF isn't applied to any site.
  - **Detect only:** attacks are logged but not blocked. Recommended for new installs.
  - **Block:** requests over the threshold get a 403.
- **Paranoia level:** 1 — standard (recommended) · 2 — strict (more false positives)…
- **Blocking threshold:** each matching rule adds points to a request; if the total exceeds the threshold the request is blocked. 5 — strict (recommended) … 15 — loose. Raising the threshold reduces false positives but weakens protection; turning off individual rules is better.
- **WordPress exclusions:** prevents known false positives in the WordPress admin.

**Apply**.

## Sites

Each site uses the global setting or can have its own mode (Off / Detect only / Block). The **Disabled rules** column lists rule numbers turned off for that site; **Re-enable rule** turns one back on. You can also type a rule number (6 digits, e.g. `942100`) and press **Add** to turn it off.

## Recent events

Recent events for all sites or one site: time, site, IP, request, rule and result (**Blocked**, **Would be blocked** — in monitor mode, **Logged**). **Refresh**.

**Disable on this site:** the rule is no longer applied on that site. Only do this when you are sure it is a false positive; the other rules keep protecting.

## Recognising a false positive

If a site owner says "I get a 403 when I submit the form", filter the events for that site. An event triggered from their own IP by a normal action is a false positive; turn that rule off for the site.
