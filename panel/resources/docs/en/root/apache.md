---
title: Apache mode (.htaccess) and ready-made rules
section: Domains and sites
order: 35
routes: domains.apache
summary: Putting sites that need .htaccess behind Apache, the .htaccess check and ready-made rules.
---
NonePanel normally serves sites directly with **nginx**. nginx doesn't read `.htaccess` files. For sites that need `.htaccess` (some WordPress plugins, OpenCart, PrestaShop, sites moved from another panel) there is **Apache mode**.

In Apache mode the site is still behind nginx but requests are handled by **the account's own Apache process**. SSL, the firewall, the WAF and blocks still apply. Each account's Apache runs separately (`nonepanel-httpd@<account>`); one account's Apache doesn't affect others.

## Prerequisite

The Apache component must be installed. If it isn't, the page shows a notice with a link to [Components](servisler) where it can be installed (takes a few minutes). Customers can use this mode from their own panel only if the **Apache mode (.htaccess)** feature is on ([Features](ozellikler)).

## Putting a site behind Apache

1. Choose the **Domain** at the top. The state shows **Directly by nginx** (".htaccess files are ignored") or **Behind Apache** (".htaccess rules apply"); the root folder is shown too.
2. First press **Scan** in the **.htaccess check** (recommended, see below).
3. **Put behind Apache** and confirm.

You can go back at any time with **Switch to nginx**. After that, `.htaccess` rules (redirects, permalinks, access rules) no longer apply; files are not deleted.

## .htaccess check

Finds lines in all of the site's `.htaccess` files that would cause a **500 error** on this server. You can run it before moving to Apache. **Scan** can report three kinds of problems:

| Kind | Meaning | What Fix does |
|---|---|---|
| PHP setting | `php_value` / `php_flag` don't work through `.htaccess` here. | Comments the line out and moves the setting to `.user.ini` in the same folder. |
| PHP handler | A PHP version line left over from another panel (`AddHandler`, suPHP). Here the panel sets the PHP version. | Comments the line out. |
| Not supported | A directive that can't be used in this mode. | Left untouched; you must edit the file yourself. |

When you press **Fix**, the original of each file is saved next to it with an `.np-yedek-<date>` suffix. If there are too many files only the first ones are checked; very large or non-text files are listed separately.

## Ready-made rules

Writes the application's standard `.htaccess` to the site's root folder. The rules only take effect while the site is behind Apache.

| Application | Note |
|---|---|
| WordPress | For permalinks. |
| Laravel | The domain's root folder must be the project's `public` folder. |
| Symfony | The domain's root folder must be the project's `public` folder. |
| OpenCart | SEO-friendly URLs; also turn on SEO URLs in the admin panel. |
| PrestaShop | Basic rules; PrestaShop writes its own file when "Friendly URL" is saved in its admin panel. |

If the site already has an `.htaccess`, a warning appears: **Back up and write** saves the existing file next to it as `.htaccess.np-yedek-<date>` and writes the new one. An existing file is never replaced without a backup.

## Recent Apache errors

The error log of all of the account's Apache sites (`~/logs/apache-error.log`). If a site returns a 500 error the reason is usually here. **Refresh** to update.

## Restarting an account's Apache

Apache processes of accounts in Apache mode are listed by account name on the [Services](servisler) page and can be restarted there. There is no single server-wide "httpd" service.
