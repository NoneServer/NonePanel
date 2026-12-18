---
title: Virus and malware scanning
section: Security
order: 84
routes: security.malware
summary: Scanning accounts with ClamAV and PHP web shell patterns, quarantine and scheduled scans.
---
Files are scanned with ClamAV and against PHP web shell patterns. The scan runs as the account's own user in a closed environment. Files found are **not deleted automatically**; you quarantine them.

If ClamAV isn't installed, only the PHP patterns are checked; for signature scanning install ClamAV from [Components](servisler). The last update time of the ClamAV signatures is shown on the page.

## Scan types

- **Quick scan:** files changed in the last 8 days.
- **Full scan:** all files.

Each account row has both buttons; **Quick / Full scan all accounts** at the top scans them all in turn. Scans run in the background; you can close the page. **Stop**: results for scanned accounts are kept, the rest are not scanned.

## What is looked for

Besides ClamAV signatures, these PHP patterns:

- Running encoded code (eval + decoding)
- Running visitor input as a command/code
- Dynamic function calls with visitor input
- Running code with `preg_replace /e`
- Known web shell fingerprint
- Long encoded block + dynamic code
- PHP file in an uploads folder
- PHP code hidden in an image/text file

## Results

The account row shows the last scan and the **Dangerous**, **Suspicious** and **Quarantined** counts. **Details** opens the files found. For each file:

- **Quarantine:** the file is removed from the site and kept somewhere unreachable. If the site uses the file it may break; restore it if needed.
- **Ignore:** a false alarm; you won't be warned again unless the file changes. **Ignored** list → **Warn again**.
- **Open folder:** opens the file's folder in the [File manager](dosya-yoneticisi).

In the **Quarantine** section: **Restore** (the file goes back to its place) or **Delete permanently** (can't be undone).

> "Suspicious" doesn't always mean malicious; some plugins legitimately use encoded code. Look at what the file is before quarantining it.

## Scheduled scan

**Frequency:** Off · Quick every day (files changed in the last 8 days) · Full every Sunday · Full every day. Choose a **Time** and **Save**. All accounts are scanned in turn at low priority. Recommended: quick every day + a manual full scan once a month, or full every Sunday.

The **Recent scans** list shows the type (quick/full), who started it (manual/customer/scheduled), file count and findings. Customers can scan their own account if the **Virus scan** feature is on.
