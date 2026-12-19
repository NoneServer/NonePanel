---
title: Email
section: Domains
order: 30
routes: u.mail
summary: Mailboxes and forwarders on your domains, webmail, Outlook and phone settings.
---
Page: **Email**. Each of your domains (primary, addon and subdomains) has its own card. At the top you see your package limits: number of mailboxes, number of forwarders, max size per mailbox and hourly sending.

- **Add mailbox:** address (e.g. `info`), domain, password and quota. The password is shown only once and isn't stored in the panel; note it down. Mailboxes use your account's disk space.
- Changing the **Password** closes open sessions on phone, Outlook and webmail; sign in with the new one.
- **Quota**, **Disable/Enable** (a disabled mailbox keeps receiving mail but can't sign in), **Delete** (messages are kept for 30 days; open a support ticket to get them back).
- **Forward** (on the mailbox row): also send incoming mail to other addresses (up to 10). With **Keep a copy in the mailbox** off, mail is only forwarded.
- **Add forwarder:** forwards mail for an address to one or more addresses (e.g. `sales@` → two colleagues' mailboxes or a Gmail address).

## Auto-reply, filters, catch-all

- **Auto-reply** (on the mailbox row): a vacation or out-of-office message. Subject, message, optional start and end dates and how often the same person gets a reply (once a day, every 3 days, once a week). No replies go to spam, bulk mail or automated messages.
- **Filters** (on the mailbox row): what happens to mail marked as spam (**Move to Junk** — recommended, **Leave in the inbox** or **Delete**); senders on the **Always accept** list are never treated as spam; mail from the **Block** list is silently deleted. An address (`ali@example.com`) or a domain (`@example.com`), one per line.
- **Catch-all** (on the domain card): mail sent to an address that doesn't exist on that domain goes to the mailbox you pick. It may bring more spam.
- **Settings → Filters** in webmail keeps working too; it runs after these settings.

## Webmail and mail apps

- **Webmail:** `https://mail.yourdomain` — the username is the full email address (just `info` works too). Folders, filters and **auto-reply** (Settings → Filters / Vacation) are there.
- The **Webmail** button on a mailbox row opens that mailbox's webmail in a new tab without asking for the password.
- Mailbox owners can change their own password in webmail under **Settings → Password**. The new password needs at least 10 characters with letters and digits.
- **Automatic setup:** Outlook and Thunderbird find the server settings themselves once you enter your address and password. For iPhone / iPad, download the mailbox's profile from the **Connection and DNS** window and open it (Settings → Profile Downloaded), then enter the password.
- **Outlook / phone:** incoming server `mail.yourdomain` — IMAP 993 SSL (recommended) or POP3 995 SSL; outgoing server `mail.yourdomain` — 465 SSL or 587 STARTTLS, **authentication on**; the username is the full email address.
- **Sending email from your site** (contact forms, WordPress, etc.): in the site's email settings (e.g. the WP Mail SMTP plugin) use server `mail.yourdomain`, port 587 (STARTTLS) or 465 (SSL), and a mailbox's full address and password as the login. For security, sites can't drop mail on the server without logging in.
- **Connection and DNS** on the card shows these details and the DNS records.

## DNS

If your domain's DNS is on this server, the mail records (MX, SPF, DKIM, DMARC) are added automatically. If it's at your registrar, add the records from the **Connection and DNS** window there. If the card says "The domain's MX record points to another server", mail won't arrive here.

Spam goes to the **Junk** folder. A mailbox can't send to more recipients per hour than your package allows; over the limit, mail is retried a little later.
