---
title: Apache modu (.htaccess) ve hazır kurallar
section: Alan adları ve siteler
order: 35
routes: domains.apache
summary: .htaccess gerektiren siteleri Apache arkasına alma, .htaccess denetimi ve hazır kurallar.
---
NonePanel siteleri normalde doğrudan **nginx** ile sunar. nginx `.htaccess` dosyalarını okumaz. `.htaccess`'e ihtiyaç duyan siteler (bazı WordPress eklentileri, OpenCart, PrestaShop, başka panelden taşınan siteler) için **Apache modu** vardır.

Apache modunda site yine nginx'in arkasındadır ama istekler **hesabın kendi Apache sürecinde** işlenir. SSL, güvenlik duvarı, WAF ve engeller aynen geçerli kalır. Her hesabın Apache'si ayrı çalışır (`nonepanel-httpd@<hesap>`); bir hesabın Apache'si diğerlerini etkilemez.

## Ön koşul

Apache bileşeni kurulu olmalı. Kurulu değilse sayfada uyarı ve [Bileşenler](servisler) bağlantısı çıkar; oradan kurulur (birkaç dakika sürer). Müşteriler bu modu kendi panellerinden ancak **Apache modu (.htaccess)** özelliği açıksa kullanabilir ([Özellikler](ozellikler)).

## Siteyi Apache'ye almak

1. Üstte **Alan adı** seç. Durum **Doğrudan nginx** (".htaccess dosyaları yok sayılır") ya da **Apache arkasında** (".htaccess kuralları geçerli") olarak yazar; kök klasör de görünür.
2. Önce **.htaccess denetimi**'nde **Tara**'ya bas (önerilir, aşağıya bak).
3. **Apache'ye al** ve onayla.

İstediğin an **nginx'e döndür** ile geri dönebilirsin. Dönünce `.htaccess` kuralları (yönlendirmeler, kalıcı bağlantılar, erişim kuralları) artık uygulanmaz; dosyalar silinmez.

## .htaccess denetimi

Sitenin bütün `.htaccess` dosyalarında bu sunucuda **500 hatası** verecek satırları bulur. Apache'ye almadan önce de çalıştırabilirsin. **Tara** sonucunda üç tür sorun çıkabilir:

| Tür | Anlamı | Düzelt ne yapar |
|---|---|---|
| PHP ayarı | `php_value` / `php_flag` bu sunucuda `.htaccess` ile çalışmaz. | Satırı yoruma alır, ayarı aynı klasördeki `.user.ini` dosyasına taşır. |
| PHP işleyicisi | Başka panelden kalan PHP sürüm satırı (`AddHandler`, suPHP). PHP sürümünü burada panel belirler. | Satırı yoruma alır. |
| Desteklenmiyor | Bu modda kullanılamayan yönerge. | Dokunmaz; dosyayı elle düzenlemelisin. |

**Düzelt**'e basınca her dosyanın özgünü yanına `.np-yedek-<tarih>` uzantısıyla kaydedilir. Çok fazla dosya varsa yalnızca ilk dosyalar incelenir; çok büyük ya da metin olmayan dosyalar ayrıca listelenir.

## Hazır kurallar

Uygulamanın standart `.htaccess` dosyasını sitenin kök klasörüne yazar. Kurallar yalnızca site Apache arkasındayken etkilidir.

| Uygulama | Not |
|---|---|
| WordPress | Kalıcı bağlantılar (permalink) için. |
| Laravel | Alan adının kök klasörü projenin `public` klasörü olmalı. |
| Symfony | Alan adının kök klasörü projenin `public` klasörü olmalı. |
| OpenCart | SEO uyumlu adresler; yönetim panelinde SEO URL'yi de aç. |
| PrestaShop | Temel kurallar; PrestaShop'un yönetim panelinde "Kolay URL" kaydedilince kendi dosyasını üretir. |

Sitede zaten bir `.htaccess` varsa uyarı çıkar: **Yedekle ve yaz** mevcut dosyayı `.htaccess.np-yedek-<tarih>` olarak yanına kaydeder ve yenisini koyar. Var olan dosya yedeklenmeden asla değiştirilmez.

## Son Apache hataları

Hesabın tüm Apache sitelerinin hata günlüğü (`~/logs/apache-error.log`). Bir site 500 hatası veriyorsa nedeni genellikle burada yazar. **Yenile** ile güncelle.

## Hesabın Apache'sini yeniden başlatmak

Apache modundaki hesapların Apache süreçleri [Servisler](servisler) sayfasında hesap adıyla listelenir ve oradan yeniden başlatılabilir. Sunucu genelinde tek bir "httpd" servisi yoktur.
