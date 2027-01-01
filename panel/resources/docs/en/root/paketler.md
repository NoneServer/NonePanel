---
title: Packages
section: Accounts
order: 21
routes: accounts.packages
summary: Packages that set account resource limits (disk, CPU, RAM, processes, PHP).
---
A package is a set of resource limits for an account. You choose a package when creating an account; when you change a package you can apply it to the accounts using it. Package features (SFTP, file manager, number of domains…) are on a separate page: [Features](ozellikler).

## List

Each package shows its name, description, limits and how many accounts use it. The **default** label marks the package preselected in the new account form.

## Creating or editing a package

**New package** or the package's **Edit** button:

| Field | Meaning |
|---|---|
| Package name, Description | Shown in the account form and the customer panel. |
| Name / Description (English) | Shown when the panel is used in English. If empty the Turkish text is shown. |
| Disk | The account's disk quota. |
| CPU | As a percentage; 100 = 1 core, 200 = 2 cores. |
| RAM | Total memory of all the account's processes. |
| File count | Maximum number of files (inodes). |
| Process limit | Maximum processes the account can run at once. |
| PHP workers | PHP requests handled at the same time (concurrent requests). Increase for busy sites, and give enough RAM. |
| Disk I/O priority | 1–10000, default 100. A higher value gets priority for disk access. |
| PHP versions the customer can choose | Pick versions or **All installed versions** (including newly installed ones). |
| Default package | Preselected in the new account form. |
| Also apply to the n accounts using this package | If ticked, the new limits are applied to those accounts immediately. |

**Unlimited:** the **Unlimited** box next to Disk, RAM, CPU, File count and Process limit removes that limit; **Remove the disk, RAM, CPU, file and process limits** removes all five at once. An unlimited account gets no disk quota and can use all of the server's CPU and memory, so a problem in one account (e.g. a runaway script) also affects the other sites. PHP workers and disk I/O priority are always numbers. In custom limits on the account form, use `-1` for unlimited.

> If you set the disk quota below what an account already uses, the account can't write new files. Check usage first.

After saving, the number of accounts it was applied to is shown; any accounts it couldn't be applied to are listed.

## Sales (billing)

In the **Sales (billing)** part of the package form you decide whether the package is sold on the [order page](faturalama) and at what price:

- **For sale on the order page:** if ticked, the package appears on the public order page and under **Payments** in the customer panel.
- **Monthly price** / **Yearly price:** like `249.90`. A period left empty is not sold; a package for sale needs at least one.
- Whether prices include VAT is chosen in Billing settings; the form shows which one applies.
- The package description (TR/EN) is shown under the package on the order page and returned by `GET /packages` in the API.

## Account-specific limits

If **Custom** is chosen instead of a package when creating an account, that account's limits appear in this section as their own card (**Custom limits (account name)**). They don't appear in selection lists (new account, migration, restore, API); use **Edit** to change the limits and the [Account features](ozellikler) page for its features. They're removed automatically when the account is deleted.

## Deleting a package

A package used by accounts can't be deleted; move those accounts to another package first. Deleting an unused package doesn't affect existing accounts.
