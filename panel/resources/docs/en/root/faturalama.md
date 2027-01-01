---
title: Billing (orders and payment)
section: Accounts
order: 24
routes: billing.orders, billing.settings
summary: Selling packages: a public order page, payment by iyzico, PayTR, Stripe and bank transfer, VAT, automatic accounts after payment, renewals and receipts.
---
With NonePanel's own billing section you can sell hosting packages without installing a separate billing system. The customer picks a package and pays; once the payment is verified the account is created and a link to set the password is emailed. A customer whose term is ending extends it from the **Payments** page in the customer panel.

Card details never reach this server: card payments are taken on the payment provider's own secure page (iyzico, PayTR, Stripe), and NonePanel verifies the result by asking the provider with a signed request.

> This section produces payment receipts; it **does not issue invoices** (e-Arşiv / e-Fatura). Issue your invoice separately through your accountant's or e-invoice provider's system. We suggest having a legal adviser prepare the distance sales agreement, preliminary information form and privacy (KVKK) notice; the panel includes no sample text.

## Setup, step by step

1. **Billing → Billing settings → General:** tick **Billing on**; choose the currency, the **VAT rate** (e.g. 20) and how prices are entered (below).
2. **Payment methods:** turn on the methods you'll use and enter their keys (below).
3. **Company details:** company name, address, tax office and number, MERSİS (optional), phone and email. Shown as seller details on the receipt, order page and agreements.
4. **Agreements:** write or paste the preliminary information form, distance sales agreement and Privacy Policy (KVKK notice). The editor buttons add bold text, headings, lists and links, and **Preview** shows the result; HTML code is not run (Turkish and optional English; if the English is empty, the Turkish is shown). The customer accepts them when ordering.
5. **Accounts → Packages:** edit the package you'll sell, tick **For sale on the order page** under **Sales (billing)** and enter the monthly and/or yearly price ([Packages](paketler)). The package description is shown on the order page.
6. If you changed payment methods or keys, saving asks for a two-factor code.
7. SMTP must be set up for emails to go out ([Notifications](bildirimler)). If it isn't, the Orders and Billing settings pages show a warning; orders still complete, but the customer gets no email and the order shows a **warning** tag. The look of the emails: Notifications → Email theme.

If no usable payment method is left when you save, you get a warning; the order page then takes no payments.

## VAT and prices

**How are prices entered?**

- **Excluding VAT** (recommended): VAT is added on top of the package price. 100.00 and 20% VAT → the customer pays 120.00; the order page shows "100.00 + 20% VAT · total 120.00".
- **Including VAT:** the price you enter is the total to pay; VAT is shown split out of it. 120.00 and 20% VAT → 100.00 + 20.00.

Either way, the payment screen, receipt and emails show **subtotal, VAT and total** on separate lines. The amount is always calculated on the server from the package's current price; neither the customer nor the API can change it. An order keeps the price from the moment it was created.

## Payment methods

| Method | What you need | Note |
|---|---|---|
| **iyzico** | API key and secret key (iyzico merchant panel → Settings). Use **Test environment (sandbox)** keys to try it. | The customer goes to iyzico's payment page, single payment. No notification URL is needed. |
| **PayTR** | Merchant ID, merchant key, merchant salt. **Test mode** to try it. | In the PayTR merchant panel, enter the address shown on the page (`https://server:4644/_np/odeme/paytr`) under **Settings → Notification URL**. The payment page opens inside the customer panel in a PayTR frame. |
| **Stripe** | Secret key (`sk_live_…` or `sk_test_…`). Optional webhook secret (`whsec_…`). | For international cards. If you add a webhook, enter the address shown on the page in the Stripe dashboard for the **checkout.session.completed** event; the payment then completes even if the customer closes the browser. |
| **Bank transfer** | Account holder, bank, IBAN, optional note. | The customer sees the bank details and the order number. When you see the payment in your account, confirm the order with **Mark as paid**. |

Secret keys are stored encrypted in the database and never shown again (**saved — type a new one to change it**). If you leave a field empty, the old value is kept.

The order and payment pages run on the customer panel address (port 4644). For payment providers to send notifications, this port must be reachable from the internet and the panel must have a valid SSL certificate ([Server settings](sunucu-ayarlari)).

## Order page

The address is shown on the **General** tab: `https://server:4644/satin-al`. Link to it from your own site.

1. The customer sees the packages for sale, the monthly/yearly price and the total with VAT, and clicks **Select**.
2. They enter the domain, billing details (full name, email, phone, address, city; optional company, ID/tax no, tax office) and payment method, accept the agreements → **Place order**.
3. They land on the order page (its link is also emailed) and pay. After a card payment is confirmed, the page updates by itself.
4. The account is created and the customer gets a **set your password** link; the order page shows **Your account is ready** and a receipt link.

Links to the agreements and the **Privacy Policy** are at the bottom of the page. The **TR / EN** buttons at the top switch the page to English. An order can't be placed for a domain already in use on this server, and a second order for the same domain isn't opened within 2 hours (the customer continues from the link in their email). Order and payment attempts are rate-limited per IP. Unpaid orders are cancelled automatically after 3 days.

## Orders

When a new order arrives you get a **New order** notification, and a **New payment** notification once it is paid (also by email if SMTP is set up). The number next to **Billing → Orders** in the menu counts orders awaiting payment and paid orders that couldn't be completed.

**Billing → Orders** lists every order: number, type (new / renewal), domain, package and period, customer, amount, method, status and date. Filter by status and type, search by number, domain or email. Click a row for details.

| Status | Meaning |
|---|---|
| **Awaiting payment** | The order exists, no payment yet. If a card was declined the order stays here, the error is shown in the details and the customer can try again. |
| **Paid** | The payment was verified but the account couldn't be created or extended (the error is in the details; you get a critical notification). |
| **Completed** | The account was created or its term extended. |
| **Cancelled** | You cancelled it, or it wasn't paid within 3 days. |

An **error** tag next to the order number marks an order that couldn't be completed; a **warning** tag marks a completed order with a note (e.g. the email to the customer couldn't be sent). The details window shows it.

- **Mark as paid** (for bank transfers; asks for a two-factor code): the account is created or extended at once and the customer gets an email.
- **Retry:** retries creating or extending the account for a paid order that couldn't be completed (e.g. after fixing the problem).
- **Cancel:** the customer can no longer pay with this order.
- **Payment link:** creates an order to extend an account's term and emails its link to the customer.

For card payments the amount and currency are compared with the order; if they don't match, the order isn't completed and the error is recorded. A repeated payment notification is ignored.

## Renewals and suspended accounts

- The customer gets reminder emails 15, 7, 3 and 1 days before the account's end date; if billing is on and the package is for sale, the email has an **Extend term** link (the **Payments** page in the customer panel).
- On **Payments** the customer sees the 1 month / 1 year options with net, VAT and total, clicks **Pay and extend** and chooses the payment method on the order page that opens. The time is added to the current end date (or to today if it has passed).
- The customer of an account suspended because its term ended can log in, but sees only the **Payments** page; once payment completes, the account opens again by itself. Accounts you suspended by hand, or that are marked for deletion, are not reopened this way.

## Receipts and emails

When a payment is received the customer gets the **Customer: payment received** email with a receipt link. The receipt shows seller and buyer details, subtotal, VAT and total, the payment method and (for cards) the provider's transaction number; **Print / save as PDF** saves it. When an order is placed, the **Customer: order received** email goes out. Both templates are edited under [Notifications](bildirimler) → Email templates. Every payment gives you a **New payment** notification.

## With your own site or billing system (API)

If you don't want to use the order page, do the same through the API ([API keys](api-mcp), `orders:read` / `orders:write`):

- `POST /orders` creates the order and returns `payment_url`; send the customer there and payment is taken with NonePanel's payment methods.
- If you took the payment in your own system, report it with `POST /orders/{no}/paid`; the account is created or extended.
