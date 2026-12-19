---
title: Password and security
section: Getting started
order: 11
routes: u.password
summary: Changing the panel and SFTP password, two-factor authentication, open sessions and recent logins.
---
## Changing your password

The panel login and SFTP use the same password; changing it here changes both.

1. **Current password**, **New password**, **New password (again)**.
2. **Change password**.

Rules: it can't contain your username or domain, must contain at least one letter and one digit, can't contain a colon (`:`); the minimum length set by your provider applies. After changing it, update the password in your SFTP program too.

## Two-factor authentication

So that nobody can get into your account even if your password leaks: at sign-in, the authenticator app on your phone (Google Authenticator, Microsoft Authenticator etc.) asks for a code too.

**Turning it on:**

1. **Turn on**.
2. Scan the QR code with the app (or enter the **Key** by hand).
3. Type the 6-digit code from the app → **Confirm and enable**.
4. **Your recovery codes** are shown: if you lose your phone you sign in with these codes; each works once. Save them somewhere safe; this screen is never shown again.

If the code is rejected your phone's clock may be wrong; set it to automatic.

**When it is on:** the number of remaining recovery codes is shown. You can create **New recovery codes** or **Turn off**; both ask for a code from the app or a recovery code.

If you lost both your phone and your recovery codes, your hosting provider can turn two-factor authentication off after verifying your identity.

## SFTP keys

SFTP login with an SSH key instead of a password (FileZilla, WinSCP, terminal). Paste the contents of your `.pub` file (e.g. `ssh-ed25519 AAAA… name`) into **New public key**, optionally give it a name and press **Add key**. Up to 20 keys; ed25519, ECDSA or RSA of at least 2048 bits. **Never share your private key.** Password login stays on. Remove a key with the bin next to it.

If you don't have a key, on your computer: `ssh-keygen -t ed25519` (works in Windows PowerShell too); add the contents of the resulting `id_ed25519.pub`.

## Open sessions

Sessions open with your account (browser, IP, last activity). The one you are using is marked **this session**. The **your provider** label shows that your provider opened your panel for support. **Sign out other sessions**: every session except this browser is closed.

## Recent logins

A list of logins: time, IP, device and result (**Successful**, **Wrong password**, **Wrong verification code**), plus a **new device** label. If you see a login you don't recognise, change your password right away and sign out other sessions.
