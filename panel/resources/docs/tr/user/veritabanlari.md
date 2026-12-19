---
title: MySQL veritabanları ve phpMyAdmin
section: Veritabanları
order: 30
routes: u.databases, u.pma
summary: MariaDB veritabanı ve kullanıcı oluşturma, yetki verme, parola, silme ve phpMyAdmin.
---
MariaDB (MySQL uyumlu) veritabanların ve kullanıcıların. Adlar hesabının önekiyle başlar (ör. `hesap_wordpress`). Siteden bağlanırken sunucu adı **localhost**. Üstte kaç veritabanı kullandığın ve sınırın yazar.

## Veritabanı oluşturmak

1. **Veritabanı oluştur**.
2. **Ad:** küçük harf, rakam ve `_` (en fazla 32 karakter).
3. **Aynı adla bir kullanıcı da oluştur ve tam yetki ver** — WordPress gibi tek uygulamalar için önerilir.
4. **Kaydet**. **Bağlantı bilgileri** (sunucu, veritabanı, kullanıcı, parola) **bir kez** gösterilir; kopyala.

## Kullanıcılar ve yetkiler

- **Kullanıcı ekle:** **Kullanıcı adı**; güçlü parola üretilip bir kez gösterilir.
- **Kullanıcı yetkilendir** (veritabanının satırında): kullanıcıyı ve yetkiyi seç:
  - **Tam yetki (siteler için)**
  - **Salt okunur (raporlama)**
  - **Yetkiyi kaldır:** kullanıcı bu veritabanına artık bağlanamaz.
- **Yeni parola:** yeni parola bir kez gösterilir. Bu kullanıcıyı kullanan sitenin ayar dosyasını (ör. `wp-config.php`) güncellemen gerekir.
- **Kullanıcıyı sil:** bu kullanıcıyla bağlanan siteler çalışmaz.

## İçe ve dışa aktarma

- **Dışa aktar:** veritabanının tamamı `backups` klasörüne `.sql.gz` olarak kaydedilir (ör. `backups/hesap_wp-20261220-101500.sql.gz`). [Dosya yöneticisi](dosya-yoneticisi)'nden indirebilirsin; dosya disk kotandan düşer.
- **İçe aktar:** `.sql` ya da `.sql.gz` döküm dosyasını veritabanına yükler. Dosyayı önce Dosya yöneticisi ya da SFTP ile hesabına yükle (ör. `backups` klasörüne); pencere `backups` ve `public_html`'deki dosyaları listeler. Aynı adlı tablolar dökümdekiyle değiştirilir; emin değilsen önce dışa aktar.
- İçe aktarma, veritabanına tam yetkili kullanıcınla yapılır; döküm başka veritabanlarına dokunamaz. Önce veritabanına bir kullanıcı yetkilendirmen gerekir.

## Veritabanını silmek

**Sil**: silmeden önce bir yedek alınır ve sunucuda saklanır. Onaylamak için veritabanı adını yaz.

## phpMyAdmin

Veritabanlarını tarayıcıda yönetmek için **phpMyAdmin** düğmesi. Tek tıkla, parola sormadan ve yalnızca kendi veritabanlarınla açılır. Paketinde phpMyAdmin kapalıysa düğme görünmez.

Uzaktan (bilgisayarından) bağlanman gerekiyorsa hizmet sağlayıcın IP adresine izin verebilir.
