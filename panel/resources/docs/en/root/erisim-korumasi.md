---
title: Access protection (folder password and hotlinking)
section: Domains and sites
order: 34
routes: domains.access
summary: Protect a folder with a username and password; stop images being shown on other sites.
---
Choose the **Domain** at the top. The page has two parts.

## Folder password protection

The browser asks for a username and password before the visitor enters the folder. PHP files in the folder are protected too. Suitable for admin areas, test areas and so on.

1. **Protect folder**.
2. **Folder:** path from the site root (e.g. `/admin`). Type `/` to protect the whole site.
3. **Title in the sign-in dialog:** text shown in the browser's login window.
4. **Users:** username and password. **Generate a new password** creates a strong one. **Add user** for more than one user.
5. **Save**.

> The panel doesn't store the password, only its hash. Note it down before saving.

> If the site has no SSL, a warning appears: the password is sent from the browser unencrypted. Get an [SSL certificate](ssl) first.

**Edit** an existing protection to add/remove users or change passwords (an empty password field leaves it unchanged). **Remove protection**: the folder becomes public; files are not deleted.

## Hotlink protection

Other sites can't show your images, videos and PDF files on their pages, so your bandwidth isn't spent on them. Opening a file's address directly and your own sites are always allowed.

- **Turn on hotlink protection**.
- **Allow search engines and social networks:** Google, Bing, Yandex image search; Facebook, X, LinkedIn, Pinterest previews. Usually leave it on.
- **Additional allowed sites:** one domain per line. All domains and subdomains in the account are allowed automatically.
- **Save**.
