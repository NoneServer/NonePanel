---
title: Terminal
section: Files
order: 42
routes: u.terminal
summary: Your account's command line in the browser, with ready commands.
---
Your account's shell (command line). You only see your own folder; you can use tools on the server such as `php`, `composer`, `git`, `wp`.

1. **Connect**. The shell opens on the page.
2. Type your command, **Enter**.
3. When done, **Disconnect**. After 30 minutes without activity the session closes by itself.

The shell runs in a cage: other accounts and server files are invisible, system files can't be changed; memory, processes and time are limited. What you type is not recorded.

## Ready commands

The list on the right has frequently needed commands. Click one and it is typed into the terminal; **you press Enter to run it**. Commands labelled **changes things** change your files.

- **Folder sizes:** the folders using the most space in your account.
- **PHP errors:** your site's latest PHP errors (the cause of a 500 error).
- **PHP files changed in the last hour:** when you suspect unexpected changes (malware).
- **PHP version and extensions.**
- **WordPress status** and **Clear WordPress cache** (`wp`).
- **Composer dependencies:** installs the `vendor` folder for Laravel and similar projects.
- **Git status.**

If your package doesn't include the terminal it isn't shown in the menu.
