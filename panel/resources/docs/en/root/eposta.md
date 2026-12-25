---
title: Email
section: Domains and sites
order: 45
routes: mail.index
summary: The mail component, mailboxes, forwarders, webmail (mail.yourdomain), DKIM/SPF/DMARC, sending limit, queue, reverse DNS warning, sending through external SMTP and using Google Workspace / Microsoft 365.
---
First install the **Mail** component from **Services → Components**. It installs:

- **Postfix:** receiving (25) and sending (465 SSL, 587 STARTTLS; only with a mailbox password, only from the mailbox's own address).
- **Dovecot:** IMAP (993, 143), POP3 (995, 110), quotas, filters and auto-reply (Sieve).
- **Rspamd:** spam filter and DKIM signing. Spam goes to the mailbox's **Junk** folder; very high scores are rejected. If ClamAV is installed, attachments are scanned for viruses too.
- **Roundcube:** webmail at `https://mail.yourdomain` for every domain.

Mailboxes live in the account's own folder (`/home/account/mail/domain/mailbox`) as the account itself: they count towards its disk quota and are included in backups. Sites (PHP) and other accounts can't read them.

## Mailboxes and forwarders

Page: **Email**. Select an account; each domain (primary, addon and subdomains) has its own card.

- **Add mailbox:** address, password (a strong one is suggested) and quota. The password is shown only once and isn't stored in the panel. IMAP/SMTP details are shown after creating.
- **Password**, **Quota**, **Disable/Enable** (a disabled mailbox still receives mail but can't sign in), **Delete** (messages are kept for 30 days in [Quarantine](karantina)).
- **Forward** (on the mailbox row): also delivers incoming mail to up to 10 addresses; with **Keep a copy in the mailbox** off it only forwards.
- **Webmail** opens that mailbox's webmail without a password (single-use, 60-second link; refused for disabled mailboxes and suspended accounts). Mailbox owners change their password in webmail under **Settings → Password**.
- **Add forwarder:** forwards mail for an address to one or more addresses (mailboxes on this server or external ones, up to 20). Only mailboxes of this account that are its destinations can send from a forwarder address.
- Each row shows usage (MB, message count) and recipients sent in the last hour.
- When the last mailbox and forwarder on a domain are deleted, a **Disable mail** button appears (the DKIM key and the mail. certificate are deleted).

## Enabling mail on a domain

The first mailbox or forwarder on a domain enables mail there:

- A **DKIM** key is generated (selector `np`); if the domain's DNS is on this server, the `np._domainkey` TXT record is added. **MX**, **mail** A, **SPF** and **DMARC** records are added if missing; existing ones aren't touched.
- A Let's Encrypt certificate is issued for `mail.yourdomain` (it must point to this server in DNS). If that fails, the card shows a warning and a **Get it now** button; the renewer retries daily and renews before expiry. Until then the server's own certificate is used (clients may warn).
- If DNS is elsewhere, add the records from the **Connection and DNS** window at your registrar. If public DNS has an MX pointing to another server, the card warns you (mail won't arrive here).

**Connection details** (Outlook, phone): incoming `mail.yourdomain` IMAP 993 SSL or POP3 995 SSL; outgoing `mail.yourdomain` 465 SSL or 587 STARTTLS with authentication; the username is the full email address.

## Google Workspace, Microsoft 365 or another provider

If the mailboxes should live at a provider such as Google Workspace, Microsoft 365 or Zoho instead of this server, press **Use Google / Microsoft** on the domain's card (shown when the domain has no mailboxes or forwarders here):

- **Google Workspace:** the MX record becomes `smtp.google.com` and `include:_spf.google.com` is added to SPF.
- **Microsoft 365:** the MX record becomes the value from the Microsoft 365 admin center (the suggested `yourdomain-com.mail.protection.outlook.com` is right for most tenants); `include:spf.protection.outlook.com` and an `autodiscover` record are added.
- **Other provider:** the MX records your provider gives you and an optional SPF include (e.g. `include:zoho.eu`).

If the domain's DNS is on this server the records are updated automatically and the server's mail-app records (autoconfig, SRV) are removed. If DNS is elsewhere, the card lists the records to create at your registrar. After that:

- Mail sent to this domain goes to the provider, including mail sent to those addresses by sites on this server.
- No mailboxes or forwarders can be created for that domain here.
- The `a` in SPF is kept for mail that sites send with this domain.
- Turn on **DKIM** in the provider's dashboard and add the record it gives you to DNS (Google: `google._domainkey` TXT; Microsoft: two CNAMEs).

**Change provider** switches to another provider (the old SPF include is removed). **Use this server's email** sets the MX back to `mail.yourdomain`, removes the provider's SPF include and restores the mail-app records; after that mailboxes can be created here. Move the messages at the provider first.

## Limits

The **Email** group in [Account features](ozellikler): mail on/off, number of mailboxes, max MB per mailbox, number of forwarders, hourly sending per mailbox (recipients). -1 is unlimited. Set per package or per account; NoneCore enforces them too. Over the hourly limit, mail is temporarily refused (the client retries later): this stops a mailbox with a stolen password from spamming and getting the server's IP blacklisted.

When an account is suspended or its mail feature is turned off, mailboxes can't sign in or send but keep receiving mail.

## Queue

**Queue** at the top shows messages waiting to be delivered, with the reason: **Retry all**, delete one by one, or **Empty queue**.

## Deliverability

- The server IP's **reverse DNS (PTR)** must show the server name, or Gmail, Outlook and Hotmail reject the messages (`450 4.7.25 … cannot find your hostname`) or put them in spam. Your hosting provider sets this. The Email page checks the reverse record of the IP mail is sent from and warns at the top if there's a problem: no record, it doesn't resolve back to this IP, or it doesn't match the hostname. The warning shows the record to ask your provider for (`IP → hostname`); **Check again** looks again after you fix it. Details: [Reverse DNS](ters-dns).
- SPF, DKIM and DMARC records should be in place. DMARC starts with `p=none`; once things look fine it can be `p=quarantine`.
- Sites can send mail with PHP `mail()` or, better, over SMTP (587) with a mailbox's credentials.

## Sending through external SMTP

If your provider won't set a reverse record, or messages still land in spam, you can send email through a trusted service instead of directly from the server. On the page's **Send through external SMTP** card press **Set up**:

- **Service:** Gmail / Google Workspace, Microsoft 365, Brevo, Amazon SES, Mailgun, SendGrid, Zoho Mail or **Custom SMTP**. Choosing one fills in the server address and port (for Amazon SES and Mailgun change it to your region).
- **Username** and **password**. For Gmail, 2-step verification must be on for the account and you enter an **app password** instead of the password. For SendGrid the username is `apikey`. For Amazon SES the SMTP credentials are created in the SES console.
- **Which email?** **All email leaving the server** or **only the domains you choose** (e.g. one customer's domain goes out through their own Google Workspace, the rest directly from the server).
- **Test and save:** the panel connects to the service over an encrypted connection and tries the username and password; if they're rejected nothing is saved and the service's reply is shown. The password isn't stored in the panel and is never shown again.
- While it's on, **Send a test message** in the same window sends a test to an address and shows the result (sent, rejected, will retry).
- **Turn off** goes back to sending directly from the server; the settings are kept.

Things to keep in mind:

- Gmail, Microsoft 365 and Zoho only send from the account's own address (and aliases confirmed in the account); messages from other addresses get this account as sender, and there's a daily sending limit. For many customer domains use a service such as Brevo, Amazon SES, Mailgun or SendGrid and verify the sending domains in its dashboard.
- From the end of December 2026 Microsoft turns off password-based SMTP login by default; for Microsoft 365 an Exchange admin must enable SMTP AUTH for the mailbox.
- Add the service to the **SPF** record of the sending domains; the window shows an example (e.g. `v=spf1 mx a include:_spf.google.com ~all`). DKIM signing still happens on the server.
- If all email goes out through the external service, the reverse DNS warning isn't shown.

When migrating from CWP, mailboxes come over with their messages and old passwords: [Migrating from an old server](tasima).
