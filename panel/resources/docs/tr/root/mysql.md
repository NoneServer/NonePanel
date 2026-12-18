---
title: MySQL veritabanları ve kullanıcılar
section: Veritabanları
order: 60
routes: mysql.databases, mysql.users
summary: Hesaplar için MariaDB veritabanı ve kullanıcı açma, yetki verme, parola değiştirme ve silme.
---
Sunucudaki MySQL uyumlu veritabanı MariaDB'dir. Sayfanın iki sekmesi var: **Veritabanları** ve **Veritabanı kullanıcıları**. Üstte **Hesap** seçerek süzebilir, **Ada göre ara** ile arayabilirsin.

Kurallar:

- Her veritabanının ve kullanıcının adı hesabın kullanıcı adıyla başlar (ör. `alpha_wordpress`).
- Kullanıcılar yalnızca kendi hesabının veritabanlarına bağlanabilir.
- Kullanıcılar yalnızca bu sunucudan (localhost) bağlanabilir. Dışarıdan bağlanmak için [Uzaktan erişim](mysql-sunucu).
- Hesabın veritabanı sınırı (MySQL + PostgreSQL toplamı) [Özellikler](ozellikler)'den belirlenir.

## Veritabanı oluşturmak

1. **Yeni veritabanı**, **Hesap** seç.
2. **Veritabanı adı:** küçük harf, rakam ve `_` (en fazla 32 karakter). Hesap öneki kendiliğinden eklenir.
3. **Aynı adla kullanıcı oluştur ve tam yetki ver:** WordPress gibi tek uygulamalar için önerilir.
4. **Oluştur**. **Bağlantı bilgileri** (sunucu, veritabanı, kullanıcı, parola) **yalnızca bir kez** gösterilir; kaydet.

Uygulamanın ayarında sunucu (host) olarak `localhost` yaz.

## Liste

Her veritabanında tablo sayısı, boyutu ve bağlanabilen kullanıcılar (yetkileriyle) görünür. **sahipsiz**: adı hiçbir hesapla eşleşmiyor (ör. elle oluşturulmuş).

- Kullanıcının yetkisine tıklayarak değiştirebilirsin.
- **Kullanıcı bağla:** var olan bir kullanıcıya bu veritabanında yetki ver.
- **Sil:** önce tam yedek alınır ve [Karantina](karantina)'da saklanır; yedek alınamazsa silme yapılmaz. Onay için veritabanı adını aynen yaz. Düğme "Yedekleniyor…" yazar.

## Kullanıcılar

**Yeni kullanıcı**: **Hesap** ve **Kullanıcı adı** (küçük harf, rakam, alt çizgi). Güçlü bir parola oluşturulup bir kez gösterilir.

Kullanıcının satırında:

- **Yetki ver / Yetkiyi değiştir:** veritabanı ve yetki seç:
  - **Tam yetki:** uygulamalar (WordPress, Laravel, e-ticaret) için. Başka kullanıcıya yetki verme (GRANT) hiçbir zaman verilmez.
  - **Salt okunur:** raporlama, yedekleme ya da dışarıdan veri çekme için; hiçbir şeyi değiştiremez.
  - **Özel:** yalnızca işaretlediğin yetkiler.
  - **Yetkiyi kaldır:** kullanıcı bu veritabanına artık bağlanamaz; kullanıcı ve veriler silinmez.
- **Yeni parola oluştur:** yeni parola bir kez gösterilir. Bu kullanıcıyı kullanan sitelerin ayar dosyasını (ör. `wp-config.php`) güncellemen gerekir.
- **Sil:** kullanıcı silinir; veritabanları ve veriler kalır. Bu kullanıcıyla bağlanan siteler çalışmaz.

Veritabanını tarayıcıda yönetmek için: [phpMyAdmin](mysql-sunucu).
