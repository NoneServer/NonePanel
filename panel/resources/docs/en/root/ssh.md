---
title: SSH settings
section: Security
order: 81
routes: security.ssh
summary: SSH port, root login, password login, root SSH keys and brute-force protection.
---
Decides how the server can be reached over SSH. Accounts' SFTP login is not affected by these settings.

## Safe trial (the 3-minute rule)

SSH changes are first applied as a **trial**:

1. **Apply…** → confirmation and verification code. The settings apply immediately; your open SSH sessions are not closed.
2. A "New SSH settings on trial" box with a countdown appears. **Without closing this session**, open a new terminal and try logging in with the command shown. The old port stays open until you confirm.
3. If you can log in, press **It works, confirm**. The settings become permanent.
4. If you don't confirm or press **Revert**, the old settings are restored automatically after 3 minutes.

So a wrong setting can't lock you out of the server.

## Settings

| Setting | Options |
|---|---|
| SSH port | A port other than 22 (e.g. 2222, 22022) greatly reduces automated scans. SELinux and the firewall are adjusted automatically. |
| Root login | **With password or key** (default, least protected) · **SSH key only** (recommended; login is impossible even if the root password is known; add a key first) · **Off** (no direct root login; log in as a wheel group user and use `sudo`). |
| Password login | If turned off, admin users can only log in with an SSH key. Accounts' SFTP login keeps working with passwords. |

The panel doesn't allow choices that would lock you out: "SSH key only" can't be chosen without a root key, and "Off" can't be chosen without a user in the wheel group.

## Root SSH keys

These keys let you log in as root without a password.

- **Add key:** paste the **public** key from your computer: an OpenSSH line (`ssh-ed25519 …`, `ssh-rsa …`) or the text in PuTTYgen's "Public key" box. Don't paste the private key (`.ppk`, `id_ed25519`). Optional **Comment** (e.g. "office computer").
- **Generate new key:** a new Ed25519 key pair is generated on the server and the public key is added to root. The private key is shown **only once** and isn't stored on the server. Download **For PuTTY (.ppk)** or **For OpenSSH**.
  - PuTTY: Session → Host Name = server name, Port = SSH port · Connection → SSH → Auth → Credentials: the downloaded `.ppk` · Connection → Data: Auto-login username = `root`.
  - Terminal: `ssh -i downloaded-file -p PORT root@server`.
- **Delete:** the key can no longer be used to log in.

## Brute-force protection

The number of new connections an IP can open to the SSH port per minute. Connections over the limit are dropped; addresses on the allow list are exempt. SFTP programs can open several connections at once, so 10 is a good starting point. Choose **Per minute, at most** and **Save**; it can also be turned off.

Repeated failed logins are also blocked by [Auto-ban](otomatik-engelleme).
