---
title: API keys and MCP
section: Tools
order: 103
routes: api.keys
summary: REST API for billing systems and scripts; MCP connection for AI clients.
---
You create API keys so your billing system (e.g. WHMCS) or your own scripts can create and suspend accounts. The same keys are used by AI clients such as Claude or Cursor to connect over **MCP**.

## Creating a key

1. **Create key**.
2. **Name** (e.g. "WHMCS").
3. **Abilities** — give only what is needed:

| Ability | Grants |
|---|---|
| accounts:read | Account list and account details. |
| accounts:write | Create accounts, suspend/unsuspend, password, package change. |
| accounts:delete | Deletes the account and its files (files go to quarantine). |
| accounts:login | One-time, 60-second customer panel login URL (for the "go to panel" button in a billing system). |
| packages:read | Package list. |
| server:read | Version, load, memory and disk summary. |
| mcp:read | The MCP client can look at server status, logs, accounts and security events (secrets are masked). |
| mcp:write | The MCP client can also make changes such as restarting services, getting SSL, blocking IPs (no deletes). Must be given together with mcp:read. |

4. **Allowed IP addresses** (optional but recommended) and **Expiry date** (optional).
5. Verification code → **Create**. The key is shown **once**; copy it into the system that will use it. If you lose it, revoke it and create a new one.

The list shows each key's last use, IP restriction, expiry and state (**revoked**, **expired**). **Cancel**: systems using this key lose access immediately; it can't be undone.

## REST API

The **API documentation** section on the page lists the address and endpoints.

- Address: `https://server:4643/api/v1/…`
- Authentication: the `Authorization: Bearer <key>` header. Requests and responses are JSON. 120 requests per minute per key.
- Response: `{"ok": true, "data": …}` or `{"ok": false, "error": {"code": …, "message": …}}`. Error codes: `unauthorized` (401), `forbidden` / `ip_not_allowed` (403), `not_found` (404), `conflict` (409), `invalid_params` (422), `rate_limited` (429).

| Method and path | Ability | Description |
|---|---|---|
| GET /accounts | accounts:read | Account list (`?status=active\|suspended`, `?domain=`). |
| GET /accounts/{username} | accounts:read | Account details and usage. |
| POST /accounts | accounts:write | Create an account: `domain`, `package` (name or id), optional `username`, `php`, `email`, `password`. If no password is sent one is generated and returned. |
| POST /accounts/{username}/suspend | accounts:write | Suspend (`reason`). |
| POST /accounts/{username}/unsuspend | accounts:write | Unsuspend. |
| POST /accounts/{username}/password | accounts:write | New SFTP/panel password. |
| POST /accounts/{username}/package | accounts:write | Change package (`package`). |
| DELETE /accounts/{username} | accounts:delete | Delete the account (`confirm` = username). |
| POST /accounts/{username}/login | accounts:login | One-time customer panel login URL valid for 60 s. |
| GET /packages | packages:read | Package list. |
| GET /server | server:read | Server summary. |

The page also has a "create account" example (curl).

## MCP: connecting AI clients

Claude, Cursor or another client that supports MCP connects to the server at `https://server:4643/api/mcp`.

- Transport: Streamable HTTP. Authentication: `Authorization: Bearer <key>` (at least `mcp:read`).
- The same tools as the in-panel [assistant](asistan) are offered. Change tools need `mcp:write` and the client asks for approval. There are no delete, password or shell operations.
- Actions done over MCP are written to the audit log with a "· MCP" suffix.
- The page has an example client configuration (JSON).

> If the panel uses the certificate generated at installation, some clients refuse to connect; get a Let's Encrypt certificate for the panel on the [Hostname](sunucu-ayarlari) page and use the hostname in the client. Restricting the key by IP is recommended.
