---
title: Account features
section: Accounts
order: 22
routes: accounts.features
summary: Features and count limits turned on or off per package and per account.
---
Features decide what an account can use: SFTP, file manager, terminal, number of databases and so on. The **package** sets each feature's default; it can be set differently for **a single account**.

The page has two tabs: **Packages** and **Per account**.

## Packages tab

Each row is a feature and each column a package. On/off features have a switch, count limits a box. In count limits **-1 means unlimited** and **0 means none**. **Enable all / unlimited** under a package name turns on all of that package's features and sets count limits to unlimited; the hourly email sending limits (per mailbox and PHP mail()) are kept on purpose, because a mailbox with a stolen password could get the server's IP blacklisted. The change applies when you press **Save**.

**Save** applies the changes to accounts in the changed packages immediately. Features set differently per account are not affected.

## Per account tab

1. **Select an account**.
2. For each feature choose **From package** (the package value) or **Specific to this account** and enter the value.
3. **Save and apply**.

## Feature list

| Feature | Description |
|---|---|
| SFTP access | Upload files over SFTP. The account only sees its own folder. |
| FTP access | The customer can create their own FTP accounts (if the FTP component is installed). When turned off, existing FTP accounts can't connect. |
| File manager | Edit, upload, download, archive and extract files from the customer panel (with the account's own permissions). |
| phpMyAdmin | One-click phpMyAdmin from the customer panel, with only the customer's own databases. |
| Virus scan | The customer can scan their own account (once an hour), see results, quarantine or restore files. |
| Restore from backup | The customer restores their own files and databases from server backups. |
| Own Drive / OneDrive backup | The customer connects their own Google Drive or OneDrive and backs up the account there, encrypted. |
| Web terminal | Caged shell: commands only inside their own folder and resource limits. Off by default. |
| AI assistant | The customer uses the assistant with their own Claude, Gemini or OpenAI key; it can only act on the customer's own account. |
| Allowed PHP versions | PHP versions the customer can choose. |
| PHP version selector | The customer changes their site's PHP version and allowed extensions themselves. |
| Scheduled tasks | The customer adds their own cron jobs; jobs run in the cage and within resource limits. |
| Free SSL | Let's Encrypt certificate with automatic renewal. |
| Python applications | Apps such as Django, Flask, FastAPI (up to 10 per account). |
| PostgreSQL databases | The customer creates their own PostgreSQL databases (if the component is installed). The database limit is shared with MySQL. |
| Deploy with Git | Deploy from a repository to the site folder manually or by webhook (up to 20 per account). |
| Apache mode (.htaccess) | The customer can put sites behind Apache, check .htaccess files and write ready-made rules. |
| External database connections | Connect to SQL Server (1433), MySQL (3306) and PostgreSQL (5432) databases on other servers. |
| Direct email sending | When off, sites can only send email through the server's mail service (spam protection). |
| Addon domains | Maximum domains in addition to the primary domain. |
| Subdomains | Maximum subdomains. |
| Databases | Maximum databases (MySQL + PostgreSQL). |
| Remote database access (IP) | Maximum IPs or networks that database users can be allowed to connect from. 0 means off. |
| Email accounts | Arrives with the email section. |
| FTP accounts | Maximum FTP accounts. |
| Backup retention (days) | How many days automatic backups are kept. |
