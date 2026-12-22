# Changelog

Versions follow [semantic versioning](https://semver.org/). The panel shows new versions and these notes on the Updates page.
Türkçe: [CHANGELOG.md](CHANGELOG.md)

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
