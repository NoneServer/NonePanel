---
title: Monitoring
section: Server
order: 89
routes: monitoring.index
summary: CPU, memory, load, disk and network history charts; site availability checks; alerts when thresholds are exceeded.
---
The **Monitoring** page in the menu has three tabs: **Server**, **Sites** and **Alert thresholds**.

## Server

NoneCore samples CPU, memory, system load, root disk usage and network traffic (in/out) every minute. The last 24 hours are kept per minute and the last 30 days as 15-minute averages; the history survives a server restart.

- Range: **1 hour** (per minute), **24 hours** (5-minute averages), **7 days** (30-minute), **30 days** (2-hour).
- Each chart shows the current, average and maximum value. Hover over a chart to see the time and value at that point.
- Read system load together with the core count: a load near 4 on 4 cores means all cores are busy.
- No samples are taken while the server is off; that span stays empty in the chart.

## Sites

Each address is opened **from this server** at the chosen frequency (every minute, every 5 or 15 minutes).

- **Add site:** the address (`https://` is added if missing), an optional name and **keyword**. With a keyword, the page must also contain that text, which catches a site that loads but shows an error page. It's checked once right after saving.
- **Add accounts:** adds every account's main domain on this server, checked every 5 minutes (already monitored ones are skipped).
- 2xx and 3xx responses succeed (up to 5 redirects are followed). Timeouts, DNS errors, refused connections, invalid SSL certificates, 4xx/5xx responses and a missing keyword fail.
- **Don't verify the SSL certificate** is only for internal addresses with self-signed certificates.
- Each row shows the status, last response time, 24-hour / 7-day / 30-day availability, the certificate's remaining days and a strip of the last 24 hours in half-hour cells (green up, red outage, grey no data).
- Buttons: **Check now**, **Pause/Resume**, **Edit**, **Delete** (its check history is deleted too).

A site is considered **down** once the number of failed checks in a row reaches the threshold (default 2), and you're notified; on the first successful check a **back up** notification arrives with the outage length. Checks run from this server, so if its own internet connection drops, all sites may appear down.

Check history is kept for 31 days.

## Alert thresholds

A threshold and duration for CPU, memory and system load (per core): when the average stays above the threshold for the given minutes, a **High server resource usage** notification arrives (at most once an hour per topic). Defaults: CPU 90%, memory 90%, load 2 per core — each for 10 minutes. Disk usage already has its own notification.

Whether notifications are also emailed is chosen on the [Notifications](bildirimler) page (site down, back up, high resource usage).
