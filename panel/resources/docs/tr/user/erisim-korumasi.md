---
title: Erişim koruması (klasör parolası ve hotlink)
section: Siteler
order: 22
routes: u.access
summary: Bir klasörü kullanıcı adı ve parolayla koruma; resimlerin başka sitelerde gösterilmesini engelleme.
---
Üstte **Alan adı** seç.

## Klasör parola koruması

Ziyaretçi klasöre girmeden önce tarayıcı kullanıcı adı ve parola sorar. Klasördeki PHP dosyaları da korunur.

1. **Klasör koru**.
2. **Klasör:** sitenin kökünden yol (ör. `/yonetim`); tüm site için `/`.
3. **Giriş penceresindeki başlık.**
4. **Kullanıcılar:** kullanıcı adı ve parola (**Yeni parola üret**); **Kullanıcı ekle** ile birden fazla.
5. **Kaydet**.

Panel parolayı saklamaz; kaydetmeden önce not al. Sitede SSL yoksa parola şifrelenmeden gider; önce [SSL](alan-adlari) al.

**Düzenle** ile kullanıcı ekleyip çıkarabilir, parola değiştirebilirsin (boş bırakılan parola değişmez). **Korumayı kaldır**: klasör herkese açık olur, dosyalar silinmez.

## Hotlink koruması

Başka siteler resimlerini, videolarını ve PDF dosyalarını kendi sayfalarında gösteremez; bant genişliğin onlara harcanmaz. Doğrudan açılış ve kendi sitelerin her zaman serbesttir.

- **Hotlink korumasını aç**.
- **Arama motorları ve sosyal ağlar gösterebilsin** (Google görseller, Facebook/X/LinkedIn önizlemeleri) — genellikle açık bırak.
- **Ayrıca izin verilen siteler:** her satıra bir alan adı. Hesabındaki tüm alan adları kendiliğinden izinlidir.
- **Kaydet**.
