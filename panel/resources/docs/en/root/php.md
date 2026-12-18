---
title: PHP versions, extensions and php.ini
section: PHP
order: 50
routes: php.versions, php.extensions, php.ini, php.info
summary: Installing several PHP versions, moving accounts, managing extensions and php.ini settings, phpinfo.
---
Several PHP versions can be installed on the server; each account uses one of them. Extensions and php.ini settings are managed **per version** and apply to every site using that version. The page's tabs: **Versions**, **Extensions**, **php.ini**, **PHP info**.

## Versions

Each version's card shows whether it is installed, whether it is the **default**, when its security support ends (**support ending**, **support ended**), pending updates and the accounts using it.

| Button | What it does |
|---|---|
| Install | Installs the version with common extensions (MySQL, mbstring, GD, intl, opcache, zip…). Takes a few minutes; you can leave the page. Accounts only use it once you choose it. Install end-of-life versions only for old sites that can't be updated. |
| Update | Updates all of the version's packages; sites reload without interruption. |
| Make default | New accounts are created with this version. An end-of-life version can't be the default. |
| Move accounts… | Moves accounts using this version to another one. Old code may not work on a newer version; pick the closest version if possible. |
| Remove | Removes the version with its extensions and php.ini settings. Type the version exactly to confirm. The default version and the one the panel itself uses (**The panel uses this version**, **protected**) can't be removed. |

- **Refresh repository:** queries the Remi repository again; newly released versions appear in the list.
- **PHP x is not on the server, but n accounts use this version:** the version was removed outside the panel. These sites can't run PHP. **Rebuild** or **Move accounts…**
- **Limited PHP mode:** if the CPU doesn't support multiple PHP versions, only the distribution's PHP can be used.

While a package job runs, **package operation in progress** is shown and the list updates when it finishes. If it fails, details are on the [Logs](gunlukler) page.

To change a single account's version, [edit the account](hesaplar).

## Extensions

Choose the **PHP version** at the top. Filters: **Installed**, **Popular**, **All**. Type a name or a task in **Search extensions** (e.g. "redis", "image", "excel", "sqlsrv").

- **Switch (on / off):** temporarily disables or enables an installed extension. Sites reload.
- **Install:** installs from the repository. If it isn't in the results, **Search the repository**.
- **Remove:** removes the package. Code that needs this extension stops working; to disable temporarily, use the switch instead.

Extensions labelled **core** are required for PHP to work.

## php.ini

Defaults for all sites of the version. Choose the **PHP version** and the **Editing mode** at the top:

- **Form:** common settings (memory limit, upload size, execution time, error display…) as fields. Settings changed in the panel are marked **changed in the panel**; **Restore default** removes the panel's value.
- **Text editor:** the whole php.ini file (max 512 KB).

**Save**: PHP reloads without interruption. If a wrong value breaks PHP it is **rolled back automatically**. Before each save the previous state is backed up; you can restore from the backup.

> For uploads, raise `upload_max_filesize` and `post_max_size` together with the upload limit in the site's [web server rules](kurallar).

## PHP info

The configuration of an installed version (phpinfo). Read on the server side; no phpinfo page is opened on any site.

- Version, loaded extensions, extra configuration files (conf.d).
- **Key settings** and all **php.ini settings**: **Current value**, **Master value**, **Changeable**. **Only those different from the default** filter.
- **Accounts using this version:** values forced in the account pool (`php_admin_value`); on the site these override php.ini.
