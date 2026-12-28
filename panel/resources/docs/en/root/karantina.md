---
title: Quarantine
section: Server
order: 97
routes: server.quarantine
summary: Where deleted accounts' files, database backups and removed folders are kept for a while; restoring and permanent deletion.
---
Files of deleted accounts, database backups taken before deletion, removed domain folders and files removed by the consistency check wait here. Only root can access them.

Quarantined files are owned by root: they don't count toward the account's disk and file-count quota, and the customer can't see or delete them. When restored, ownership goes back to the account.

Each item shows its type (**Files of a deleted account**, **Database backup**, **Removed domain folder**, **Removed file**), size, date and when it will be deleted.

## Retention

**Retention (days)** → **Save**. Expired items are deleted permanently once a day. Setting 0 turns automatic deletion off (the disk may fill up).

## Deleting permanently

**Delete permanently**: the item is deleted beyond recovery; asks for a two-factor code. Use it when you need disk space.

## Restoring

The **Restore** button on an item's row:

- **Folders** (removed domain folder, folder set aside by Git, a deleted account's files): moved into the owner account's home folder as `~/geri-yuklenen/<item name>`. Existing files are never overwritten; you then move the files where you want with the [File manager](dosya-yoneticisi). The files count toward the account's disk quota.
- **Database backups** (MySQL `.sql.gz`, PostgreSQL `.dump`): the database is recreated with the same name and the dump is loaded into it. If a database with the same name exists, nothing is restored (delete or back it up first). User privileges don't come back; grant them on the [Databases](mysql) page.
- **Removed files** (system configuration) aren't restored; NonePanel regenerates them from the account records ([Consistency check](tutarlilik)).

The item's owner account must exist. To bring back a whole deleted account the easiest way is to [recreate it from a backup](yedekleme); if you created the account again with the same name you can restore its old files from here too. A restored item leaves the quarantine.
