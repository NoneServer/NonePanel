---
title: Backups and restore
section: Backups
order: 70
routes: backup.index, backup.settings
summary: Automatic and manual account backups, retention, restoring and recreating a deleted account.
---
For each account, files, databases (MySQL and PostgreSQL) and DNS records are stored in a single `.tar.gz` archive (as in CWP). You can restore a whole account, just one folder or a single database.

> These backups live on the **same disk** as the accounts. They protect against accidental deletion or a broken site, but not against disk failure. For that, also add a [remote destination](dis-hedefler).

## Settings

The **Settings** button:

- **Back up automatically every day:** when off, only manual backups are taken.
- **Backup directory:** free and total space are shown.
- **Time:** in server time. Night, when sites are quietest, is recommended.
- **Retention:** **Daily copies**, **Weekly copies**, **Monthly copies**. Example: 7 + 4 + 3 = the last 7 days, the last 4 weeks and the last 3 months. One backup can count more than once, so the disk doesn't fill up as much. Older ones are deleted automatically.
- **What to back up:**
  - **Files** (home directory; except `tmp`).
  - **Databases and database users.**
  - **Server settings** (panel database, DNS, firewall, certificates): needed to move to a new server if this one is lost completely. It contains secret keys; the directory is accessible only to root.
  - DNS records are always added to every account archive.
- **Accounts included in the server backup:** an unticked account is left out of automatic backups (it can still be backed up manually). New accounts are included automatically.

## Backup list

At the top: the schedule ("Every day 03:00" or **Off**), retention and how full the backup directory is. **Filter by account** shows a single account's backups.

Each backup shows its type (**Daily**, **Weekly**, **Monthly**, **Manual**), state (**running**, **done**, **with warnings**, **failed**), number of accounts and size. If there are errors, **Show log**. On the account rows:

- **Download:** downloads the account's archive to your computer.
- **Restore:** see below.
- **Recreate:** if the account no longer exists on the server (deleted).
- **Server settings:** for disaster recovery; restored by hand.
- **Delete this backup:** the backup and all account archives in it are deleted permanently.

**Recent jobs** shows the results of backup and restore jobs.

## Taking a manual backup

**Back up now**: **All included accounts and the server settings** or **Selected accounts** → **Start**. The 5 newest manual backups are kept. The job runs in the background; you can leave the page (progress also appears on the [Overview](genel-bakis)).

## Restoring

On the account row press **Restore**:

- **Everything:** all files and all databases.
- **Files only:** all of them or a single **Folder**.
- **Single database:** choose from the list.

Files from the backup **overwrite** the current ones; new files not in the backup are not deleted. The current state of a database being restored is first moved to [Quarantine](karantina). Tick "I understand the current content will be overwritten" and start.

## Recreating a deleted account

If an account was deleted, press **Recreate** on its row in a backup:

1. Choose the **Package** and **PHP version** (the backup's are preselected; if the backup's PHP is not on the server another version is chosen).
2. **Create and restore**.

The account is created with the same username and domain; addon domains and subdomains are added too, then all files and databases are restored. A new SFTP and customer panel password is shown **once**. The DNS zone is rebuilt from the template; SSL certificates must be obtained again.

Customers can restore their own account from their panel too if the **Restore from backup** feature is on.
