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

## Ayrıntılı yetkiler

**Kullanıcı yetkilendir** ya da veritabanının altındaki kullanıcı etiketine tıklayınca yetki penceresi açılır. Hazır seçenekler **Tam yetki**, **Salt okunur**, **Özel** ve **Yetkiyi kaldır**; altında tüm yetkiler (Veri, Yapı, Gelişmiş) açıklamalarıyla listelenir. Kutucukları işaretleyerek istediğin yetkileri tek tek seçebilirsin; seçimin hazır seçeneklerden birine uymuyorsa **Özel** olur. Yetkiler yalnızca o veritabanında geçerlidir; kullanıcı başka veritabanlarına, sunucu ayarlarına ya da başka kullanıcılara yetki verme (GRANT) hakkına hiçbir zaman ulaşamaz.

## İçe ve dışa aktarma

- **Dışa aktar:** veritabanının tamamı `backups` klasörüne `.sql.gz` olarak kaydedilir (ör. `backups/hesap_wp-20261220-101500.sql.gz`). [Dosya yöneticisi](dosya-yoneticisi)'nden indirebilirsin; dosya disk kotandan düşer.
- **İçe aktar:** `.sql` ya da `.sql.gz` döküm dosyasını veritabanına yükler. Dosyayı önce Dosya yöneticisi ya da SFTP ile hesabına yükle (ör. `backups` klasörüne); pencere `backups` ve `public_html`'deki dosyaları listeler. Aynı adlı tablolar dökümdekiyle değiştirilir; emin değilsen önce dışa aktar.
- İçe aktarma, veritabanına tam yetkili kullanıcınla yapılır; döküm başka veritabanlarına dokunamaz. Önce veritabanına bir kullanıcı yetkilendirmen gerekir.

## Veritabanını silmek

**Sil**: silmeden önce bir yedek alınır ve sunucuda saklanır. Onaylamak için veritabanı adını yaz.

## phpMyAdmin

Veritabanlarını tarayıcıda yönetmek için **phpMyAdmin** düğmesi. Tek tıkla, parola sormadan ve yalnızca kendi veritabanlarınla açılır. Paketinde phpMyAdmin kapalıysa düğme görünmez.

## Uzaktan erişim

Veritabanına sunucu dışından (ör. bilgisayarındaki HeidiSQL ya da DBeaver, başka bir sunucudaki uygulama) bağlanmak için **Uzaktan erişim** bölümünden kaynağın IP adresine izin ver.

- **İzin ekle:** veritabanı kullanıcısını, IP adresini ya da ağı (en fazla /16, yalnızca IPv4), süreyi (1 saat, 1 gün, 7 gün, 30 gün ya da süresiz) ve isteğe bağlı bir not seç.
- **Bu bilgisayarın IP'sine izin ver:** panele bağlandığın adresi forma yazar.
- Bağlanırken sunucu adresi olarak bölümde yazan IP'yi, port olarak `3306`'yı, kullanıcı adı ve parola olarak veritabanı kullanıcınınkileri kullan.
- Paketin en fazla kaç izin verebileceğini belirler (sayaç bölümde görünür). Herkese açmak (her yerden) mümkün değil; gerekiyorsa hizmet sağlayıcın açabilir.
- Süresi dolan izin kendiliğinden kalkar. **Kaldır** ile izni hemen kaldırırsın; o adresten açık bağlantılar kapatılır.
- Evdeki internet IP'n değişebilir; bağlanamıyorsan izni yeni IP'nle güncelle.
