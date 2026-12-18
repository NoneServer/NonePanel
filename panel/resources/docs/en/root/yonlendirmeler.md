---
title: Redirects
section: Domains and sites
order: 32
routes: domains.redirects
summary: Redirect a whole domain or a single page to another address with 301/302.
---
Used to move a whole domain to another address or send a single page to its new address. Examples: moving an old domain to a new one, redirecting a deleted page to its replacement.

## List

Filter with the **Account** and **Domain** selectors. Each row shows the source, target and type (**permanent** / **temporary**) and the scope:

- **Whole site, path kept**
- **Whole site, to the target itself**
- **This address only**

## Adding a redirect

1. **Add redirect**.
2. Choose the **Account** and **Domain**.
3. **What should be redirected?**
   - **Whole site:** every request to the domain.
   - **A single address:** only one path. **Path** must start with `/` (e.g. `/old-page`). To redirect the whole site choose "Whole site" instead.
4. **Target:** a full address starting with `https://`, or (for a single address) a path on the same site like `/new-page`.
5. **Keep the path** (whole site only): when on, `old.com/about` → `new.com/about`. When off every request goes to the target itself.
6. **Type:**
   - **301 · permanent:** search engines record the new address. Use this for moves.
   - **302 · temporary:** for short-term redirects.
7. **Add**.

> Browsers remember 301 redirects for a long time. Use 302 while testing and switch to 301 when you are sure.

## Removing

**Remove**: the address shows the site's own content again.
