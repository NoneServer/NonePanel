# NonePanel kurulumu

Bu belge NonePanel'i boş bir sunucuya kurmayı, ilk ayarları ve sorun gidermeyi anlatır.
English: [INSTALL.md](INSTALL.md)

> NonePanel düzenli güncellenen, açık kaynak bir projedir. Güncellemeler panelden tek tıkla ve imza doğrulamasıyla gelir; her güncellemeden önce geri dönüş noktası alınır. Bir sorun bulursan [GitHub](https://github.com/NoneServer/NonePanel/issues)'da bildirebilirsin.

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

### AlmaLinux 10'u indirmek

Sağlayıcın hazır **AlmaLinux 10** imajı veriyorsa onu seçebilirsin (yalnızca `/home`'un ayrı bölüm olduğundan emin ol). Sunucuyu kendin kuracaksan resmî **minimal** ISO'yu indir:

| | |
|---|---|
| **AlmaLinux 10 minimal (x86_64)** | [AlmaLinux-10-latest-x86_64-minimal.iso](https://repo.almalinux.org/almalinux/10/isos/x86_64/AlmaLinux-10-latest-x86_64-minimal.iso) — yaklaşık 1,5 GB; bağlantı her zaman en son 10.x sürümünü indirir |
| Doğrulama dosyası | [CHECKSUM](https://repo.almalinux.org/almalinux/10/isos/x86_64/CHECKSUM) |
| Diğer seçenekler ve yansılar | [almalinux.org/get-almalinux](https://almalinux.org/get-almalinux/) |

NonePanel ISO dağıtmaz; bağlantılar AlmaLinux'un kendi sunucularına gider.

**İndirdiğin dosyayı doğrula.** Çıkan değer `CHECKSUM` dosyasındaki `AlmaLinux-10-latest-x86_64-minimal.iso` satırıyla aynı olmalı:

```powershell
# Windows (PowerShell)
Get-FileHash .\AlmaLinux-10-latest-x86_64-minimal.iso -Algorithm SHA256
```

```bash
# Linux / macOS
sha256sum AlmaLinux-10-latest-x86_64-minimal.iso
```

**ISO'yu sunucuya ulaştırmak:**

- **Kiralık fiziksel sunucu:** sağlayıcının uzaktan konsolundan (IPMI, iDRAC, iLO, KVM) ISO'yu "sanal medya" olarak bağla ve sunucuyu ondan başlat. Birçok sağlayıcı ISO'yu senin yerine de takar; destekten iste.
- **Kendi makinen:** ISO'yu USB belleğe yaz (Windows'ta [Rufus](https://rufus.ie/) ya da [balenaEtcher](https://etcher.balena.io/), "DD görüntüsü" modu) ve sunucuyu USB'den başlat.
- **Sanal makine (Hyper-V, VMware, Proxmox, VirtualBox):** ISO'yu sanal sürücüye bağla. Hyper-V'de 2. nesil makine seç; Güvenli Önyükleme şablonu "Microsoft UEFI Certificate Authority" olsun.

> **İşlemci:** AlmaLinux 10'un standart x86_64 sürümü **x86-64-v3** işlemci ister (Intel Haswell / Xeon E5 v3 ve sonrası, AMD Zen ve sonrası). Daha eski işlemcilerde kurulum açılmaz. AlmaLinux'un bunlar için ayrı bir `x86_64_v2` sürümü var, ancak NonePanel o sürümde denenmedi.

### AlmaLinux 10'u kurarken

AlmaLinux 10'u ISO'dan (minimal ya da DVD) sunucunun konsolundan kuruyorsan kurulum ekranında:

1. **Software Selection:** *Minimal Install*. Ek yazılım seçme; gerekeni NonePanel kurar.
2. **Network & Host Name:** ağı aç ve sunucu adını tam ad olarak yaz (ör. `srv.ornek.com`). IP sabit olmalı.
3. **Time & Date:** saat dilimini seç (ör. Europe/Istanbul); ağ saati açık kalsın.
4. **Root Password:** güçlü bir parola ver ve **Allow root SSH login with password** kutusunu işaretle. Kurulumu SSH'tan başlatmak için gerekir; sonra panelden anahtarla girişe geçersin.
5. **Installation Destination:** diski seç → **Custom** → **Done**. Şema **LVM** kalsın; **Click here to create them automatically** ile başla, sonra boyutları aşağıdaki tabloya göre düzelt. `/backup` açılır listede yoktur: **+** ile eklerken bağlama noktası kutusuna elle yaz. Bütün bölümlerin dosya sistemi **xfs** olsun.
6. KDUMP kapatılabilir. SELinux'a dokunma.

**Bölümleme (disk boyutuna göre):**

| Disk | `/` | `/backup` | `/home` | Not |
|---|---|---|---|---|
| 80 GB | 25 GB | — | kalan | Yedekleri sunucu dışına gönder (Google Drive, OneDrive, başka sunucu) |
| 160 GB | 40 GB | 30 GB | kalan (~85 GB) | |
| 320 GB | 40 GB | 60 GB | kalan | |
| 500 GB | 60 GB | 100 GB | kalan | |
| 1 TB ve üstü | 60–80 GB | diskin %20'si | kalan | |
| İki disk | birinci diskte yukarıdaki gibi | ikinci diskin tamamı | | Ya da iki diski RAID1 yapıp tek disk gibi bölümle |

Her durumda ayrıca: `/boot` 1 GB; `/boot/efi` 600 MB (UEFI; BIOS'ta yerine `biosboot` 1 MB, kurulum ekranı gerekeni kendisi önerir); `swap` 4 GB.

- **`/`**: sistem, panel, PHP sürümleri, **MariaDB veritabanları** (`/var/lib/mysql`) ve günlükler. Çok büyük veritabanları bekliyorsan `/`'ı büyüt.
- **`/home`**: hesapların siteleri ve e-posta kutuları. Disk kotası burada uygulanır; **ayrı XFS bölüm olmak zorunda**, yoksa kurulum durur.
- **`/backup`**: panelin sunucu içi yedeklerinin varsayılan klasörü. Ayrı bölüm olunca yedekler dolsa bile `/` dolmaz, MariaDB durmaz. Ayrı açmazsan yedekler `/` üzerinde durur.

## 2. DNS

Sunucu adı `srv.ornek.com` ise iki yol var:

**A) DNS bu sunucuda (önerilen).** Kurulum sorar: "Bu sunucu ad sunucusu olsun mu?" Evet dersen `ornek.com` bölgesini açar; `srv.ornek.com`, `ns1.ornek.com` ve `ns2.ornek.com` sunucunun IP'sini gösterir. Senin yapacağın tek iş, alan adının **kayıt firmasında** (bir kez):

1. **Ana bilgisayar / glue / alt sunucu kaydı:** `ns1.ornek.com` → sunucu IP'si, `ns2.ornek.com` → sunucu IP'si (ikinci IP'n varsa ns2 için onu kullan).
2. **Alan adının ad sunucuları:** `ns1.ornek.com` ve `ns2.ornek.com`.

Değişikliğin yayılması 15 dakika ile 48 saat sürebilir. Durumu panelde **DNS → bölge → Denetle** gösterir. Bunu kurulumdan önce de sonra da yapabilirsin.

**B) DNS başka yerde** (kayıt firması, Cloudflare…). Kurulumdaki soruya Hayır de ve DNS'in yönetildiği yerde `srv` için sunucunun IP'sini gösteren bir **A kaydı** aç.

Her iki durumda:

- Panel sertifikası (Let's Encrypt) sunucu adı bu sunucuyu gösterince alınır. O zamana kadar panel `https://SUNUCU_IP:4643` ile açılır.
- E-posta gönderecekseniz sunucu firmasından IP'nin **ters DNS (PTR)** kaydını sunucu adına ayarlatın (`IP → srv.ornek.com`). Yoksa giden e-postalar spama düşebilir.

Bunlar kurulumu engellemez. Kurulum sonundaki özet, ne kaldığını ve neyin tamam olduğunu yazar.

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

**Sorular başta sorulur**, sonra kurulum soru sormadan sonuna kadar gider; başında beklemen gerekmez:

0. **Dil / Language:** kurulum ekranının ve panelin varsayılan dili, Türkçe ya da İngilizce (panelde sonradan **Profil → Dil**'den değişir; her kullanıcı kendi dilini de seçebilir).
1. **Kurulacak bileşenler:** işaretlenebilir liste. E-posta, FTP ve web güvenlik duvarı (WAF) işaretli gelir; numarayla işaretleyip kaldırırsın (ör. `4` ya da `4 5`), `a` hepsi, `h` (ya da `n`) hiçbiri, Enter devam. Hepsi sonradan da **Servisler → Bileşenler**'den kurulup kaldırılabilir.
2. **Ad sunucuları:** sunucu adının alan adı bu sunucuda olsun mu (bkz. 2. bölüm).
3. **Panel yöneticisi:** ad, e-posta, parola (en az 12 karakter, harf ve rakam). Yönetici kurulumun sonunda açılır.

Kurulum 5–15 dakika sürer (bağlantı hızına göre; WAF seçildiyse 5–10 dakika daha, sunucuda derlenir). Ekranda her adım tek satırdır: numara, ad, dönen işaret ve geçen süre, bitince ✔. Ayrıntılar `/var/log/nonepanel/install-<zaman>.log` dosyasına yazılır; bir adım hata verirse son satırları ekrana gelir ve kurulum durur. Sorunu giderip aynı komutu yeniden çalıştırabilirsin, tamamlanmış adımlar yeniden yapılsa da zarar vermez.

| Adım | Ne yapar |
|---|---|
| Ön kontrol | Yukarıdaki gereksinimler |
| NoneCore | Sunucu ajanı (root olarak yalnızca izinli işlemleri yapan servis) ve `nonepanel` komutu |
| 10 | `/home` disk kotası |
| 20 | Panel ile NoneCore arasındaki sertifikalar |
| 30 | Web sunucusu (nginx), PHP, MariaDB, panel, güvenlik duvarı |
| 35 | Panel kodu |
| 40 | Hesap altyapısı (yalıtım, kaynak sınırları, SFTP) |
| 45–65 | Zamanlanmış işler, SSL, phpMyAdmin, DNS (PowerDNS), yedekleme |
| 68 | SSH giriş ekranı (aşağıda) |
| 75 | Ad sunucuları ve sunucu adının DNS kaydı (seçildiyse) |
| 80 | Seçilen bileşenler. Biri kurulamazsa kurulum durmaz; özette yazar, panelden yeniden denenir |
| Doğrulama | 40'a yakın denetim; sorun varsa ✘ ile yazar |

### Kurulum sonu özeti

Kurulum bitince bir özet gösterir ve aynısını `/root/nonepanel-kurulum.txt` dosyasına yazar:

- Yönetim paneli (`https://IP:4643` ve sunucu adıyla) ve müşteri paneli (`:4644`) adresleri
- Yönetici e-postası, kurulan bileşenler, kurulum süresi
- **MySQL root:** parolası yoktur. Sunucuda root olarak `mysql` yazman yeterli; root MariaDB'ye yalnızca sunucunun içinden, işletim sisteminin root kullanıcısıyla girer (unix_socket), ağdan hiç erişilemez. phpMyAdmin panelden tek tıkla açılır.
- **Sunucunun root parolası:** işletim sistemini kurarken verdiğin parola. NonePanel onu değiştirmez, kaydetmez, göstermez.
- **DNS — yapman gerekenler:** kayıt firmasında glue ve ad sunucusu kayıtları yapılmış mı, sunucu adı bu sunucuyu gösteriyor mu, ters DNS (PTR) doğru mu. Eksik olan neyse ne yapacağın yazar.
- Sıradaki adımlar (iki adımlı doğrulama, DNS, panel sertifikası, SSH anahtarı)

### SSH giriş ekranı

Sunucuya root olarak SSH ile girince NonePanel'in kısa özeti görünür: sürüm (yeni sürüm varsa uyarı), panel adresleri, servislerin durumu, disk (`/`, `/home`, `/backup`), bellek, yük ve hesap sayısı. Yalnızca etkileşimli root oturumunda çıkar; müşterilerin SFTP'sinde ve komutlu SSH'ta (`ssh sunucu komut`) görünmez. Kapatmak için: `touch /root/.hushlogin`.

### Yeniden başlatma isteği

`/home` kotası ilk kez açılıyorsa kurulum **"/home kotası yeniden başlatmadan sonra açılacak"** deyip durur. Sunucuyu yeniden başlat ve kaldığı yerden devam et:

```bash
reboot
# yeniden bağlanınca:
cd /usr/local/src/nonepanel-*/ && ./installer/install.sh --from=20   # İngilizce kurduysan sonuna: --lang=en
```

### Yönetici hesabı

Panel yöneticisinin bilgileri kurulumun başında sorulur, yönetici sonunda açılır. Parola sızmış parola listelerinde çıkarsa ya da çok zayıfsa kurulumun sonunda yeniden sorulur. `--yes` ile kurduysan ya da atladıysan sonradan oluştur:

```bash
cd /opt/nonepanel/panel && sudo -u nonepanel php84 artisan panel:admin-create
```

### Seçenekler

| | |
|---|---|
| `sh install.sh --yes` | Soru sormaz: varsayılan bileşenler (e-posta, FTP, WAF) kurulur, ad sunucuları kurulmaz, yönetici oluşturulmaz |
| `sh install.sh --components=mail,ftp` | Bileşenleri sormadan seç: `mail`, `ftp`, `waf`, `clamav`, `postgresql`, `apache`, `python`, `imagemagick`, `wpcli`; hiçbiri için `none` |
| `sh install.sh --ns=yes` | Sunucu adının alan adını ve ns1/ns2'yi sormadan bu sunucuda kur (`--ns=no`: kurma) |
| `sh install.sh --lang=en` | Dili sormadan seç: `tr` ya da `en` (kurulum ekranı ve panelin varsayılan dili; güncellemede panelin dili kullanılır) |
| `sh install.sh --plain` | Sade ilerleme ekranı yerine her şeyi ekranda göster |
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
5. **DNS → Nameserver ayarları:** kurulumda ad sunucularını seçtiysen ns1/ns2 hazırdır; seçmediysen ve DNS'i bu sunucuda tutacaksan buradan gir.
6. **Servisler → Bileşenler:** kurulumda seçmediklerinden ihtiyacın olanları kur — E-posta (Postfix, Dovecot, Rspamd, Roundcube webmail), FTP, PostgreSQL, ClamAV virüs taraması, web uygulama güvenlik duvarı (ModSecurity), Apache uyumluluk modu, ek Python sürümleri, FFmpeg (sınırlı ya da tam), WP-CLI…
7. **Hesaplar → Paketler:** müşterilere vereceğin kaynak paketlerini (disk, alan adı, e-posta kutusu, CPU/RAM sınırları…) oluştur.
8. **Yedekleme:** otomatik yedeği aç; mümkünse sunucu dışında bir hedef ekle (Dış yedekleme: Google Drive ya da OneDrive, şifreli).
9. İlk hesabı aç (**Hesaplar → Yeni hesap**). Başka bir sunucudan (ör. CWP) gelecek hesaplar için **Hesaplar → Eski sunucudan taşı**.
10. Siten ya da faturalama sistemin ödeme alınca hesabı kendisi açsın istiyorsan **API anahtarları** sayfasından yalnızca `accounts:write` yetkili, sitenin IP'siyle sınırlı bir anahtar oluştur; hesap değişikliklerinden haberdar olmak için aynı sayfadan webhook ekle (kılavuzda **API anahtarları ve MCP**).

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
- **Yeniden başlatmadan sonra panel 502 veriyor (0.1.1):** e-posta kuruluyken ve hiç hesap yokken webmail klasörü açılışta oluşmuyordu. Çözüm sık sorulan sorularda; 0.1.2'de düzeldi.
- **E-posta dışarı gitmiyor:** sağlayıcının 25 numaralı portu kapatıp kapatmadığını ve ters DNS (PTR) kaydını kontrol et.

## 8. Kaldırma

NonePanel sistemin birçok parçasını (web sunucusu, PHP, veritabanı, güvenlik duvarı, SELinux kuralları) yapılandırır; tam ve güvenli bir kaldırma aracı henüz yok. Paneli bırakmak istersen hesapları yedekle (Yedekleme) ve işletim sistemini yeniden kur.

## Güvenlik

Bir güvenlik açığı bulursan herkese açık issue açma; [SECURITY.md](../SECURITY.md)'deki adrese bildir.
