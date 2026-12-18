---
title: Karantina
section: Sunucu
order: 97
routes: server.quarantine
summary: Silinen hesapların dosyaları, veritabanı yedekleri ve kaldırılan klasörlerin bekletildiği yer.
---
Silinen hesapların dosyaları, silinmeden önce alınan veritabanı yedekleri, kaldırılan alan adı klasörleri ve tutarlılık denetiminin kaldırdığı dosyalar burada bekler. Yalnızca root erişebilir.

Her öğede tür (**Silinen hesabın dosyaları**, **Veritabanı yedeği**, **Kaldırılan alan adı klasörü**, **Kaldırılan dosya**), boyut, tarih ve ne zaman silineceği yazar.

## Saklama süresi

**Saklama süresi (gün)** → **Kaydet**. Süresi dolanlar günde bir kez kalıcı olarak silinir. 0 yaparsan otomatik silme kapanır (disk dolabilir).

## Kalıcı silmek

**Kalıcı sil**: öğe geri getirilemez şekilde silinir; iki adımlı doğrulama kodu ister. Disk alanı gerekiyorsa kullan.

## Bir öğeyi geri almak

Karantinadaki öğeler sunucuda `/home/.nonepanel-quarantine/` altında durur. Panelde doğrudan "geri yükle" düğmesi yoktur:

- **Silinmiş bir hesap** için en kolay yol [yedekten yeniden oluşturmak](yedekleme).
- **Klasör ya da dosya** için root [Terminal](terminal)'den ilgili öğeyi hesabın klasörüne kopyala, sonra sahibini hesaba ver (`chown -R hesap:hesap …`).
- **Veritabanı yedeği** (`.sql.gz` dökümü) açılıp phpMyAdmin'den ya da terminalden (`gunzip -c dosya.sql.gz | mysql veritabani`) içe aktarılabilir.
