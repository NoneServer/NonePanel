---
title: Karantina
section: Sunucu
order: 97
routes: server.quarantine
summary: Silinen hesapların dosyaları, veritabanı yedekleri ve kaldırılan klasörlerin bekletildiği yer; geri yükleme ve kalıcı silme.
---
Silinen hesapların dosyaları, silinmeden önce alınan veritabanı yedekleri, kaldırılan alan adı klasörleri ve tutarlılık denetiminin kaldırdığı dosyalar burada bekler. Yalnızca root erişebilir.

Karantinadaki dosyaların sahibi root'tur: hesabın disk ve dosya sayısı kotasından düşmez, müşteri bunları göremez ve silemez. Geri yüklenince sahiplik yeniden hesaba geçer.

Her öğede tür (**Silinen hesabın dosyaları**, **Veritabanı yedeği**, **Kaldırılan alan adı klasörü**, **Kaldırılan dosya**), boyut, tarih ve ne zaman silineceği yazar.

## Saklama süresi

**Saklama süresi (gün)** → **Kaydet**. Süresi dolanlar günde bir kez kalıcı olarak silinir. 0 yaparsan otomatik silme kapanır (disk dolabilir).

## Kalıcı silmek

**Kalıcı sil**: öğe geri getirilemez şekilde silinir; iki adımlı doğrulama kodu ister. Disk alanı gerekiyorsa kullan.

## Geri yüklemek

Öğenin satırındaki **Geri yükle** düğmesi:

- **Klasörler** (kaldırılan alan adı klasörü, Git'in kenara aldığı klasör, silinen hesabın dosyaları): sahibi hesabın ana dizininde `~/geri-yuklenen/<öğe adı>` klasörüne taşınır. Var olan dosyaların üzerine hiçbir zaman yazılmaz; dosyaları sonra [Dosya yöneticisi](dosya-yoneticisi) ile istediğin yere taşırsın. Dosyalar hesabın disk kotasına sayılır.
- **Veritabanı yedekleri** (MySQL `.sql.gz`, PostgreSQL `.dump`): veritabanı aynı adla yeniden oluşturulur ve döküm içine yüklenir. Aynı adda bir veritabanı varsa geri yükleme yapılmaz (önce onu sil ya da yedekle). Kullanıcı yetkileri geri gelmez; [Veritabanları](mysql) sayfasından ver.
- **Kaldırılan dosyalar** (sistem yapılandırmaları) geri yüklenmez; NonePanel onları hesap kayıtlarından yeniden üretir ([Tutarlılık denetimi](tutarlilik)).

Geri yükleme için öğenin sahibi hesap var olmalı. Silinmiş bir hesabın tamamını geri getirmek için en kolay yol [yedekten yeniden oluşturmak](yedekleme); hesabı aynı adla açtıysan eski dosyalarını buradan da geri yükleyebilirsin. Geri yüklenen öğe karantinadan kalkar.
