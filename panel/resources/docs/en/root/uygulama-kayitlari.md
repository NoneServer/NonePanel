---
title: App registrations (Google / Microsoft)
section: Backups
order: 72
routes: backup.apps
summary: Doing the one-time Google Drive and OneDrive app registration for remote backups.
---
Google Drive and OneDrive require an "app registration" before a server can write files on a user's behalf. You do it once; after that you and your customers connect your own Google or Microsoft account with a code. Registration is free and takes about 10 minutes. Each card's state: **Not set up**, **Ready** or **Invalid**. **Show guide** opens the steps.

## Google Drive

1. Open [console.cloud.google.com](https://console.cloud.google.com/projectcreate). In the project picker at the top choose **New project** → name `NonePanel` → **Create**. In every following step make sure this project is selected at the top.
2. Open the [Google Drive API](https://console.cloud.google.com/apis/library/drive.googleapis.com) page and press **Enable**.
3. [Google Auth Platform](https://console.cloud.google.com/auth/overview) → **Get started**. App name `NonePanel Yedekleme`, user support email your own address → Next. Audience: **External** → Next. Contact information: your email → Next. Accept the terms → **Create**.
4. **Branding:** the [Branding](https://console.cloud.google.com/auth/branding) page shows the name and support email; leave the logo, home page and privacy policy fields empty for now. Google shows the app name and logo on the consent screen only after **brand verification**; until then it's normal that no name appears there, and backups still work.
5. **Data Access:** [Data Access](https://console.cloud.google.com/auth/scopes) → **Add or remove scopes** → pick `.../auth/drive.file` → **Update** → **Save**. This scope only allows the files NonePanel itself creates and needs no Google review.
6. **Audience:** [Audience](https://console.cloud.google.com/auth/audience) → **Publish app** → **Confirm**. The status must be **In production**. Important: if it stays in "Testing" the connection drops every 7 days.
7. **Clients:** [Clients](https://console.cloud.google.com/auth/clients) → **Create client**. Application type: **TVs and Limited Input devices**. Name: `NonePanel` → **Create**.
8. Paste the **Client ID** and **Client secret** shown in the dialog into the panel → **Save**. The connection is tested automatically on save; **Test** tries again.

### Brand verification (optional)

To show your own name and logo on the consent screen:

1. Have a public home page on your own domain and a privacy policy page on the same domain; the home page must link to the privacy page.
2. Verify the domain in [Google Search Console](https://search.google.com/search-console) (with the backup project's Google account).
3. On the Branding page upload a logo; enter the **App home page** and **Privacy policy** links; add the domain under **Authorized domains** → **Save**.
4. When Google finishes its checks, **Publish branding** appears on the Branding page; press it and your name and logo show on the consent screen. If issues are found you'll see them with **View issues** on the same page. The review can take a few days; backups keep working meanwhile.

## OneDrive (Microsoft)

1. Go to [entra.microsoft.com](https://entra.microsoft.com). If you sign in with a personal Microsoft account and get a "no directory / no tenant" warning, create a free Azure account first, then continue from this address.
2. **Applications → App registrations → New registration**. Name: `NonePanel Backup`. Supported account types: **Accounts in any organizational directory and personal Microsoft accounts**. Leave the redirect URI empty → **Register**.
3. **Authentication** → Advanced settings → **Allow public client flows**: **Yes** → **Save**. Without this, signing in with a code doesn't work.
4. **API permissions → Add a permission → Microsoft Graph → Delegated permissions**: choose `Files.ReadWrite.AppFolder`, `offline_access` and `User.Read` → **Add permissions**. The app folder permission lets NonePanel access only its own folder (Apps/NonePanel Backup).
5. Paste the **Application (client) ID** from the Overview page into the panel → **Save**. OneDrive doesn't need a secret.

## Security

These IDs only mean "this server may write to its own folder on behalf of the user who allows it"; on their own they give access to no account. Each user grants access separately with their own account and can revoke it at any time from their Google or Microsoft account settings. Backups are also encrypted on the server.
