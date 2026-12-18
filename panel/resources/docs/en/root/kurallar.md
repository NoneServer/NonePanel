---
title: Web server rules
section: Domains and sites
order: 33
routes: domains.rules
summary: Per-domain nginx settings: caching, security headers, upload limit, IP blocking, custom rules.
---
Separate nginx settings for each domain. Before saving, nginx tests the configuration; if it is rejected **nothing changes** and the error is shown. So you can't break the site from this page.

Choose the **Account** and **Domain** at the top. Domains with rules are marked ● in the list.

## Presets

| Setting | What it does |
|---|---|
| Static file caching | Browsers keep images, CSS, JS and fonts cached for 30 days; pages load faster. After changing a file you may need to change its name (e.g. `style.css?v=2`). |
| Security headers | Prevents the site from being framed (iframe) on other sites and file-type sniffing, and limits referrer information. |
| Block xmlrpc.php (WordPress) | Closes `xmlrpc.php`, often used in brute-force and DDoS attacks. Don't enable it if you use Jetpack or the WordPress mobile app. |

## Upload limit (MB)

The largest size allowed in one request. Empty means 64 MB. PHP's `upload_max_filesize` and `post_max_size` must be at least as large ([PHP](php) → php.ini settings).

## Blocked IPs

One IP or network (CIDR, e.g. `203.0.113.0/24`) per line. Requests from these addresses get 403. Only this site is affected; for the whole server use the [Firewall](guvenlik-duvari).

## Custom rules (nginx)

Added to the site's `server` block; this replaces `.htaccess`. Examples: `rewrite` for old addresses, restricting a folder to an IP, extra headers.

```nginx
location /admin/ {
    allow 198.51.100.10;
    deny all;
}
rewrite ^/old-product/(.*)$ /product/$1 permanent;
```

For security these can't be used: `include`, `root`, `alias`, `*_pass` (`proxy_pass`, `fastcgi_pass`…), unix sockets, `ssl_*`, log file paths, lua/perl/js modules.

To use `.htaccess` rules as they are, put the site into [Apache mode](apache).

## Saving

After a change a **There are unsaved changes** notice appears. **Save and apply** or **Discard changes**.
