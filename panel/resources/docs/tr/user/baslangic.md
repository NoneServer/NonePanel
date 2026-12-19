---
title: Panele giriş ve genel bakış
section: Başlangıç
order: 10
routes: u.dashboard, u.menu
summary: Panele giriş, panelin düzeni, ana sayfadaki hesap bilgileri ve SFTP bağlantı bilgileri.
---
Bu panel, barındırma hesabını kendin yönetmen içindir: alan adları, SSL, veritabanları, dosyalar, yedekler ve daha fazlası. Hesap bilgilerini (panel adresi, kullanıcı adı, parola) hizmet sağlayıcın verir.

## Giriş

1. Panel adresini aç (genellikle `https://sunucu-adı:4644`).
2. **Kullanıcı adı** (ya da alan adın) ve **parola** ile giriş yap. Panel parolası ile SFTP parolası aynıdır.
3. İki aşamalı doğrulamayı açtıysan telefonundaki kodu gir. Açman önerilir: [Parola ve güvenlik](parola-guvenlik).

Çok sayıda yanlış denemede IP adresin bir süre engellenebilir; birkaç dakika bekle ya da hizmet sağlayıcınla görüş.

## Panelin düzeni

- **Sol menü:** tüm bölümler. Paketinde açık olmayan bölümler görünmez. Sol altta hizmet sağlayıcının destek bilgileri (e-posta, telefon) olabilir.
- **Menüde ara:** menünün üstündeki kutuya yaz, yalnızca eşleşen sayfalar kalır. `Enter` ilk sonuca gider, `Esc` temizler.
- **Menüyü daraltma:** logonun yanındaki ok ya da `Ctrl B` menüyü yalnızca simgelere indirir; seçim tarayıcında hatırlanır.
- **? düğmesi:** bulunduğun sayfanın kılavuzunu açar.
- **Tema düğmesi** (koyu/açık), **dil seçici** (Türkçe/English), **çıkış**.
- **Asistan düğmesi** (sağ alt): paketinde varsa yapay zekâ asistanını açar ([Asistan](asistan)).

Silme gibi geri alınması zor işlemler önce onay ister. İşlem sonuçları sağ altta kısa bildirimler olarak görünür.

## Genel bakış

Panele girince açılan sayfa:

- **Hesap:** paketin ve (varsa) hesabının bitiş tarihi.
- **Kullanım:** disk, dosya sayısı, veritabanı sayısı, ek alan adı ve alt alan adı sayısı; her biri paketindeki sınırla birlikte.
- **Site:** adres, PHP sürümü, IP adresi, SSL durumu ("Etkin, tarihine kadar" ya da "Yok") ve hesabın durumu (**Etkin** / **Askıda**).
- **Dosya yükleme (SFTP):** **Sunucu**, **Port**, **Kullanıcı adı**, **Parola** (panel parolanla aynı) ve **Site klasörü**.

## Dosyalarını yüklemek (SFTP)

FileZilla ya da WinSCP'de protokol olarak **SFTP** seç ve Genel bakıştaki bilgileri gir. Yalnızca kendi klasörünü görürsün. Sitenin dosyaları `public_html` klasörüne konur. Programsız yüklemek için [Dosya yöneticisi](dosya-yoneticisi)'ni kullan.

Hesabın askıdaysa siten "askıda" sayfası gösterir ve SFTP girişi kapanır; hizmet sağlayıcınla görüş.

## Ana sayfa

**Genel bakış** sayfasında:

- **Kullanım:** disk, dosya sayısı, veritabanı, e-posta kutusu ve ek alan adı; her biri paket sınırıyla ve doluluk çubuğuyla. Çubuk %75'te sarı, %90'da kırmızı olur.
- **Son 30 gün:** ziyaretçi, sayfa görüntüleme, bant genişliği ve günlük ziyaretçi grafiği. Ayrıntısı [Ziyaretçi istatistikleri](istatistikler)'nde.
- **Kaynaklar:** kullanılan bellek ve çalışan işlem sayısı, işlemci sınırı, PHP sürümü.
- **Sitelerin:** tüm alan adların ve SSL bitiş tarihleri. SSL'i olmayan ya da 14 gün içinde dolan siteler üstte uyarı olarak görünür.
- **Hızlı erişim:** paketindeki tüm sayfalar, menü sıranla.
- SFTP ve veritabanı bağlantı bilgileri.

## Menü sırası

Sol menüdeki **Menüyü sırala** bağlantısıyla (ya da ana sayfadaki **Sırayı değiştir**) bölümleri yukarı/aşağı taşı; alt menüsü olan bölümlerde **Alt menü** ile alt sayfaları da sıralayabilirsin. **Sırayı kaydet** ile kaydet; sayfayı yenilediğinde menü yeni sırayla görünür. **Yöneticinin sırasına dön** ile hizmet sağlayıcının belirlediği sıraya dönersin.
