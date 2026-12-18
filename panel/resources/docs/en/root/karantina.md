---
title: Quarantine
section: Server
order: 97
routes: server.quarantine
summary: Where deleted accounts' files, database backups and removed folders are kept for a while.
---
Files of deleted accounts, database backups taken before deletion, removed domain folders and files removed by the consistency check wait here. Only root can access them.

Each item shows its type (**Files of a deleted account**, **Database backup**, **Removed domain folder**, **Removed file**), size, date and when it will be deleted.

## Retention

**Retention (days)** → **Save**. Expired items are deleted permanently once a day. Setting 0 turns automatic deletion off (the disk may fill up).

## Deleting permanently

**Delete permanently**: the item is deleted beyond recovery; asks for a two-factor code. Use it when you need disk space.

## Getting an item back

Quarantined items are on the server under `/home/.nonepanel-quarantine/`. The panel has no direct "restore" button:

- For **a deleted account** the easiest way is to [recreate it from a backup](yedekleme).
- For **a folder or file**, copy the item into the account's folder from the root [Terminal](terminal), then give it to the account (`chown -R account:account …`).
- A **database backup** (`.sql.gz` dump) can be unpacked and imported through phpMyAdmin or from the terminal (`gunzip -c file.sql.gz | mysql database`).
