---
title: Audit log
section: Tools
order: 104
routes: audit.index
summary: A record of every action from the panel, the assistant, the API and the command line.
---
A record of every action sent to NoneCore: who did what, when, through which channel and with what result. Records can't be changed.

## Filters

- **Area:** the action group (accounts, domains, DNS, security…).
- **Result:** **Success**, **Failure**, **Rejected** (not done because of permission or verification).
- **Search:** account, domain, user, action name.
- **Older entries** loads further back from the end of the list.

## A record row

Time, who did it, action and result. Who did it can be:

- An admin (their email). With a "· AI" suffix if done through the assistant, "· MCP" if done over MCP.
- A customer (account name). If an admin did it through "Open customer panel", the admin's identity is shown too.
- **scheduler:** automatic jobs (backups, renewals, scans…).
- **on the server (root command line):** actions done on the server with `nonecore call …`.

The **replayed** label means the same request was sent again (and was not done twice).

For technical logs of server services see [System logs](gunlukler).
