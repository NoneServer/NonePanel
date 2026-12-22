# NonePanel kurulumu

Bu belge NonePanel'i boş bir sunucuya kurmayı, ilk ayarları ve sorun gidermeyi anlatır.
English: [INSTALL.md](INSTALL.md)

> NonePanel şu an **0.x (geliştirme) sürümünde**. Müşteri barındırmadan önce bir deneme sunucusunda kur ve dene.

## 1. Gereksinimler

| | Gerekli | Not |
|---|---|---|
| İşletim sistemi | **AlmaLinux 10** (minimal), x86_64 | Temiz kurulum. Üzerinde başka panel (CWP, cPanel, Plesk, DirectAdmin, CyberPanel…) olmamalı |
| CPU | 2 çekirdek | Daha azı uyarı verir |
| RAM | **en az 2 GB** | 4 GB önerilir; e-posta ve virüs taraması açılacaksa 4 GB+ |
| Disk | `/` için en az 10 GB boş | Hesapların dosyaları `/home`'da durur |
| **/home** | **Ayrı bölüm, XFS** | Hesap disk kotası için şart. İşletim sistemini kurarken bölümlendirmede `/home`'u ayrı oluştur. Sağlayıcının hazır imajında yoksa özel bölümlendirme seç ya da destekten iste |
| Sunucu adı | Tam ad (FQDN), ör. `node1.ornek.com` | `hostnamectl set-hostname node1.ornek.com` |
| IP | Sabit | Ek IP'ler sonradan panelden eklenir; IPv6 desteklenir |
| SELinux | Enforcing | AlmaLinux'ta varsayılan; kapatma |
| Bağlantı | İnternete çıkış | Kurulum ve güncellemeler paketleri indirir |

Kurulum betiği bunların hepsini kurmadan önce denetler (**ön kontrol**). Engelleyici bir eksik varsa ne yapılacağını yazıp durur; hiçbir şeyi değiştirmez. Yalnızca denetlemek için kurulumdan önce de çalıştırabilirsin (bkz. 3. adım).

### Portlar

Sağlayıcının kendi güvenlik duvarı ya da güvenlik grubu varsa bu portları orada da aç. Sunucunun kendi güvenlik duvarını kurulum ve panel ayarlar.

| Port | Ne için | Ne zaman |
|---|---|---|
| 22/tcp | SSH (port panelden değiştirilebilir) | her zaman |
| 80, 443/tcp | Siteler, Let's Encrypt | her zaman |
| 4643/tcp | Root (yönetici) paneli | her zaman |
| 4644/tcp | Müşteri paneli | her zaman |
| 53/tcp+udp | DNS (alan adlarını bu sunucuda tutacaksan) | her zaman |
| 25, 465, 587/tcp | E-posta alma ve gönderme | E-posta bileşeni kurulunca |
| 993, 995 (143, 110)/tcp | IMAP, POP3 | E-posta bileşeni kurulunca |
| 21, 30000–30100/tcp | FTP (yalnızca şifreli) | FTP bileşeni kurulunca |

> Birçok bulut sağlayıcı dışarı giden **25** numaralı portu kapalı tutar. Sunucudan e-posta gönderecekseniz sağlayıcıdan açılmasını isteyin.

## 2. Kurmadan önce DNS

- **Sunucu adı** (ör. `node1.ornek.com`) için DNS'te sunucunun IP'sini gösteren bir **A kaydı** oluştur. Panel sertifikası (Let's Encrypt) ve e-posta bunu kullanır.
- E-posta gönderecekseniz sağlayıcının panelinden IP'nin **ters DNS (PTR)** kaydını sunucu adına ayarlat.
- Alan adlarının DNS'ini bu sunucuda tutacaksan `ns1.ornek.com` ve `ns2.ornek.com` adlarını alan adı firmasında **glue (alt sunucu) kaydı** olarak sunucunun IP'leriyle tanımla. Kurulumdan sonra panelde de aynı adları gir (DNS → Nameserver ayarları).

Bunlar kurulumu engellemez; sonradan da yapılabilir.

## 3. Kurulum

Sunucuya **root** olarak bağlan (SSH) ve şunu çalıştır:

```bash
cd /usr/local/src
curl -fsSLO https://nonepanel.noneserver.com/install.sh
sh install.sh
```

**noneserver.com'a ulaşılamıyorsa** aynı betiği doğrudan GitHub'dan indir; kurulum paketi zaten GitHub'dan gelir ve imzası denetlenir:

```bash
cd /usr/local/src
curl -fsSLo install.sh https://github.com/NoneServer/NonePanel/releases/latest/download/nonepanel-install.sh
sh install.sh
```


Betik şunları yapar:

1. Sistemi denetler (root, AlmaLinux 10, x86_64).
2. Son sürümün bilgisini indirir ve **imzasını doğrular**. Her NonePanel sürümü geliştiricinin çevrimdışı tuttuğu anahtarla imzalanır; imza tutmazsa ya da paket değiştirilmişse (boyut, SHA-256) kurulum hiçbir şey yapmadan durur.
3. Paketi `/usr/local/src/nonepanel-<sürüm>` altına açar ve kurulumu başlatır.

Kurulum 10–20 dakika sürer (bağlantı hızına göre). Adımlar ekranda ve `/var/log/nonepanel/install-<zaman>.log` dosyasında görünür:

| Adım | Ne yapar |
|---|---|
| Ön kontrol | Yukarıdaki gereksinimler |
| NoneCore | Sunucu ajanı (root olarak yalnızca izinli işlemleri yapan servis) ve `nonepanel` komutu |
| 10 | `/home` disk kotası |
| 20 | Panel ile NoneCore arasındaki sertifikalar |
| 30 | Web sunucusu (nginx), PHP, MariaDB, panel, güvenlik duvarı |
| 35 | Panel kodu |
| 40 | Hesap altyapısı (kafes, kaynak sınırları, SFTP) |
| 45–65 | Zamanlanmış işler, SSL, phpMyAdmin, DNS (PowerDNS), yedekleme |
| Doğrulama | 40'a yakın denetim; sorun varsa `[FAIL]` olarak yazar |

### Yeniden başlatma isteği

`/home` kotası ilk kez açılıyorsa kurulum **"/home kotası yeniden başlatmadan sonra açılacak"** deyip durur. Sunucuyu yeniden başlat ve kaldığı yerden devam et:

```bash
reboot
# yeniden bağlanınca:
cd /usr/local/src/nonepanel-*/ && ./installer/install.sh --from=20
```

### Yönetici hesabı

Kurulumun sonunda panel yöneticisi sorulur (ad, e-posta, parola). Atladıysan ya da `--yes` ile kurduysan sonradan oluştur:

```bash
cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan panel:admin-create
```

### Seçenekler

| | |
|---|---|
| `sh install.sh --yes` | Soru sormaz (yönetici oluşturmayı atlar) |
| `./installer/install.sh --from=40` | Paket klasöründen, belirli adımdan devam (adımlar tekrar çalıştırılabilir) |
| `NP_BASE=https://ayna.ornek.com/nonepanel sh install.sh` | Sürüm bilgisini başka bir adresten (ayna) al; imza yine denetlenir |
| `NP_FILE=/root/nonepanel-0.2.0.tar.gz sh install.sh` | İnternetten indirmeden, sunucudaki paketle kur. Yanında `nonepanel.json` ve `nonepanel.json.sig` varsa imza denetlenir |

Kurmadan yalnızca ön kontrol: paketi açtıktan sonra `bash installer/preflight.sh`; kurulumdan sonra `nonepanel preflight`.

## 4. İlk giriş

1. Kurulumun sonunda yazılan adresi aç: `https://SUNUCU_IP:4643`. Panel kurulumda ürettiği kendi sertifikasıyla gelir; tarayıcı ilk açılışta uyarı gösterir. Adres doğruysa devam et. Panel için Let's Encrypt sertifikası alınca uyarı kalkar (aşağıda).
2. Yönetici e-postası ve parolasıyla gir.
3. **İki adımlı doğrulama zorunludur**: telefondaki bir doğrulama uygulamasıyla (Google/Microsoft Authenticator, Aegis…) QR kodu okut, kodu gir, **kurtarma kodlarını güvenli bir yere kaydet**.

Müşteri paneli `https://SUNUCU_IP:4644` adresindedir; müşteriler hesap kullanıcı adı ya da alan adıyla girer.

Panelin her sayfasında sağ üstteki **?** düğmesi o sayfanın kılavuzunu açar.

## 5. İlk ayarlar

1. **Sunucu işlemleri → Sunucu adı:** sunucu adını ve saat dilimini kontrol et, **panel için Let's Encrypt sertifikası al** (sunucu adının A kaydı gerekli). Sonra panele `https://node1.ornek.com:4643` ile uyarısız girersin.
2. **Güvenlik → Beyaz liste:** kendi sabit IP'n varsa ekle. Otomatik engelleme art arda yanlış parola deneyen IP'leri süreli engeller; beyaz listedeki adresler hiç engellenmez.
3. **Güvenlik → SSH ayarları:** anahtarla giriyorsan root parola girişini kapat (değişiklik önce onaylı denemeyle uygulanır, kilitlenmezsin).
4. **Bildirimler → E-posta ayarları:** bildirimlerin sana ulaşması için SMTP'yi gir ve test et.
5. **DNS → Nameserver ayarları:** DNS'i bu sunucuda tutacaksan ns1/ns2 adlarını gir.
6. **Servisler → Bileşenler:** ihtiyacın olanları kur — E-posta (Postfix, Dovecot, Rspamd, Roundcube webmail), FTP, PostgreSQL, ClamAV virüs taraması, web uygulama güvenlik duvarı (ModSecurity), Apache uyumluluk modu, ek Python sürümleri, WP-CLI…
7. **Hesaplar → Paketler:** müşterilere vereceğin kaynak paketlerini (disk, alan adı, e-posta kutusu, CPU/RAM sınırları…) oluştur.
8. **Yedekleme:** otomatik yedeği aç; mümkünse sunucu dışında bir hedef ekle (Dış yedekleme: Google Drive ya da OneDrive, şifreli).
9. İlk hesabı aç (**Hesaplar → Yeni hesap**). Başka bir sunucudan (ör. CWP) gelecek hesaplar için **Hesaplar → Eski sunucudan taşı**.

## 6. Güncelleme

Yeni NonePanel sürümü çıkınca panel bildirim gönderir. **Güncellemeler** sayfasında sürüm notlarını oku ve **Güncelle**'ye bas. Kurulumdan önce geri dönüş noktası alınır; kurulum ya da denetim başarısız olursa panel kendiliğinden önceki sürüme döner. Son 3 geri dönüş noktasından birine elle de dönebilirsin.

Panel açılmıyorsa SSH'tan:

```bash
nonepanel update                    # kurulu sürüm, yeni sürüm, geri dönüş noktaları
nonepanel update apply              # son sürümü kur
nonepanel update rollback <nokta>   # geri dön
```

İşletim sistemi paketlerinin güncellemeleri de aynı sayfada (dnf); güvenlik güncellemelerini düzenli kur.

## 7. Sorun giderme

| | |
|---|---|
| `nonepanel status` | Sunucu özeti ve servislerin durumu |
| `nonepanel preflight` | Ön kontrolü yeniden çalıştırır |
| `bash /usr/local/src/nonepanel-*/installer/verify.sh` | Kurulum doğrulaması (40'a yakın denetim) |
| `/var/log/nonepanel/install-*.log` | Kurulum günlükleri |
| `journalctl -u nonecore -n 100` | NoneCore günlüğü |
| `journalctl -u 'nonepanel-selfupdate-*'` | Panel güncellemesi günlüğü |
| `nonepanel audit -n 50` | Son işlemler (kim, ne, sonuç) |

Sık karşılaşılanlar:

- **Kurulum bir adımda durdu:** ekrandaki ve günlükteki hatayı düzelt, aynı klasörde `./installer/install.sh --from=<adım>` ile devam et. Adımlar tekrar çalıştırılabilir; mevcut veriler korunur.
- **"/home ayrı bir bölüm değil":** işletim sistemini `/home` ayrı bir XFS bölümü olacak şekilde yeniden kur. Kota sonradan eklenemez.
- **Panele erişemiyorum (zaman aşımı):** kendi IP'n otomatik engellenmiş olabilir (art arda yanlış parola). Sunucunun konsolundan: `nft delete element inet nonepanel_guard block4 { SENİN_IP }` ya da engelin süresinin dolmasını bekle (varsayılan 60 dakika). Kalıcı çözüm: IP'ni **Güvenlik → Beyaz liste**'ye ekle.
- **Let's Encrypt alınamıyor:** alan adının A kaydı bu sunucuyu göstermeli ve 80 numaralı port dışarıdan açık olmalı.
- **E-posta dışarı gitmiyor:** sağlayıcının 25 numaralı portu kapatıp kapatmadığını ve ters DNS (PTR) kaydını kontrol et.

## 8. Kaldırma

NonePanel sistemin birçok parçasını (web sunucusu, PHP, veritabanı, güvenlik duvarı, SELinux kuralları) yapılandırır; tam ve güvenli bir kaldırma aracı henüz yok. Paneli bırakmak istersen hesapları yedekle (Yedekleme) ve işletim sistemini yeniden kur.

## Güvenlik

Bir güvenlik açığı bulursan herkese açık issue açma; [SECURITY.md](../SECURITY.md)'deki adrese bildir.
