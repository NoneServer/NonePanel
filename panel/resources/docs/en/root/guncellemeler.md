---
title: Updates
section: Server
order: 92
routes: updates.index
summary: Updating and rolling back NonePanel itself; operating system and package updates.
---
The top of the page shows NonePanel's own version; below it are the updates for the operating system and installed packages (dnf).

## NonePanel

- **Installed version** and **Last check**. The server checks for a new version on its own every few hours; **Check version** checks right away. You get a notification when a new version is out (security fixes are marked). Nothing is installed automatically.
- **Update:** a **restore point** is created first (NonePanel and panel code + panel database), then the new version is installed and the panel is checked. The panel may not respond for a few minutes meanwhile; sites, mail and databases keep running. The page reloads by itself when it's done.
- If installation or the check fails, the panel **rolls back to the previous version on its own**; no data is lost. The result appears on the page and as a notification; **Detailed log** opens the installer output.
- If the server goes down or loses power during installation, NoneCore notices the half-finished install on startup and rolls back to the restore point on its own.
- **Security:** every release is signed with NonePanel's release key; release information with an invalid signature is ignored, and after download the package size and SHA-256 are compared with the signed information. Even if the download address is taken over, a fake release can't be installed.

### Restore points

Created before every update; the last 3 are kept (`/var/lib/nonepanel/snapshots`). **Roll back to this** returns the panel code and the **panel database** to that moment. If changes were made in the panel since then (accounts, domains, mailboxes, etc.), the dialog shows how many: their panel records are lost while the server-side items remain; run the [consistency check](tutarlilik) after rolling back. Account files, sites, mail and databases are not affected by a rollback.

### If the panel doesn't open (SSH)

```
nonepanel update                    # status and restore points
nonepanel update check              # is there a new version
nonepanel update apply              # install the latest version
nonepanel update rollback <point>   # roll back (point: an id from the list)
```

By default releases come from NonePanel's site and GitHub; set `{"sources": ["https://mirror.example.com/nonepanel/"]}` in `/etc/nonepanel/update.json` to change that (signatures are still checked).

## Operating system and packages

### Status

- **Last check** and **Check now** (repositories are read; may take a few minutes on slow connections). **Check now** also checks for a new NonePanel version.
- **Pending** update count, **Security update** count.
- **Reboot:** **Required →** (opens the [Power](sunucu-ayarlari) page) or **Not required**. If there is a kernel update, a restart is needed after installing.

### Installing

- **Security only:** security updates only. Doing this regularly is recommended.
- **Update all:** all packages.

It runs in the background and can take a few minutes. Updated services (e.g. the web server, PHP) may restart briefly. Progress stages: Preparing → Downloading packages → Installing packages → Verifying the installation. You can leave the page; you are notified when it is done. **Don't restart the server meanwhile.** If a mirror or network error happens while downloading, the update retries by itself (dnf's own retries first, then one more round after 15 seconds). While services restart the panel may not respond for a few seconds; the "panel didn't respond for a few seconds" notice is why, it clears by itself and the update keeps running in the background. If it still fails, see [Logs](gunlukler).

### Packages

The list of pending packages; **All** / **Security** filters. Security updates are labelled **security**.

### History

dnf transaction history: date and type (**Install**, **Remove**, **Upgrade**, **Reinstall**, **Downgrade**, **Obsoleted package**) with package count.

Pending updates also appear on the [Overview](genel-bakis) and can be installed from there.
