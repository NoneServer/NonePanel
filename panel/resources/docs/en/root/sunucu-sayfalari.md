---
title: Server pages (errors, welcome, no site)
section: Server
order: 94
routes: server.pages
summary: Edit the error pages visitors see, the new site welcome page and the "no site" page shown on the server hostname.
---
**Server tasks → Server pages** edits the pages NonePanel shows to visitors:

| Page | When it appears |
|---|---|
| New site welcome page | Every new site's `public_html/index.html`, until the site owner uploads their own files |
| No site at this address | When someone visits the hostname, the IP address or a domain that isn't configured on the server |
| 404, 403, 50x | Errors produced by nginx itself (applications' own error pages are not touched) |
| Suspended site | On all domains of a suspended account |
| Panel not responding | At the panel address when the panel's PHP service isn't running |

Pick a page on the left. There are three tabs:

- **Edit and preview:** edit the HTML and see a live preview on the right. The preview shows sample values instead of the domain and error code.
- **Live page:** what visitors see right now.
- **Default page:** NonePanel's default page.

**Save and publish** puts the page live at once. Custom pages are marked **custom** in the list; NonePanel updates don't overwrite them. **Reset to default** deletes your custom page. **Load default into editor** brings the default page into the editor as a starting point.

## Writing pages

- Write a single HTML file; put the CSS inside the page with `<style>`. JavaScript and external files may be blocked by a site's security settings.
- In the welcome page, `{{alan_adi}}` is replaced with the site's domain.
- In the other pages you can use `<!--# echo var="host" -->` for the requested domain and `<!--# echo var="status" -->` for the error code.

## Applying to existing sites

When you save the welcome page with **Also apply to existing sites that still show the welcome page** ticked, sites whose `index.html` is still the NonePanel welcome page are updated too. Sites with their own files are not touched. Customers can also set error pages for their own sites in **IP blocking and error pages**.
