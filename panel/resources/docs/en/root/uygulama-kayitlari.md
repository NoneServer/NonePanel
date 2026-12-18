---
title: App registrations (Google / Microsoft)
section: Backups
order: 72
routes: backup.apps
summary: Doing the one-time Google Drive and OneDrive app registration for remote backups.
---
Google Drive and OneDrive require an "app registration" before a server can write files on a user's behalf. You do it once; after that you and your customers connect your own Google or Microsoft account with a code. Registration is free and takes about 10 minutes. Each card's state: **Not set up**, **Ready** or **Invalid**. **Show guide** opens the steps.

## Google Drive

1. Go to [console.cloud.google.com](https://console.cloud.google.com) with your Google account. Create a **New project** from the project picker at the top (name: `NonePanel`).
2. In the left menu **APIs & Services → Library**; search for **Google Drive API** and **Enable**.
3. **Google Auth Platform** (formerly "OAuth consent screen") → **Get started**. App name `NonePanel Backup`, your own address as support email; audience **External**; contact email; accept the terms → **Create**.
4. **Data Access** → **Add scopes** → choose `.../auth/drive.file` from the list → **Update** → **Save**. This scope only allows files NonePanel creates itself; it doesn't need a Google review.
5. **Audience** → **Publish app** → **Confirm**. The status must be **In production**. Important: if it stays in "Testing", the connection breaks every 7 days.
6. **Clients** → **Create client**. Application type: **TVs and Limited Input devices**. Name: `NonePanel` → **Create**.
7. Paste the **Client ID** and **Client secret** from the dialog into the panel → **Save**. The connection is tested automatically on save; **Test** tries again.

## OneDrive (Microsoft)

1. Go to [entra.microsoft.com](https://entra.microsoft.com). If you sign in with a personal Microsoft account and get a "no directory / no tenant" warning, create a free Azure account first, then continue from this address.
2. **Applications → App registrations → New registration**. Name: `NonePanel Backup`. Supported account types: **Accounts in any organizational directory and personal Microsoft accounts**. Leave the redirect URI empty → **Register**.
3. **Authentication** → Advanced settings → **Allow public client flows**: **Yes** → **Save**. Without this, signing in with a code doesn't work.
4. **API permissions → Add a permission → Microsoft Graph → Delegated permissions**: choose `Files.ReadWrite.AppFolder`, `offline_access` and `User.Read` → **Add permissions**. The app folder permission lets NonePanel access only its own folder (Apps/NonePanel Backup).
5. Paste the **Application (client) ID** from the Overview page into the panel → **Save**. OneDrive doesn't need a secret.

## Security

These IDs only mean "this server may write to its own folder on behalf of the user who allows it"; on their own they give access to no account. Each user grants access separately with their own account and can revoke it at any time from their Google or Microsoft account settings. Backups are also encrypted on the server.
