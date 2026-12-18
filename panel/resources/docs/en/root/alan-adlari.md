---
title: Domains and subdomains
section: Domains and sites
order: 30
routes: domains.index, domains.subs
summary: Adding addon domains and subdomains to accounts, changing folders and removing them.
---
Each account has one **primary** domain (entered when the account was created). **Addon domains** and **subdomains** can be added to it. Each is a separate site, served from its own folder with the same account user and PHP settings.

The page has two tabs: **Domains** and **Subdomains**.

## List

- Use the **Account** selector for one account's sites and **Search domains** for a specific domain.
- Each row shows the domain, its type (**primary**, **addon domain**, **subdomain**), its folder and its state.
- The account's limit is shown at the top (e.g. 2/5, **Unlimited**). If it is full, raise it in [Account features](ozellikler).

State labels:

| Label | Meaning |
|---|---|
| custom folder | The site is served from a chosen folder instead of the default one. |
| redirecting / n redirects | The site has redirects ([Redirects](yonlendirmeler)). |
| account suspended | The account is suspended; the site shows a "suspended" page. |
| folder missing | The site's folder is missing on disk. It can be fixed with **Repair** on the [Consistency check](tutarlilik) page. |

Row buttons: **Redirect** ([Redirects](yonlendirmeler)), **Web server rules** ([Web server rules](kurallar)), **Edit** (folder), **Remove**.

## Adding an addon domain

1. Press **Add domain**.
2. Choose the **Account**.
3. Type the **Domain** (e.g. `example.com`). For internationalised domains use punycode (`xn--…`).
4. If **Also serve with www** is ticked, `www.example.com` opens the same site.
5. **Folder:** **Automatic** creates `/home/<account>/<domain>/public_html`. With **Custom folder** it must be inside `public_html` (like cPanel, e.g. `public_html/blog`) or a folder named after the domain. The folder is created if missing; if it exists its files are kept.
6. **Add**.

Once added you are told the site is ready and which folder to upload files to over SFTP. You can go straight to **Get an SSL certificate** from there.

> For the site to open, the domain's DNS record (A / AAAA) must point to this server's IP. If DNS is hosted on this server the records are created automatically ([DNS](dns)).

## Adding a subdomain

On the **Subdomains** tab use **Add subdomain**: choose the account and one of its domains, type the prefix (e.g. `blog` → `blog.example.com`). Only lowercase letters, digits and hyphens; it can't start or end with a hyphen. `www` can't be added as a subdomain; it is served with the domain. Folder choice works as for addon domains.

## Changing the folder

**Edit** changes the site's folder. The site is served from the new folder; files in the old folder are **not moved or deleted**.

## Removing

**Remove**: the site goes offline; its certificate and redirects are deleted. The account itself and its other sites are not affected. Type the domain exactly to confirm.

- If you tick **Also remove its folder**, the folder is moved to [Quarantine](karantina) and deleted when the retention period ends.
- Otherwise the files stay in the account.

The primary domain can't be removed here; it is deleted together with the account.
