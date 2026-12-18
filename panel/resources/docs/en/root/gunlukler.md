---
title: System logs
section: Server
order: 95
routes: server.logs
summary: Searching and following logs of services, the kernel and accounts' PHP.
---
Logs of services and the kernel (journal). Newest first.

## Filters

- **Source:** **Whole system**, **Kernel**, **Services** (a single service can be chosen), **Accounts' PHP**.
- **Priority:** **error**, **warning**, **important**, **info**, **debug** and above.
- **Search logs:** text search.
- **Time range:** last 15 minutes, 1 hour, 1 day…
- **Follow live:** fetches new entries every 5 seconds.
- **Older entries:** loads further back from the end of the list.

## When to look here

- When a package job (PHP install, component, system update) says "failed".
- When a service won't start (choose the service, filter by **error**).
- When a site's PHP shows errors (**Accounts' PHP**). Errors of sites in Apache mode are also on the [Apache mode](apache) page.

The record of actions done in the panel is not here but in the [Audit log](audit).
