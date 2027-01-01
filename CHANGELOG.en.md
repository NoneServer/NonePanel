# Changelog

Versions follow [semantic versioning](https://semver.org/). The panel shows new versions and these notes on the Updates page.
Türkçe: [CHANGELOG.md](CHANGELOG.md)

## 0.1.8 — 2027-01-01

**New**
- **Unlimited packages.** The package form has an **Unlimited** option for Disk, RAM, CPU, File count and Process limit, plus a button that removes all five. An unlimited account gets no disk quota and no CPU/memory/process limit. The Features page has **Enable all / unlimited** for each package (hourly email sending limits are kept for safety).
- **Email theme** (Notifications → Email theme): brand name, logo, accent/background/button text colours, header style (line, band, plain), alignment, font, corner radius and a formatted footer for every email; live preview and test send.
- **Editor for agreement texts:** Billing settings → Agreements has bold, heading, list and link buttons and a preview; the texts appear formatted on the order page (HTML is not run).
- **New order notification:** the admin gets a **New order** notification when an order is placed (by email if SMTP is set up). The menu shows the number of open orders next to Billing → Orders.
- The overview shows **Email sending is not set up** when no SMTP server is entered; the Orders and Billing settings pages show the same warning.

**Changes**
- On the order page, the "Privacy" link and page title are now **Privacy Policy**.
- Issues such as an email that couldn't be sent on a completed order are now shown as a **warning**, not an **error**; existing records are corrected during the update.
- The **Server pulse** card on the overview now follows the light theme too.
- The shared email look moved from the templates page to its own **Email theme** page.

**Fixes**
- Copy buttons (in order details and elsewhere) didn't copy the value to the clipboard.
- The browser console could show "Undefined variable: open" when the notification bell refreshed.
- A completed order showed both a **completed** and an **error** tag.

## 0.1.7 — 2026-12-29

**New: built-in billing**
- **Sell packages without a separate billing system.** Turned on under Billing → Billing settings. A public **order page** (`https://server:4644/satin-al`): the customer picks a package and period, enters billing details, accepts the agreements and pays; once the payment is verified the account is created and a link to set the password is emailed. The page is in Turkish and English.
- **Payment methods:** iyzico, PayTR, Stripe and bank transfer. Card details never reach the server; payment is taken on the provider's page and the result is verified with a signed request to the provider (amount and currency are checked too). Secret keys are stored encrypted; changing a method or key requires two-factor verification.
- **VAT:** the rate is configurable; prices are entered **excluding VAT** (recommended, "price + VAT") or **including VAT**. The payment screen, receipt and emails always show subtotal, VAT and total on separate lines.
- **Sales in packages:** monthly and yearly prices and a "for sale on the order page" option; the package description is shown on the order page.
- **Orders page:** filter and search, details, **Mark as paid** for bank transfers (two-factor), **Retry**, **Cancel**, and sending a **payment link** for an account. Unpaid orders are cancelled after 3 days.
- **Payments in the customer panel:** customers extend their term by 1 month / 1 year and see past payments and receipts. Reminder emails before the end date include an **Extend term** link. A customer suspended because the term ended can log in and pay from the Payments page only; once payment completes, the account opens again by itself.
- **Payment receipt** (print / PDF) and two new email templates: **Customer: order received**, **Customer: payment received**. The admin is notified of every payment; a paid order that can't be completed raises a critical notification.
- **Orders via the API:** `GET/POST /orders`, `POST /orders/{no}/paid` (`orders:read`, `orders:write` permissions). Take orders on your own site and leave payment to NonePanel or to your own payment system.

**New: API**
- `GET /packages` returns the package description (TR/EN).
- Account creation and account detail responses include `connection`: customer panel URL, SFTP host and port, nameservers and, if email is installed, webmail and IMAP/POP3/SMTP servers. Your billing system can show customers their connection details directly.

**Security**
- **Delayed deletion via the API:** `DELETE /accounts/…` no longer deletes at once; it suspends the account, shows it as "will be deleted on …" in the Accounts list and notifies you. Default 7 days; activating it in that time cancels the deletion.
- **Per-key hourly bulk limit** (default 20 account creations / suspensions / deletions per hour). When exceeded, requests are refused with `429 bulk_limited` for an hour and you get a critical notification. Loosening these protections requires two-factor verification.
- **Billing preset:** the recommended permissions for a billing system in one click (no delete permission, IP restriction required).

**Changes**
- On the overview, the **Network** card moved into the **Server** card; **Recent actions** sits next to MariaDB. The centre of the "Server is live" card now shows a server icon.
- Billing and Payments pages added to the guide; the API, Packages, Accounts and Overview pages updated.

**Fixes**
- The welcome email and API response showed SFTP port 22 even on servers with a changed SSH port; they now show the real port.
- A user's rate limits on different pages shared one counter (e.g. uploading many files could briefly block opening phpMyAdmin); each limit now has its own counter.

## 0.1.6 — 2026-12-29

**Changes**
- **The overview was reorganised.** It now has 13 cards instead of 17; no information or button was removed:
  - **Server health** and **Quick look** are one card: with no problems, the score and counts fit on one row; items that need attention open below.
  - The **Running jobs** card only appears while a background job is running; otherwise the greeting line says "No background jobs running".
  - **Services** spans the full width, three services per row. Tab order: System, Web and PHP, Database, Email. A tab with few services no longer leaves empty space.
  - **Server information**, **System information** and **Updates** are merged into one **Server** card.
- Saved card layouts are kept: merged cards drop out of the layout on their own; order, hidden and collapsed cards stay as they were.
- The licence note in the README is simpler: who has to share source code, and when, as a short list.

## 0.1.5 — 2026-12-29

**New**
- **Unencrypted cloud backup option.** When you add a Google Drive / OneDrive destination you choose how backups are stored: **encrypted** (recommended; can't be opened without the encryption key) or **unencrypted**. On an unencrypted destination each backup is a `.tar.gz` archive you can download and open without NonePanel; there's no key to lose. Choosing unencrypted states the risk plainly and asks for confirmation. Retention (daily/weekly/monthly) and restore work the same for both.
- In the cloud backup list the date column says "newest first", and each account's newest backup carries a **newest** label.

**Changes**
- The **Services** card on the overview has tabs again, but only four: Web and PHP, Database, Email, System (DNS, FTP and system services together). Services with a problem are shown separately above the tabs, and a tab with a problem gets a red dot. The selected tab is remembered.
- A collapsed overview card now shrinks itself; before, only its contents were hidden and the card kept its height.
- On the customer panel's **Backups** page, the confusing "Automatic backup: Off" is replaced by a **Server backup (managed by your hosting provider)** box: when on, its time and retention; when off, it says only the hosting provider can turn it on and that the customer can back up to their own Drive / OneDrive account.

**Fixes** (found in live server tests)
- A database restore from the cloud quarantined and dropped the current database even when the dump in the backup was unreadable or empty. The dump is now downloaded to the server and checked first; if something is wrong, the current database is left untouched.
- An "all files" restore stopped at read-only files (Dovecot's `dovecot-uidvalidity` files). These are now restored too, and the permissions of read-only files that aren't in the archive are kept.
- A single-file restore from an encrypted cloud backup failed with "not a tar archive"; fixed.

## 0.1.4 — 2026-12-29

**New**
- The overview is split into cards: drag a card by the handle left of its title to reorder it, collapse or hide it, and bring it back or restore the default layout from the **Cards** menu. The layout is saved per admin.
- New overview cards: **health score** with a needs-attention list (a direct button on each item; snooze for 24 hours or 7 days), at a glance (accounts, domains, mailboxes, databases, processes, mail queue), **Watchdog**, security summary, maintenance and backup, top processes, disks. The old alert strips at the top moved into the attention list.
- The Services card is one list without tabs: problems first, then groups; as tall as the "Server is live" card.
- **Watchdog:** checks every minute for services that stopped unexpectedly and restarts them. If a service doesn't come back after 3 tries in an hour, it alerts you (notification and email) and stops trying. It leaves services you stopped by hand alone and can be paused from its card.
- **Server tools** page (under Server operations): processes (search, sorting, live; confirmed stopping with two-factor for root processes and force stops; core system processes are protected), listening ports and which process listens, hardware (CPU, memory, disks, network cards, BIOS), daily traffic for the last 30 days.
- **FFmpeg** component with two options: limited (official EPEL repository; no H.264/H.265) or full (adds the RPM Fusion repository, every format). Only one can be installed.
- The customer overview is split into cards too (drag, collapse, hide). New cards: needs attention (SSL, quota, undelivered mail, backup, app updates), **Outgoing mail** (messages sent from the account's own domains that couldn't be delivered; retry or delete), backups, apps.
- The REST API grew: new endpoints and abilities for domains, SSL, DNS records, databases, mailboxes, backups and running jobs. `billing_cycle`, `expires_at` and `notify` when creating an account; new `renew` (extends the term and unsuspends an account suspended because it expired) and `activation` endpoints.
- **Idempotency-Key** in the API: if the connection drops, the same request isn't processed twice and the first response comes back. The per-minute request limit can be set per key; `Retry-After` when it's exceeded.
- **Webhooks:** account creation, suspension, unsuspension, package changes, deletion and panel notifications are sent to your address as signed (HMAC-SHA256) requests; failed deliveries are retried. HTTPS only; private networks and the server itself are blocked.
- Account activation for **automatic accounts after payment**: with API `notify: "activation"` the customer gets a one-time "set your password" link valid for 48 hours instead of a password (new template: "Customer: account activation").

**Security**
- **Customer panel in its own process.** The customer panel (4644) now runs in a separate PHP process pool under its own system user (`nonepanel-c`), with its own encryption key and its own database user that can reach only a few tables. It can't read the NoneCore certificate, the panel's settings file or the admin tables (admins, API keys, webhooks, support tickets, other accounts). It requests everything through a broker with the session token the admin side issues at login; the account is always taken from that token. Even if a flaw allowed running code in the customer panel, no admin operation is possible and accounts without an open session can't be touched. Login, two-factor authentication, admin sign-in and account activation are handled on the admin side. What customers can do hasn't changed. Open customer sessions end with the update; customers sign in again.
- Open customer panel sessions of a suspended account are closed immediately. When customers change their password, their other sessions are closed as well.
- The watchdog now also monitors Valkey (the spam filter's cache; in the security test it didn't come back on its own after extreme memory pressure).

**Fixes**
- The hostname DNS check looked at the server's own `/etc/hosts` and wrongly reported the name as correct; it now asks public DNS servers only. SSL pre-checks were fixed the same way.
- If the server goes down or the job is interrupted while an update is being installed, NoneCore now rolls the half-finished install back to the restore point on startup (before, it only said "interrupted").
- When memory runs out, account processes (PHP, cron, terminal, apps) are chosen first; SSH, NoneCore, the firewall, databases and the web server are protected. An account's own memory limit already only affected that account; this keeps the server up when the accounts' combined limits exceed the RAM.
- Errors while connecting Google Drive / OneDrive were unreadable (only "HTTP 403: {" was shown). The service's actual reason and what to do are now shown; for example, where to enable the Drive API when it's disabled in the Google Cloud project.
- The WAF audit log couldn't be rotated (logrotate failed every night); the log could grow and fill the disk.
- SELinux: a harmless denial the WAF wrote to the audit log on every nginx start is silenced.

## 0.1.3 — 2026-12-28

**New**
- "Server is live" card on the overview: every service orbits the server as a dot. Dot color shows the service's state and size its memory; rotation speed follows CPU load and moving dots follow network traffic; the motion stops if NoneCore doesn't answer. The Services card is now half width.
- If the hostname doesn't point to this server in DNS, the overview shows a warning; when the zone is on this server, **Add the record** adds the A record in one click. The check uses public DNS servers.
- Newly created DNS zones get the hostname's A record automatically when the server's name is under that zone.
- **Check now** on the Updates page also checks for a new NonePanel version.
- The Google Drive app registration guide was rewritten: direct links to each Google page, a Branding step and optional brand verification (your own name and logo on the consent screen).

**Fixes**
- Removing an app installed at a domain's root left an empty folder that answered 403; the "site ready" page is now put back.
- The steps table in the installation guide showed as plain text.

## 0.1.2 — 2026-12-28

**New**
- New installation screen: questions come first (components to install, nameservers, panel admin), then the installation runs to the end without asking. Each step is one line with a spinner and the elapsed time; details go to the log, and the last lines are shown if something fails.
- Choose components during installation: email, FTP and the web application firewall are ticked by default; ClamAV, PostgreSQL, Apache compatibility mode, extra Python versions, ImageMagick and WP-CLI are optional.
- Nameservers during installation: the hostname's domain gets a zone; the hostname, ns1 and ns2 point to the server.
- Installation summary (on screen and in /root/nonepanel-kurulum.txt): panel addresses, admin, components, how MySQL root is used, what's left to do in DNS (glue, nameservers, A record, reverse DNS) and first steps.
- SSH login screen: signing in as root over SSH shows the version, update notice, panel addresses, services, disk, memory and number of accounts.
- Installation guide: installing AlmaLinux 10 and a partitioning table by disk size; the DNS section was rewritten.
- A noneserver.com link at the bottom of the menu.
- After creating an account the details can be downloaded (.txt) or emailed to the customer (new template: "Customer: account details"). The server and panel address given to customers is the panel's certified name.
- After an application is installed, its admin address, username and password are shown once in the log window.
- If the latest Drupal or Laravel needs a newer PHP than the account's (Drupal 12 → PHP 8.5), the newest version that runs on that PHP is installed.
- FTP details show the account's own domain as the server (the server name is listed as a second option without the certificate prompt).
- In the customer panel the "new reply" marker of a support ticket clears once the reply is read (it no longer waits for the ticket to close).
- Language choice during installation (Türkçe / English): the installer screen, summary and checks use the chosen language, and it becomes the panel's default language. `--lang=tr|en` picks it without asking.
- New accounts get an "Email the account details to this address" option (on by default): the details go to the customer as soon as the account is created.
- FTPS domain certificates (SNI): when a customer types their own domain in the FTP client, that domain's SSL certificate is served and there's no certificate prompt. Names without a certificate get the server's certificate.
- Quarantined files no longer count toward the account's disk and file quota (they are owned by root and handed back on restore). Existing quarantine entries are converted automatically.

**Fixes**
- On a server with the Email component installed and no accounts yet, the panel answered 502 after a reboot (the webmail socket's folder wasn't created at boot).
- If the hostname didn't resolve in DNS yet, the installer waited 15–20 seconds at every step; the server's name is now written to /etc/hosts.
- The password prompt's screen codes ended up in the installation log.
- Files in the installation package appeared to belong to another user instead of root.
- WordPress and WooCommerce installs stopped with "Could not open input file: …/wp-cli.phar" (the WP-CLI folder was readable by root only).
- Drupal installs stopped because Drush 15 changed its entry file.
- The dashboard said "Not set" for nameservers even when they were set.
- Harmless PHP warnings showed up in the PrestaShop install log.
- Some email templates' previews didn't open.
- Unclear wording on the new account screen ("Building the cage") was fixed.

## 0.1.1 — 2026-12-25

**New**
- One-click app installer (root and customer panel): WordPress, WooCommerce, OpenCart, PrestaShop, Joomla, Drupal, Laravel, Nextcloud, phpBB. Downloaded from the official source with checksum verification; installed on the main domain or a subfolder with the database created automatically. New versions are announced, a backup is taken before updating and it rolls back if something goes wrong.
- AutoSSL: domains without a certificate get a Let's Encrypt certificate as soon as they point to this server (when an account or domain is added, when the IP changes, and every hour). A certificate removed by hand isn't re-issued; it can be turned off in SSL settings.
- Sending through external SMTP: on servers that can't get a PTR record, email can go out through Gmail / Google Workspace, Microsoft 365, Brevo, Amazon SES, Mailgun, SendGrid, Zoho or your own SMTP server; all mail or only chosen domains. The connection and password are tested when saving, and a test message can be sent.
- A domain's email at Google Workspace, Microsoft 365 or another provider (root and customer panel): MX, SPF and, where needed, autodiscover records are written in one click and mailboxes can't be created here; switching back to the server's email is one click too.
- Reverse DNS (PTR) warning on the Email page: if the record is missing or wrong it explains why mail is rejected and which record to ask your provider for.
- Account-specific limits without a package ("Custom"); a separate section on the Packages page.
- A one-time reminder on the overview for components that aren't installed (email, FTP, malware scanning, WAF, PostgreSQL).
- FAQ and troubleshooting page on nonepanel.noneserver.com.

**Fixes**
- When an account moves to a dedicated IP, the site keeps answering on the old address for 2 hours (it used to disappear at once because of DNS caches).
- Assigning an IP only switches DNS records of the account's own domains; the server's own names (e.g. `none.` / `mail.`) are no longer moved.
- Opening the customer panel with the site's own name (`example.com:4644`) no longer gives "421 Misdirected Request" or an HSTS certificate error after SSL: it redirects to the panel address.
- Links in notifications go to the address you used for the panel instead of the IP.
- Installation: SELinux blocking the panel ports, missing `vendor/` and cache table errors, and the 403 page when opened by IP are fixed.
- Bigger buffer for Livewire requests in the panel's nginx (`client_body_buffer_size`).
- The username suggestion works again when typing a domain in the new account form.
- Size and number formats in the English interface ("2. GB", "150 B") are fixed; non-secret fields are no longer masked in the audit log.

## 0.1.0 — 2026-12-22 · first public release

- Account isolation: separate Linux user, per-account PHP-FPM and systemd cage, resource limits, per-account outbound firewall, SFTP chroot
- Root and customer panels; packages, account features, billing periods and automatic suspension
- Domains, redirects, web server rules, Apache (.htaccess) mode; Let's Encrypt (wildcard included) and your own certificates
- Multiple PHP versions, per-account extensions and php.ini, PHP mail(); MariaDB and PostgreSQL, phpMyAdmin
- Email (Postfix, Dovecot, Rspamd, Roundcube), DNS (PowerDNS, DNSSEC, secondary DNS, Cloudflare)
- Backups (local and encrypted Google Drive / OneDrive), monitoring, alerts, migration from CWP
- Security: mandatory 2FA, automatic IP banning, country blocking, WAF, malware scanning
- Python apps, Git deployment, file manager, terminal, cron, FTP
- REST API, MCP and an AI assistant; signed updates with automatic rollback
- English and Turkish interface
