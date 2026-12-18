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
