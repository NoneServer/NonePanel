---
title: File manager
section: Tools
order: 100
routes: files.index
summary: Editing, uploading, downloading, moving, permissions, zip/tar.gz archiving and extracting account files.
---
The files of the account you choose. Actions run as that account's user; you can't leave the home folder (`/home/<account>`). The file manager always works in one account's home folder.

## Getting started

Choose the **Account** at the top. The **Location** bar shows the current folder; click folder names to go up, **Back to home folder** returns to the start.

- **Hidden files:** shows files starting with a dot, such as `.htaccess` and `.env`.
- **Search this folder:** filters by name.
- **Refresh.**

If a folder has more than 10,000 items, the first 10,000 are shown.

## Creating files and folders

**New folder** / **New file**: type a name (can't contain a slash) → create.

## Editing

Click a text file's name or **Edit**; the editor opens. **Save**.

- If you close without saving, an "unsaved changes" warning appears.
- If the file was changed elsewhere while you were editing (SFTP or the site itself), a **The file changed elsewhere** warning appears. **Save anyway** loses that change; if unsure, go back to editing and reopen the file.

## Uploading

**Upload** or **drag and drop** files onto the page. The **Uploads** section shows each file's progress; **Clear** empties the list.

- If **Overwrite files with the same name** isn't ticked, an upload is rejected when a file with that name exists.
- When a **zip** or **tar.gz** is uploaded, you are asked "Do you want to extract it now?".

## Downloading

**Download** on a file's row. To download a folder, compress it first, then download the archive.

## Actions on selected items

Select with the boxes at the start of rows (**Select all** too); "n selected" appears and the buttons become active:

| Button | What it does |
|---|---|
| Move | Moves to a target folder (path relative to home; the folder must exist). |
| Copy | Copies to a target folder. |
| Compress | Collects the selection into one zip file. |
| Permissions | Changes permissions. Usually **644** for files and **755** for folders. Permissions that let everyone write (e.g. 777, 666) can't be set. |
| Delete | The selection and everything in its folders is deleted **permanently**; it can't be undone. If you have a backup you can go back to it. |

For a single item there is also **Rename**.

**Security rules:** permissions that let everyone write (e.g. 777, 666) can't be set. The `public_html`, `logs`, `tmp`, `apps` and `.ssh` folders in the home folder are used by the panel; they can't be deleted, moved or have their permissions changed (the files inside them are free).

## Extracting archives

On zip and tar.gz rows press **Extract archive**: **Extract into folder** (target folder, relative to home) → extract. For safety, symbolic links in the archive and entries trying to escape the folder are skipped.

Items labelled **unreachable** are files the account's user can't read (e.g. owned by root); fix them from the root shell in the [Terminal](terminal).
