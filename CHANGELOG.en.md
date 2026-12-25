# Changelog

Versions follow [semantic versioning](https://semver.org/). The panel shows new versions and these notes on the Updates page.
Türkçe: [CHANGELOG.md](CHANGELOG.md)

## 0.1.1 — in preparation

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
