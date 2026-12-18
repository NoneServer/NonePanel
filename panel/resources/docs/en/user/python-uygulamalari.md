---
title: Python applications
section: Applications
order: 50
routes: u.apps
summary: Installing Django, Flask, FastAPI apps, attaching them to a domain, starting them and logs.
---
Apps such as Django, Flask or FastAPI. Each app runs as your account's user in a separate service and is served on its attached domain; SSL and security settings apply. Up to 10 apps.

## Step by step

1. **New application**: name, Python version, type and entry point (below) → **Create**. The `~/apps/<name>` folder is created.
2. Upload the project files and `requirements.txt` to that folder ([File manager](dosya-yoneticisi), SFTP or [Git](git)).
3. **Install**: creates the virtual environment and installs dependencies (**Watch installation**).
4. **Start**.

## Fields

| Field | Description |
|---|---|
| Name | Lowercase letters, digits and hyphens. |
| Folder | Empty means `apps/<name>`; must be under `~/apps/`. Can't be changed later. |
| Python version | Versions installed on the server. |
| Type | **WSGI** (Django, Flask — gunicorn) or **ASGI** (FastAPI, Starlette — uvicorn). |
| Entry point | Django: `project.wsgi:application` · Flask: `app:app` · FastAPI: `main:app` · Factory: `app:create_app()` |
| Domain | The domain the app is served on; the app is served **instead of** the PHP site on that domain. With "don't attach" it only runs in the background. |
| Workers | Each worker is a separate process; memory counts against your package limit. |
| Static files URL / folder | Optional; served directly by nginx (Django: `collectstatic`). |
| Environment variables | One `KEY=value` per line. Stored securely; take effect when the app restarts. |

## Buttons

**Start / Stop / Restart** (restart after changing code), **Log** (application and install logs), **Update dependencies**, **Rebuild**, **Edit**, **Remove** (the app stops and is detached from the domain; files stay in its folder).
