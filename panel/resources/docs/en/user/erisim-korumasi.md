---
title: Access protection (folder password and hotlinking)
section: Sites
order: 22
routes: u.access
summary: Protect a folder with a username and password; stop images being shown on other sites.
---
Choose the **Domain** at the top.

## Folder password protection

The browser asks for a username and password before the visitor enters the folder. PHP files in the folder are protected too.

1. **Protect folder**.
2. **Folder:** path from the site root (e.g. `/admin`); `/` for the whole site.
3. **Title in the sign-in dialog.**
4. **Users:** username and password (**Generate a new password**); **Add user** for more.
5. **Save**.

The panel doesn't store the password; note it before saving. If the site has no SSL the password travels unencrypted; get [SSL](alan-adlari) first.

With **Edit** you can add or remove users and change passwords (an empty password stays unchanged). **Remove protection**: the folder becomes public; files are not deleted.

## Hotlink protection

Other sites can't show your images, videos and PDF files on their pages, so your bandwidth isn't spent on them. Opening a file directly and your own sites are always allowed.

- **Turn on hotlink protection**.
- **Allow search engines and social networks** (Google images, Facebook/X/LinkedIn previews) — usually leave it on.
- **Additional allowed sites:** one domain per line. All domains in your account are allowed automatically.
- **Save**.
