---
title: Migrating from an old server
section: Accounts
order: 23
routes: accounts.migrate
summary: Bringing accounts from CWP or another server here with their files, databases, DNS records and cron jobs.
---
Takes accounts from an old server (CWP or another Linux server) to this one. Nothing changes on the old server: the sites keep running there, and you point the domain to this server when you're ready. Page: **Accounts → Migrate from old server**.

## Method 1: Pull from the old server (SSH, recommended)

The root password is never typed into the panel. Instead, a key just for this migration is generated:

1. **Generate key**. With "Allow the key only from this server's IP address" on, the key only works from this server; even if it leaks it's useless elsewhere. If this server reaches the old one from a different address (NAT), enter that address.
2. Run the command shown once as **root** on the old server (SSH or CWP's terminal). It adds the key to `/root/.ssh/authorized_keys` with the `restrict` option (no forwarding, no terminal).
3. Enter the old server's address and SSH port, then **Connect and scan**. The old server's key fingerprint is shown; you can compare it on the old server with `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub`.

The scan only reads: on CWP, accounts, domains and subdomains come from CWP's own database, databases and privileges from MariaDB, DNS zones from `/var/named`, cron jobs from `/var/spool/cron`. On non-CWP servers the users under `/home` are listed and you enter the main domain.

**If it can't connect:** "Permission denied" means the key wasn't added or the IP restriction doesn't match this server's outgoing address. "Connection refused / timed out" points to the address, the port or the old server's firewall.

## Method 2: Import from a backup file

Upload the backup to this server as root with SFTP/scp (e.g. `/root/backups/ali.tar.gz`) and enter its path. A folder works too (e.g. a copy of CWP's backup folder). Recognised:

- A folder containing `public_html` is the account's home (`home/ali/`, cPanel's `homedir/` layout, or the archive root itself).
- `.sql` and `.sql.gz` files are database dumps (the file name is the database name).
- `<domain>.db` files are DNS zones; `cron/<user>` holds cron jobs.
- `.tar`, `.tar.gz`, `.tgz`, `.tar.bz2` are supported; zstd and xz are not (repack as `.tar.gz`).

A backup has no account details, so check the main domain and username.

## Selecting accounts

Each row shows the old account, main domain, new username and contents (size, databases, DNS zones, cron jobs, mailboxes). The new username defaults to the old one; if it exists on this server a number is appended.

Below, choose the package, PHP version and **What to migrate**: files, databases, DNS records, cron jobs. **Migrate selected** creates each account, adds addon and subdomains with their old folders and moves the data in the background. You can leave the page; reopen it later from **Previous migrations**.

## How things are migrated

- **Files:** the home folder is extracted as the account itself (links in the archive can't write outside it). `mail`, `.ssh`, logs, temporary and cache folders are skipped. The root of the home folder doesn't belong to the account, so unknown folders and files there are skipped and listed in a warning. Setuid and world-writable permissions are removed.
- **Databases:** each database becomes `newuser_name`. Users keep their old password hashes, so site settings keep working. From a backup, the password is read from the WordPress (`wp-config.php`), Laravel (`.env`) or Joomla (`configuration.php`) settings; otherwise a new password is generated and shown in the result. If the username changed, database names and `/home/old/` paths in these settings files are updated. The import runs as the site's own database user, not root; `DEFINER`s in the dump are changed to that user and lines switching to another database are skipped.
- **DNS records:** if this server has a DNS zone, the old zone's records are added. A records pointing to the old server and `ip4:` in SPF are changed to this server's IP; external services (e.g. Google mail MX, verification TXTs, CNAMEs) stay as they are.
- **Cron jobs:** added to the account **disabled**, with `/home/old/` paths changed. Turn them on in [Cron jobs](zamanlanmis-gorevler) after pointing the domain and turning them off on the old server; otherwise they run on both. `@reboot` jobs are not imported.
- **Mail** (over SSH only, CWP): mailboxes are created with their old password hashes, messages (with folders) are moved from `/var/vmail` into the mailbox folder and forwarders are added. Quotas can't exceed the package's per-mailbox limit. A mailbox whose password format isn't recognised is created disabled; set a new password in the panel. Once the MX record points here, new mail arrives on this server; migrating right before switching it keeps the number of messages left behind on the old server minimal. Mail isn't migrated from backup files.

Each account gets a new panel/SFTP password, shown **only at that moment**.

## Finishing

1. Before pointing the site over, test it by adding this server's IP and the domain to your computer's `hosts` file.
2. Point the domain's nameservers or A record to this server. The SSL certificate is issued automatically once DNS propagates.
3. **Finish migration**: the temporary key is removed from the old server's `authorized_keys` (only this migration's line) and from here. If it can't be removed, the page tells you to delete the line (containing `nonepanel-migrate`) by hand.

Migrations are recorded in [Audit log](audit).
