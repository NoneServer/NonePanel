---
title: Erişim koruması (klasör parolası ve hotlink)
section: Alan adları ve siteler
order: 34
routes: domains.access
summary: Bir klasörü kullanıcı adı ve parolayla koruma; resimlerin başka sitelerde gösterilmesini engelleme.
---
Üstte **Alan adı** seç. Sayfada iki bölüm var.

## Klasör parola koruması

Ziyaretçi klasöre girmeden önce tarayıcı kullanıcı adı ve parola sorar. Klasördeki PHP dosyaları da korunur. Yönetim paneli, test alanı gibi klasörler için uygundur.

1. **Klasör koru**.
2. **Klasör:** sitenin kökünden yol (ör. `/yonetim`). Tüm siteyi korumak için `/` yaz.
3. **Giriş penceresindeki başlık:** tarayıcının giriş penceresinde görünen metin.
4. **Kullanıcılar:** kullanıcı adı ve parola. **Yeni parola üret** ile güçlü parola oluşturabilirsin. **Kullanıcı ekle** ile birden fazla kullanıcı.
5. **Kaydet**.

> Panel parolayı saklamaz, yalnızca özetini tutar. Kaydetmeden önce parolayı not al.

> Sitede SSL yoksa uyarı çıkar: parola tarayıcıdan şifrelenmeden gönderilir. Önce [SSL sertifikası](ssl) al.

Mevcut bir korumayı **Düzenle**: kullanıcı ekle/çıkar, parola değiştir (parola alanını boş bırakırsan değişmez). **Korumayı kaldır**: klasör herkese açık olur, dosyalar silinmez.

## Hotlink koruması

Başka siteler resimlerini, videolarını ve PDF dosyalarını kendi sayfalarında gösteremez; bant genişliğin onlara harcanmaz. Dosyanın adresini doğrudan açmak ve kendi sitelerin her zaman serbesttir.

- **Hotlink korumasını aç**.
- **Arama motorları ve sosyal ağlar gösterebilsin:** Google, Bing, Yandex görsel arama; Facebook, X, LinkedIn, Pinterest önizlemeleri. Genellikle açık bırak.
- **Ayrıca izin verilen siteler:** her satıra bir alan adı. Hesaptaki bütün alan adları ve alt alan adları kendiliğinden izinlidir.
- **Kaydet**.
