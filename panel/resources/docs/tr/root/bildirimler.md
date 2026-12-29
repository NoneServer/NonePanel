---
title: Bildirimler, e-posta ayarları ve şablonlar
section: Araçlar
order: 102
routes: notifications, notifications.settings, notifications.templates
summary: Panel bildirimleri, SMTP ayarı, hangi olayların e-postayla geleceği ve e-posta şablonları.
---
Panel sunucuyu 10 dakikada bir tarar ve sorunları bildirim olarak gösterir: süresi dolan hesaplar, dolan diskler, çöken servisler, güvenlik güncellemeleri ve daha fazlası. Sayfanın sekmeleri: **Bildirimler**, **E-posta ayarları**, **E-posta şablonları**.

## Bildirimler

Üst çubuktaki zil okunmamış bildirim sayısını gösterir. Bildirimler sayfasında:

- **Tümü** / **Okunmamış** filtreleri.
- Her bildirimde önem (**kritik**, **uyarı**, **bilgi**), zaman ve açıklama. **Git →** ilgili sayfayı açar, **Okundu** işaretler.
- **Tümünü okundu say**, **30 günden eskileri temizle** (yalnızca okunmuş olanlar).

### Olay türleri

| Olay | Önem |
|---|---|
| Hesap süresi doluyor / doldu | uyarı / kritik |
| Hesap disk kotası doluyor | uyarı |
| Sunucu diski doluyor | kritik |
| Servis çalışmıyor | kritik |
| Hesabın PHP sürümü kurulu değil | kritik |
| SSL sertifikası doluyor | kritik |
| SSL yenileme başarısız | uyarı |
| Sunucu kayıtlarla uyumsuz ([Tutarlılık](tutarlilik)) | kritik |
| Güvenlik güncellemesi var | bilgi |
| Yedekleme başarısız | kritik |
| Bekçi çöken servisi yeniden başlattı / ayağa kaldıramadı ([Genel bakış](genel-bakis)) | bilgi / kritik |
| IP adresleri otomatik engellendi | bilgi |
| Yeniden başlatma gerekiyor | bilgi |
| Yeni destek talebi / müşteri yanıtı | bilgi |
| Yeni cihazdan panel girişi | bilgi |

## E-posta ayarları (SMTP)

Bildirimlerin e-postayla gelmesi için bir SMTP sunucusu gerekir. Bildirimler profilindeki e-posta adresine gönderilir ([Profil](profil)'den değişir). Gmail, Yandex, Outlook ya da kendi SMTP sunucun olabilir; **Gmail'de normal parola yerine "uygulama şifresi" kullan.**

1. **SMTP sunucusu** (ör. `smtp.gmail.com`), **Port** (587 ya da 465), şifreleme (TLS / SSL / **Şifresiz**).
2. **Kullanıcı adı**, **Parola** (veritabanında şifreli saklanır, bir daha gösterilmez; değiştirmek için yaz).
3. **Gönderen adresi** (ör. `panel@ornek.com`), **Gönderen adı**.
4. **Hangi olaylar e-postayla gelsin?** Her olay için seç. Hepsi panelde zil ile her zaman görünür.
5. **Müşteriye de haber ver:** süre bitimine 15, 7, 3, 1 gün kala ve bitiş günü, hesapta e-posta kayıtlıysa müşteriye de e-posta gider.
6. **Kaydet ve deneme e-postası gönder**. Hata olursa nedeni yazılır.

## E-posta şablonları

Bildirim e-postalarının konusu, metni ve görünümü. Tüm e-postalar aynı tasarımı kullanır.

- **Şablon dili:** Türkçe ve İngilizce şablonlar ayrı düzenlenir. Her alıcı kendi diliyle e-posta alır.
- **Şablonlar:** Yönetici bildirimi, Müşteri: süre doluyor, Yönetici: yeni cihazdan giriş, Müşteri: yeni cihazdan giriş, Müşteri: destek talebine yanıt, Müşteri: hesap bilgileri (hoş geldin e-postası), Müşteri: hesap etkinleştirme (API ile ödeme sonrası açılan hesaplarda parola yerine tek kullanımlık parola belirleme bağlantısı), Deneme e-postası. Düzenlenmiş şablonlar **düzenlendi** etiketlidir. Her şablonda **Kime** gideceği yazar.
- **Konu** (tek satır), **Metin** (düz metin; boş satır yeni paragraf; HTML kullanılamaz, tasarım otomatik uygulanır), **Düğme yazısı** (boşsa düğme gösterilmez).
- **Değişkenler:** tıklayınca imlecin olduğu yere eklenir, ör. `{alan_adi}`, `{kalan}`, `{bitis_tarihi}`, `{mesaj}`, `{sunucu}`, `{tarih}`. Şablonda olmayan bir değişken yazarsan kaydederken uyarı alırsın.
- **Ortak görünüm** (tüm şablonlar): **Marka adı**, **Vurgu rengi** (#RRGGBB), **Alt bilgi** (`{sunucu}` ve `{tarih}` kullanılabilir), **Sunucu adını başlıkta göster**.
- **Önizleme** örnek değerlerle sağda güncellenir.
- **Bana deneme gönder:** kaydedilmemiş değişiklikler dahil bu şablonla deneme gönderir.
- **Varsayılana dön:** şablonun konu ve metni ilk hâline döner; ortak görünüm değişmez.

**Tümünü temizle** okunmamışlar dahil bütün bildirimleri siler (onay istenir); **30 günden eskileri temizle** yalnızca eski ve okunmuş olanları siler.
