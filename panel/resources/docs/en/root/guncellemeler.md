---
title: System updates
section: Server
order: 92
routes: updates.index
summary: Checking, installing and reviewing operating system and package updates.
---
Updates for the operating system and installed packages (dnf).

## Status

- **Last check** and **Check now** (repositories are read; may take a few minutes on slow connections).
- **Pending** update count, **Security update** count.
- **Reboot:** **Required →** (opens the [Power](sunucu-ayarlari) page) or **Not required**. If there is a kernel update, a restart is needed after installing.

## Installing

- **Security only:** security updates only. Doing this regularly is recommended.
- **Update all:** all packages.

It runs in the background and can take a few minutes. Updated services (e.g. the web server, PHP) may restart briefly. Progress stages: Preparing → Downloading packages → Installing packages → Verifying the installation. You can leave the page; you are notified when it is done. **Don't restart the server meanwhile.** If a mirror or network error happens while downloading, the update retries by itself (dnf's own retries first, then one more round after 15 seconds). While services restart the panel may not respond for a few seconds; the "panel didn't respond for a few seconds" notice is why, it clears by itself and the update keeps running in the background. If it still fails, see [Logs](gunlukler).

## Packages

The list of pending packages; **All** / **Security** filters. Security updates are labelled **security**.

## History

dnf transaction history: date and type (**Install**, **Remove**, **Upgrade**, **Reinstall**, **Downgrade**, **Obsoleted package**) with package count.

Pending updates also appear on the [Overview](genel-bakis) and can be installed from there.
