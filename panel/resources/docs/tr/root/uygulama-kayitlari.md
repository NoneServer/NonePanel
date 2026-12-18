---
title: Uygulama kayıtları (Google / Microsoft)
section: Yedekleme
order: 72
routes: backup.apps
summary: Dış yedekleme için Google Drive ve OneDrive uygulama kaydını bir kez yapmak.
---
Google Drive ve OneDrive, bir sunucunun kullanıcı adına dosya yazabilmesi için bir "uygulama kaydı" ister. Bunu bir kez sen yaparsın; sonra sen ve müşterilerin kendi Google ya da Microsoft hesabını bir kodla bağlar. Kayıt ücretsizdir ve yaklaşık 10 dakika sürer. Her kartın durumu: **Yapılmadı**, **Hazır** ya da **Hatalı**. **Rehberi göster** adımları açar.

## Google Drive

1. [console.cloud.google.com](https://console.cloud.google.com) adresine Google hesabınla gir. Üstteki proje seçiciden **Yeni proje** oluştur (ad: `NonePanel`).
2. Sol menüden **API'ler ve Hizmetler → Kitaplık**; **Google Drive API** ara ve **Etkinleştir**.
3. **Google Auth Platform** (eski adı "OAuth izin ekranı") → **Başlayın**. Uygulama adı `NonePanel Yedekleme`, destek e-postası olarak kendi adresin; kitle **Harici (External)**; iletişim e-postası; koşulları kabul et → **Oluştur**.
4. **Veri erişimi (Data Access)** → **Kapsam ekle** → listeden `.../auth/drive.file` seç → **Güncelle** → **Kaydet**. Bu kapsam yalnızca NonePanel'in kendi oluşturduğu dosyalara izin verir; Google incelemesi gerektirmez.
5. **Kitle (Audience)** → **Uygulamayı yayınla** → **Onayla**. Durum **Üretimde (In production)** olmalı. Önemli: "Test" durumunda kalırsa bağlantı 7 günde bir kopar.
6. **İstemciler (Clients)** → **İstemci oluştur**. Uygulama türü: **TV'ler ve Sınırlı Giriş cihazları**. Ad: `NonePanel` → **Oluştur**.
7. Açılan penceredeki **İstemci kimliği (Client ID)** ve **İstemci gizli anahtarı (Client secret)** değerlerini panele yapıştır → **Kaydet**. Kaydedince bağlantı otomatik denenir; **Dene** ile tekrar denenebilir.

## OneDrive (Microsoft)

1. [entra.microsoft.com](https://entra.microsoft.com) adresine gir. Kişisel Microsoft hesabıyla giriyorsan ve "dizin yok / kiracı yok" uyarısı çıkarsa önce ücretsiz bir Azure hesabı aç; sonra bu adresten devam et.
2. **Uygulamalar → Uygulama kayıtları → Yeni kayıt**. Ad: `NonePanel Yedekleme`. Desteklenen hesap türleri: **Herhangi bir kuruluş dizinindeki hesaplar ve kişisel Microsoft hesapları**. Yönlendirme URI'si boş kalsın → **Kaydet**.
3. **Kimlik doğrulama (Authentication)** → Gelişmiş ayarlar → **Ortak istemci akışlarına izin ver (Allow public client flows)**: **Evet** → **Kaydet**. Bu olmadan kodla giriş çalışmaz.
4. **API izinleri → İzin ekle → Microsoft Graph → Temsilci izinleri**: `Files.ReadWrite.AppFolder`, `offline_access` ve `User.Read` seç → **İzin ekle**. Uygulama klasörü izni NonePanel'in yalnızca kendi klasörüne (Uygulamalar/NonePanel Yedekleme) erişmesini sağlar.
5. Genel bakış sayfasındaki **Uygulama (istemci) kimliği** değerini panele yapıştır → **Kaydet**. OneDrive için gizli anahtar gerekmez.

## Güvenlik

Bu kimlikler yalnızca "bu sunucu, izin veren kullanıcının adına kendi klasörüne yazabilir" demektir; tek başına hiçbir hesaba erişim vermez. Her kullanıcı kendi hesabıyla ayrıca izin verir ve izni Google ya da Microsoft hesap ayarlarından istediği an geri alabilir. Yedekler ayrıca sunucuda şifrelenir.
