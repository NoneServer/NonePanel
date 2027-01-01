# Değişiklikler

Sürümler [anlamsal sürümleme](https://semver.org/lang/tr/) ile numaralanır. Panel, yeni sürümü ve bu notları
Güncellemeler sayfasında gösterir.

## 0.1.8 — 2027-01-01

**Yeni**
- **Sınırsız paket.** Paket formunda Disk, RAM, CPU, Dosya sayısı ve İşlem sınırı için **Sınırsız** seçeneği ve beşini birden kaldıran düğme. Sınırsız hesapta disk kotası konmaz, CPU/bellek/işlem sınırı kaldırılır. Özellikler sayfasında her paket için **Tümünü aç / sınırsız** (saatlik e-posta gönderim sınırları güvenlik için korunur).
- **E-posta teması** (Bildirimler → E-posta teması): bütün e-postalar için marka adı, logo, vurgu/arka plan/düğme yazısı rengi, başlık stili (çizgi, bant, sade), hizalama, yazı tipi, köşe yuvarlaklığı ve biçimli alt bilgi; canlı önizleme ve deneme gönderme.
- **Sözleşme metinleri için düzenleyici:** Faturalama ayarları → Sözleşmeler'de kalın, başlık, liste, bağlantı düğmeleri ve önizleme; metinler sipariş sayfasında biçimli görünür (HTML çalıştırılmaz).
- **Yeni sipariş bildirimi:** sipariş oluşunca yöneticiye **Yeni sipariş** bildirimi (SMTP ayarlıysa e-posta). Menüde Faturalama → Siparişler yanında bekleyen sipariş sayısı.
- Genel bakışta SMTP girilmemişse **E-posta gönderimi ayarlı değil** uyarısı; Siparişler ve Faturalama ayarlarında da aynı uyarı.

**Değişiklikler**
- Sipariş sayfasında "Gizlilik" bağlantısı ve sayfa başlığı **Gizlilik Politikası** oldu.
- Tamamlanan siparişte e-posta gönderilememesi gibi durumlar artık **hata** değil **uyarı** olarak gösterilir; eski kayıtlar güncellemede düzeltilir.
- Genel bakıştaki **Sunucu nabzı** kartı açık temada da temaya uyuyor.
- Ortak e-posta görünümü şablonlar sayfasından ayrı **E-posta teması** sayfasına taşındı.

**Düzeltmeler**
- Sipariş ayrıntısındaki (ve diğer) kopyala düğmeleri değeri panoya kopyalamıyordu.
- Bildirim zili yenilenirken tarayıcı konsolunda "Undefined variable: open" uyarısı çıkabiliyordu.
- Tamamlanan siparişte hem **tamamlandı** hem **hata** etiketi görünüyordu.

## 0.1.7 — 2026-12-29

**Yeni: yerleşik faturalama**
- **Paket satışı, ayrı bir faturalama sistemi kurmadan.** Faturalama → Faturalama ayarları'ndan açılır. Herkese açık **sipariş sayfası** (`https://sunucu:4644/satin-al`): müşteri paketini ve dönemini seçer, fatura bilgilerini girer, sözleşmeleri onaylar ve öder; ödeme doğrulanınca hesabı kendiliğinden açılır ve parolasını belirleme bağlantısı e-postasına gider. Sayfa Türkçe ve İngilizce.
- **Ödeme yöntemleri:** iyzico, PayTR, Stripe ve havale / EFT. Kart bilgisi sunucuya hiç gelmez; ödeme kuruluşunun sayfasında alınır ve sonuç kuruluşa imzalı istekle sorularak doğrulanır (tutar ve para birimi de karşılaştırılır). Gizli anahtarlar şifreli saklanır; yöntem ya da anahtar değişikliği iki adımlı doğrulama ister.
- **KDV:** oran ayarlanır; fiyatlar **KDV hariç** (önerilen, "fiyat + KDV") ya da **KDV dahil** girilir. Ödeme ekranında, makbuzda ve e-postalarda ara toplam, KDV ve toplam her zaman ayrı satırlarda.
- **Paketlerde satış:** aylık ve yıllık fiyat, "sipariş sayfasında satışta" seçeneği; paket açıklaması sipariş sayfasında görünür.
- **Siparişler sayfası:** süzme ve arama, ayrıntı, havale için **Ödendi olarak işaretle** (iki adımlı doğrulama), **Yeniden dene**, **İptal** ve bir hesaba **ödeme bağlantısı** gönderme. Ödenmeyen siparişler 3 gün sonra iptal olur.
- **Müşteri panelinde Ödemeler:** müşteri süresini 1 ay / 1 yıl uzatır, geçmiş ödemelerini ve makbuzlarını görür. Bitişten önceki hatırlatma e-postalarında **Süreyi uzat** bağlantısı. Süresi dolduğu için askıya alınan müşteri panele girip yalnızca Ödemeler sayfasından ödeme yapabilir; ödeme tamamlanınca hesap kendiliğinden açılır.
- **Ödeme makbuzu** (yazdır / PDF) ve iki yeni e-posta şablonu: **Müşteri: sipariş alındı**, **Müşteri: ödeme alındı**. Her ödemede yöneticiye bildirim; ödenip tamamlanamayan siparişte kritik bildirim.
- **API ile siparişler:** `GET/POST /orders`, `POST /orders/{no}/paid` (`orders:read`, `orders:write` yetkileri). Kendi sitende sipariş alıp ödemeyi NonePanel'e ya da kendi ödeme sistemine bırakabilirsin.

**Yeni: API**
- `GET /packages` paket açıklamasını (TR/EN) döner.
- Hesap açma ve hesap ayrıntısı yanıtında `connection`: müşteri paneli adresi, SFTP sunucusu ve portu, nameserver'lar, e-posta kuruluysa webmail ve IMAP/POP3/SMTP sunucuları. Faturalama sistemin müşteriye bağlantı bilgilerini doğrudan gösterebilir.

**Güvenlik**
- **API ile silmede bekleme:** `DELETE /accounts/…` hesabı hemen silmez; askıya alır, Hesaplar listesinde "… tarihinde silinecek" olarak gösterir ve bildirim gönderir. Varsayılan 7 gün; bu sürede etkinleştirmek silmeyi iptal eder.
- **Anahtar başına saatlik toplu işlem sınırı** (varsayılan saatte 20 hesap açma / askıya alma / silme). Aşılınca istekler bir saat `429 bulk_limited` ile reddedilir ve kritik bildirim gelir. Bu korumaları gevşetmek iki adımlı doğrulama ister.
- **Faturalama şablonu:** faturalama sistemi için önerilen yetkiler tek tıkla (silme yetkisi yok, IP kısıtı zorunlu).

**Değişiklikler**
- Genel bakışta **Ağ** kartı **Sunucu** kartının içine taşındı; **Son işlemler** MariaDB kartının yanında. "Sunucu canlı" kartının ortasında artık sunucu simgesi var.
- Kılavuza Faturalama ve Ödemeler sayfaları eklendi; API, Paketler, Hesaplar ve Genel bakış sayfaları güncellendi.

**Düzeltmeler**
- Hesap açılış e-postasında ve API yanıtında SFTP portu, SSH portu değiştirilmiş sunucularda da 22 yazıyordu; artık gerçek port yazar.
- Aynı kullanıcının farklı sayfalardaki istek sınırları tek sayaçta toplanıyordu (ör. çok dosya yüklemek phpMyAdmin açmayı geçici olarak engelleyebiliyordu); artık her sınır kendi sayacını kullanır.

## 0.1.6 — 2026-12-29

**Değişiklikler**
- **Genel bakış yeniden düzenlendi.** Kart sayısı 17'den 13'e indi; hiçbir bilgi ya da düğme kaldırılmadı:
  - **Sunucu sağlığı** ile **Hızlı bakış** tek kartta: sorun yokken puan ve sayılar tek satırda; dikkat gerektiren maddeler altında açılır.
  - **Süren işler** kartı yalnızca arka planda bir iş varken görünür; yokken üstteki karşılama satırında "Arka planda süren iş yok" yazar.
  - **Servisler** tam genişlikte, satır başına üç servis. Sekme sırası: Sistem, Web ve PHP, Veritabanı, E-posta. Bir sekmede az servis varken kart boş yer bırakmaz.
  - **Sunucu bilgisi**, **Sistem bilgisi** ve **Güncellemeler** tek **Sunucu** kartında birleşti.
- Kayıtlı kart düzenleri korunur: birleşen kartlar düzenden kendiliğinden düşer; sıra, gizlenen ve küçültülen kartlar olduğu gibi kalır.
- README'deki lisans açıklaması sadeleşti: kim ne zaman kaynak kodunu paylaşmak zorunda, maddeler halinde.

## 0.1.5 — 2026-12-29

**Yeni**
- **Şifresiz bulut yedeği seçeneği.** Google Drive / OneDrive hedefi eklerken yedeklerin nasıl saklanacağı seçilir: **şifreli** (önerilen; şifre anahtarı olmadan açılamaz) ya da **şifresiz**. Şifresiz hedefte her yedek, NonePanel olmadan da indirilip açılabilen bir `.tar.gz` arşividir; anahtar kaybolma derdi yoktur. Şifresiz seçimde risk açıkça yazılır ve onay istenir. Saklama (günlük/haftalık/aylık) ve geri yükleme iki türde de aynı çalışır.
- Bulut yedek listesinde tarih sütunu "en yeni üstte" yazar; her hesabın en yeni yedeği **en yeni** etiketiyle işaretlenir.

**Değişiklikler**
- Genel bakıştaki **Servisler** kartı yeniden sekmeli, ama dört sekmeyle: Web ve PHP, Veritabanı, E-posta, Sistem (DNS, FTP ve sistem servisleri bir arada). Sorunlu servisler sekmelerin üstünde ayrıca gösterilir, sorunlu sekmede kırmızı nokta çıkar. Seçilen sekme hatırlanır.
- Genel bakışta küçültülen kart artık kendisi de küçülür; önceden yalnızca içi gizleniyor, kart aynı yükseklikte kalıyordu.
- Müşteri panelindeki **Yedekler** sayfasında kafa karıştıran "Otomatik yedek: Kapalı" yerine **Sunucu yedeği (hizmet sağlayıcın yönetir)** kutusu var: açıksa saati ve saklama süresi, kapalıysa bunu yalnızca hizmet sağlayıcının açabileceği ve müşterinin kendi Drive / OneDrive hesabına yedek alabileceği yazar.

**Düzeltmeler** (canlı sunucu testlerinde bulundu)
- Buluttan veritabanı geri yüklemesi, yedekteki döküm okunamazsa ya da boşsa mevcut veritabanını yine de karantinaya alıp siliyordu. Artık döküm önce sunucuya indirilip denetlenir; sorun varsa mevcut veritabanına dokunulmaz.
- "Tüm dosyalar" geri yüklemesi salt okunur dosyalarda (Dovecot'un `dovecot-uidvalidity` dosyaları) yarıda kalıyordu. Artık bu dosyalar da geri yüklenir, arşivde olmayan salt okunur dosyaların izinleri korunur.
- Buluttaki şifreli yedekten tek dosya geri yüklemesi "tar arşivi değil" hatası veriyordu; düzeldi.

## 0.1.4 — 2026-12-29

**Yeni**
- Genel bakış kartlara bölündü: kartlar başlığın solundaki tutamaçtan sürüklenerek sıralanır, küçültülür ya da gizlenir; **Kartlar** menüsünden geri getirilir ya da varsayılan düzene dönülür. Düzen her yöneticiye ayrı kaydedilir.
- Genel bakışta yeni kartlar: **sağlık puanı** ve dikkat gerektirenler listesi (her maddede doğrudan düğme; 24 saat ya da 7 gün erteleme), hızlı bakış (hesap, alan adı, posta kutusu, veritabanı, süreç, posta kuyruğu), **Bekçi**, güvenlik özeti, bakım ve yedek, en çok kaynak kullanan süreçler, diskler. Eski üst uyarı şeritleri dikkat listesine taşındı.
- Servisler kartı sekmesiz tek liste: sorunlular üstte, sonra gruplar; "Sunucu canlı" kartıyla aynı yükseklikte.
- **Bekçi:** beklenmedik şekilde duran servisleri dakikada bir denetler ve yeniden başlatır. Bir saatte 3 denemede kalkmayan servis için seni uyarır (bildirim ve e-posta) ve bırakır. Elle durdurduğun servislere dokunmaz; karttan duraklatılabilir.
- **Sunucu araçları** sayfası (Sunucu işlemleri altında): süreçler (arama, sıralama, canlı; onaylı sonlandırma, root süreçlerinde ve zorla sonlandırmada iki adımlı doğrulama; sistemin temel süreçleri korunur), dinlenen portlar ve hangi sürecin dinlediği, donanım (işlemci, bellek, diskler, ağ kartları, BIOS), son 30 günün günlük trafiği.
- **FFmpeg** bileşeni, iki seçenekle: sınırlı (resmi EPEL deposu; H.264/H.265 yok) ya da tam (RPM Fusion deposu eklenir, tüm biçimler). Yalnızca biri kurulu olabilir.
- Müşteri genel bakışı da kartlara bölündü (sürükle, küçült, gizle). Yeni kartlar: dikkat gerektirenler (SSL, kota, gönderilemeyen e-postalar, yedek, uygulama güncellemeleri), **Giden posta** (hesabın kendi alan adlarından gönderilip teslim edilemeyen iletiler; yeniden dene ya da sil), yedekler, uygulamalar.
- REST API genişledi: alan adları, SSL, DNS kayıtları, veritabanları, e-posta kutuları, yedek ve süren işler için yeni uçlar ve yetkiler. Hesap açarken `billing_cycle`, `expires_at` ve `notify`; yeni `renew` (süre uzatma, süresi dolduğu için askıya alınmış hesabı açar) ve `activation` uçları.
- API'de **Idempotency-Key**: bağlantı koparsa aynı istek ikinci kez işlenmez, ilk yanıt döner. Anahtar başına dakikalık istek sınırı ayarlanabilir; sınır aşılınca `Retry-After`.
- **Webhook'lar:** hesap açma, askıya alma, askıdan çıkarma, paket değişikliği, silme ve panel bildirimleri imzalı (HMAC-SHA256) isteklerle senin adresine gönderilir; başarısız teslimler yeniden denenir. Yalnızca HTTPS; iç ağ ve sunucunun kendisi engellenir.
- **Ödeme sonrası otomatik hesap** için hesap etkinleştirme: API `notify: "activation"` ile müşteriye parola yerine 48 saat geçerli, tek kullanımlık bir "parolanı belirle" bağlantısı gider (yeni şablon: "Müşteri: hesap etkinleştirme").

**Güvenlik**
- **Müşteri paneli ayrı süreçte.** Müşteri paneli (4644) artık yönetici panelinden ayrı bir PHP süreç havuzunda, ayrı bir sistem kullanıcısıyla (`nonepanel-c`), kendi şifreleme anahtarı ve yalnızca birkaç tabloya erişebilen kendi veritabanı kullanıcısıyla çalışır. NoneCore sertifikasına, panelin ayar dosyasına, yönetici tablolarına (yöneticiler, API anahtarları, webhook'lar, destek talepleri, diğer hesaplar) erişemez. Her işlemi, girişte yönetici tarafının verdiği oturum belirteciyle bir aracı üzerinden ister; hesap her zaman bu belirteçten belirlenir. Müşteri panelinde kod çalıştırmaya yol açan bir açık bulunsa bile yönetici işlemi yapılamaz, oturumu açık olmayan hesaplara dokunulamaz. Giriş, iki aşamalı doğrulama, yönetici girişi ve hesap etkinleştirme yönetici tarafında işlenir. Müşterinin yapabildiği işlemler değişmedi. Güncellemeden sonra açık müşteri oturumları kapanır; müşteriler yeniden giriş yapar.
- Askıya alınan hesabın açık müşteri paneli oturumları hemen kapanır. Müşteri parolasını değiştirince diğer oturumları da kapanır.
- Bekçi artık Valkey'i de izler (spam filtresinin önbelleği; güvenlik testinde aşırı bellek sonrası kendiliğinden kalkmamıştı).

**Düzeltmeler**
- Sunucu adının DNS denetimi sunucunun kendi `/etc/hosts` dosyasına bakıp yanlış olarak "doğru" diyordu; artık yalnızca herkese açık DNS sunucularına sorulur. SSL ön denetimleri de aynı şekilde düzeldi.
- Güncelleme kurulurken sunucu kapanır ya da iş yarıda kesilirse NoneCore açılışta yarım kalan kurulumu kendiliğinden geri dönüş noktasına döndürür (önceden yalnızca "yarıda kaldı" yazıyordu).
- Bellek tükenince önce hesap süreçleri (PHP, cron, terminal, uygulamalar) seçilir; SSH, NoneCore, güvenlik duvarı, veritabanları ve web sunucusu korunur. Hesabın kendi bellek sınırı zaten yalnızca o hesabı etkiliyordu; bu, hesapların toplam sınırı RAM'i aştığında da sunucunun ayakta kalmasını sağlar.
- Google Drive / OneDrive bağlanırken hata iletisi okunamıyordu (yalnızca "HTTP 403: {" görünüyordu). Artık hizmetin asıl nedeni ve ne yapılacağı gösterilir; örneğin Google Cloud projesinde Drive API kapalıysa nereden açılacağı.
- WAF denetim günlüğü döndürülemiyordu (logrotate her gece hata veriyordu); günlük büyüyüp diski doldurabilirdi.
- SELinux: WAF'ın her nginx başlangıcında audit günlüğüne yazdığı zararsız ret kaydı susturuldu.

## 0.1.3 — 2026-12-28

**Yeni**
- Genel bakışta "Sunucu canlı" kartı: sunucunun çevresinde her servis bir nokta olarak döner. Nokta rengi servisin durumunu, boyutu belleğini gösterir; dönüş hızı işlemci yüküne, akan noktalar ağ trafiğine bağlıdır; NoneCore yanıt vermezse hareket durur. Servisler kartı yarım genişliğe indi.
- Sunucu adı DNS'te bu sunucuyu göstermiyorsa genel bakışta uyarı çıkar; bölge bu sunucudaysa **Kaydı ekle** ile A kaydı tek tıkla eklenir. Denetim herkese açık DNS sunucularıyla yapılır.
- Yeni açılan DNS bölgelerinde, sunucunun adı o bölgenin altındaysa sunucu adının A kaydı kendiliğinden eklenir.
- Güncellemeler sayfasındaki **Şimdi denetle**, NonePanel'in yeni sürümünü de denetler.
- Google Drive uygulama kaydı rehberi yeniden yazıldı: her adımda ilgili Google sayfasına doğrudan bağlantı, Markalama adımı ve isteğe bağlı marka doğrulaması (izin ekranında kendi adın ve logon).

**Düzeltmeler**
- Alan adının köküne kurulu bir uygulama kaldırılınca boş kalan klasör 403 veriyordu; artık "site hazır" sayfası geri konur.
- Kurulum kılavuzundaki adım tablosu düz metin görünüyordu.

## 0.1.2 — 2026-12-28

**Yeni**
- Kurulum ekranı yenilendi: sorular başta sorulur (kurulacak bileşenler, ad sunucuları, panel yöneticisi), sonra kurulum soru sormadan biter. Her adım tek satır, dönen işaret ve süreyle; ayrıntılar günlüğe, hata olursa son satırlar ekrana.
- Kurulumda bileşen seçimi: e-posta, FTP ve web güvenlik duvarı varsayılan olarak işaretli; ClamAV, PostgreSQL, Apache uyumluluk modu, ek Python sürümleri, ImageMagick, WP-CLI isteğe bağlı.
- Kurulumda ad sunucuları: sunucu adının alan adı bölgesi açılır; sunucu adı, ns1 ve ns2 sunucuyu gösterir.
- Kurulum sonu özeti (ekranda ve /root/nonepanel-kurulum.txt): panel adresleri, yönetici, bileşenler, MySQL root'un nasıl kullanıldığı, DNS'te yapılacaklar (glue, ad sunucuları, A kaydı, ters DNS) ve ilk adımlar.
- SSH giriş ekranı: root ile SSH'tan girince sürüm, güncelleme uyarısı, panel adresleri, servisler, disk, bellek ve hesap sayısı.
- Kurulum kılavuzu: AlmaLinux 10 kurulumu ve disk boyutuna göre bölümleme tablosu; DNS bölümü yeniden yazıldı.
- Menünün altında noneserver.com bağlantısı.
- Hesap açılınca bilgiler indirilebilir (.txt) ya da müşteriye e-postayla gönderilebilir (yeni şablon: "Müşteri: hesap bilgileri"). Müşteriye verilen sunucu ve panel adresi, panelin sertifikalı adıdır.
- Uygulama kurulunca yönetim paneli adresi, yönetici adı ve parolası günlük penceresinde bir kez gösterilir.
- Drupal ve Laravel'in en yeni sürümü hesabın PHP'sinden yenisini istiyorsa (Drupal 12 → PHP 8.5) o PHP'yle çalışan en yeni sürüm kurulur.
- FTP bilgilerinde sunucu olarak hesabın kendi alan adı gösterilir (sunucunun adı, sertifika uyarısız ikinci seçenek olarak yazar).
- Müşteri panelinde destek talebinin "yeni yanıt" işareti, yanıt okununca söner (talebin kapanması beklenmez).
- Kurulumda dil seçimi (Türkçe / English): kurulum ekranı, özet ve doğrulama seçilen dilde; panelin varsayılan dili de bu olur. `--lang=tr|en` ile sormadan seçilir.
- Yeni hesapta "Hesap bilgilerini bu adrese e-postayla gönder" seçeneği (varsayılan açık): hesap açılınca bilgiler müşteriye kendiliğinden gider.
- FTPS alan adı sertifikası (SNI): müşteri FTP istemcisinde kendi alan adını yazınca o alan adının SSL sertifikası sunulur, sertifika uyarısı çıkmaz. Sertifikası olmayan adlarda sunucunun sertifikası kullanılır.
- Karantinadaki dosyalar artık hesabın disk ve dosya kotasına sayılmaz (root'a geçer; geri yüklenince hesaba döner). Eski karantina kayıtları da kendiliğinden geçirilir.

**Düzeltmeler**
- E-posta bileşeni kurulu ve henüz hesap yokken yeniden başlatılan sunucuda panel 502 veriyordu (webmail soketinin klasörü açılışta oluşmuyordu).
- Sunucu adı DNS'te henüz çözülmüyorsa kurulum her adımda 15–20 saniye bekliyordu; sunucunun adı /etc/hosts'a yazılır.
- Kurulum günlüğüne parola ekranının kodları karışıyordu.
- Kurulum paketindeki dosyalar root yerine başka bir kullanıcıya ait görünüyordu.
- WordPress ve WooCommerce kurulumu "Could not open input file: …/wp-cli.phar" hatasıyla duruyordu (WP-CLI klasörü yalnızca root'a açıktı).
- Drupal kurulumu Drush 15'in değişen giriş dosyası yüzünden duruyordu.
- Genel bakışta ad sunucuları ayarlı olsa da "Ayarlanmadı" yazıyordu.
- PrestaShop kurulum günlüğünde zararsız PHP uyarıları görünüyordu.
- E-posta şablonlarında bazı şablonların önizlemesi açılmıyordu.
- Yeni hesap ekranında "Kafes kuruluyor" gibi anlaşılmayan ifadeler düzeltildi.

## 0.1.1 — 2026-12-25

**Yeni**
- Tek tıkla uygulama kurulumu (root ve müşteri paneli): WordPress, WooCommerce, OpenCart, PrestaShop, Joomla, Drupal, Laravel, Nextcloud, phpBB. Resmi kaynaktan, sağlama toplamı doğrulanarak indirilir; ana alan adına ya da alt klasöre kurulur, veritabanı kendiliğinden açılır. Yeni sürüm bildirilir, güncellemeden önce yedek alınır ve sorun olursa geri dönülür.
- Otomatik SSL: sertifikası olmayan alan adlarına, bu sunucuyu gösterdikleri anda Let's Encrypt sertifikası alınır (hesap / alan adı eklenince, IP değişince ve saatte bir). Elle kaldırılan sertifika yeniden alınmaz; SSL ayarlarından kapatılabilir.
- Dış SMTP ile gönderim: PTR kaydı alınamayan sunucularda e-posta Gmail / Google Workspace, Microsoft 365, Brevo, Amazon SES, Mailgun, SendGrid, Zoho ya da kendi SMTP sunucun üzerinden gönderilebilir; tüm gönderim ya da yalnızca seçili alan adları. Kaydederken bağlantı ve parola denenir, deneme iletisi gönderilebilir.
- Alan adının e-postası Google Workspace, Microsoft 365 ya da başka bir sağlayıcıda (root ve müşteri paneli): MX, SPF ve gerekiyorsa autodiscover kayıtları tek tıkla yazılır, burada kutu açılması engellenir; tek tıkla sunucunun e-postasına geri dönülür.
- E-posta sayfasında ters DNS (PTR) uyarısı: kayıt yoksa ya da yanlışsa neden reddedildiği ve sağlayıcıdan istenecek kayıt yazılır.
- Paket seçmeden hesaba özel sınırlar ("Özel"); Paketler sayfasında ayrı bölüm.
- Genel bakışta kurulmamış bileşenler (e-posta, FTP, virüs taraması, WAF, PostgreSQL) için bir kerelik hatırlatma.
- nonepanel.noneserver.com'da sık sorulan sorular ve sorun giderme sayfası.

**Düzeltmeler**
- Hesap özel IP'ye taşınınca site 2 saat boyunca eski adreste de açılır (önceden DNS önbelleği yüzünden anında kayboluyordu).
- IP atamada yalnızca hesabın kendi alan adlarının DNS kayıtları çevrilir; sunucunun kendi adı (ör. `none.` / `mail.`) artık taşınmaz.
- Müşteri paneline sitenin kendi adıyla (`ornek.com:4644`) gelince "421 Misdirected Request" ve SSL sonrası HSTS sertifika hatası giderildi: panelin adresine yönlendirilir.
- Bildirimlerdeki bağlantılar IP yerine panele girilen adrese gider.
- Kurulum: SELinux'un panel portlarını engellemesi, eksik `vendor/` ve önbellek tablosu hataları, IP ile açılınca 403 sayfası düzeltildi.
- Panel nginx'inde Livewire istekleri için daha büyük tampon (`client_body_buffer_size`).
- Yeni hesap formunda alan adı yazınca kullanıcı adı önerisi yeniden çalışıyor.
- İngilizce arayüzde boyut ve sayı biçimleri ("2. GB", "150 B") düzeltildi; denetim kayıtlarında gizli olmayan alanlar artık maskelenmiyor.

## 0.1.0 — 2026-12-22 · ilk herkese açık sürüm

- Hesap izolasyonu: ayrı Linux kullanıcısı, hesap başına PHP-FPM ve systemd kafesi, kaynak sınırları, hesap başına çıkış güvenlik duvarı, SFTP chroot
- Root ve müşteri paneli; paketler, hesap özellikleri, kullanım süresi ve otomatik askıya alma
- Alan adları, yönlendirmeler, web sunucusu kuralları, Apache (.htaccess) modu; Let's Encrypt (joker dahil) ve kendi sertifikan
- Çoklu PHP, hesap başına eklenti ve php.ini, PHP mail(); MariaDB ve PostgreSQL, phpMyAdmin
- E-posta (Postfix, Dovecot, Rspamd, Roundcube), DNS (PowerDNS, DNSSEC, ikincil DNS, Cloudflare)
- Yedekleme (yerel ve şifreli Google Drive / OneDrive), izleme, bildirimler, CWP'den taşıma
- Güvenlik: zorunlu 2FA, otomatik IP engelleme, ülke engelleme, WAF, zararlı yazılım taraması
- Python uygulamaları, Git ile yayınlama, dosya yöneticisi, terminal, cron, FTP
- REST API, MCP ve yapay zekâ asistanı; imzalı güncelleme ve otomatik geri alma
- Türkçe ve İngilizce arayüz

English: [CHANGELOG.en.md](CHANGELOG.en.md)
