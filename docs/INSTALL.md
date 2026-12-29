# Installing NonePanel

This guide covers installing NonePanel on an empty server, the first settings and troubleshooting.
Türkçe: [KURULUM.md](KURULUM.md)

> NonePanel is an actively maintained open-source project. Updates arrive from the panel in one click with signature verification, and a rollback point is taken before every update. If you find a problem, report it on [GitHub](https://github.com/NoneServer/NonePanel/issues).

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

### Downloading AlmaLinux 10

If your provider offers a ready **AlmaLinux 10** image you can use it (just make sure `/home` is a separate partition). If you install the server yourself, download the official **minimal** ISO:

| | |
|---|---|
| **AlmaLinux 10 minimal (x86_64)** | [AlmaLinux-10-latest-x86_64-minimal.iso](https://repo.almalinux.org/almalinux/10/isos/x86_64/AlmaLinux-10-latest-x86_64-minimal.iso) — about 1.5 GB; the link always fetches the latest 10.x release |
| Checksum file | [CHECKSUM](https://repo.almalinux.org/almalinux/10/isos/x86_64/CHECKSUM) |
| Other options and mirrors | [almalinux.org/get-almalinux](https://almalinux.org/get-almalinux/) |

NonePanel doesn't distribute ISOs; the links go to AlmaLinux's own servers.

**Verify the download.** The value must match the `AlmaLinux-10-latest-x86_64-minimal.iso` line in the `CHECKSUM` file:

```powershell
# Windows (PowerShell)
Get-FileHash .\AlmaLinux-10-latest-x86_64-minimal.iso -Algorithm SHA256
```

```bash
# Linux / macOS
sha256sum AlmaLinux-10-latest-x86_64-minimal.iso
```

**Getting the ISO onto the server:**

- **Rented dedicated server:** mount the ISO as "virtual media" in the provider's remote console (IPMI, iDRAC, iLO, KVM) and boot from it. Many providers will mount it for you; ask support.
- **Your own machine:** write the ISO to a USB stick (on Windows with [Rufus](https://rufus.ie/) or [balenaEtcher](https://etcher.balena.io/), "DD image" mode) and boot the server from USB.
- **Virtual machine (Hyper-V, VMware, Proxmox, VirtualBox):** attach the ISO to the virtual drive. On Hyper-V use a Generation 2 machine with the Secure Boot template "Microsoft UEFI Certificate Authority".

> **CPU:** the standard x86_64 build of AlmaLinux 10 needs an **x86-64-v3** CPU (Intel Haswell / Xeon E5 v3 and newer, AMD Zen and newer). On older CPUs the installer won't start. AlmaLinux has a separate `x86_64_v2` build for those, but NonePanel hasn't been tested on it.

### Installing AlmaLinux 10

If you install AlmaLinux 10 from the ISO (minimal or DVD) on the server's console, in the installer:

1. **Software Selection:** *Minimal Install*. Don't add software; NonePanel installs what it needs.
2. **Network & Host Name:** turn the network on and enter the full hostname (e.g. `srv.example.com`). The IP must be static.
3. **Time & Date:** pick the time zone; keep network time on.
4. **Root Password:** set a strong password and tick **Allow root SSH login with password**. You need it to start the installation over SSH; you switch to key login from the panel later.
5. **Installation Destination:** select the disk → **Custom** → **Done**. Keep the **LVM** scheme; start with **Click here to create them automatically**, then adjust the sizes as in the table below. `/backup` isn't in the drop-down list: when adding it with **+**, type it into the mount point box. Every partition's file system should be **xfs**.
6. KDUMP can be turned off. Leave SELinux alone.

**Partitioning (by disk size):**

| Disk | `/` | `/backup` | `/home` | Note |
|---|---|---|---|---|
| 80 GB | 25 GB | — | the rest | Send backups off the server (Google Drive, OneDrive, another server) |
| 160 GB | 40 GB | 30 GB | the rest (~85 GB) | |
| 320 GB | 40 GB | 60 GB | the rest | |
| 500 GB | 60 GB | 100 GB | the rest | |
| 1 TB or more | 60–80 GB | 20% of the disk | the rest | |
| Two disks | on the first disk as above | the whole second disk | | Or make the two disks RAID1 and partition them as one |

In every case also: `/boot` 1 GB; `/boot/efi` 600 MB (UEFI; on BIOS a 1 MB `biosboot` instead, the installer suggests the right one); `swap` 4 GB.

- **`/`**: the system, the panel, PHP versions, **MariaDB databases** (`/var/lib/mysql`) and logs. If you expect very large databases, make `/` bigger.
- **`/home`**: the accounts' websites and mailboxes. Disk quotas apply here; it **must be a separate XFS partition**, otherwise the installer stops.
- **`/backup`**: the default folder for the panel's on-server backups. As a separate partition, full backups can't fill `/` and stop MariaDB. Without it, backups are kept on `/`.

## 2. DNS

If the hostname is `srv.example.com` there are two ways:

**A) DNS on this server (recommended).** The installer asks: "Should this server be a nameserver?" If you say yes, it creates the `example.com` zone; `srv.example.com`, `ns1.example.com` and `ns2.example.com` point to the server's IP. All you do is, once, at the domain's **registrar**:

1. **Host / glue / child nameserver records:** `ns1.example.com` → server IP, `ns2.example.com` → server IP (use a second IP for ns2 if you have one).
2. **The domain's nameservers:** `ns1.example.com` and `ns2.example.com`.

The change can take 15 minutes to 48 hours to spread. **DNS → zone → Check** in the panel shows the state. You can do this before or after installing.

**B) DNS elsewhere** (registrar, Cloudflare…). Answer no and create an **A record** for `srv` pointing to the server's IP where the DNS is managed.

Either way:

- The panel certificate (Let's Encrypt) can be issued once the hostname points to this server. Until then the panel opens at `https://SERVER_IP:4643`.
- If the server will send email, have your server provider set the IP's **reverse DNS (PTR)** to the hostname (`IP → srv.example.com`). Otherwise outgoing email may land in spam.

None of this blocks installation. The summary at the end of the installation shows what's done and what's left.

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

**Questions are asked first**, then the installation runs to the end without any; you don't need to stay at the screen:

0. **Dil / Language:** the language of the installer screen and the panel's default language, Turkish or English (change it later in the panel under **Profile → Language**; each user can also pick their own).
1. **Components to install:** a checklist. Email, FTP and the web application firewall (WAF) come ticked; toggle by number (e.g. `4` or `4 5`), `a` all, `n` (or `h`) none, Enter to continue. All of them can also be installed or removed later under **Services → Components**.
2. **Nameservers:** whether the hostname's domain should live on this server (see section 2).
3. **Panel admin:** name, email, password (at least 12 characters, letters and digits). The admin is created at the end.

Installation takes 5–15 minutes depending on the connection (5–10 minutes more with the WAF, which is compiled on the server). Each step is one line on screen: number, name, a spinner and the elapsed time, then ✔. Details go to `/var/log/nonepanel/install-<time>.log`; if a step fails its last lines are shown and the installation stops. Fix the problem and run the same command again; completed steps are safe to repeat.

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
| 68 | SSH login screen (below) |
| 75 | Nameservers and the hostname's DNS record (if chosen) |
| 80 | The chosen components. If one fails the installation continues; the summary shows it and it can be retried from the panel |
| Verification | About 40 checks; problems are marked with ✘ |

### Summary at the end

When it finishes the installer shows a summary and writes the same to `/root/nonepanel-kurulum.txt`:

- The admin panel (`https://IP:4643` and with the hostname) and customer panel (`:4644`) addresses
- The admin email, installed components, installation time
- **MySQL root:** it has no password. Type `mysql` as root on the server; root reaches MariaDB only from inside the server, as the operating system's root user (unix_socket), never over the network. phpMyAdmin opens from the panel with one click.
- **The server's root password:** the one you set when installing the operating system. NonePanel doesn't change, store or show it.
- **DNS — what's left to do:** whether the glue and nameserver records are set at the registrar, whether the hostname points to this server, whether reverse DNS (PTR) is right. Whatever is missing comes with what to do.
- Next steps (two-factor authentication, DNS, panel certificate, SSH key)

### SSH login screen

When you sign in to the server as root over SSH, a short NonePanel summary appears: version (with a notice if a new one is out), panel addresses, service status, disk (`/`, `/home`, `/backup`), memory, load and the number of accounts. It only appears in interactive root sessions; not in customers' SFTP or in SSH with a command (`ssh server command`). To turn it off: `touch /root/.hushlogin`.

### Reboot request

If the `/home` quota is enabled for the first time, the installer says **"/home quota will be enabled after a reboot"** and stops. Reboot and continue where it stopped:

```bash
reboot
# after reconnecting:
cd /usr/local/src/nonepanel-*/ && ./installer/install.sh --from=20   # add --lang=en if you installed in English
```

### Admin account

The panel admin's details are asked at the start of the installation and the admin is created at the end. If the password turns up in leaked-password lists or is too weak, it's asked again at the end. If you installed with `--yes` or skipped it, create it later:

```bash
cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan panel:admin-create
```

### Options

| | |
|---|---|
| `sh install.sh --yes` | No questions: the default components (email, FTP, WAF) are installed, nameservers are not set up, no admin is created |
| `sh install.sh --components=mail,ftp` | Choose components without asking: `mail`, `ftp`, `waf`, `clamav`, `postgresql`, `apache`, `python`, `imagemagick`, `wpcli`; `none` for none |
| `sh install.sh --ns=yes` | Set up the hostname's domain and ns1/ns2 on this server without asking (`--ns=no`: don't) |
| `sh install.sh --lang=en` | Choose the language without asking: `tr` or `en` (installer screen and the panel's default language; updates use the panel's language) |
| `sh install.sh --plain` | Show everything on screen instead of the compact progress view |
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
5. **DNS → Nameserver settings:** if you chose nameservers during installation, ns1/ns2 are ready; otherwise enter them here if domains will use this server as nameserver.
6. **Services → Components:** install what you need that you didn't choose during installation — Email (Postfix, Dovecot, Rspamd, Roundcube webmail), FTP, PostgreSQL, ClamAV virus scanning, web application firewall (ModSecurity), Apache compatibility mode, extra Python versions, FFmpeg (limited or full), WP-CLI…
7. **Accounts → Packages:** create the resource packages for your customers (disk, domains, mailboxes, CPU/RAM limits…).
8. **Backup:** turn on automatic backups and, if possible, add an off-server destination (External backup: Google Drive or OneDrive, encrypted).
9. Create the first account (**Accounts → New account**). For accounts coming from another server (e.g. CWP), use **Accounts → Migrate from old server**.
10. If you want your site or billing system to create accounts on its own after a payment, create a key on the **API keys** page with only the `accounts:write` ability, restricted to your site's IP; add a webhook on the same page to hear about account changes (see **API keys and MCP** in the guide).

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
- **The panel answers 502 after a reboot (0.1.1):** with email installed and no accounts, the webmail folder wasn't created at boot. The fix is in the FAQ; fixed in 0.1.2.
- **Email isn't delivered outside:** check whether your provider blocks port 25 and check the reverse DNS (PTR) record.

## 8. Uninstalling

NonePanel configures many parts of the system (web server, PHP, database, firewall, SELinux rules); there is no complete and safe uninstaller yet. To leave the panel, back up the accounts (Backup) and reinstall the OS.

## Security

If you find a security issue, please don't open a public issue; report it to the address in [SECURITY.md](../SECURITY.md).
