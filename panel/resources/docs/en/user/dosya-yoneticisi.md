---
title: File manager
section: Files
order: 40
routes: u.files
summary: Editing, uploading, downloading, moving, permissions, zip/tar.gz archiving and extracting files.
---
Your site's files. Edit, upload, download, archive or extract; all actions use your account's permissions and you can't leave your home folder.

## Navigating

The **Location** bar shows the current folder; click folder names to go up, **Back to home folder** returns to the start. Your site's files are usually in `public_html`.

- **Hidden files:** shows files starting with a dot such as `.htaccess`, `.env`, `.user.ini`.
- **Search this folder**, **Refresh**.

## Creating and editing

- **New folder**, **New file**.
- Click a text file's name or **Edit** → edit → **Save**.
- If the file was changed elsewhere (SFTP or your site) while you were editing, a warning appears; **Save anyway** loses that change.

## Uploading and downloading

- **Upload** or **drag and drop** files onto the page. **Overwrite files with the same name** option.
- When you upload a **zip** or **tar.gz** you are asked "Do you want to extract it now?".
- **Download** on a file's row. To download a folder, **Compress** it first.

## Bulk actions

Select with the boxes at the start of rows (**Select all**):

| Button | What it does |
|---|---|
| Move / Copy | To a target folder (path relative to home; the folder must exist). |
| Compress | Collects the selection into a zip file. |
| Permissions | Usually **644** for files, **755** for folders. Permissions like 777 and 666 that let everyone write can't be set. |
| Delete | Deletes **permanently**; can't be undone. You can go back to a backup ([Backups](yedekler)). |

A single item can also be renamed (**Rename**). On a zip/tar.gz row, **Extract archive**: choose the target folder. For safety, symbolic links in the archive and entries trying to escape the folder are skipped.

**Security rules:** permissions that let everyone write (e.g. 777, 666) can't be set. The `public_html`, `logs`, `tmp`, `apps` and `.ssh` folders in the home folder are used by the panel; they can't be deleted, moved or have their permissions changed (the files inside them are free).
