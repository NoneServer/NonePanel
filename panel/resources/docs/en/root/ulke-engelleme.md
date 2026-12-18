---
title: Country blocking
section: Security
order: 83
routes: security.geo
summary: Blocking selected countries or allowing only selected countries.
---
Blocks connections from the countries you choose, or allows only the countries you choose. Addresses on the allow list and the local network are never affected.

## Country database

First download the country database with **Update now** (state: **Not downloaded** or the number of ranges). Keep **Update the country database automatically every month** on. Country information in [Auto-ban](otomatik-engelleme) events comes from this database too.

The page shows **Your address** and its country; check it so you don't block yourself.

## Mode

- **Off:** no country-based blocking.
- **Block selected countries:** connections from the countries you choose are dropped; all others are allowed.
- **Allow only selected countries:** every country you didn't choose (and addresses with unknown location) is dropped. The strictest option.

## Scope

- **Management ports only (recommended):** SSH, panel and MySQL. Websites and email stay open to everyone; SSH and the panel can be reached only from the countries you want.
- **All ports:** the server can't be reached from those countries in any way; sites don't open either.

## Countries

Find with **Search country** and tick; selected countries are listed at the top, **remove** takes them out. **Save**.

The status line shows how many packets were dropped. On sites using Cloudflare's orange cloud, visitors come through Cloudflare; Cloudflare edges are not blocked on 80/443 ([Cloudflare](cloudflare)).
