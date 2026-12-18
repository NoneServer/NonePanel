---
title: Web sunucusu kuralları
section: Alan adları ve siteler
order: 33
routes: domains.rules
summary: Alan adı başına nginx ayarları: önbellek, güvenlik başlıkları, yükleme sınırı, IP engeli, özel kurallar.
---
Her alan adı için ayrı nginx ayarları. Kaydetmeden önce nginx yapılandırmayı dener; kabul etmezse **hiçbir şey değişmez** ve hata gösterilir. Yani bu sayfadan siteyi bozamazsın.

Üstte **Hesap** ve **Alan adı** seç. Kuralı olan alan adları listede ● ile işaretlidir.

## Hazır ayarlar

| Ayar | Ne yapar |
|---|---|
| Statik dosya önbelleği | Resim, CSS, JS ve yazı tiplerini tarayıcı 30 gün önbellekte tutar; sayfalar daha hızlı açılır. Dosyayı değiştirince adını değiştirmen (ör. `stil.css?v=2`) gerekebilir. |
| Güvenlik başlıkları | Sitenin başka sitelerde çerçeve (iframe) içinde açılmasını ve dosya türü tahminini engeller, yönlendiren adres bilgisini sınırlar. |
| xmlrpc.php engeli (WordPress) | Kaba kuvvet ve DDoS saldırılarında sık kullanılan `xmlrpc.php` kapatılır. Jetpack ya da WordPress mobil uygulaması kullanıyorsan açma. |

## Yükleme sınırı (MB)

Bir istekte yüklenebilecek en büyük boyut. Boşsa 64 MB. PHP'nin `upload_max_filesize` ve `post_max_size` ayarları da en az bu kadar olmalı ([PHP](php) → php.ini ayarları).

## Engellenen IP'ler

Her satıra bir IP ya da ağ (CIDR, ör. `203.0.113.0/24`). Bu adreslerden gelen istekler 403 alır. Yalnızca bu siteyi etkiler; sunucunun tamamı için [Güvenlik duvarı](guvenlik-duvari) kullan.

## Özel kurallar (nginx)

Sitenin `server` bloğuna eklenir; `.htaccess` yerine geçer. Örnek kullanım: eski adresler için `rewrite`, bir klasörü IP'ye kapatma, ek başlıklar.

```nginx
location /yonetim/ {
    allow 198.51.100.10;
    deny all;
}
rewrite ^/eski-urun/(.*)$ /urun/$1 permanent;
```

Güvenlik nedeniyle şunlar kullanılamaz: `include`, `root`, `alias`, `*_pass` (`proxy_pass`, `fastcgi_pass`…), unix soketleri, `ssl_*`, günlük dosyası yolları, lua/perl/js modülleri.

`.htaccess` kurallarını olduğu gibi kullanmak istiyorsan siteyi [Apache modu](apache)'na al.

## Kaydetmek

Değişiklik yapınca **Kaydedilmemiş değişiklik var** uyarısı çıkar. **Kaydet ve uygula** ya da **Değişiklikleri at**.
