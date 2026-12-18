---
title: PHP sürümleri, eklentiler ve php.ini
section: PHP
order: 50
routes: php.versions, php.extensions, php.ini, php.info
summary: Birden fazla PHP sürümü kurma, hesapları taşıma, eklentileri ve php.ini ayarlarını yönetme, phpinfo.
---
Sunucuya birden fazla PHP sürümü kurulabilir; her hesap bunlardan birini kullanır. Eklentiler ve php.ini ayarları **sürüm başına** yönetilir ve o sürümü kullanan bütün sitelere uygulanır. Sayfanın sekmeleri: **Sürümler**, **Eklentiler**, **php.ini**, **PHP bilgisi**.

## Sürümler

Her sürümün kartında: kurulu mu, **varsayılan** mı, güvenlik desteğinin bitiş tarihi (**destek bitiyor**, **destek bitti**), bekleyen güncelleme sayısı ve kullanan hesaplar.

| Düğme | Ne yapar |
|---|---|
| Kur | Sürümü sık kullanılan eklentilerle (MySQL, mbstring, GD, intl, opcache, zip…) kurar. Birkaç dakika sürer; sayfadan ayrılabilirsin. Hesaplar sürümü ancak sen seçince kullanır. Desteği biten sürümleri yalnızca güncellenemeyen eski siteler için kur. |
| Güncelle | Sürümün tüm paketlerini günceller; siteler kesintisiz yeniden yüklenir. |
| Varsayılan yap | Yeni hesaplar bu sürümle açılır. Desteği biten sürüm varsayılan yapılamaz. |
| Hesapları taşı… | Bu sürümü kullanan hesapları başka sürüme geçirir. Eski kodlar yeni sürümde uyumsuz olabilir; mümkünse en yakın sürümü seç. |
| Kaldır | Sürüm, eklentileri ve php.ini ayarlarıyla birlikte kaldırılır. Onay için sürümü aynen yaz. Varsayılan sürüm ve panelin kendi kullandığı sürüm (**Panel bu sürümü kullanıyor**, **korumalı**) kaldırılamaz. |

- **Depoyu yenile:** Remi deposunu yeniden sorgular; yeni çıkan sürümler listeye gelir.
- **PHP x sunucuda yok, ama n hesap bu sürümü kullanıyor:** sürüm panel dışında kaldırılmış. Bu hesapların siteleri PHP çalıştıramaz. **Yeniden kur** ya da **Hesapları taşı…**
- **Sınırlı PHP modu:** işlemci çoklu PHP sürümünü desteklemiyorsa yalnızca dağıtımın PHP'si kullanılabilir.

Paket işlemi sırasında **paket işlemi sürüyor** yazar; işlem bitince liste güncellenir. Hata olursa ayrıntı [Günlükler](gunlukler) sayfasındadır.

Tek bir hesabın sürümünü değiştirmek için hesabı [düzenle](hesaplar).

## Eklentiler

Üstte **PHP sürümü** seç. Filtreler: **Kurulu**, **Popüler**, **Tümü**. **Eklenti ara** kutusuna ad ya da iş yaz (ör. "redis", "resim", "excel", "sqlsrv").

- **Anahtar (aç / kapat):** kurulu bir eklentiyi geçici olarak devre dışı bırakır ya da açar. Siteler yeniden yüklenir.
- **Kur:** depodan kurar. Arama sonuçlarında yoksa **Depodakilerde ara**.
- **Kaldır:** paketi kaldırır. Bu eklentiye ihtiyaç duyan kod çalışmaz; geçici olarak kapatmak için kaldırmak yerine anahtarı kullan.

**temel** etiketli eklentiler PHP'nin çalışması için gereklidir.

## php.ini

Sürümün tüm siteleri için varsayılanlar. Üstte **PHP sürümü** ve **Düzenleme biçimi**:

- **Form:** sık kullanılan ayarlar (bellek sınırı, yükleme boyutu, çalışma süresi, hata gösterimi…) alanlar halinde. Panelde değiştirilen ayarlar **panelde değiştirildi** olarak işaretlenir; **Varsayılana dön** panelin değerini kaldırır.
- **Metin düzenleyici:** php.ini dosyasının tamamı (en fazla 512 KB).

**Kaydet**: PHP kesintisiz yeniden yüklenir. Hatalı bir değer PHP'yi bozarsa **otomatik geri alınır**. Her kayıttan önce önceki hâl yedeklenir; yedekten geri yükleyebilirsin.

> Dosya yüklemelerinde `upload_max_filesize` ve `post_max_size`, sitenin [web sunucusu kurallarındaki](kurallar) yükleme sınırıyla birlikte artırılmalı.

## PHP bilgisi

Kurulu bir sürümün yapılandırması (phpinfo). Bilgiler sunucu tarafında okunur; hiçbir sitede phpinfo sayfası açılmaz.

- Sürüm, yüklü eklentiler, ek yapılandırma dosyaları (conf.d).
- **Önemli ayarlar** ve tüm **php.ini ayarları**: **Geçerli değer**, **Ana değer**, **Değiştirilebilir**. **Yalnızca varsayılandan farklı olanlar** filtresi.
- **Bu sürümü kullanan hesaplar:** hesap havuzunda zorlanan değerler (`php_admin_value`); sitede bunlar php.ini'nin önüne geçer.
