---
title: Virus scan
section: Security
order: 70
routes: u.malware
summary: Scanning your account for viruses and PHP web shell patterns, quarantine and restore.
---
Your files are scanned with ClamAV (if installed on the server) and against PHP web shell patterns. Files found are **not deleted automatically**; you quarantine them.

## Scanning

- **Quick scan:** files changed in the last 8 days.
- **Full scan:** all files.

Scans run in the background; you can close the page. You can start at most one scan an hour. Your provider may also run scheduled scans; their results appear here.

## What is looked for

Besides virus signatures: running encoded code (eval + decoding), running visitor input as code, known web shell fingerprints, PHP files in upload folders, PHP code hidden in image or text files and similar.

## Results

Each file found shows its kind (**Dangerous** / **Suspicious**), description and last change time:

- **Quarantine:** the file is removed from your site and kept somewhere unreachable. If your site uses the file it may break; restore it if needed.
- **Ignore:** a false alarm; you won't be warned again unless the file changes (**Ignored** → **Warn again**).
- **Open folder:** shows the file in the file manager.

In the **Quarantine** section: **Restore** or **Delete permanently**.

> If a malicious file was found, deleting it may not be enough: update WordPress and its plugins, change all passwords (panel, database, WordPress admin) and if needed go back to a clean backup.
