<div align="center">

<img src="site/assets/img/logo.svg" width="72" height="72" alt="NonePanel">

# NonePanel

**A secure, isolation-first hosting control panel — for AlmaLinux 10**

[![License: AGPL-3.0](https://img.shields.io/badge/license-AGPL--3.0-E5262E)](LICENSE)
[![AlmaLinux 10](https://img.shields.io/badge/AlmaLinux-10-0F4266)](https://almalinux.org)
[![Latest release](https://img.shields.io/github/v/release/NoneServer/NonePanel?label=release&color=2BB673)](https://github.com/NoneServer/NonePanel/releases/latest)
[![Guide](https://img.shields.io/badge/guide-nonepanel.noneserver.com-17151F)](https://nonepanel.noneserver.com/en/guide/)

[Türkçe](README.md) · **English** · [Website](https://nonepanel.noneserver.com/en/) · [Install](docs/INSTALL.md) · [User guide](https://nonepanel.noneserver.com/en/guide/)

<img src="site/assets/img/shots/root-dashboard-en.webp" alt="NonePanel root panel" width="900">

</div>

---

On shared hosting the real risk is the neighbour: a hole in one site affects everyone on the server. NonePanel is built
around that. **Every account runs in its own cage**; even if one site is compromised, it cannot reach its neighbours,
the server or the panel. Even the web app running the panel is not root: root on the server belongs only to the
**NoneCore** agent, which performs allowlisted operations only and writes each one to the audit log.

## Install

On a clean **AlmaLinux 10 minimal** (x86_64) server, as root:

```bash
cd /usr/local/src
curl -fsSLO https://nonepanel.noneserver.com/install.sh
sh install.sh
```

<details>
<summary>If noneserver.com is unreachable: the same script from GitHub</summary>

```bash
cd /usr/local/src
curl -fsSLo install.sh https://github.com/NoneServer/NonePanel/releases/latest/download/nonepanel-install.sh
sh install.sh
```
</details>

| Requirement | |
|---|---|
| OS | AlmaLinux 10 minimal, x86_64, clean install (no other panel) |
| Memory | 2 GB minimum, 4 GB recommended (4 GB+ with email and malware scanning) |
| Disk | at least 10 GB free on `/`; a **separate XFS `/home` partition** (for account disk quotas) |
| Network | static IP, fully qualified hostname (e.g. `node1.example.com`), internet access |

The installer checks the server first; if something blocking is missing it tells you what to do and stops **without
changing anything**. If the release's **Ed25519 signature** does not verify, nothing is installed. Details, ports,
first steps and troubleshooting: [docs/INSTALL.md](docs/INSTALL.md).

After installing: root (admin) panel at `https://<server>:4643`, customer panel at `https://<server>:4644`.

## Features

**Security and isolation**
- Each account is its own Linux user with its own PHP-FPM pool in a systemd cage (read-only system, `NoNewPrivileges`, CPU / RAM / process / I/O limits), SFTP chroot
- Per-account outbound firewall (nftables): sites cannot send mail directly or reach the panel agent; a suspended account loses all outbound access
- Mandatory two-factor admin login, automatic IP banning (SSH, panel, email, webmail, FTP), country blocking, block / allow lists
- Web application firewall (ModSecurity + OWASP CRS), ClamAV malware scanning and quarantine, strict Content Security Policy, SELinux enforcing
- Consistency checks, audit log, panel sessions and password policy

**Hosting**
- Two panels: root (admin) and customer; packages or account-specific limits, per-account features, allowed PHP versions, billing periods and automatic suspension
- Domains, addon and sub domains, redirects, access protection, web server rules, optional Apache (.htaccess) mode
- Let's Encrypt (wildcard included) and AutoSSL: a certificate is issued as soon as a domain points to the server; your own certificates (CSR generated in the panel), automatic renewal
- One-click app installer: WordPress, WooCommerce, OpenCart, PrestaShop, Joomla, Drupal, Laravel, Nextcloud, phpBB — from the official source with checksum verification; new-version notices and updates with a backup first
- IP management: shared and dedicated IPs; on an IP change DNS records are switched and the site keeps answering on the old address for 2 hours
- Multiple PHP versions, per-account extensions and `php.ini` settings, PHP `mail()` (rate-limited and tied to the account)
- MariaDB and PostgreSQL: databases, fine-grained privileges, one-click phpMyAdmin (temporary user), remote access
- Email: Postfix, Dovecot, Rspamd (spam, DKIM), Roundcube; `mail.yourdomain.com` per domain, forwarding, quotas, sending limits, reverse DNS (PTR) check; optional sending through external SMTP (Gmail / Google Workspace, Microsoft 365, Brevo, Amazon SES, Mailgun, SendGrid, Zoho); one-click DNS for domains whose mailboxes are at Google Workspace or Microsoft 365
- DNS: PowerDNS, record templates, DNSSEC, secondary DNS, reverse DNS, Cloudflare
- Python apps, Git deployment, file manager, web terminal, cron jobs, encrypted FTP — all inside the account's cage

**Management**
- Daily local backups, encrypted Google Drive / OneDrive backups; file or database level restore (customers can restore their own)
- Monitoring (CPU, memory, disk, network, site uptime) and email alerts
- Migration from an old CWP server over SSH or from a backup archive (the root password never enters the panel)
- REST API and an MCP server (manage from clients like Claude Desktop or Cursor), permissions per key
- AI assistant with your own Claude, OpenAI or Gemini key; it shows an approval card before any change
- Signed updates: one click in the panel, automatic rollback (database included) if something goes wrong
- English and Turkish interface, light / dark theme, your own brand name, logo and colour

## Screens

| Accounts | Customer panel |
|---|---|
| <img src="site/assets/img/shots/root-accounts-en.webp" alt="Accounts"> | <img src="site/assets/img/shots/cust-dashboard-en.webp" alt="Customer panel"> |
| **Web application firewall** | **Light theme** |
| <img src="site/assets/img/shots/root-waf-en.webp" alt="Web application firewall"> | <img src="site/assets/img/shots/root-dashboard-light-en.webp" alt="Light theme"> |

More: [nonepanel.noneserver.com](https://nonepanel.noneserver.com/en/)

## Architecture

```
 browser ──HTTPS──▶ nginx ──▶ NonePanel (Laravel + Livewire, unprivileged user)
                                  │  mTLS (TLS 1.3), defined operations only
                                  ▼
                             NoneCore (Go, root) ──▶ accounts, nginx, PHP-FPM, MariaDB, DNS, email, firewall …
                                  └──▶ audit log (every operation: who, what, when, result)
```

| Component | Directory | Technology | Role |
|---|---|---|---|
| **NonePanel** | [`panel/`](panel) | Laravel, Livewire, Alpine, Tailwind | Root and customer panels (runs unprivileged) |
| **NoneCore** | [`core/`](core) | Go (static binary) | The only root component; validates parameters and runs allowlisted operations |
| Installer | [`installer/`](installer) | Bash | Preflight, install, verification, release bundle |
| Packaging | [`packaging/`](packaging) | systemd, SELinux | Units, policy, release keys |
| Site | [`site/`](site) | static (GitHub Pages) | Website and guide, generated from the panel's built-in guide |

Details: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) · NoneCore operations: [docs/NONECORE-OPS.md](docs/NONECORE-OPS.md) ·
API: [docs/api/openapi.yaml](docs/api/openapi.yaml)

## Updating

When a new version is out, the panel shows it on the **Updates** page (it checks every 6 hours); root installs it with
one click. Releases are signed with Ed25519 and the server verifies the signature and the package's SHA-256. If the
panel or its services do not come up healthy after an update, it rolls back automatically to the previous version and
to the panel database as it was at update time. Customer sites, databases and mailboxes are not touched.

## Development

```bash
core/build.sh                  # NoneCore (static Go binary)
installer/build-bundle.sh      # release bundle → dist/
python3 tools/site_build.py    # website and guide → site/
```

Translations: [docs/I18N.md](docs/I18N.md). Before contributing, please open an issue describing what you want to change.

## Security

If you find a vulnerability, please **do not open a public issue**; use this repository's **Security → Report a
vulnerability** link or write to the address in [SECURITY.md](SECURITY.md).

## License

[GNU AGPL-3.0](LICENSE) © NoneServer

- You can install, use and change NonePanel for free.
- If you use it as it is, you have no obligations.
- If you change the code and offer your version to others as a service (for example, as a panel for your
  customers), you must share the source of your changes under the same license.
