---
title: IP blocking and error pages
section: Sites
order: 23
routes: u.sitetools
summary: Block access to your site from specific IP addresses; show your own pages instead of the server's error pages.
---
Page: **Domains → IP blocking and error pages**. Pick the site at the top.

## IP blocking

Visitors from the addresses you enter can't open the site (403). A single address (`203.0.113.7`) or a network (`203.0.113.0/24`, IPv6 works too), one per line, up to 200. Save it empty to remove the blocks. You can find attacking addresses in [Visitor statistics](istatistikler) or the site logs.

## Error pages

For 403, 404, 500, 502 and 503, enter the path of an `.html` file on your site (e.g. `/errors/404.html`) and upload the file to the site's folder with the [File manager](dosya-yoneticisi). Codes left empty show the server's page.

Applications such as WordPress show their own 404 pages; the pages here are for errors produced by the web server (missing file, access block, application not responding).
