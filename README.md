<div align="center">

<img src="site/assets/img/logo.svg" width="72" height="72" alt="NonePanel">

# NonePanel

**Güvenli, izolasyon odaklı hosting kontrol paneli — AlmaLinux 10 için**

[![Lisans: AGPL-3.0](https://img.shields.io/badge/lisans-AGPL--3.0-E5262E)](LICENSE)
[![AlmaLinux 10](https://img.shields.io/badge/AlmaLinux-10-0F4266)](https://almalinux.org)
[![Son sürüm](https://img.shields.io/github/v/release/NoneServer/NonePanel?label=s%C3%BCr%C3%BCm&color=2BB673)](https://github.com/NoneServer/NonePanel/releases/latest)
[![Kılavuz](https://img.shields.io/badge/k%C4%B1lavuz-nonepanel.noneserver.com-17151F)](https://nonepanel.noneserver.com/kilavuz/)

**Türkçe** · [English](README.en.md) · [Tanıtım](https://nonepanel.noneserver.com) · [Kurulum](docs/KURULUM.md) · [Kullanım kılavuzu](https://nonepanel.noneserver.com/kilavuz/)

<img src="site/assets/img/shots/root-dashboard-tr.webp" alt="NonePanel root paneli" width="900">

</div>

---

Paylaşımlı hostingte asıl risk komşudur: bir sitedeki açık, aynı sunucudaki herkesi etkiler. NonePanel bunun üzerine
kurgulandı. **Her hesap kendi kafesinde çalışır**; bir site ele geçirilse bile komşusuna, sunucuya ya da panele ulaşamaz.
Paneli çalıştıran web uygulaması bile root değildir: sunucuda root yetkisi yalnızca **NoneCore** ajanındadır ve o da
yalnızca beyaz listedeki işlemleri yapar, her birini denetim kaydına yazar.

## Kurulum

Temiz bir **AlmaLinux 10 minimal** (x86_64) sunucuda root olarak:

```bash
cd /usr/local/src
curl -fsSLO https://nonepanel.noneserver.com/install.sh
sh install.sh
```

<details>
<summary>noneserver.com'a ulaşılamıyorsa: aynı betik GitHub'dan</summary>

```bash
cd /usr/local/src
curl -fsSLo install.sh https://github.com/NoneServer/NonePanel/releases/latest/download/nonepanel-install.sh
sh install.sh
```
</details>

| Gereksinim | |
|---|---|
| İşletim sistemi | AlmaLinux 10 minimal, x86_64, temiz kurulum (üzerinde başka panel olmamalı) |
| Bellek | en az 2 GB, önerilen 4 GB (e-posta ve virüs taraması açılacaksa 4 GB+) |
| Disk | `/` için en az 10 GB boş; **ayrı XFS `/home` bölümü** (hesap disk kotası için) |
| Ağ | sabit IP, tam sunucu adı (ör. `node1.ornek.com`), internete çıkış |

Betik önce sunucuyu denetler; engelleyici bir eksik varsa ne yapılacağını yazıp **hiçbir şeyi değiştirmeden** durur.
Sürüm paketinin **Ed25519 imzası** tutmazsa kurulum başlamaz. Ayrıntılar, portlar, ilk ayarlar ve sorun giderme:
[docs/KURULUM.md](docs/KURULUM.md).

Kurulumdan sonra: root (yönetici) paneli `https://<sunucu>:4643`, müşteri paneli `https://<sunucu>:4644`.

## Neler var

**Güvenlik ve izolasyon**
- Her hesap ayrı Linux kullanıcısı, kendi PHP-FPM havuzu ve systemd kafesi (salt okunur sistem, `NoNewPrivileges`, CPU / RAM / işlem / G/Ç sınırları), SFTP chroot
- Hesap başına çıkış güvenlik duvarı (nftables): siteler doğrudan e-posta gönderemez, panel ajanına bağlanamaz; askıdaki hesabın tüm çıkışı kapanır
- Zorunlu iki adımlı yönetici girişi, otomatik IP engelleme (SSH, panel, e-posta, webmail, FTP), ülke engelleme, kara / beyaz liste
- Web uygulama güvenlik duvarı (ModSecurity + OWASP CRS), ClamAV ile zararlı yazılım taraması ve karantina, katı içerik güvenlik politikası (CSP), SELinux enforcing
- Tutarlılık denetimi, denetim kayıtları, panel oturumları ve parola politikası

**Barındırma**
- İki panel: root (yönetici) ve müşteri; paketler ya da hesaba özel sınırlar, hesap başına özellikler, izinli PHP sürümleri, kullanım süresi ve otomatik askıya alma
- Alan adları, ek ve alt alan adları, yönlendirmeler, erişim koruması, web sunucusu kuralları, isteğe bağlı Apache (.htaccess) modu
- Let's Encrypt (joker dahil) ve otomatik SSL: alan adı sunucuyu gösterdiği anda sertifika kendiliğinden alınır; kendi sertifikanı yükleme (CSR panelde üretilir), otomatik yenileme
- Tek tıkla uygulama kurulumu: WordPress, WooCommerce, OpenCart, PrestaShop, Joomla, Drupal, Laravel, Nextcloud, phpBB — resmi kaynaktan, sağlama toplamı doğrulanarak; yeni sürüm bildirimi ve yedek alarak güncelleme
- IP yönetimi: paylaşımlı ve özel IP'ler; IP değişiminde DNS kayıtları çevrilir, site 2 saat eski adreste de açık kalır
- Birden çok PHP sürümü, hesap başına eklenti ve `php.ini` ayarları, PHP `mail()` (gönderim sınırlı ve hesaba bağlı)
- MariaDB ve PostgreSQL: veritabanları, ayrıntılı kullanıcı yetkileri, tek tıkla phpMyAdmin (geçici kullanıcıyla), uzaktan erişim
- E-posta: Postfix, Dovecot, Rspamd (spam, DKIM), Roundcube; alan adı başına `mail.alanadi.com`, yönlendirme, kota, gönderim sınırı, ters DNS (PTR) denetimi; isteğe bağlı dış SMTP ile gönderim (Gmail / Google Workspace, Microsoft 365, Brevo, Amazon SES, Mailgun, SendGrid, Zoho); kutuları Google Workspace ya da Microsoft 365'te olan alan adları için tek tıkla DNS
- DNS: PowerDNS, kayıt şablonları, DNSSEC, ikincil DNS, ters DNS, Cloudflare
- Python uygulamaları, Git ile yayınlama, dosya yöneticisi, web terminali, zamanlanmış görevler, şifreli FTP — hepsi hesabın kafesinde

**Yönetim**
- Günlük yerel yedek, şifreli Google Drive / OneDrive yedeği; dosya ya da veritabanı düzeyinde geri yükleme (müşteri kendi yedeğini de geri yükleyebilir)
- İzleme (CPU, bellek, disk, ağ, site erişilebilirliği) ve e-posta bildirimleri
- Eski CWP sunucusundan SSH ile ya da yedek arşivinden taşıma (root parolası panele girilmez)
- REST API ve MCP sunucusu (Claude Desktop, Cursor gibi istemcilerden yönetim), anahtar başına yetki
- Yapay zekâ asistanı: kendi anahtarınla Claude, OpenAI ya da Gemini; değişiklikten önce onay kartı gösterir
- İmzalı güncellemeler: panelden tek tıkla, sorun çıkarsa veritabanıyla birlikte kendiliğinden geri dönüş
- Türkçe ve İngilizce arayüz, açık / koyu tema, kendi marka adın, logon ve rengin

## Ekranlar

| Hesaplar | Müşteri paneli |
|---|---|
| <img src="site/assets/img/shots/root-accounts-tr.webp" alt="Hesaplar"> | <img src="site/assets/img/shots/cust-dashboard-tr.webp" alt="Müşteri paneli"> |
| **Web güvenlik duvarı** | **Açık tema** |
| <img src="site/assets/img/shots/root-waf-tr.webp" alt="Web güvenlik duvarı"> | <img src="site/assets/img/shots/root-dashboard-light-tr.webp" alt="Açık tema"> |

Daha fazlası: [nonepanel.noneserver.com](https://nonepanel.noneserver.com)

## Mimari

```
 tarayıcı ──HTTPS──▶ nginx ──▶ NonePanel (Laravel + Livewire, yetkisiz kullanıcı)
                                   │  mTLS (TLS 1.3), yalnızca tanımlı işlemler
                                   ▼
                              NoneCore (Go, root) ──▶ hesaplar, nginx, PHP-FPM, MariaDB, DNS, e-posta, güvenlik duvarı …
                                   └──▶ denetim kaydı (her işlem: kim, ne, ne zaman, sonuç)
```

| Bileşen | Dizin | Teknoloji | Görev |
|---|---|---|---|
| **NonePanel** | [`panel/`](panel) | Laravel, Livewire, Alpine, Tailwind | Root ve müşteri paneli (yetkisiz kullanıcıyla çalışır) |
| **NoneCore** | [`core/`](core) | Go (statik ikili) | Sunucudaki tek root bileşen; parametreleri denetler, beyaz listedeki işlemleri yapar |
| Kurulum | [`installer/`](installer) | Bash | Ön denetim, kurulum, doğrulama, sürüm paketi |
| Paketleme | [`packaging/`](packaging) | systemd, SELinux | Birimler, politika, yayın anahtarları |
| Site | [`site/`](site) | statik (GitHub Pages) | Tanıtım ve kılavuz, panelin içindeki kılavuzdan üretilir |

Ayrıntı: [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) · NoneCore işlemleri: [docs/NONECORE-OPS.md](docs/NONECORE-OPS.md) ·
API: [docs/api/openapi.yaml](docs/api/openapi.yaml)

## Güncelleme

Yeni sürüm çıktığında panel **Güncellemeler** sayfasında bildirir (6 saatte bir denetler); root tek tıkla kurar.
Sürümler Ed25519 ile imzalanır ve sunucu imzayı, paketin SHA-256 özetini doğrular. Güncellemeden sonra panel ya da
servisler sağlıklı açılmazsa önceki sürüme ve panel veritabanının güncelleme anına kendiliğinden dönülür.
Müşteri sitelerine, veritabanlarına ve e-postalarına dokunulmaz.

## Geliştirme

```bash
core/build.sh                  # NoneCore (statik Go ikilisi)
installer/build-bundle.sh      # kurulum paketi → dist/
python3 tools/site_build.py    # tanıtım ve kılavuz sitesi → site/
```

Çeviriler: [docs/I18N.md](docs/I18N.md). Katkı yapmadan önce lütfen bir issue açıp neyi değiştirmek istediğini anlat.

## Güvenlik

Bir güvenlik açığı bulursan lütfen **herkese açık issue açma**; bu deponun **Security → Report a vulnerability**
bağlantısını kullan ya da [SECURITY.md](SECURITY.md)'deki adrese yaz.

## Lisans

[GNU AGPL-3.0](LICENSE) © NoneServer

- NonePanel'i ücretsiz kurabilir, kullanabilir ve kodunu değiştirebilirsin.
- Olduğu gibi kullanıyorsan hiçbir yükümlülüğün yok.
- Kodu değiştirip bu sürümü başkalarına hizmet olarak sunarsan (örneğin müşterilerine açtığın bir panel olarak),
  yaptığın değişikliklerin kaynak kodunu da aynı lisansla paylaşman gerekir.
