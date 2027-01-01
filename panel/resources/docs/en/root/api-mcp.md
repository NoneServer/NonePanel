---
title: API keys and MCP
section: Tools
order: 103
routes: api.keys
summary: REST API and signed webhooks for billing systems and scripts; MCP connection for AI clients.
---
You create API keys so your billing system (e.g. WHMCS) or your own scripts can create and suspend accounts. If you'd rather not run a separate billing system, you can use the panel's own [Billing](faturalama) section. The same keys are used by AI clients such as Claude or Cursor to connect over **MCP**.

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
| packages:read | Package list (name, description, limits). |
| orders:read / orders:write | View [Billing](faturalama) orders / create orders and report a payment taken by your own payment system as "paid". |
| server:read | Version, load, memory and disk summary. |
| domains:read / domains:write | View an account's domains / add and remove addon and subdomains. |
| ssl:read / ssl:write | View certificates / get Let's Encrypt certificates. |
| dns:read / dns:write | View DNS zones / write and delete record sets. |
| databases:read / databases:write | View databases / create and delete databases and their users. |
| mail:read / mail:write | View mailboxes (passwords are never returned) / create and delete mailboxes. |
| backup:read / backup:write | Backup summary and taken backups / start a backup now. |
| jobs:read | Background jobs and their progress. |
| mcp:read | The MCP client can look at server status, logs, accounts and security events (secrets are masked). |
| mcp:write | The MCP client can also make changes such as restarting services, getting SSL, blocking IPs (no deletes). Must be given together with mcp:read. |

4. **Allowed IP addresses** (optional but recommended; a single IP or a network like `198.51.100.0/24`), **Expiry date** (optional) and **Max requests per minute** (120 if empty).
   For a billing system, the **Billing preset** button selects the recommended permissions in one click (create, suspend, extend, panel login link, package list; **no delete**) and makes the IP address required.
5. Verification code → **Create**. The key is shown **once**; copy it into the system that will use it. If you lose it, revoke it and create a new one.

The list shows each key's last use, IP restriction, expiry and state (**revoked**, **expired**). **Cancel**: systems using this key lose access immediately; it can't be undone.

## REST API

The **API documentation** section on the page lists the address and endpoints.

- Address: `https://server:4643/api/v1/…`
- Authentication: the `Authorization: Bearer <key>` header. Requests and responses are JSON. 120 requests per minute per key (can be changed per key); when exceeded you get `429` with a `Retry-After` header.
- **Safe retries (Idempotency-Key):** add an `Idempotency-Key: <unique-value>` header (8–100 characters) to requests that change something (POST, PUT, DELETE). If the connection drops and you resend with the same key, the action is not done twice; the first response comes back unchanged with an `Idempotent-Replayed: true` header. The same key with a different body gives `422 idempotency_mismatch`; while the first request is still running you get `409 idempotency_in_progress`. Keys are kept for 24 hours (responses encrypted).
- Response: `{"ok": true, "data": …}` or `{"ok": false, "error": {"code": …, "message": …}}`. Error codes: `unauthorized` (401), `forbidden` / `ip_not_allowed` (403), `not_found` (404), `conflict` (409), `invalid_params` (422), `rate_limited` / `bulk_limited` (429).

| Method and path | Ability | Description |
|---|---|---|
| GET /accounts | accounts:read | Account list (`?status=active\|suspended`, `?domain=`). |
| GET /accounts/{username} | accounts:read | Account details, usage and `connection`: customer panel URL, SFTP (host, port, username, directory), nameservers and, if email is installed, webmail plus IMAP/POP3/SMTP servers and ports. |
| POST /accounts/{user}/renew | accounts:write | Extend the term: `period` (`monthly` \| `yearly`; the account's cycle if empty) or `expires_at`. Extends from today or the current expiry (whichever is later); an account suspended because it expired is unsuspended. |
| POST /accounts/{user}/activation | accounts:write | Send a new set-password link (`email`; the account's address if empty). Invalidates the previous one. |
| POST /accounts | accounts:write | Create an account: `domain`, `package` (name or ID), optional `username`, `php`, `email`, `password`, `billing_cycle` (`none` \| `monthly` \| `yearly` \| `custom`), `expires_at` (YYYY-MM-DD), `notify` (`none` \| `activation` \| `password`). If no password is sent one is generated and returned (not returned when the `notify=activation` email was sent). The response also includes `connection` and `customer_panel`; use them to show the customer their connection details. |
| POST /accounts/{username}/suspend | accounts:write | Suspend (`reason`). |
| POST /accounts/{username}/unsuspend | accounts:write | Unsuspend. |
| POST /accounts/{username}/password | accounts:write | New SFTP/panel password. |
| POST /accounts/{username}/package | accounts:write | Change package (`package`). |
| DELETE /accounts/{username} | accounts:delete | Delete the account (`confirm` = username). If a waiting period is set (7 days by default) the account is not deleted at once: it is suspended and the response is `202` with `delete_at`; `unsuspend` during that time cancels the deletion. |
| POST /accounts/{username}/login | accounts:login | One-time customer panel login URL valid for 60 s. |
| GET /packages | packages:read | Package list: name, description (`description`, `description_en`) and limits (`-1` = unlimited). |
| GET /server | server:read | Server summary. |
| GET /accounts/{user}/domains | domains:read | The account's domains. |
| POST /accounts/{user}/domains | domains:write | Add a domain: `name`, `kind` (`addon` \| `sub`), `www`, `docroot`. |
| DELETE /accounts/{user}/domains/{name} | domains:write | Remove a domain (`confirm` = domain name, `delete_files`). |
| GET /accounts/{user}/ssl | ssl:read | Certificates and expiry dates. |
| POST /accounts/{user}/ssl | ssl:write | Get a Let's Encrypt certificate: `domain`, `include_www`, `wildcard`. |
| GET /accounts/{user}/databases | databases:read | Databases and their users. |
| POST /accounts/{user}/databases | databases:write | Create a database (`name`); with `user`, its user is created too and gets full rights (`password` is generated if not sent and returned in the response). |
| DELETE /accounts/{user}/databases/{name} | databases:write | Delete a database (`confirm` = full name); it is backed up to quarantine first. |
| GET /accounts/{user}/mailboxes | mail:read | Mailboxes and usage. |
| POST /accounts/{user}/mailboxes | mail:write | Create a mailbox: `domain`, `local`, `quota_mb`, `password` (generated if not sent). |
| DELETE /accounts/{user}/mailboxes/{address} | mail:write | Delete a mailbox (`confirm` = address). |
| GET /dns/zones | dns:read | DNS zones. |
| GET /dns/zones/{zone} | dns:read | The zone's records. |
| PUT /dns/zones/{zone}/records | dns:write | Write a record set: `name`, `type`, `ttl`, `records` (empty list = delete). |
| GET /backups | backup:read | Backup settings summary, jobs and taken backups. |
| POST /backups/run | backup:write | Start a backup now (`accounts`: optional list of usernames). |
| GET /jobs | jobs:read | Background jobs. |
| GET /orders | orders:read | Orders (`?status=pending\|paid\|completed\|failed\|cancelled`, `?limit=`). |
| GET /orders/{no} | orders:read | Order details. |
| POST /orders | orders:write | Create an order: `kind` (`new` \| `renew`), `package` and `domain` for a new account, `account` for a renewal; `period` (`monthly` \| `yearly`), `customer` (`name`, `email`, `phone`…), `notify`. The amount comes from the package price (any amount sent is ignored). The response includes `payment_url`, the payment page to send the customer to. |
| POST /orders/{no}/paid | orders:write | Report a payment you took in your own system (`reference`): the account is created or its term extended. Reporting the same order again returns `409`. |

The page also has a "create account" example (curl).

## Automatic accounts after payment

The recommended way to create the account in NonePanel automatically when a payment is confirmed on your own site or billing system:

1. Create a key with only `accounts:write` (and `accounts:read` if needed); put only the IP of the server hosting your site under **Allowed IP** and always send the request from that server (never from the browser).
2. When the payment provider's **server-to-server** notification (callback/webhook) arrives, verify the payment with the provider's signature and the amount, then call `POST /accounts` with `domain`, the `package` matching the product, the customer's `email`, `billing_cycle` and `notify: "activation"`.
3. Send the order number as the `Idempotency-Key` (e.g. `order-1042`). If the provider repeats the notification or the connection drops, no second account is created; the first response comes back unchanged.
4. No password is emailed: the customer gets a one-time **set your password** link valid for 48 hours (template: **Customer: account activation**, [Notifications](bildirimler) → Email templates). Once used, the customer goes straight into their panel with their own password. If it expires, send a new one with `POST /accounts/{user}/activation`.
5. For renewals call `POST /accounts/{user}/renew` (again with the order number as `Idempotency-Key`).

If SMTP isn't set up in the panel, no email can be sent; `warnings` in the response says so and the password is returned in the response.

## Safety measures

These limit the damage if a key, or the billing system that uses it, is compromised. Set them in the **Safety measures** card on the page (a two-factor code is required when loosening them — shortening the wait or raising the limit); they apply to all keys:

- **Days before an account deleted via the API is removed** (default 7, at most 90): `DELETE /accounts/…` does not delete the account at once; it suspends it, shows it in the [Accounts](hesaplar) list with a **Will be deleted on …** tag and notifies you. Activating the account during that time cancels the deletion. **0** deletes at once (not recommended).
- **Maximum account operations per key per hour** (default 20): creating, suspending and deleting accounts count. If exceeded, those requests from that key are refused with `429 bulk_limited` for an hour and you get a **critical** notification. If you didn't expect it, revoke the key at once. **0** = unlimited.
- Don't give a billing system **delete permission**, and put an **IP restriction** on its key (the Billing preset does both).

## Webhooks

When an account is created, suspended, unsuspended, changes package or is deleted, and when a panel notification is raised (critical, warning, info), NonePanel sends a signed request to the address you give. It works for changes made from the panel, the API or the command line.

1. **Add webhook** → **Name**, **Address** (`https://` only), **Events**, verification code → **Add**.
2. The **signing secret** (`whsec_…`) is shown once; save it on the receiving side.
3. **Send test** sends a `ping` event right away and shows the result. **Deliveries** shows the last 20 deliveries (state, attempts, HTTP code, time). **Disable / Enable**, **Delete**.

Request body: `{"id", "event", "created_at", "data"}`. Headers: `X-NonePanel-Event`, `X-NonePanel-Delivery` (unique; ignore it if the same one arrives twice) and `X-NonePanel-Signature: t=<time>,v1=<signature>`. The signature is the HMAC-SHA256 (hex) of `"<time>.<raw body>"` with the secret. When verifying, also check that the time is not older than 5 minutes; the page has a PHP example.

- Responses other than 2xx and a 10-second timeout count as failures; they are retried after 1, 5, 15, 60 and 240 minutes. After 50 failed deliveries in a row the webhook turns itself off.
- Redirects are not followed. The address can't point into a private network (10.x, 192.168.x, 127.x…) or at this server; the connection is pinned to the checked IP.
- Delivery records are kept for 30 days. Up to 20 webhooks can be added.

## MCP: connecting AI clients

Claude, Cursor or another client that supports MCP connects to the server at `https://server:4643/api/mcp`.

- Transport: Streamable HTTP. Authentication: `Authorization: Bearer <key>` (at least `mcp:read`).
- The same tools as the in-panel [assistant](asistan) are offered. Change tools need `mcp:write` and the client asks for approval. There are no delete, password or shell operations.
- Actions done over MCP are written to the audit log with a "· MCP" suffix.
- The page has an example client configuration (JSON).

> If the panel uses the certificate generated at installation, some clients refuse to connect; get a Let's Encrypt certificate for the panel on the [Hostname](sunucu-ayarlari) page and use the hostname in the client. Restricting the key by IP is recommended.
