---
title: Güç, saat, sunucu adı ve panel sertifikası
section: Sunucu
order: 93
routes: server.power, server.time, server.hostname
summary: Sunucuyu yeniden başlatma ya da kapatma (planlı), saat dilimi ve NTP, sunucu adı (hostname) ve panel sertifikası.
---
## Güç yönetimi

Sunucuyu yeniden başlat ya da kapat; hemen veya ileri bir zamana planla. Sayfada son açılış zamanı ve ne kadar süredir açık olduğu yazar.

- **Yeniden başlat…:** kernel güncellemesinden sonra ya da sorun gidermek için. Siteler 1–2 dakika erişilemez.
- **Kapat…:** sunucu tamamen kapanır. **Panelden yeniden açılamaz;** sanallaştırma ya da veri merkezi panelinden açman gerekir.

Pencerede:

- **Ne zaman?** **Hemen**, **Dakika sonra** (ör. 5 dk, 1 sa) ya da **Belirli zaman** (sunucu saatiyle; en az 1 dakika, en fazla 31 gün ileride).
- **Duyuru:** SSH'teki kullanıcılara gösterilir (ör. "Bakım: çekirdek güncellemesi"). Yalnızca harf, rakam, boşluk ve `. , : ! ? ( ) -`.
- İki adımlı doğrulama kodu.

Sistem güncellemesi sürerken uyarı çıkar; bitmesini beklemen önerilir.

Planlanmış işlem varsa sayfada ve üst çubukta görünür; **İptal et** ile vazgeçilir. Hemen başlatılan işlemde geri sayım gösterilir. Yeniden başlatmada sunucu genellikle 1–2 dakikada geri gelir; sonra sayfayı yenile.

## Saat ve saat dilimi

Sunucu saati; günlükler, zamanlanmış görevler, SSL ve 2FA kodları için doğru olmalı.

- **Eşitleme:** **eşit** / **eşit değil**, **Sapma** (saniye), **Katman**.
- **Saat dilimi:** seç → **Kaydet**. Panel de saatleri bu dilimde gösterir.
- **NTP sunucuları:** **Varsayılan havuz** (AlmaLinux'un NTP havuzu) ya da **Özel sunucular** (her satıra bir sunucu, en fazla 8; ör. `time.cloudflare.com`, `tr.pool.ntp.org`).
- **Şimdi eşitle:** saati hemen eşitler.
- **Zaman kaynakları:** kullanılan sunucular ve durumları (**kullanılıyor**, **ulaşılamıyor**).

> Doğrulama kodun kabul edilmiyorsa önce telefonunun, sonra sunucunun saatini kontrol et.

## Sunucu adı (hostname)

Sunucunun tam adı. E-posta gönderiminde ve sunucu sertifikalarında kullanılır.

1. **Yeni ad:** en az üç parçalı tam bir ad (ör. `sunucu1.ornek.com`). Alan adının kendisini (`ornek.com`) kullanma.
2. **Değiştir…** ve onayla.

**DNS kontrolü** adın sunucunun IP'sine çözülüp çözülmediğini gösterir. Bu ad için DNS'te sunucunun IP'sini gösteren bir A kaydı olmalı; e-posta için IP'nin [ters DNS (PTR)](ters-dns) kaydı da bu adı göstermeli. Panel sertifikası IP adresiyle de çalıştığı için ad değişikliği panele erişimi etkilemez.

## Panel sertifikası

Panelin (4643) ve müşteri panelinin (4644) adresinin sertifikası. Kurulumda NonePanel kendi sertifikasını üretir; tarayıcılar buna güvenmez ve uyarı gösterir. Let's Encrypt sertifikası alınca panel `https://sunucu-adı:4643` adresinden uyarısız açılır; GitHub webhook'ları ve MCP istemcileri de sorunsuz bağlanır. FTP aynı sertifikayı kullanır.

1. Sunucu adının A kaydı bu sunucunun IP'sini göstermeli ve 80 portu açık olmalı (doğrulama bu porttan yapılır).
2. [SSL ayarları](ssl)'nda ACME e-posta adresi girilmiş olmalı.
3. **Let's Encrypt sertifikası al**. "Alınıyor…" 1 dakikayı bulabilir. Bitince tarayıcıda sayfayı yenile.

Kartta adres, veren kuruluş ve geçerlilik tarihi görünür. Sertifika süresi dolmadan kendiliğinden yenilenir; **Şimdi yenile** hemen yeniler. Son deneme başarısız olduysa nedeni yazar.

- Sunucu adını değiştirirsen sertifika eski ad için kalır; kart uyarır, yeni ad için yeniden al.
- Sertifika yalnızca sunucu adı içindir: panele IP adresiyle girersen tarayıcı yine uyarır.
- **Kurulum sertifikasına dön:** panel yeniden kurulumda üretilen sertifikayı kullanır, Let's Encrypt sertifikası artık yenilenmez.

## Panelin adresi için kendi sertifikan

**Sunucu adı** sayfasındaki **Panel sertifikası** bölümünde Let's Encrypt yerine başka bir firmadan alınmış sertifika (ör. EV ya da joker) kurabilirsin: **Kendi sertifikanı kur** → CSR oluştur, firmaya ver, gelen sertifikayı ve ara sertifikaları yapıştır. Sertifika sunucu adını kapsamalı. Panel, müşteri paneli ve FTP aynı sertifikayı kullanır; otomatik yenilenmez. **Kurulum sertifikasına dön** ile eskiye dönebilirsin.
