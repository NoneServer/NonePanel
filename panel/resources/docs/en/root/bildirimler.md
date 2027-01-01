---
title: Notifications, email settings and templates
section: Tools
order: 102
routes: notifications, notifications.settings, notifications.templates, notifications.theme
summary: Panel notifications, SMTP setup, which events are emailed and email templates.
---
The panel scans the server every 10 minutes and shows problems as notifications: expiring accounts, full disks, crashed services, security updates and more. The page's tabs: **Notifications**, **Email settings**, **Email templates**.

## Notifications

The bell in the top bar shows the unread count. On the Notifications page:

- **All** / **Unread** filters.
- Each notification has a severity (**critical**, **warning**, **info**), time and description. **Go →** opens the related page, **Read** marks it read.
- **Mark all as read**, **Clear those older than 30 days** (read ones only).

### Event types

| Event | Severity |
|---|---|
| Account expiring / expired | warning / critical |
| Account disk quota filling up | warning |
| Server disk filling up | critical |
| Service not running | critical |
| Account's PHP version not installed | critical |
| SSL certificate expiring | critical |
| SSL renewal failed | warning |
| Server doesn't match the records ([Consistency](tutarlilik)) | critical |
| Security update available | info |
| Backup failed | critical |
| Watchdog restarted a crashed service / could not bring it back ([Overview](genel-bakis)) | info / critical |
| IP addresses blocked automatically | info |
| Restart required | info |
| New support ticket / customer reply | info |
| Panel login from a new device | info |

## Email settings (SMTP)

An SMTP server is needed to receive notifications by email. Notifications go to the email address in your profile (changed on [Profile](profil)). It can be Gmail, Yandex, Outlook or your own SMTP server; **with Gmail use an "app password" instead of your normal password.**

1. **SMTP server** (e.g. `smtp.gmail.com`), **Port** (587 or 465), encryption (TLS / SSL / **No encryption**).
2. **Username**, **Password** (stored encrypted in the database and never shown again; type to change).
3. **From address** (e.g. `panel@example.com`), **From name**.
4. **Which events should arrive by email?** Choose per event. All of them always appear in the panel bell.
5. **Also notify the customer:** 15, 7, 3, 1 days before expiry and on the expiry day, the customer gets an email too if the account has an address.
6. **Save and send a test email**. If it fails, the reason is shown.

## Email templates

Subject, text and look of notification emails. All emails share one design.

- **Template language:** Turkish and English templates are edited separately. Each recipient gets email in their own language.
- **Templates:** Admin notification, Customer: expiring, Admin: login from a new device, Customer: login from a new device, Customer: reply to support ticket, Customer: account details (welcome email), Customer: account activation (a one-time set-password link instead of a password, for accounts created through the API after payment), Test email. Edited templates are labelled **edited**. Each template shows **To** whom it goes.
- **Subject** (one line), **Text** (plain text; a blank line starts a new paragraph; HTML can't be used, the design is applied automatically), **Button text** (if empty no button is shown).
- **Variables:** click to insert at the cursor, e.g. `{alan_adi}`, `{kalan}`, `{bitis_tarihi}`, `{mesaj}`, `{sunucu}`, `{tarih}`. If you type a variable the template doesn't have, you get a warning when saving.
- **Shared appearance:** the logo, colours and footer are set on the **Email theme** page (below).
- **Preview** on the right updates with sample values.
- **Send me a test:** sends a test with this template, unsaved changes included.
- **Restore default:** the template's subject and text return to the original; the shared appearance doesn't change.

**Clear all** deletes every notification, including unread ones (asks for confirmation); **Clear older than 30 days** deletes only old, read ones.

## Email theme

**Notifications → Email theme** is the shared look of every email the panel sends: admin notifications, account welcome and activation, expiry reminders, order and payment emails. The **Preview** on the right updates with every change; pick a sample email from the list above it.

- **Brand name** and **Logo URL** (optional): a PNG or JPG at a public `https://` address, shown about 36 px tall. If empty, the brand name is shown. Some email apps don't show images until the recipient allows them; the brand name is shown then.
- **Show the server name.**
- **Colours:** accent colour (heading, button, links), background, and button/band text colour.
- **Header:** thin coloured line, coloured band or plain. **Alignment:** left or centre. **Font:** modern, classic (serif) or technical (monospace). **Corner radius:** 0–24 px.
- **Footer:** shown at the bottom of every email; add an address, contact details or a legal note. The buttons add bold text, headings, lists and links; HTML code is not run. `{sunucu}` and `{tarih}` can be used. Turkish and English footers are saved separately (choose the language at the top).
- **Send me a test** sends a test email with unsaved changes included. **Default theme** loads the original settings; they apply once you save.

> If no SMTP server is entered, no email is sent; the overview shows an **Email sending is not set up** item.

