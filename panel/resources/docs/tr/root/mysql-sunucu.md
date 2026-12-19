---
title: MySQL sunucusu (süreçler, uzaktan erişim, ayarlar, phpMyAdmin)
section: Veritabanları
order: 61
routes: mysql.processes, mysql.remote, mysql.settings, mysql.phpmyadmin
summary: Çalışan sorgular, dışarıdan bağlanma izni, performans profilleri ve phpMyAdmin.
---
## Süreç listesi

MariaDB'ye bağlı istemciler ve çalışan sorgular. Uzun süren bir sorgu siteyi yavaşlatıyorsa buradan durdurabilirsin.

- Üstte: **Toplam bağlantı**, **Çalışan**, **Boşta**, **10 sn'den uzun sorgu**.
- **Canlı izle** listeyi 3 saniyede bir yeniler.
- **Kullanıcı, veritabanı ya da sorgu** ile ara. **Boştakileri göster**, **Sistem bağlantılarını göster** seçenekleri.
- **Sorguyu durdur:** çalışan sorgu durur, bağlantı açık kalır; yarım kalan yazma işlemleri geri alınır.
- **Bağlantıyı kapat:** bağlantı kapanır; site o anki isteği tamamlayamayabilir.

## Uzaktan erişim

Bir veritabanı kullanıcısının başka bir bilgisayardan (masaüstü SQL aracı, başka bir sunucu) bağlanmasına izin verir. İzin yalnızca yazdığın IP ya da ağ için açılır; güvenlik duvarı diğer herkesi engeller. Siteler veritabanına sunucunun içinden bağlandığı için çoğu zaman gerekmez.

Müşteriler de kendi panellerindeki **Veritabanları → Uzaktan erişim** bölümünden belirli IP'lere (en geniş /16) izin verebilir; sayı paket özelliği **Uzaktan veritabanı erişimi (IP)** ile sınırlıdır (0 kapalı). Müşterilerin eklediği izinler de bu listede görünür. **Her yerden** iznini yalnızca sen verebilirsin.

Üstteki durum:

- **MariaDB yalnızca sunucunun içinden erişilebilir:** izin yok. İlk izni eklediğinde MariaDB dışarıdan bağlantı kabul etmeye başlar (kısa bir yeniden başlatma olur).
- **MariaDB dışarıdan bağlantı kabul ediyor (3306):** yalnızca listelenen adreslere izin var. Son izni kaldırınca MariaDB yeniden yalnızca içeriden erişilebilir olur.

**İzin ekle**:

1. **Hesap** ve **Veritabanı kullanıcısı** seç.
2. **Nereden bağlanabilsin?**
   - **Belirli IP ya da ağ:** tek IPv4 adresi ya da ağ (en geniş /8). Bağlanacağın bilgisayarın dış IP'sini yaz; ev bağlantılarında bu adres zamanla değişebilir. Hesap başına IP sayısı paketten belirlenir.
   - **Her yerden:** 3306 portu tüm internete açılır; botlar birkaç dakika içinde parolayı denemeye başlar. Yalnızca gerçekten gerekiyorsa, tercihen ayrı ve az yetkili bir kullanıcıyla. Riski onaylaman gerekir. IP başına dakikada en fazla 120 yeni bağlantı kabul edilir.
3. **Kullanıcıya yeni, güçlü bir parola ver** (önerilir; eski parolayı kullanan siteler güncellenmeli).
4. **Süre:** dolunca izin kendiliğinden kalkar ve açık bağlantılar kapanır.
5. **Not** (ör. "ofis bilgisayarı"), doğrulama kodu, **İzin ver**.

Kullanıcı bu adresten aynı parola ve yetkilerle bağlanır. Listede "sunucuda yok" uyarısı varsa izni kaldırıp yeniden ekle. Hesap paketinde uzaktan erişim kapalıysa [Özellikler](ozellikler)'den aç.

## Ayarlar ve performans profilleri

MariaDB'nin bellek ve bağlantı ayarları. Profiller sunucunun RAM'ine göre hesaplanır:

| Profil | Ne zaman |
|---|---|
| Hafif | Az sayıda küçük site; RAM'in büyük kısmı PHP'ye kalır. |
| Dengeli | Çoğu sunucu için: WordPress ve orta boy e-ticaret siteleri. |
| Yoğun veritabanı | Büyük veritabanları, çok sorgu; diske yazma saniyede bir. |
| Özel | Değerleri kendin belirle. Boş bırakılan ayar MariaDB varsayılanını kullanır. |

Göstergeler: çalışma süresi, bağlantı (şu an / en çok), **Tampon isabet oranı** (%99'un altındaysa tampon havuzunu büyütmek faydalı olabilir), **Diske düşen geçici tablo** (yüksekse geçici tablo sınırlarını artır), yavaş sorgu sayısı. Her ayarın yanında şu an çalışan değer yazar.

**Kaydet ve yeniden başlat**: veritabanı birkaç saniye kapalı kalır; siteler bu sırada hata verebilir. Yeni ayarlarla başlamazsa eski ayarlara dönülür.

## phpMyAdmin

Veritabanlarını tarayıcıda yönetmek için.

- **Hesap satırında Aç:** o hesap için 2 saatlik geçici bir veritabanı kullanıcısı oluşturur ve phpMyAdmin'e parolasız girer; yalnızca o hesabın veritabanlarını görür.
- **Kullanıcı adı ve parolayla gir:** bir veritabanı kullanıcısının kendi bilgileriyle.
- **Yönetici olarak aç (Tüm veritabanları):** sunucudaki bütün veritabanları ve kullanıcılar. 1 saatlik geçici kullanıcı; iki adımlı doğrulama kodu ister. Onay 2 dakika ve tek giriş için geçerlidir. Bu oturum bütün müşterilerin veritabanlarını değiştirebilir; dikkatli kullan.

phpMyAdmin yalnızca panel adresinden ve panele giriş yapmışken açılır; sitelerin adreslerinde yayınlanmaz. MariaDB root parolası hiçbir zaman kullanılmaz. Açık oturum sayısı sayfada görünür.
