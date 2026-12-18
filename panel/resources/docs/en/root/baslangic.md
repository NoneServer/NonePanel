---
title: First login and basic use
section: Getting started
order: 10
routes: security.two-factor
summary: First login, two-factor setup and the general layout of the panel.
---
NonePanel consists of two separate panels:

| Panel | Address | Who uses it |
|---|---|---|
| Root (admin) panel | `https://your-server:4643` | The server administrator: you |
| Customer panel | `https://your-server:4644` | Hosting account owners (your customers) |

This guide covers the root panel. The customer panel has its own guide on its **Help** page.

## First login

1. Open the address shown at the end of the installation. The panel comes with its own certificate generated during installation; the browser may show a "connection is not private" warning on first visit. Continue if you are sure the address is correct. After installation, get a Let's Encrypt certificate for the panel on the [Hostname](sunucu-ayarlari) page and the warning goes away.
2. Sign in with the admin email and password you created during installation.
3. **Two-factor authentication is mandatory** in the root panel. The setup screen opens on first login; you cannot use the panel until it is set up.

## Setting up two-factor authentication

1. Install an authenticator app on your phone (Google Authenticator, Microsoft Authenticator, Aegis…).
2. Press **Start setup**. A QR code appears.
3. Add a new account in the app and scan the QR code. If you can't scan it, use **Enter the key manually**; the app must use "Time-based (TOTP)", 6 digits, 30 seconds.
4. Type the 6-digit code from the app into **Verification code** and press **Verify and enable**.
5. Your **recovery codes** are shown. Store them somewhere safe: if you lose your phone they are the only way to sign in. Each code works once and they are never shown again.
6. Press **I've saved the codes, go to the panel**.

> If the code is rejected, your phone's clock is most likely wrong. Set the phone's time to "automatic" and try again.

On later logins the app code is asked after your password. If your phone isn't with you, type one of the recovery codes instead. To generate new recovery codes or change phones: [Profile](profil).

## Panel layout

- **Left menu:** all sections in groups. The current page is highlighted; when you go to a page far down a long menu, the menu keeps it in view. On phones the menu opens with the button at the top left.
- **Search the menu:** type in the box at the top of the menu and only matching pages remain (accent-insensitive); a matching group opens by itself. `Enter` goes to the first result, `Esc` clears the search.
- **Collapsing the menu:** the arrow button next to the logo or `Ctrl B` shrinks the menu to icons only, leaving more room for the content. Hover an icon to see its name; clicking a group or the search icon opens the menu again. Your choice is remembered in the browser.
- **Search / command box (Ctrl K):** the search box in the top bar or `Ctrl K` on the keyboard. Type a page name, account or domain to jump straight there.
- **? button:** opens the guide topic for the page you are on. It is on every page.
- **Theme button (sun / moon):** switches between dark and light theme. Your choice is remembered in the browser.
- **Language switch:** Türkçe / English. Your permanent language choice is on the [Profile](profil) page.
- **Notification bell:** alerts from the server (service stopped, disk full, new support ticket…). See [Notifications](bildirimler).
- **Sign out** button.
- **Assistant button:** the button at the bottom right opens the AI assistant as a side panel on every page. See [AI assistant](asistan).

## Confirmations and messages

- Every action that is hard to undo (delete, stop, suspend…) first opens a confirmation dialog that says what will happen. Read it and confirm.
- Critical actions (stopping a service, updates, deleting an account…) also ask for a **two-factor code**.
- The result appears as a short message at the bottom right. Long jobs (updates, scans, backups, installs) run in the background; their progress is in the **Running jobs** card on the [Overview](genel-bakis) page and you can leave the page.
- Every action in the panel is written to the [Audit log](audit).

## Recommended first steps

1. [Hostname and time](sunucu-ayarlari): check the hostname and time zone; get a Let's Encrypt certificate for the panel.
2. [Nameservers](dns): set ns1/ns2 (if this server will host DNS).
3. [Email settings](bildirimler): set up and test SMTP so notifications reach you.
4. [Packages](paketler): create the resource packages you will give customers.
5. [Backups](yedekleme): enable automatic backups; add a [remote destination](dis-hedefler) if you can.
6. Create the first [account](hesaplar).
