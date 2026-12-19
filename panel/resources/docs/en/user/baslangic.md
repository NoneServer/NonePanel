---
title: Signing in and overview
section: Getting started
order: 10
routes: u.dashboard, u.menu
summary: Signing in, the panel layout, account information on the home page and SFTP connection details.
---
This panel lets you manage your hosting account yourself: domains, SSL, databases, files, backups and more. Your hosting provider gives you the account details (panel address, username, password).

## Signing in

1. Open the panel address (usually `https://server-name:4644`).
2. Sign in with your **username** (or your domain) and **password**. The panel password and the SFTP password are the same.
3. If you turned on two-factor authentication, enter the code from your phone. Turning it on is recommended: [Password and security](parola-guvenlik).

After many wrong attempts your IP address may be blocked for a while; wait a few minutes or contact your hosting provider.

## Panel layout

- **Left menu:** all sections. Sections not enabled in your package are hidden. Your provider's support details (email, phone) may be shown at the bottom left.
- **Search the menu:** type in the box at the top of the menu and only matching pages remain. `Enter` goes to the first result, `Esc` clears it.
- **Collapsing the menu:** the arrow next to the logo or `Ctrl B` shrinks the menu to icons only; your choice is remembered in the browser.
- **? button:** opens the guide for the page you are on.
- **Theme button** (dark/light), **language switch** (Türkçe/English), **sign out**.
- **Assistant button** (bottom right): opens the AI assistant if your package includes it ([Assistant](asistan)).

Actions that are hard to undo, such as deleting, ask for confirmation first. Results appear as short messages at the bottom right.

## Overview

The page that opens after signing in:

- **Account:** your package and (if set) your account's expiry date.
- **Usage:** disk, file count, databases, addon domains and subdomains, each with the limit of your package.
- **Site:** address, PHP version, IP address, SSL state ("Active, until date" or "None") and account state (**Active** / **Suspended**).
- **File upload (SFTP):** **Server**, **Port**, **Username**, **Password** (same as your panel password) and **Site folder**.

## Uploading your files (SFTP)

In FileZilla or WinSCP choose **SFTP** as the protocol and enter the details from the Overview. You only see your own folder. The site's files go into the `public_html` folder. To upload without a program, use the [File manager](dosya-yoneticisi).

If your account is suspended, your site shows a "suspended" page and SFTP login is closed; contact your hosting provider.

## Home page

The **Overview** page shows:

- **Usage:** disk, file count, databases, mailboxes and addon domains, each with your package limit and a bar. The bar turns yellow at 75% and red at 90%.
- **Last 30 days:** visitors, page views, bandwidth and a daily visitors chart. Details are in [Visitor statistics](istatistikler).
- **Resources:** memory used and running processes, CPU limit, PHP version.
- **Your sites:** all your domains and their SSL expiry dates. Sites with no SSL or with a certificate expiring within 14 days appear as a warning at the top.
- **Quick access:** every page in your package, in your menu order.
- SFTP and database connection details.

## Menu order

Use the **Reorder menu** link in the side menu (or **Change order** on the home page) to move sections up or down; for sections with a submenu, **Submenu** lets you order the subpages too. Click **Save order**; the menu shows the new order when you reload the page. **Use the administrator's order** goes back to the order set by your provider.
