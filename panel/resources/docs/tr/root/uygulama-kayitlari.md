---
title: Uygulama kayıtları (Google / Microsoft)
section: Yedekleme
order: 72
routes: backup.apps
summary: Dış yedekleme için Google Drive ve OneDrive uygulama kaydını bir kez yapmak.
---
Google Drive ve OneDrive, bir sunucunun kullanıcı adına dosya yazabilmesi için bir "uygulama kaydı" ister. Bunu bir kez sen yaparsın; sonra sen ve müşterilerin kendi Google ya da Microsoft hesabını bir kodla bağlar. Kayıt ücretsizdir ve yaklaşık 10 dakika sürer. Her kartın durumu: **Yapılmadı**, **Hazır** ya da **Hatalı**. **Rehberi göster** adımları açar.

## Google Drive

1. [console.cloud.google.com](https://console.cloud.google.com/projectcreate) adresini aç. Üstteki proje seçiciden **Yeni proje** → ad `NonePanel` → **Oluştur**. Sonraki her adımda üstte bu projenin seçili olduğundan emin ol.
2. [Google Drive API](https://console.cloud.google.com/apis/library/drive.googleapis.com) sayfasını aç ve **Etkinleştir**'e bas.
3. [Google Auth Platform](https://console.cloud.google.com/auth/overview) → **Başlayın**. Uygulama adı `NonePanel Yedekleme`, kullanıcı destek e-postası kendi adresin → İleri. Kitle: **Harici (External)** → İleri. İletişim bilgileri: e-postan → İleri. Koşulları kabul et → **Oluştur**.
4. **Markalama (Branding):** [Markalama](https://console.cloud.google.com/auth/branding) sayfasında ad ve destek e-postası görünür; logo, ana sayfa ve gizlilik bağlantısı alanlarını şimdilik boş bırak. Google, uygulama adını ve logoyu izin ekranında ancak **marka doğrulamasından** sonra gösterir; o zamana kadar izin ekranında ad görünmemesi normaldir, yedekleme yine çalışır.
5. **Veri erişimi (Data Access):** [Veri erişimi](https://console.cloud.google.com/auth/scopes) → **Kapsam ekle veya kaldır** → listeden `.../auth/drive.file` seç → **Güncelle** → **Kaydet**. Bu kapsam yalnızca NonePanel'in kendi oluşturduğu dosyalara izin verir; Google incelemesi gerektirmez.
6. **Kitle (Audience):** [Kitle](https://console.cloud.google.com/auth/audience) → **Uygulamayı yayınla** → **Onayla**. Durum **Üretimde (In production)** olmalı. Önemli: "Test" durumunda kalırsa bağlantı 7 günde bir kopar.
7. **İstemciler (Clients):** [İstemciler](https://console.cloud.google.com/auth/clients) → **İstemci oluştur**. Uygulama türü: **TV'ler ve Sınırlı Giriş cihazları**. Ad: `NonePanel` → **Oluştur**.
8. Açılan penceredeki **İstemci kimliği (Client ID)** ve **İstemci gizli anahtarı (Client secret)** değerlerini panele yapıştır → **Kaydet**. Kaydedince bağlantı otomatik denenir; **Dene** ile tekrar denenebilir.

### Marka doğrulaması (isteğe bağlı)

İzin ekranında kendi adın ve logon görünsün istersen:

1. Kendi alan adında herkese açık bir ana sayfa ve aynı alan adında bir gizlilik politikası sayfası olsun; ana sayfa gizlilik sayfasına bağlantı vermeli.
2. Alan adını [Google Search Console](https://search.google.com/search-console)'da doğrula (yedekleme projesinin Google hesabıyla).
3. Markalama sayfasında logo yükle; **Uygulama ana sayfası** ve **Gizlilik politikası** bağlantılarını yaz; **Yetkili alan adlarına** alan adını ekle → **Kaydet**.
4. Google denetimi tamamlayınca Markalama sayfasında **Markayı yayınla** çıkar; basınca adın ve logon izin ekranında görünür. Sorun bulunursa aynı sayfada **Sorunları göster** ile görürsün. İnceleme birkaç gün sürebilir; bu sürede yedekleme çalışmaya devam eder.

## OneDrive (Microsoft)

1. [entra.microsoft.com](https://entra.microsoft.com) adresine gir. Kişisel Microsoft hesabıyla giriyorsan ve "dizin yok / kiracı yok" uyarısı çıkarsa önce ücretsiz bir Azure hesabı aç; sonra bu adresten devam et.
2. **Uygulamalar → Uygulama kayıtları → Yeni kayıt**. Ad: `NonePanel Yedekleme`. Desteklenen hesap türleri: **Herhangi bir kuruluş dizinindeki hesaplar ve kişisel Microsoft hesapları**. Yönlendirme URI'si boş kalsın → **Kaydet**.
3. **Kimlik doğrulama (Authentication)** → Gelişmiş ayarlar → **Ortak istemci akışlarına izin ver (Allow public client flows)**: **Evet** → **Kaydet**. Bu olmadan kodla giriş çalışmaz.
4. **API izinleri → İzin ekle → Microsoft Graph → Temsilci izinleri**: `Files.ReadWrite.AppFolder`, `offline_access` ve `User.Read` seç → **İzin ekle**. Uygulama klasörü izni NonePanel'in yalnızca kendi klasörüne (Uygulamalar/NonePanel Yedekleme) erişmesini sağlar.
5. Genel bakış sayfasındaki **Uygulama (istemci) kimliği** değerini panele yapıştır → **Kaydet**. OneDrive için gizli anahtar gerekmez.

## Güvenlik

Bu kimlikler yalnızca "bu sunucu, izin veren kullanıcının adına kendi klasörüne yazabilir" demektir; tek başına hiçbir hesaba erişim vermez. Her kullanıcı kendi hesabıyla ayrıca izin verir ve izni Google ya da Microsoft hesap ayarlarından istediği an geri alabilir. Yedekler ayrıca sunucuda şifrelenir.
