---
title: Kendi Drive / OneDrive yedeğim
section: Yedekler
order: 61
routes: u.backups.remote
summary: Hesabını şifreleyerek kendi Google Drive ya da OneDrive hesabına yedekleme ve oradan geri yükleme.
---
Hesabının dosyalarını ve veritabanlarını kendi Google Drive ya da OneDrive hesabına, sunucudan çıkmadan önce şifreleyerek gönderir. Her seferinde yalnızca değişen kısım gider; yedek senin bulut alanında durur.

"Hizmet sağlayıcın Google Drive / OneDrive bağlantısını henüz açmadı" yazıyorsa hizmet sağlayıcının bir kerelik ayarı yapması gerekir.

## Bağlamak

1. **Hedef ekle** → **Google Drive** ya da **OneDrive**. NonePanel yalnızca kendi oluşturduğu klasörü görür.
2. **Bağlan**: bir kod gösterilir. Kodu kopyala → **Google'da aç** / **Microsoft'ta aç** → yedeklerin gideceği hesapla giriş yap, kodu yapıştır, izin ver → bu pencereye dön. Parolan panele hiç yazılmaz.
3. **Yedek ayarları:** klasör adı, zamanlama, saklama. Başka bir sunucudan taşındıysan **Bu klasörde zaten bir yedeğim var, ona bağlan** ve eski şifre anahtarını gir.
4. **Bağla ve oluştur**.
5. **Şifre anahtarını kaydet:** yedekler bu anahtarla şifrelenir; Google ya da Microsoft bile içini göremez. Yedeği başka bir sunucuda açmanın **tek yolu** bu anahtardır. **Kopyala** ya da **Dosya olarak indir**, güvenli bir yere kaydet → kutuyu işaretle → **Bitir**. Bu ekran bir daha gösterilmez.

## Şifreli mi, şifresiz mi?

Hedef eklerken **Yedekler nasıl saklansın?** sorusuna iki cevap verebilirsin:

- **Şifreli (önerilen):** yedekler sunucudan çıkmadan şifrelenir; Google ya da Microsoft dahil kimse içini göremez. Her seferinde yalnızca değişen kısım gider. Açmak için şifre anahtarı gerekir: anahtar kaybolursa yedek açılamaz.
- **Şifresiz:** her yedek `<klasör>/<hesap>/<tarih-saat>.tar.gz` adıyla tam bir arşiv olarak gider (`meta/`, `db/` ve `home/<hesap>/` içerir). NonePanel olmadan da indirip açabilirsin; anahtar derdi yoktur. Buna karşılık bulut hesabına erişen herkes (çalınan bir oturum ya da paylaşılan bir klasör dahil) dosyaları, veritabanlarını, e-postaları ve ayar dosyalarındaki parolaları okuyabilir. Seçerken riski onaylaman istenir; bulut hesabını iki aşamalı doğrulamayla koru. Her yedek tam arşiv olduğundan şifreli seçeneğe göre daha çok yer kaplar.

Şifresiz hedefin kartında **şifresiz** etiketi görünür ve **Şifre anahtarı** düğmesi yoktur. Saklama kuralları (günlük, haftalık, aylık) iki seçenekte de aynı işler. Geri yüklemede şifresiz arşiv önce sunucuya indirilir, sonra açılır.

## Kullanmak

Hedef kartında zamanlama, saklama, son yedek ve buluttaki boyut görünür.

- **Şimdi yedekle.**
- **Yedekler ve geri yükleme:** buluttaki yedekler. **Geri yükle**: Her şey / Yalnızca dosyalar (klasör) / Tek veritabanı.
- **Ayarlar**, **Şifre anahtarı** (yeniden göstermek için panel parolan ya da doğrulama kodun istenir), **Günlüğü göster**.
- **Kaldır:** bağlantı silinir, yeni yedek gönderilmez. Buluttaki yedekler silinmez.
