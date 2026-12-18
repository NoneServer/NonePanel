---
title: Python applications
section: Domains and sites
order: 36
routes: apps.index
summary: Installing Django, Flask, FastAPI and similar apps, attaching them to a domain, starting them and logs.
---
Python applications such as Django, Flask or FastAPI can be run. Each app runs as the account's own user in a separate service and is served on its attached domain; SSL, the firewall and blocks apply. Up to 10 apps per account, and the **Python applications** feature must be on for customers to use it ([Features](ozellikler)).

If Python isn't installed on the server the page shows a notice; install it from [Components](servisler).

## Step by step

1. Choose the **Account** at the top and press **New application**.
2. Fill in the form (table below) and **Create**. The `~/apps/<name>` folder is created.
3. Upload the project files and `requirements.txt` to that folder ([File manager](dosya-yoneticisi), SFTP or [Git](git)).
4. **Install**: creates the virtual environment (venv) and installs dependencies. **Watch installation** shows the log live.
5. When "Installation complete" appears, press **Start**.

## Form fields

| Field | Description |
|---|---|
| Name | Lowercase letters, digits and hyphens. |
| Folder | Empty means `apps/<name>`. Must be under `~/apps/`. Can't be changed later. |
| Python version | Versions installed on the server. |
| Type | **WSGI** — Django, Flask (gunicorn) · **ASGI** — FastAPI, Starlette, Django ASGI (uvicorn). |
| Entry point | `module:object`. Django: `project.wsgi:application` · Flask: `app:app` · FastAPI: `main:app` · Factory function: `app:create_app()` |
| Domain | The domain the app is served on. Once attached, the app is served **instead of** the PHP site on that domain. With "don't attach (just run)" the app only runs in the background. Domains in Apache mode or attached to another app can't be chosen. |
| Workers | Each worker is a separate process; memory counts against the account's limit. |
| Static files URL / folder | Optional. nginx serves this folder directly (Django: the `collectstatic` output). E.g. URL `/static/`, folder `static`. |
| Environment variables | One `KEY=value` per line. Values are stored on the server in a file only root can read; changes take effect when the app restarts. |

## States and buttons

States: **Not installed**, **Installing**, **Starting**, **Running**, **Stopped**, **Error**. If you see "Last install failed", check the log.

- **Start / Stop / Restart.** Restart after changing code.
- **Log:** two tabs, **Application** (output while running, errors) and **Install**.
- **Update dependencies:** when `requirements.txt` changes.
- **Rebuild:** rebuilds the virtual environment from scratch.
- **Edit:** version, type, entry point, domain, workers, static files, environment variables.
- **Remove:** the app is stopped, detached from the domain and its environment variables are deleted. Files (code and virtual environment) stay in its folder.
