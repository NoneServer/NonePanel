---
title: Apache mode (.htaccess)
section: Sites
order: 23
routes: u.apache
summary: Putting your site behind Apache for .htaccess, the .htaccess check and ready-made rules.
---
Your site is normally served directly by **nginx**; nginx doesn't read `.htaccess` files. For sites that need `.htaccess` (some WordPress plugins, OpenCart, PrestaShop, sites moved from another panel) there is **Apache mode**. The site is still behind nginx but requests are handled by your account's own Apache process; SSL and security settings still apply.

If it says "Apache mode is not installed on this server", contact your hosting provider.

## Putting the site behind Apache

1. Choose the **Domain**. State: **Directly by nginx** or **Behind Apache**.
2. First run **.htaccess check** → **Scan** (recommended).
3. **Put behind Apache** and confirm.

You can go back at any time with **Switch to nginx**; `.htaccess` rules then no longer apply and files are not deleted.

## .htaccess check

Finds lines in the site's `.htaccess` files that would cause a 500 error on this server:

- **PHP setting** (`php_value`, `php_flag`): **Fix** comments out the line and moves the setting to `.user.ini` in the same folder.
- **PHP handler** (`AddHandler`, suPHP): **Fix** comments out the line; the panel sets the PHP version ([PHP](php)).
- **Not supported:** you must edit these yourself.

The original of each fixed file is saved next to it as `.np-yedek-<date>`.

## Ready-made rules

Writes the application's standard `.htaccess` to the site's root folder: **WordPress**, **Laravel**, **Symfony** (for Laravel and Symfony the root folder must be the project's `public` folder), **OpenCart**, **PrestaShop**. An existing `.htaccess` is backed up next to it first (**Back up and write**). The rules only take effect while the site is behind Apache.

## Recent Apache errors

Your sites' Apache error log (`~/logs/apache-error.log`). The cause of a 500 error is usually here. **Refresh**.
