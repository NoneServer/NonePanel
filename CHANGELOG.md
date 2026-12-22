# Değişiklikler

Sürümler [anlamsal sürümleme](https://semver.org/lang/tr/) ile numaralanır. Panel, yeni sürümü ve bu notları
Güncellemeler sayfasında gösterir.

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
