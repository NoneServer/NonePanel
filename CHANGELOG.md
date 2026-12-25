# Değişiklikler

Sürümler [anlamsal sürümleme](https://semver.org/lang/tr/) ile numaralanır. Panel, yeni sürümü ve bu notları
Güncellemeler sayfasında gösterir.

## 0.1.1 — hazırlanıyor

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
