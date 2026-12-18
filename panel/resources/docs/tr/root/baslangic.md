---
title: Panele ilk giriş ve temel kullanım
section: Başlangıç
order: 10
routes: security.two-factor
summary: İlk giriş, iki adımlı doğrulama kurulumu ve panelin genel düzeni.
---
NonePanel iki ayrı panelden oluşur:

| Panel | Adres | Kim kullanır |
|---|---|---|
| Root (yönetici) paneli | `https://sunucu-adın:4643` | Sunucunun yöneticisi: sen |
| Müşteri paneli | `https://sunucu-adın:4644` | Barındırma hesabı sahipleri (müşterilerin) |

Bu kılavuz root paneli anlatır. Müşteri panelinin kendi kılavuzu, müşteri panelindeki **Yardım** sayfasındadır.

## İlk giriş

1. Kurulumun sonunda verilen adresi tarayıcıda aç. Panel, kurulumda üretilen kendi sertifikasıyla gelir; tarayıcı ilk açılışta "bağlantı gizli değil" uyarısı gösterebilir. Adresin doğru olduğundan eminsen devam et. Kurulumdan sonra [Sunucu adı](sunucu-ayarlari) sayfasından panele Let's Encrypt sertifikası alınca bu uyarı kalkar.
2. Kurulumda oluşturduğun yönetici e-postası ve parolasıyla giriş yap.
3. Root panelde **iki adımlı doğrulama zorunludur**. İlk girişte kurulum ekranı açılır; kurulmadan panele geçilemez.

## İki adımlı doğrulamayı kurmak

1. Telefonuna bir doğrulama uygulaması kur (Google Authenticator, Microsoft Authenticator, Aegis…).
2. **Kuruluma başla**'ya bas. Ekranda bir QR kodu çıkar.
3. Uygulamada yeni hesap ekle ve QR kodunu okut. Okutamıyorsan **Anahtarı elle gir** bağlantısındaki anahtarı yaz; uygulamada "Zamana dayalı (TOTP)", 6 hane, 30 saniye seçili olmalı.
4. Uygulamanın gösterdiği 6 haneli kodu **Doğrulama kodu** alanına yaz ve **Doğrula ve etkinleştir**'e bas.
5. Ekrana **kurtarma kodları** gelir. Bunları güvenli bir yere kaydet: telefonunu kaybedersen giriş yapmanın tek yolu bu kodlardır. Her kod bir kez kullanılır ve bir daha gösterilmez.
6. **Kodları kaydettim, panele geç**'e bas.

> Kod kabul edilmiyorsa telefonunun saati büyük olasılıkla yanlıştır. Telefonda saati "otomatik" yap ve tekrar dene.

Sonraki girişlerde parolandan sonra uygulamadaki kodu istenir. Telefon yanında değilse kod yerine kurtarma kodlarından birini yazabilirsin. Kurtarma kodu üretmek ya da telefon değiştirmek için: [Profil](profil).

## Panelin düzeni

- **Sol menü:** tüm bölümler gruplar halinde. Bulunduğun sayfa vurgulanır; uzun menüde aşağıdaki bir sayfaya geçtiğinde menü o sayfayı görünür tutar. Telefonda menü sol üstteki düğmeyle açılır.
- **Menüde ara:** menünün üstündeki kutuya yazınca yalnızca eşleşen sayfalar kalır (Türkçe harf duyarsız: "guvenlik" de "Güvenlik"i bulur); eşleşen grup kendiliğinden açılır. `Enter` ilk sonuca gider, `Esc` aramayı temizler.
- **Menüyü daraltma:** logonun yanındaki ok düğmesi ya da `Ctrl B` menüyü yalnızca simgelere indirir, içeriğe daha çok yer kalır. Simgenin üzerine gelince adı görünür; bir gruba ya da aramaya basınca menü yeniden açılır. Seçim tarayıcında hatırlanır.
- **Arama / komut kutusu (Ctrl K):** üst çubuktaki arama kutusu ya da klavyede `Ctrl K`. Sayfa adı, hesap, alan adı yazıp doğrudan oraya gidebilirsin.
- **? düğmesi:** bulunduğun sayfanın kılavuz konusunu açar. Her sayfada var.
- **Tema düğmesi (güneş / ay):** koyu ve açık tema arasında geçiş. Seçim tarayıcında hatırlanır.
- **Dil seçici:** Türkçe / English. Kalıcı dil seçimin [Profil](profil) sayfasındadır.
- **Bildirim zili:** sunucudan gelen uyarılar (servis durdu, disk doldu, yeni destek talebi…). Bkz. [Bildirimler](bildirimler).
- **Çıkış** düğmesi oturumu kapatır.
- **Asistan düğmesi:** sağ alttaki düğme yapay zekâ asistanını her sayfada yan panel olarak açar. Bkz. [Yapay zekâ asistanı](asistan).

## Onay pencereleri ve işlem bildirimleri

- Geri alınması zor her işlem (silme, durdurma, askıya alma…) önce bir onay penceresi açar. Pencerede ne olacağı yazılıdır; okuyup onayla.
- Kritik işlemler (ör. servis durdurma, güncelleme, hesap silme) ayrıca **iki adımlı doğrulama kodu** ister.
- İşlem sonucu sağ altta kısa bir bildirim olarak görünür. Uzun süren işler (güncelleme, tarama, yedek, kurulum) arka planda sürer; ilerlemeleri [Genel bakış](genel-bakis) sayfasındaki **Süren işler** kartındadır ve sayfadan ayrılabilirsin.
- Panelde yapılan her işlem [Audit kayıtları](audit)'na yazılır.

## Önerilen ilk adımlar

1. [Sunucu adı ve saat](sunucu-ayarlari): hostname ve saat dilimini kontrol et; panel için Let's Encrypt sertifikası al.
2. [Nameserver'lar](dns): ns1/ns2 adlarını ayarla (DNS'i bu sunucuda tutacaksan).
3. [E-posta ayarları](bildirimler): bildirimlerin sana ulaşması için SMTP'yi ayarla ve test et.
4. [Paketler](paketler): müşterilere vereceğin kaynak paketlerini oluştur.
5. [Yedekleme](yedekleme): otomatik yedeği aç; mümkünse bir [dış hedef](dis-hedefler) ekle.
6. İlk [hesabı](hesaplar) aç.
