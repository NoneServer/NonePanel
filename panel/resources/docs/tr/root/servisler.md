---
title: Servisler ve bileşenler
section: Sunucu
order: 90
routes: services.index, services.components
summary: Sunucu servislerini başlatma/durdurma, açılışta başlatma, günlükler; isteğe bağlı bileşenleri kurma.
---
## Servisler

Sunucudaki servislerin durumu. Yalnızca NonePanel'in tanıdığı servisler yönetilebilir; liste 15 saniyede bir yenilenir. **Kurulu olmayanları da göster** ile tüm liste.

Her servisin durumu (**çalışıyor**, **başlıyor**, **duruyor**, **yenileniyor**, **durdu**, **hata verdi**), ne kadar süredir çalıştığı ve açılışta başlayıp başlamadığı görünür. "Sunucu yeniden başlatılınca bu servis kendiliğinden başlamaz" uyarısı **açılışta başlamıyor** demektir.

| Düğme | Ne yapar |
|---|---|
| Yeniden başlat | Servis kısa süreliğine kapanıp açılır; açık bağlantılar kesilir. |
| Yeniden yükle | Yapılandırmayı bağlantıları kesmeden yeniden okur (destekleyen servislerde). |
| Durdur | Servis durur; ona bağlı siteler ya da işlemler çalışmaz. |
| Başlat | Servis başlatılır. |
| Açılışta başlat / Açılışta başlatma | Sunucu her açıldığında servisin kendiliğinden başlayıp başlamayacağı. |
| Günlükler | Servisin son günlük satırları. |

- Web sunucusu (nginx), PHP-FPM ve NoneCore yeniden başlatılınca işlem arka planda yürür; satırda bir durum şeridi belirir ve servis yeniden ayağa kalkınca sonuç bildirilir. Panel birkaç saniye bağlantıyı kaybedebilir, sonra kendiliğinden bağlanır.
- nginx yeniden başlatılmadan önce yapılandırma denenir; hatalıysa işlem yapılmaz ve hata gösterilir.
- **SSH**'ı durdurmak ya da açılışta başlatmayı kapatmak iki adımlı doğrulama kodu ister; sunucuya uzaktan bağlanamayabilirsin.
- Panelin üzerinde çalıştığı servisler (kilitli) durdurulamaz.

**Hesapların PHP servisleri:** her hesabın kendi PHP-FPM servisi vardır; kaçının çalıştığı yazar. Çalışmayanlar listelenir ve [Tutarlılık denetimi](tutarlilik)'nden onarılabilir.

**Apache modundaki hesaplar** "Apache (hesap adı)" olarak listelenir ve yalnızca yeniden başlatılabilir ([Apache modu](apache)).

## Bileşenler

Sunucuya isteğe bağlı yazılımlar kur ya da kaldır. Kurulum arka planda sürer; sayfadan ayrılabilirsin. Aynı anda tek paket işlemi yapılır (PHP ve sistem güncellemeleri dahil).

| Grup | Bileşen | Ne için |
|---|---|---|
| Sunucu yazılımları | FTP sunucusu (Pure-FTPd) | Müşterilerin FTP hesapları ([FTP](ftp)). |
| | Apache uyumluluk modu (httpd) | `.htaccess` gerektiren siteler ([Apache modu](apache)). |
| | PostgreSQL | [PostgreSQL](postgresql) veritabanları. |
| Güvenlik | ClamAV virüs tarayıcı | [Virüs taraması](zararli-yazilim)nda imza taraması. |
| | Web uygulama güvenlik duvarı (ModSecurity + OWASP CRS) | [WAF](waf). Kurulumu WAF sayfasından yapılır. |
| | Bubblewrap | Web terminali ve zamanlanmış görevlerin kafesi (panelle gelir). |
| Araçlar | Ek Python sürümleri (3.13, 3.14) | [Python uygulamaları](python-uygulamalari). |
| | ImageMagick | Resim işleme (PHP imagick eklentisi için). |
| | FFmpeg (sınırlı, EPEL) | Video ve ses dönüştürme, küçük resim çıkarma (ffmpeg, ffprobe). Resmi EPEL deposundan; patent nedeniyle H.264/H.265 videoları (çoğu MP4) okuyamaz ve üretemez, VP9, AV1, Opus, MP3 çalışır. |
| | FFmpeg (tam, RPM Fusion) | Tüm biçimler (H.264, H.265, AAC dahil). Kurulurken RPM Fusion "free" deposu eklenir (üçüncü taraf, paketler GPG imzalı); sınırlı sürüm kuruluysa onunla değiştirilir, kaldırınca depo da kaldırılır. İkisinden yalnızca biri kurulu olabilir. |
| | WP-CLI | WordPress komut satırı aracı (terminal ve zamanlanmış görevlerde). |
| | Composer, Git, Node.js | Panelle gelir. |

Her bileşende durum (**kurulu**, **kurulu değil**, **panelle gelir**, **kuruluyor**, **kaldırılıyor**) ve gerekiyorsa **Ayarlar**, **Güncelle**, **Kaldır**, **Kur** düğmeleri.

**Kaldır**: servis durdurulur ve paketler kaldırılır. Ayar ve veri dosyaları silinmez; yeniden kurulunca kaldığı yerden devam eder. Son işlem başarısız olduysa ayrıntı [Günlükler](gunlukler)'dedir.
