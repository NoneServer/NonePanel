# NonePanel — Mimari

## Hedef
Kendi altyapını ve sattığın hostingleri yöneten, **güvenli bir liman** gibi çalışan panel.
Bir hesap ele geçirilse bile diğer hesaplar ve sunucunun geri kalanı etkilenmemeli.

**Kapsam dışı (şimdilik):** faturalama, reseller hiyerarşisi, Windows hosting, birden fazla dağıtım.

## Bileşenler

```
[NonePanel UI + API — Laravel/Livewire]   ← Admin, Müşteri, AI asistanı, dış sistemler
            │  mTLS (REST/JSON)
            ▼
[NoneCore — Go, root]  × her sunucuda bir adet
            │  yalnızca beyaz listedeki işlemler, argüman dizisiyle exec
            ▼
nginx · PHP-FPM (çoklu) · Python app · MariaDB · PowerDNS · Postfix/Dovecot/Rspamd · nftables · systemd
```

### Temel kurallar
1. **API-first:** Panel arayüzü, AI ve dış entegrasyonlar aynı API'yi kullanır. Yetki kontrolü tek yerde.
2. **Panel root değildir.** Root işlemleri sadece NoneCore yapar; panel ele geçirilse bile shell'e inemez.
3. **NoneCore serbest komut çalıştırmaz.** Her işlem tipli bir fonksiyondur (`CreateVhost(domain, user, php)`), girdiler doğrulanır, `execve` argüman dizisiyle çağrılır — shell string birleştirme yok.
4. **Test et → uygula → başarısızsa geri al.** `nginx -t`, `named-checkconf`/`pdnsutil check-zone`, `postfix check`.
5. **Her işlem audit log'a yazılır** (kim, ne zaman, hangi kanal: UI / API / AI).
6. **Dağıtım paketlerini kullan, derleme.** Güvenlik yamaları `dnf` ile gelir.

## Hesap izolasyonu — "Hesap = Kafes" (6 katman)

| # | Katman | Uygulama |
|---|---|---|
| 1 | Dosya | Hesap başına Linux kullanıcısı, home `0710`, nginx yalnızca grup üzerinden okur |
| 2 | Süreç | Hesap başına PHP-FPM pool / Python servisi; systemd sandbox: `PrivateTmp`, `ProtectSystem=strict`, `ProtectHome=tmpfs`+bind, `NoNewPrivileges` |
| 3 | Kaynak | Hesap başına cgroups v2 slice: CPU, RAM, IO, işlem sayısı limiti |
| 4 | Ağ | nftables `meta skuid` ile kullanıcı bazlı dışa çıkış kuralları; doğrudan 25 portu kapalı, mail yalnızca yerel Postfix + saatlik limit; MSSQL vb. için izin listesi |
| 5 | Erişim | Varsayılan: chroot SFTP, shell yok. Özellik bayrağıyla **kafesli shell / web terminal** açılabilir (hesabın uid'i, kendi slice'ı ve sandbox'ı içinde). DB kullanıcısı yalnızca kendi veritabanları |
| 6 | Tespit/Kurtarma | ClamAV + maldet, sıkı `disable_functions`, hesap bazlı immutable yedek, tek tıkla dondurma |

Faz 1 sonunda **saldırı testi**: A hesabına webshell → B'yi okuma, dışarı spam, kaynak tüketme denemeleri. Geçmeden Faz 2'ye geçilmez.

## Modüller

### IP yönetimi
- IP havuzu: tip (paylaşımlı / dedicated / mail-only), sunucu, atanan hesap, rDNS durumu.
- NoneCore IP'yi `nmcli` ile ekler; nginx vhost ilgili IP'de dinler (SSL için SNI yeterli).
- Domain bazlı mail çıkış IP'si (Postfix `sender_dependent_default_transport_maps`).
- IPv6 baştan desteklenir. PTR kontrolü + uyarı.

### Uygulama çalışma ortamları
- **PHP:** Remi deposundan çoklu sürüm, hesap başına seçim, sürüm başına ayrı FPM servisi.
- **Python:** uygulama başına venv (`uv`), gunicorn/uvicorn hesabın slice'ında systemd servisi, nginx reverse proxy.
- **SQL Server istemcisi:** Microsoft ODBC Driver 18 + `pdo_sqlsrv`/`sqlsrv` (her PHP sürümü) + `pyodbc`. Sunucuda MSSQL barındırma kapsam dışı. (v2 uyumluluğu Faz 0'da test edilecek.)

### API
- Kapsamlı (scoped) token'lar, IP allowlist, rate limit, webhook'lar.
- Uzun işlemler kuyrukta (Redis + Horizon): `202 Accepted` + iş ID.
- OpenAPI dokümantasyonu otomatik.

### Yapay zeka asistanı
- Sağlayıcı soyutlama: Claude, Gemini, OpenAI uyumlu, Ollama.
- **Müşteri kendi API anahtarını bağlar** (şifreli saklanır, kimse düz metin göremez); admin kendi anahtarını kullanır. Panele maliyet yok.
- AI yalnızca API "tool"larını çağırır; yetkisi, kullanan kişinin yetkisi kadardır.
- Tehlikeli işlemler (silme, DNS, IP) **stilli onay modal'ı** ile onaylanır; audit log'da "AI önerdi, X onayladı".
- Gizli bilgiler (parola, anahtar) sağlayıcıya gönderilmeden maskelenir.
- Ücretsiz katman seçilirse arayüzde uyarı: veriler sağlayıcı tarafından eğitimde kullanılabilir.
- Bizim API'ye yapılan AI çağrıları rate limit'e tabidir.
- Panel API'si ayrıca bir **MCP sunucusu** olarak açılır.

## Özellik bayrakları (paket + hesap bazlı)
Paket varsayılan özellik setini tanımlar; her hesapta tek tek açılıp kapatılabilir (override). Kapalı bir özellik
hem arayüzden gizlenir hem **API ve NoneCore seviyesinde reddedilir** (yalnızca arayüzde gizlemek güvenlik değildir).

| Özellik | Varsayılan | Not |
|---|---|---|
| Dosya yöneticisi | açık | |
| Web terminal (kafesli shell) | kapalı | |
| SSH/SFTP erişimi | SFTP açık, shell kapalı | |
| Python uygulamaları | kapalı | |
| Cron görevleri | açık | |
| MSSQL / dış veritabanı çıkışı | kapalı | izin listesiyle |
| AI asistanı (BYOK) | kapalı | |
| Ek PHP sürümleri | açık | |
| Yedekten kendi kendine geri yükleme | açık | Faz 5 |

## Web terminal ve dosya yöneticisi
**Ortak kurallar:** sshd internete açılmaz; terminal NoneCore üzerinden PTY + WebSocket (mTLS) ile çalışır. Her oturum audit log'a yazılır.

| | Root (admin) | Kullanıcı |
|---|---|---|
| Kimlik | Oturum + **adım adım doğrulama** (parola + 2FA yeniden), isteğe bağlı IP allowlist | Oturum + özellik açık olmalı |
| Çalıştığı kimlik | root | Hesabın kendi uid'i, kendi cgroup slice'ı ve sandbox'ı (diğer home'ları göremez) |
| Süre | 15 dk boşta kalınca kapanır, en fazla 2 saat | Paket ayarı |
| Kayıt | **Tüm oturum kaydedilir** (tekrar izlenebilir) | Komut özeti audit'e |
| Dosya yöneticisi | Tüm sistem; sistem dizinlerinde uyarı + onay modal'ı | Yalnızca kendi home'u; yollar `openat2(RESOLVE_BENEATH)` ile kilitli, symlink kaçışı yok |
| Yükleme | Boyut sınırı | Boyut + kota sınırı, yüklenen dosya malware taramasından geçer |

## Arayüz
- Livewire + Alpine + Tailwind, **kendi tasarım sistemi** (standart admin şablonu yok).
- Native `alert`/`confirm` kullanılmaz; tüm onaylar stilli modal.
- **Mobil öncelikli:** mobilde alt sekme menüsü, tablolar karta dönüşür, modal'lar alttan açılır, dokunma alanı ≥ 44 px, PWA.
- Fontlar ve ikonlar panelle birlikte gelir (dış CDN yok); Türkçe karakter testi zorunlu.
- Açık + koyu mod; "hareketi azalt" ayarına uyulur; sayfa geçişleri `wire:navigate` + View Transitions.
- Kimlik özellikleri: Ctrl+K komut paleti (Faz 4'te AI girişi), canlı sunucu nabzı widget'ı, animasyonlu iş zaman çizelgesi.

## Dağıtım (CWP / Plesk tarzı kurulum)
- `curl -fsSL https://get.noneserver.com | bash` → repo + GPG anahtarı ekler → `dnf install nonepanel`.
- **Preflight** kurulumdan önce: OS, CPU seviyesi (v2/v3), RAM, disk, FQDN, SELinux, `/home` kotası, temiz sunucu.
- Modlar: **Standalone** (panel + NoneCore aynı sunucuda) ve **Node** (yalnızca NoneCore, token ile merkezi panele bağlanır).
- İlk açılış sihirbazı: admin + 2FA, IP tespiti, nameserver'lar, PHP sürümü, SMTP.
- `nonepanel repair` / `nonepanel uninstall` (müşteri verisine dokunmaz).
- Kanallar: `stable`, `beta`. Paketler GPG imzalı. Sabit kodlanmış IP/domain/yol yok.

### Dizin standardı
| Yol | İçerik |
|---|---|
| `/opt/nonepanel/` | Panel kodu (paket yönetir) |
| `/usr/bin/nonecore` | Agent binary |
| `/etc/nonepanel/` | Ayarlar, sertifikalar |
| `/var/lib/nonepanel/` | Veri, şablonlar, durum |
| `/var/log/nonepanel/` | Loglar, audit log |

### Alan adları (ileride)
Ana site `noneserver.com` bozulmaz; alt alan adları kullanılır:
`panel.noneserver.com`, `repo.noneserver.com`, `get.noneserver.com`.

## Unutulmayacaklar
1. Disk kotası (`/home` XFS `uquota,pquota`) — kurulumda ayarlanır.
2. 5651 sayılı kanun / KVKK log yükümlülükleri — hukuki teyit alınacak, log altyapısı buna uygun.
3. Panelin felaket kurtarma planı (panel düşse de NoneCore'lar çalışır).
4. İzleme/alarm: disk, RAM, SSL bitişi, IP kara liste, servis çökmesi (SMTP + Telegram).
5. Gizli bilgi yönetimi: şifreli saklama, ayrı master key.
6. CWP'den taşıma aracı.
7. chrony, log rotasyonu.
8. Geri alınabilir güncellemeler, panel ↔ NoneCore sürüm uyumu.
