---
title: Deploy with Git
section: Domains and sites
order: 37
routes: git.index
summary: Deploy a GitHub, GitLab or Bitbucket repository to a site folder manually or automatically with a webhook.
---
Deploys a Git repository (GitHub, GitLab, Bitbucket or another Git server) to a site folder, either manually with the **Deploy** button or automatically on every `push` with a webhook. Files changed by hand on the server are not overwritten. Up to 20 deployments per account; the **Deploy with Git** feature must be on for customers.

## New deployment

1. Choose the **Account** at the top, then **New deployment**.
2. Fill in the fields:

| Field | Description |
|---|---|
| Name | The deployment's name. |
| Repository URL | Public repository: `https://github.com/user/repo.git`. Private: `git@github.com:user/repo.git` (with a deploy key). |
| Branch | The branch to deploy, e.g. `main`. |
| Target folder | Must be empty or contain only NonePanel's welcome page (e.g. `public_html` or `public_html/site`). Can't be changed later. |
| Python application | Optional. If chosen, `requirements.txt` is installed and the app restarted after each deploy ([Python applications](python-uygulamalari)). |
| Run composer install after deploying | If there is a `composer.json`; for PHP projects such as Laravel or Symfony. |

3. **Create**.

## Private repository: deploy key

1. On the deployment's card press **Create deploy key**.
2. **Copy** the public key shown.
3. Add it to the repository (read-only access is enough):
   - GitHub: repository → Settings → Deploy keys → Add deploy key.
   - GitLab: Settings → Repository → Deploy keys.
4. **Deploy**.

GitHub, GitLab and Bitbucket are reached over port 443. For other Git servers outbound SSH (22) is closed; use the `https` URL.

## First deploy and after

- **Deploy:** clones the repository the first time and pulls the latest changes afterwards. The card shows the **Latest version** (commit) and state: **Not deployed yet**, **Deploying**, **Live**, **Last deployment failed**.
- **Watch / Log:** the deploy log. If it fails, the reason is there.

## Automatic deploy (webhook)

1. Copy the webhook URL on the card.
2. Add it to the repository. GitHub: Settings → Webhooks → Add webhook; any content type, **push** event only.
3. From now on every push updates the site automatically.

The URL contains a secret key; don't share it. If you think it leaked, **Create new URL**: the old one stops working immediately; update the repository setting.

> If the panel still uses the certificate generated at installation, GitHub sees this address as having an "untrusted certificate"; when adding the webhook you must choose **SSL verification → Disable**. Get a Let's Encrypt certificate for the panel on the [Hostname](sunucu-ayarlari) page and this isn't needed.

## Other buttons

- **Edit:** name, repository URL, branch, Python application, composer option.
- **Clone from scratch:** the folder's current state is moved to [Quarantine](karantina) (not deleted; it can be restored from there) and the repository is cloned again. Files changed by hand on the server are not in the new copy.
- **Remove:** the deployment and its webhook URL are deleted. The site's files stay in the folder.
