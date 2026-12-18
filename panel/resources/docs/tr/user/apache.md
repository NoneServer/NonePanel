---
title: Apache modu (.htaccess)
section: Siteler
order: 23
routes: u.apache
summary: .htaccess gerektiren siteni Apache arkasına alma, .htaccess denetimi ve hazır kurallar.
---
Siten normalde doğrudan **nginx** ile sunulur; nginx `.htaccess` dosyalarını okumaz. `.htaccess`'e ihtiyaç duyan siteler (bazı WordPress eklentileri, OpenCart, PrestaShop, başka panelden taşınan siteler) için **Apache modu** vardır. Site yine nginx'in arkasındadır ama istekler hesabının kendi Apache sürecinde işlenir; SSL ve güvenlik ayarları aynen geçerlidir.

"Apache modu bu sunucuda kurulu değil" yazıyorsa hizmet sağlayıcınla görüş.

## Siteyi Apache'ye almak

1. **Alan adı** seç. Durum: **Doğrudan nginx** ya da **Apache arkasında**.
2. Önce **.htaccess denetimi** → **Tara** (önerilir).
3. **Apache'ye al** ve onayla.

**nginx'e döndür** ile istediğin an geri dönebilirsin; `.htaccess` kuralları artık uygulanmaz, dosyalar silinmez.

## .htaccess denetimi

Sitenin `.htaccess` dosyalarında bu sunucuda 500 hatası verecek satırları bulur:

- **PHP ayarı** (`php_value`, `php_flag`): **Düzelt** satırı yoruma alır ve ayarı aynı klasördeki `.user.ini` dosyasına taşır.
- **PHP işleyicisi** (`AddHandler`, suPHP): **Düzelt** satırı yoruma alır; PHP sürümünü panel belirler ([PHP](php)).
- **Desteklenmiyor:** elle düzenlemelisin.

Düzeltilen her dosyanın özgünü yanına `.np-yedek-<tarih>` olarak kaydedilir.

## Hazır kurallar

Uygulamanın standart `.htaccess` dosyasını sitenin kök klasörüne yazar: **WordPress**, **Laravel**, **Symfony** (Laravel ve Symfony'de kök klasör projenin `public` klasörü olmalı), **OpenCart**, **PrestaShop**. Mevcut `.htaccess` varsa önce yanına yedeklenir (**Yedekle ve yaz**). Kurallar yalnızca site Apache arkasındayken etkilidir.

## Son Apache hataları

Sitelerinin Apache hata günlüğü (`~/logs/apache-error.log`). 500 hatasının nedeni genellikle burada yazar. **Yenile**.
