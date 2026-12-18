---
title: Redirects
section: Sites
order: 21
routes: u.redirects
summary: Redirect a whole domain or a single page to another address with 301/302.
---
To move a whole domain to another address or send a single page to its new address. Examples: moving an old domain to a new one, redirecting a deleted page to its replacement.

## Adding a redirect

1. **Add redirect**, choose the **Domain**.
2. **What should be redirected?**
   - **Whole site:** every request to the domain.
   - **A single address:** the **Path** must start with `/` (e.g. `/old-page`).
3. **Target:** a full address starting with `https://`, or (for a single address) a path like `/new-page`.
4. **Keep the path** (whole site): when on, `old.com/about` → `new.com/about`; when off every request goes to the target itself.
5. **Type:** **301 · permanent** (search engines record the new address; for moves) or **302 · temporary**.
6. **Add**.

> Browsers remember 301 redirects for a long time. Use 302 while testing and switch to 301 when you are sure.

**Remove**: the address shows the site's own content again.
