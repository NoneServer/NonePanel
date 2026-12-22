# Installing NonePanel

This guide covers installing NonePanel on an empty server, the first settings and troubleshooting.
Türkçe: [KURULUM.md](KURULUM.md)

> NonePanel is currently **0.x (development)**. Install and try it on a test server before hosting customers.

## 1. Requirements

| | Required | Note |
|---|---|---|
| Operating system | **AlmaLinux 10** (minimal), x86_64 | Clean install. No other panel (CWP, cPanel, Plesk, DirectAdmin, CyberPanel…) |
| CPU | 2 cores | Fewer gives a warning |
| RAM | **at least 2 GB** | 4 GB recommended; 4 GB+ with email and virus scanning |
| Disk | at least 10 GB free on `/` | Account files live in `/home` |
| **/home** | **Separate partition, XFS** | Required for account disk quotas. Create `/home` as its own partition when installing the OS. If your provider's image doesn't have it, use custom partitioning or ask support |
| Hostname | Fully qualified (FQDN), e.g. `node1.example.com` | `hostnamectl set-hostname node1.example.com` |
| IP | Static | More IPs can be added later in the panel; IPv6 is supported |
| SELinux | Enforcing | The AlmaLinux default; don't disable it |
| Network | Outbound internet | Installation and updates download packages |

The installer checks all of this before changing anything (**preflight**). If something blocking is missing it tells you what to do and stops. You can also run only the check (see step 3).

### Ports

If your provider has its own firewall or security group, open these ports there too. The server's own firewall is configured by the installer and the panel.

| Port | For | When |
|---|---|---|
| 22/tcp | SSH (the port can be changed in the panel) | always |
| 80, 443/tcp | Websites, Let's Encrypt | always |
| 4643/tcp | Root (admin) panel | always |
| 4644/tcp | Customer panel | always |
| 53/tcp+udp | DNS (if domains use this server as nameserver) | always |
| 25, 465, 587/tcp | Receiving and sending email | once the Email component is installed |
| 993, 995 (143, 110)/tcp | IMAP, POP3 | once the Email component is installed |
| 21, 30000–30100/tcp | FTP (encrypted only) | once the FTP component is installed |

> Many cloud providers block outbound port **25**. If the server will send email, ask your provider to open it.

## 2. DNS before installing

- Create an **A record** for the hostname (e.g. `node1.example.com`) pointing to the server's IP. The panel certificate (Let's Encrypt) and email use it.
- If the server will send email, have your provider set the IP's **reverse DNS (PTR)** to the hostname.
- If domains will use this server as their nameserver, register `ns1.example.com` and `ns2.example.com` as **glue (child nameserver) records** at your registrar with the server's IPs. After installing, enter the same names in the panel (DNS → Nameserver settings).

None of this blocks installation; it can be done later.

## 3. Install

Connect to the server as **root** (SSH) and run:

```bash
cd /usr/local/src
curl -fsSLO https://nonepanel.noneserver.com/install.sh
sh install.sh
```

**If noneserver.com is unreachable**, download the same script straight from GitHub; the release package comes from GitHub anyway and its signature is verified:

```bash
cd /usr/local/src
curl -fsSLo install.sh https://github.com/NoneServer/NonePanel/releases/latest/download/nonepanel-install.sh
sh install.sh
```


The script:

1. Checks the system (root, AlmaLinux 10, x86_64).
2. Downloads the latest release information and **verifies its signature**. Every NonePanel release is signed with a key the developer keeps offline; if the signature doesn't match or the package was modified (size, SHA-256), it stops without installing anything.
3. Extracts the package to `/usr/local/src/nonepanel-<version>` and starts the installation.

Installation takes 10–20 minutes depending on the connection. Steps are shown on screen and in `/var/log/nonepanel/install-<time>.log`:

| Step | What it does |
|---|---|
| Preflight | The requirements above |
| NoneCore | The server agent (a service that runs as root and only performs allowed operations) and the `nonepanel` command |
| 10 | `/home` disk quota |
| 20 | Certificates between the panel and NoneCore |
| 30 | Web server (nginx), PHP, MariaDB, the panel, firewall |
| 35 | Panel code |
| 40 | Account infrastructure (sandbox, resource limits, SFTP) |
| 45–65 | Scheduled jobs, SSL, phpMyAdmin, DNS (PowerDNS), backups |
| Verification | About 40 checks; problems are shown as `[FAIL]` |

### Reboot request

If the `/home` quota is enabled for the first time, the installer says **"/home quota will be enabled after a reboot"** and stops. Reboot and continue where it stopped:

```bash
reboot
# after reconnecting:
cd /usr/local/src/nonepanel-*/ && ./installer/install.sh --from=20
```

### Admin account

At the end the installer asks for the panel admin (name, email, password). If you skipped it or installed with `--yes`, create it later:

```bash
cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan panel:admin-create
```

### Options

| | |
|---|---|
| `sh install.sh --yes` | No questions (skips creating the admin) |
| `./installer/install.sh --from=40` | From the package folder, continue from a given step (steps can be re-run) |
| `NP_BASE=https://mirror.example.com/nonepanel sh install.sh` | Get release information from another address (mirror); the signature is still checked |
| `NP_FILE=/root/nonepanel-0.2.0.tar.gz sh install.sh` | Install from a package on the server without downloading. If `nonepanel.json` and `nonepanel.json.sig` are next to it, the signature is checked |

Preflight only: after extracting the package `bash installer/preflight.sh`; after installation `nonepanel preflight`.

## 4. First login

1. Open the address printed at the end: `https://SERVER_IP:4643`. The panel starts with its own certificate created during installation, so the browser warns on first visit. If the address is right, continue. The warning goes away once you get a Let's Encrypt certificate for the panel (below).
2. Sign in with the admin email and password.
3. **Two-factor authentication is required**: scan the QR code with an authenticator app (Google/Microsoft Authenticator, Aegis…), enter the code, and **save the recovery codes somewhere safe**.

The customer panel is at `https://SERVER_IP:4644`; customers sign in with their account username or domain.

The **?** button at the top right of every page opens the guide for that page.

## 5. First settings

1. **Server tools → Server name:** check the hostname and time zone, and **get a Let's Encrypt certificate for the panel** (the hostname needs an A record). Then open the panel at `https://node1.example.com:4643` without warnings.
2. **Security → Allow list:** add your own static IP, if you have one. Automatic blocking bans IPs that try wrong passwords repeatedly for a while; addresses on the allow list are never blocked.
3. **Security → SSH settings:** if you sign in with a key, turn off root password login (changes are applied with a confirmed trial first, so you can't lock yourself out).
4. **Notifications → Email settings:** enter SMTP and send a test so notifications reach you.
5. **DNS → Nameserver settings:** enter ns1/ns2 if domains will use this server as nameserver.
6. **Services → Components:** install what you need — Email (Postfix, Dovecot, Rspamd, Roundcube webmail), FTP, PostgreSQL, ClamAV virus scanning, web application firewall (ModSecurity), Apache compatibility mode, extra Python versions, WP-CLI…
7. **Accounts → Packages:** create the resource packages for your customers (disk, domains, mailboxes, CPU/RAM limits…).
8. **Backup:** turn on automatic backups and, if possible, add an off-server destination (External backup: Google Drive or OneDrive, encrypted).
9. Create the first account (**Accounts → New account**). For accounts coming from another server (e.g. CWP), use **Accounts → Migrate from old server**.

## 6. Updating

When a new NonePanel version is out, the panel sends a notification. Read the release notes on the **Updates** page and press **Update**. A restore point is created first; if installation or the health check fails, the panel rolls back to the previous version on its own. You can also roll back to one of the last 3 restore points yourself.

If the panel doesn't open, over SSH:

```bash
nonepanel update                    # installed version, new version, restore points
nonepanel update apply              # install the latest version
nonepanel update rollback <point>   # roll back
```

Operating system package updates (dnf) are on the same page; install security updates regularly.

## 7. Troubleshooting

| | |
|---|---|
| `nonepanel status` | Server summary and service status |
| `nonepanel preflight` | Run the preflight again |
| `bash /usr/local/src/nonepanel-*/installer/verify.sh` | Installation verification (about 40 checks) |
| `/var/log/nonepanel/install-*.log` | Installation logs |
| `journalctl -u nonecore -n 100` | NoneCore log |
| `journalctl -u 'nonepanel-selfupdate-*'` | Panel update log |
| `nonepanel audit -n 50` | Recent operations (who, what, result) |

Common issues:

- **Installation stopped at a step:** fix the error shown on screen and in the log, then continue in the same folder with `./installer/install.sh --from=<step>`. Steps can be re-run; existing data is kept.
- **"/home is not a separate partition":** reinstall the OS with `/home` as a separate XFS partition. Quotas can't be added afterwards.
- **I can't reach the panel (timeout):** your IP may have been blocked automatically (repeated wrong passwords). From the server console: `nft delete element inet nonepanel_guard block4 { YOUR_IP }`, or wait for the block to expire (60 minutes by default). For good: add your IP under **Security → Allow list**.
- **Let's Encrypt fails:** the domain's A record must point to this server and port 80 must be reachable from outside.
- **Email isn't delivered outside:** check whether your provider blocks port 25 and check the reverse DNS (PTR) record.

## 8. Uninstalling

NonePanel configures many parts of the system (web server, PHP, database, firewall, SELinux rules); there is no complete and safe uninstaller yet. To leave the panel, back up the accounts (Backup) and reinstall the OS.

## Security

If you find a security issue, please don't open a public issue; report it to the address in [SECURITY.md](../SECURITY.md).
