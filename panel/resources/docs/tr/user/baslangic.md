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

**Genel bakış** sayfası kartlardan oluşur. Hepsi yalnızca kendi hesabının bilgilerini gösterir.

- **Dikkat gerektirenler:** ilgilenmen gereken her şey önem sırasıyla: SSL'i olmayan, süresi dolan ya da 14 gün içinde dolacak siteler, %85'i geçen disk ya da dosya sayısı, gönderilemeyen e-postaların, son yedekte hesabının alınamaması ya da yedeğin 3 günden eski olması, kurulu uygulamalarının güncellemeleri. Bir maddeyi saat simgesiyle **24 saat** ya da **7 gün** gizleyebilirsin.
- **Kullanım:** disk, dosya sayısı, veritabanı, e-posta kutusu ve ek alan adı; her biri paket sınırıyla ve doluluk çubuğuyla. Çubuk %75'te sarı, %90'da kırmızı olur.
- **Son 30 gün:** ziyaretçi, sayfa görüntüleme, bant genişliği ve günlük ziyaretçi grafiği. Ayrıntısı [Ziyaretçi istatistikleri](istatistikler)'nde.
- **Kaynaklar:** kullanılan bellek ve çalışan işlem sayısı, işlemci sınırı, PHP sürümü.
- **Giden posta** (paketinde e-posta varsa): alan adlarından gönderilip alıcıya henüz teslim edilemeyen iletiler; kime gittiği, ne zaman gönderildiği ve alıcı sunucunun verdiği sebep. **Yeniden dene** iletiyi hemen tekrar göndermeyi dener; **Sil** iletiyi kuyruktan kaldırır (onay ister, geri alınamaz). Sunucu bu iletileri birkaç gün boyunca kendiliğinden yeniden dener. Yalnızca gönderen adresi kendi alan adlarından olan iletileri görürsün.
- **Yedekler:** son sunucu yedeğinin zamanı ve kaç yedeğin saklandığı ([Yedekler](yedekler)).
- **Uygulamalar:** kurulu hazır uygulamaların ve sürümleri; güncellemesi olanlar sarı görünür.
- **Sitelerin:** tüm alan adların ve SSL bitiş tarihleri.
- **Hızlı erişim:** paketindeki tüm sayfalar, menü sıranla.
- SFTP ve veritabanı bağlantı bilgileri.

### Kartları düzenleme

- Kartı başlığın solundaki noktalı tutamaçtan tutup başka bir kartın üzerine sürükleyerek taşı; ya da kartın **⋯** menüsünden **Öne taşı / Geriye taşı**.
- Başlıktaki ok kartı küçültür (yalnızca başlık kalır), tekrar tıklayınca açılır.
- **⋯ → Kartı gizle** kartı kaldırır; sağ üstteki **Kartlar** düğmesinden **Göster** ile geri getirirsin. **Varsayılan düzene dön** her şeyi sıfırlar.
- Düzenin hesabına kaydedilir; başka bir cihazdan girdiğinde de aynı görünür.

## Menü sırası

Sol menüdeki **Menüyü sırala** bağlantısıyla (ya da ana sayfadaki **Sırayı değiştir**) bölümleri yukarı/aşağı taşı; alt menüsü olan bölümlerde **Alt menü** ile alt sayfaları da sıralayabilirsin. **Sırayı kaydet** ile kaydet; sayfayı yenilediğinde menü yeni sırayla görünür. **Yöneticinin sırasına dön** ile hizmet sağlayıcının belirlediği sıraya dönersin.
