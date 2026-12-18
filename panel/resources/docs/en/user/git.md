---
title: Deploy with Git
section: Applications
order: 51
routes: u.git
summary: Deploy a GitHub, GitLab or Bitbucket repository to your site folder manually or on every push.
---
Deploys a Git repository to your site folder, manually with **Deploy** or automatically on every `push` with a webhook. Files changed by hand on the server are not overwritten. Up to 20 deployments.

## New deployment

1. **New deployment**.
2. **Name**, **Repository URL** (public repository: `https://…`; private: `git@github.com:user/repo.git`), **Branch** (e.g. `main`).
3. **Target folder:** empty or containing only the welcome page (e.g. `public_html`). Can't be changed later.
4. Optional: **Python application** (dependencies are installed and the app restarted after each deploy), **Run composer install after deploying** (Laravel, Symfony).
5. **Create**, then **Deploy**.

## Private repository

**Create deploy key** → **Copy** the public key → add it to the repository (read-only is enough). GitHub: repository → Settings → Deploy keys → Add deploy key. GitLab: Settings → Repository → Deploy keys. For other Git servers SSH is closed; use the `https` URL.

## Automatic deploy (webhook)

Add the webhook URL on the card to your repository (GitHub: Settings → Webhooks, **push** event only). If the panel's certificate isn't one browsers recognise, choose **SSL verification → Disable** on GitHub. The URL contains a secret key; don't share it. **Create new URL** invalidates the old one.

## Other

**Log / Watch** (deploy log), **Edit**, **Clone from scratch** (the folder's current state is set aside and the repository cloned again), **Remove** (the deployment is deleted; files stay).
