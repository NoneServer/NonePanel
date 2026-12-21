---
title: PHP version
section: Sites
order: 24
routes: u.php
summary: Changing your site's PHP version.
---
You choose which PHP version your site runs on. The change applies to all your domains together.

1. The **Current version** is shown.
2. Choose a **Version** from the list (installed versions allowed by your package).
3. **Apply**. The site runs on the new version within a few seconds.

First make sure your site (e.g. WordPress and its plugins) supports the new version. If something breaks you can switch back.

If it says "Your package doesn't allow changing the PHP version", contact your hosting provider for a different version. Your provider can also help with extensions or `php.ini` settings; you can change some settings yourself with a `.user.ini` file in your site's folder (e.g. `upload_max_filesize = 64M`).

## PHP extensions

Choose which of the server's installed extensions your site loads. An extension you untick is off only for your account; turning off unused ones saves memory. You can't turn off an extension other extensions need (e.g. mysqlnd → mysqli); the panel tells you which ones depend on it. If you need an extension that isn't listed, your provider can install it on the server. **Turn all on** turns them all back on.

## PHP settings

Memory limit, maximum upload, form post size, execution time, number of form fields, session lifetime, time zone, showing errors, short open tags and opening files from URLs. A setting left empty uses the server's value (shown in the field). The memory limit can't exceed your package's memory. Raising the upload size also raises the web server's limit automatically. **Reset to server values** removes all your settings.

Changing these two sections requires the PHP version selector to be enabled in your package.

## PHP mail()

Email your site sends with PHP `mail()` (contact forms, password resets, order notifications) goes out through the server's mail service with no extra setup.

- If the sender is one of your domains, it's kept as is. If not (e.g. a visitor's Gmail address in a contact form), the sender becomes `noreply@your-main-domain` and the visitor's address moves to **Reply-To**: replying goes to the visitor and the email isn't treated as spam.
- Your package sets how many recipients you can send to per hour (the counter is on this page); at most 50 recipients and 25 MB per message.
- Recent sends and rejected ones (with the reason) appear in the list on this page.
- For more reliable delivery, your site can also use an email account's details with an SMTP plugin.
