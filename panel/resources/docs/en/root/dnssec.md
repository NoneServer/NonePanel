---
title: DNSSEC
section: DNS and network
order: 41
routes: dns.dnssec
summary: Signing zones, entering the DS record at the registrar and turning it off safely.
---
DNSSEC signs your domain's DNS answers so nobody in between can return a fake IP. It only applies to zones hosted on this server.

The list shows zones and their state (**Signed** / **Unsigned**). Filter with **Search domains**.

## Turning it on

1. On the zone's row press **Turn on**. The zone is signed with an ECDSA P-256 key.
2. Enter the **DS record** values shown in the DNSSEC / DS record section of your domain registrar's panel. Most registrars ask for separate fields: **Key tag**, **Algorithm**, **Digest type**, **Digest**.

If the DS record isn't entered, the signature isn't used but does no harm. You can see the DS values again later with the **DS record** button.

## Turning it off (careful)

1. **First** delete the DS record at the registrar and **wait at least 1–2 days**.
2. Then press **Turn off**, tick "I removed the DS record at the registrar (or never added it)" and confirm.

If the signature is removed while the DS record is still in place, DNSSEC-validating resolvers (Google, Cloudflare…) can't find the domain: the site and email stop working for those users.
