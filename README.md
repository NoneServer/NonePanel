# NonePanel

*English: NonePanel is a security- and isolation-focused hosting control panel for AlmaLinux 10. Install guide: [docs/INSTALL.md](docs/INSTALL.md).*

**Güvenli, izolasyon odaklı hosting kontrol paneli.** AlmaLinux 10 üzerinde çalışır; CWP / cPanel tarzı
bir yönetim paneli, ama her hesabın birbirinden ayrıldığı ve sunucuya yalnızca beyaz listedeki işlemlerin
yapılabildiği bir mimariyle.

> Durum: **geliştirme sürümü (0.x)**. Üretimde kullanmadan önce bir test sunucusunda dene.

## Kurulum

Temiz bir **AlmaLinux 10 minimal** sunucuda root olarak:

```bash
cd /usr/local/src
curl -fsSLO https://nonepanel.noneserver.com/install.sh
sh install.sh
```

noneserver.com'a ulaşılamazsa aynı betik GitHub'dan: `curl -fsSLo install.sh https://github.com/NoneServer/NonePanel/releases/latest/download/nonepanel-install.sh && sh install.sh`

Gereksinimler, portlar, ilk ayarlar ve sorun giderme: [docs/KURULUM.md](docs/KURULUM.md) · English: [docs/INSTALL.md](docs/INSTALL.md) · Tanıtım ve kullanım kılavuzu: <https://nonepanel.noneserver.com>

Kısaca: AlmaLinux 10 (x86_64), en az 2 GB RAM, **ayrı XFS `/home` bölümü** (disk kotası için),
FQDN sunucu adı, sabit IP. Kurulum betiği sürümün imzasını doğrular; imza tutmazsa hiçbir şey kurmaz.

## Neler var

- **Hesap izolasyonu:** her hesap ayrı Linux kullanıcısı, ayrı PHP-FPM havuzu (systemd kafesi), SFTP chroot, kaynak sınırları, hesap başına çıkış güvenlik duvarı
- **İki panel:** root (yönetici, 4643) ve müşteri paneli (4644); paketler ve hesap başına özellikler
- **Alan adları ve DNS:** ek / alt alan adları, yönlendirmeler, web sunucusu kuralları, Let's Encrypt SSL (wildcard dahil), PowerDNS, DNSSEC, ikincil DNS, ters DNS, Cloudflare
- **E-posta:** Postfix, Dovecot, Rspamd (spam, DKIM), Roundcube webmail; kutular, yönlendirmeler, kotalar, saatlik gönderim sınırı, panelden tek tıkla webmail
- **PHP, MySQL / MariaDB, PostgreSQL:** birden çok PHP sürümü, phpMyAdmin (tek tıkla, geçici kullanıcı), uzaktan erişim; Python uygulamaları, Git ile yayınlama, Apache uyumluluk modu
- **Dosya yöneticisi, web terminali, zamanlanmış görevler, FTP** (hepsi hesabın kafesinde)
- **Yedekleme:** günlük yerel yedek, şifreli Google Drive / OneDrive yedeği, dosya ya da veritabanı düzeyinde geri yükleme
- **Güvenlik:** güvenlik duvarı (kara/beyaz liste, ülke engelleme), otomatik IP engelleme (SSH, panel, e-posta, webmail, FTP), web uygulama güvenlik duvarı (ModSecurity + OWASP CRS), zararlı yazılım taraması, 2FA zorunlu yönetici girişi, denetim kayıtları
- **Sunucu:** izleme, bildirimler, servisler, güncellemeler, CWP'den taşıma, tutarlılık denetimi ve karantina, API ve MCP, yapay zekâ asistanı
- **İmzalı güncellemeler:** panelden tek tıkla güncelleme, sorun çıkarsa kendiliğinden geri dönüş
- Türkçe ve İngilizce arayüz

## Mimari

| Bileşen | Dizin | Teknoloji | Görev |
|---|---|---|---|
| **NonePanel** | `panel/` | Laravel + Livewire | Web arayüzü (yetkisiz kullanıcıyla çalışır) |
| **NoneCore** | `core/` | Go | Sunucuda root olarak çalışan ajan; yalnızca beyaz listedeki işlemleri yapar, her işlemi denetim kaydına yazar |
| Kurulum | `installer/` | Bash | Ön denetim, kurulum, doğrulama |
| Paketleme | `packaging/` | systemd, SELinux, RPM | |

Ayrıntı: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) · NoneCore işlemleri: [docs/NONECORE-OPS.md](docs/NONECORE-OPS.md)

## Geliştirme

```bash
core/build.sh                  # NoneCore (statik Go ikilisi)
installer/build-bundle.sh      # kurulum paketi → dist/
```

## Güvenlik

Bir güvenlik açığı bulursan lütfen herkese açık issue açma; [SECURITY.md](SECURITY.md)'deki adrese bildir.

## Lisans

[GNU AGPL-3.0](LICENSE) © NoneServer
