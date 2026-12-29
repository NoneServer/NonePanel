---
title: Dış yedekleme (Google Drive / OneDrive)
section: Yedekleme
order: 71
routes: backup.remote
summary: Yedekleri şifreleyerek Google Drive ya da OneDrive'a gönderme ve oradan geri yükleme.
---
Yedekleri sunucudan çıkmadan önce şifreleyerek Google Drive ya da OneDrive hesabına gönderir. Her seferinde yalnızca değişen kısım gider; sunucu tamamen giderse bile yedeğin bulutta durur.

Önce bir kez [uygulama kaydı](uygulama-kayitlari) yapılmalı. Yapılmadıysa sayfa seni rehbere yönlendirir.

## Hedef eklemek

1. **Hedef ekle** → hizmet seç: **Google Drive** (NonePanel yalnızca kendi oluşturduğu "NonePanel" klasörünü görür) ya da **OneDrive** (yalnızca kendi uygulama klasörünü görür).
2. **Bağlan**. Bir kod gösterilir:
   1. Kodu kopyala.
   2. **Google'da aç** / **Microsoft'ta aç**; yeni sekmede giriş sayfası açılır.
   3. Yedeklerin gideceği hesapla giriş yap, kodu yapıştır ve izin ver.
   4. Bu pencereye dön; bağlantı kendiliğinden tamamlanır. Kod birkaç dakika geçerlidir.

   Parolan panele hiç yazılmaz.
3. **Yedek ayarları:** klasör adı, zamanlama, saklama, kapsam. Yeni bir sunucuya taşınıyorsan **Bu klasörde zaten bir yedeğim var, ona bağlan**'ı seç ve eski klasör adıyla kaydettiğin şifre anahtarını gir.
4. **Bağla ve oluştur**.
5. **Şifre anahtarını kaydet** ekranı: yedekler bu anahtarla şifrelenir; Google ya da Microsoft bile içini göremez. Sunucu tamamen giderse yedeği açmanın **tek yolu** bu anahtardır; kaybolursa yedek açılamaz. **Kopyala** ya da **Dosya olarak indir**, parola yöneticine kaydet, "Anahtarı güvenli bir yere kaydettim" kutusunu işaretle → **Bitir**. Bu ekran bir daha gösterilmez.

## Şifreli mi, şifresiz mi?

Hedef eklerken **Yedekler nasıl saklansın?** sorusuna iki cevap verebilirsin:

- **Şifreli (önerilen):** yedekler sunucudan çıkmadan şifrelenir; Google ya da Microsoft dahil kimse içini göremez. Her seferinde yalnızca değişen kısım gider. Açmak için şifre anahtarı gerekir: anahtar kaybolursa yedek açılamaz.
- **Şifresiz:** her yedek `<klasör>/<hesap>/<tarih-saat>.tar.gz` adıyla tam bir arşiv olarak gider (`meta/`, `db/` ve `home/<hesap>/` içerir). NonePanel olmadan da indirip açabilirsin; anahtar derdi yoktur. Buna karşılık bulut hesabına erişen herkes (çalınan bir oturum ya da paylaşılan bir klasör dahil) dosyaları, veritabanlarını, e-postaları ve ayar dosyalarındaki parolaları okuyabilir. Seçerken riski onaylaman istenir; bulut hesabını iki aşamalı doğrulamayla koru. Her yedek tam arşiv olduğundan şifreli seçeneğe göre daha çok yer kaplar.

Şifresiz hedefin kartında **şifresiz** etiketi görünür ve **Şifre anahtarı** düğmesi yoktur. Saklama kuralları (günlük, haftalık, aylık) iki seçenekte de aynı işler. Geri yüklemede şifresiz arşiv önce sunucuya indirilir, sonra açılır.

## Hedef kartı

- **Zamanlama** (Her gün saat / Yalnızca elle), **Saklama** (günlük / haftalık / aylık), **Kapsam** (Tüm hesaplar, sunucu ayarları), **Son yedek**, buluttaki toplam boyut.
- **Şimdi yedekle.**
- **Yedekler ve geri yükleme:** buluttaki yedekler; tarih, içerik, boyut. **Geri yükle**: Her şey / Yalnızca dosyalar (klasör) / Tek veritabanı. Kurallar sunucu içi yedekteki gibidir.
- **Ayarlar:** zamanlama, saklama, kapsam.
- **Şifre anahtarı:** anahtarı yeniden göstermek için panel parolan ya da doğrulama kodu istenir.
- **Günlüğü göster.**
- **Kaldır:** bağlantı ve sunucudaki erişim bilgileri silinir; yeni yedek gönderilmez. Buluttaki yedekler silinmez; istersen oradan elle silebilir ya da şifre anahtarıyla yeniden bağlanabilirsin.

Müşterilerin kendi bağladığı hedefler "müşteri: kullanıcı adı" etiketiyle görünür. Müşterinin bu özelliği kullanması için pakette **Kendi Drive / OneDrive yedeği** açık olmalı.
