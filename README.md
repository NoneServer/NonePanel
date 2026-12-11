# NonePanel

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

Gereksinimler ve adım adım anlatım: [docs/KURULUM.md](docs/KURULUM.md) · Tanıtım: <https://noneserver.com/nonepanel>

Kısaca: AlmaLinux 10 (x86_64), en az 2 GB RAM, **ayrı XFS `/home` bölümü** (disk kotası için),
FQDN sunucu adı, sabit IP; 22, 80, 443 ve 4643 portları açık.

## Neler var

- **Hesap izolasyonu:** her hesap ayrı Linux kullanıcısı, ayrı PHP-FPM havuzu (systemd kafesi), SFTP chroot, kaynak sınırları, hesap başına çıkış güvenlik duvarı
- **Alan adları:** ek / alt alan adları, yönlendirmeler, web sunucusu kuralları, Let's Encrypt SSL
- **PHP:** birden çok sürüm, eklentiler, php.ini
- **MySQL / MariaDB:** veritabanı ve kullanıcılar, yetkiler, uzaktan erişim (IP sınırlı), süreç listesi, performans profilleri, phpMyAdmin (tek tıkla, hesaba özel geçici kullanıcı)
- **Güvenlik:** güvenlik duvarı (port, kara/beyaz liste), SSH ayarları (onaylı deneme ile port/root/parola), SSH anahtarları, kaba kuvvet koruması, 2FA zorunlu yönetici girişi, denetim kayıtları
- **Sunucu:** servisler, güncellemeler, saat, sunucu adı, zamanlanmış görevler, günlükler, tutarlılık denetimi ve karantina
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
