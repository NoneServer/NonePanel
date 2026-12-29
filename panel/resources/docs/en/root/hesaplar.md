---
title: Hosting accounts
section: Accounts
order: 20
routes: accounts.index, accounts.create
summary: Creating, editing, expiry, suspending, SFTP password, signing in to the customer panel and deleting accounts.
---
Each hosting account is one customer's (or one site's) space. Every account runs **isolated**: a separate Linux user, its own PHP-FPM process, resource limits and restricted network access. Accounts can't see each other and can't affect the system.

## Account list

The top shows the total, active and suspended counts.

- **Search accounts:** by username, domain or email.
- **By status:** All, Active, Suspended, Expiring.

Each row shows the username and primary domain, status (**active**, **suspended** and the reason), package, IP (shared or **dedicated**), PHP version, expiry date (days left), disk and memory usage.

> A **PHP x not installed / PHP stopped** label means the account's PHP version is not on the server and the site can't run PHP. Install the version on the [PHP](php) page or edit the account and choose another version.

Buttons on the right of a row:

| Button | What it does |
|---|---|
| Open customer panel | Opens the customer's panel on their behalf without knowing their password. Used for support; actions are recorded in the audit log together with your identity. |
| Edit | Package, PHP version, email, expiry and the customer's 2FA. |
| Reset SFTP password | Generates a new password; the old one stops working at once. The new password is shown **only once**; the panel doesn't store it. Send it to the customer over a secure channel. |
| Suspend / Activate | See below. |
| Delete | See below. |

Click the expiry date to open the **extend** dialog: pick a new date or use **+1 month** / **+1 year**. If the account was suspended because it expired, extending reactivates it automatically.

## Creating an account

1. Press **New account**.
2. **Domain:** e.g. `example.com`; no `www.` or `http://`, `www` is added automatically. For internationalised domains use punycode (`xn--…`).
3. **Username:** 3–16 characters, starts with a lowercase letter, only a–z and 0–9. It is the SFTP login and system user name; **it can't be changed later**.
4. **Email** (optional): for notices such as quota full or SSL renewal, and for the customer panel.
5. **Package:** resource limits. The package's disk, CPU, RAM, process and PHP worker values are shown below it. If there is no package yet, create one in [Packages](paketler) first. If you don't want to pick a package, choose **Custom** and enter disk, RAM, CPU, file count, process limit, PHP workers and disk priority for this account only; other features (email, SFTP, backups…) are copied from the default package and can be changed later under **Account-specific limits** on the [Packages](paketler) page.
6. **PHP version:** installed versions allowed by the package.
7. **IP address:** **Main IP (shared)** or a free **dedicated** IP ([IP addresses](ip-adresleri)).
8. **SFTP password:** generated automatically; show/hide and **Generate a new password** buttons. The panel doesn't store it; it is shown once after creation, so save it.
9. **Term** (optional): **Expiry date**, **When it expires** (*Suspend* or *Warn only*) and **Grace period (days)**: days to wait after the end date before suspending. Notices are sent 15, 7, 3 and 1 day before the end.
10. **Email the account details to this address** (under the email in step 4; shown when panel mail sending is configured, on by default): once the account is created, the domain, username, SFTP password and panel address are sent to the customer with the "Customer: account details" template ([Email templates](bildirimler)).
11. Press **Create account**. "Creating the account…" runs; when finished a summary with the password appears. From the **Send the details to the customer** box in the summary you can **download them as .txt** or **email them** to any address. **Another account** or **Go to accounts**.

Account isolation:

- **Files:** separate Linux user; other accounts can't see its directory.
- **Processes:** its own PHP-FPM, read-only system, private `/tmp`.
- **Resources:** CPU, RAM, process and disk quota.
- **Network:** outbound only web and DNS; direct email (25) closed. Can be opened with package features ([Features](ozellikler)).
- **Access:** SFTP locked to its own folder only, no shell. The web terminal can be enabled through features.

NonePanel's "site ready" page is placed in the new site's root folder; it is replaced once the customer uploads their own files. If the domain points to this server, its SSL certificate arrives within a few minutes via [AutoSSL](ssl).

## Editing an account

In the **Edit** dialog:

- **Package:** if it changes, the new disk, RAM, CPU and process limits apply immediately. *No package (current limits are kept)* can also be chosen.
- **PHP version:** if it changes, the site's PHP restarts within a few seconds.
- **Email.**
- **Term**, **When it expires**, **Grace period (days)**.
- **Turn off the customer's two-factor authentication:** if the customer lost both their phone and recovery codes. Do this only after verifying their identity; the customer can turn it on again from their panel.

## Suspending and activating

**Suspend**: the site shows a "suspended" page, PHP stops, SFTP login and outbound connections are closed. **Files and databases are not deleted.** You can enter an optional **reason** (e.g. "payment overdue"); it shows in the list.

**Activate**: the site, PHP, SFTP and outbound connections are opened again.

Expired accounts are suspended automatically once the grace period ends if "When it expires: Suspend" is selected.

If [Billing](faturalama) is on and the package is for sale, the customer of an account suspended because its term ended can still log in, but sees only the **Payments** page; paying extends the term and the account opens again by itself.

**Accounts deleted through the API** are not removed at once: they are suspended and shown in the list with a **Will be deleted on …** tag (the waiting period is under [API keys](api-mcp) → Safety measures, 7 days by default). **Activate** during that time cancels the deletion. When the time is up, the account is deleted by the hourly check.

## Deleting an account

**Delete**: the site goes offline, the user and all its settings are removed. To confirm you must **type the username exactly** and enter a verification code.

Files and database backups are moved to **quarantine** before deletion ([Quarantine](karantina)) and deleted permanently when the retention period ends. If you deleted an account by mistake, [recreate it from a backup](yedekleme).
