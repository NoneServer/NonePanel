---
title: Eski sunucudan taşıma
section: Hesaplar
order: 23
routes: accounts.migrate
summary: CWP ya da başka bir sunucudaki hesapları dosyaları, veritabanları, DNS kayıtları ve zamanlanmış görevleriyle bu sunucuya almak.
---
Eski sunucudaki (CWP ya da başka bir Linux sunucusu) hesapları bu sunucuya alır. Eski sunucuda hiçbir şey değişmez: siteler orada çalışmaya devam eder, sen hazır olduğunda alan adını bu sunucuya yönlendirirsin. Sayfa: **Hesaplar → Eski sunucudan taşı**.

## Yöntem 1: Eski sunucudan çek (SSH, önerilen)

Root parolası panele hiç yazılmaz. Bunun yerine bu taşımaya özel bir anahtar üretilir:

1. **Anahtar üret**. "Anahtar yalnızca bu sunucunun IP adresinden kullanılabilsin" açıkken anahtar yalnızca bu sunucudan kullanılabilir; anahtar ele geçse bile başka yerden işe yaramaz. Bu sunucu eski sunucuya başka bir adresle çıkıyorsa (NAT) o adresi yaz.
2. Gösterilen komutu eski sunucuda **root** olarak bir kez çalıştır (SSH ya da CWP'nin terminali). Komut anahtarı `/root/.ssh/authorized_keys` dosyasına ekler; anahtar `restrict` seçeneğiyle eklenir (yönlendirme, terminal açma yok).
3. Eski sunucunun adresini ve SSH portunu yaz, **Bağlan ve tara**. Eski sunucunun anahtar parmak izi gösterilir; istersen eski sunucuda `ssh-keygen -lf /etc/ssh/ssh_host_ed25519_key.pub` ile karşılaştır.

Tarama yalnızca okur: CWP'de hesaplar, alan adları ve alt alan adları CWP'nin kendi veritabanından, veritabanları ve yetkileri MariaDB'den, DNS bölgeleri `/var/named`'den, zamanlanmış görevler `/var/spool/cron`'dan alınır. CWP olmayan sunucularda `/home` altındaki kullanıcılar listelenir; ana alan adını sen yazarsın.

**Bağlanamıyorsa:** "Permission denied" anahtarın eklenmediğini ya da IP kısıtının bu sunucunun çıkış adresiyle uyuşmadığını gösterir. "Connection refused / timed out" adresin, portun ya da eski sunucunun güvenlik duvarının engelini gösterir.

## Yöntem 2: Yedek dosyasından al

Yedeği bu sunucuya root olarak SFTP/scp ile yükle (ör. `/root/yedekler/ali.tar.gz`) ve yolunu yaz. Bir klasör de verebilirsin (ör. CWP'nin yedek klasörünü olduğu gibi kopyaladıysan). Tanınanlar:

- `public_html` içeren klasör hesabın ana dizinidir (`home/ali/`, cPanel'in `homedir/` yapısı ya da doğrudan arşivin kökü).
- `.sql` ve `.sql.gz` dosyaları veritabanı dökümleridir (dosya adı veritabanı adıdır).
- `<alan adı>.db` dosyaları DNS bölgeleridir; `cron/<kullanıcı>` zamanlanmış görevlerdir.
- `.tar`, `.tar.gz`, `.tgz`, `.tar.bz2` desteklenir; zstd ve xz desteklenmez (`.tar.gz` olarak yeniden paketle).

Yedekte hesap bilgisi olmadığından ana alan adını ve kullanıcı adını kontrol et.

## Hesapları seçmek

Her satırda eski hesap, ana alan adı, yeni kullanıcı adı ve içerik (boyut, veritabanı, DNS bölgesi, zamanlanmış görev, e-posta kutusu sayısı) görünür. Yeni kullanıcı adı eskisiyle aynı önerilir; sunucuda varsa sonuna sayı eklenir.

Altta paket, PHP sürümü ve **Taşınacaklar** seçilir: dosyalar, veritabanları, DNS kayıtları, zamanlanmış görevler. **Seçilenleri taşı** her hesabı açar, ek ve alt alan adlarını eski klasörleriyle ekler ve veriyi arka planda taşır. Sayfadan ayrılabilirsin; geri dönünce **Önceki taşımalar** listesinden açarsın.

## Ne nasıl taşınır

- **Dosyalar:** ana dizin hesabın kendi kimliğiyle açılır (arşivdeki bağlantılar hesabın dışına yazamaz). `mail`, `.ssh`, günlükler, geçici ve önbellek klasörleri alınmaz. Ana dizinin kökü hesaba ait olmadığından kökteki bilinmeyen klasörler ve dosyalar atlanır ve uyarıda adları yazar. Setuid ve herkese yazma izinleri kaldırılır.
- **Veritabanları:** her veritabanı `yenikullanıcı_ad` olarak açılır. Kullanıcılar eski parola özetleriyle taşınır, yani sitelerin ayarları değişmeden çalışır. Yedekten alırken parola, WordPress (`wp-config.php`), Laravel (`.env`) ya da Joomla (`configuration.php`) ayarından okunur; bulunamazsa yeni parola üretilir ve sonuçta gösterilir. Kullanıcı adı değiştiyse bu ayar dosyalarındaki veritabanı adları ve `/home/eski/` yolları güncellenir. İçe aktarma root ile değil, sitenin kendi veritabanı kullanıcısıyla yapılır; dökümdeki `DEFINER`'lar bu kullanıcıya çevrilir, başka veritabanına geçen satırlar atlanır.
- **DNS kayıtları:** bu sunucuda DNS bölgesi varsa eski bölgedeki kayıtlar eklenir. Eski sunucunun IP'sini gösteren A kayıtları ve SPF'teki `ip4:` bu sunucunun IP'sine çevrilir; dış hizmetler (ör. Google e-posta MX'i, doğrulama TXT'leri, CNAME'ler) olduğu gibi kalır.
- **Zamanlanmış görevler:** hesaba **kapalı** eklenir, `/home/eski/` yolları yenisine çevrilir. Alan adını yönlendirip eski sunucudakileri kapattıktan sonra [Zamanlanmış görevler](zamanlanmis-gorevler)'den aç; yoksa iki sunucuda birden çalışırlar. `@reboot` görevleri alınmaz.
- **E-posta** (yalnızca SSH ile, CWP): kutular eski parola özetleriyle açılır, iletiler (klasörleriyle) `/var/vmail`'den kutunun klasörüne taşınır, yönlendirmeler eklenir. Kota paketin kutu sınırını aşamaz. Parola biçimi tanınmayan kutu kapalı açılır; panelden yeni parola ver. MX kaydını bu sunucuya çevirince yeni e-postalar buraya gelir; çevirmeden hemen önce taşımak, arada eski sunucuda kalan ileti sayısını en aza indirir. Yedek dosyasından e-posta taşınmaz.

Her hesap için yeni bir panel/SFTP parolası verilir ve **yalnızca o an** gösterilir.

## Bitirmek

1. Siteyi yönlendirmeden önce bilgisayarının `hosts` dosyasına bu sunucunun IP'siyle alan adını yazıp dene.
2. Alan adının nameserver'larını ya da A kaydını bu sunucuya çevir. DNS yayılınca SSL sertifikası kendiliğinden alınır.
3. **Taşımayı bitir**: geçici anahtar eski sunucunun `authorized_keys` dosyasından (yalnızca bu taşımanın satırı) ve buradan silinir. Silinemezse sayfa eski sunucuda elle silinecek satırı söyler (`nonepanel-migrate` içerir).

Taşıma işlemleri [Audit kayıtları](audit)'na yazılır.
