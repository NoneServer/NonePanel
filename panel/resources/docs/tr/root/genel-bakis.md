---
title: Genel bakış (ana sayfa)
section: Başlangıç
order: 11
routes: dashboard
summary: Sağlık puanı ve dikkat gerektirenler, sürükle-bırak kartlar, servisler, sunucu (ağ ve güncellemeler), Bekçi, güvenlik, yedek, diskler ve son işlemler.
---
Genel bakış, panele girince açılan sayfadır. Sunucunun o anki durumunu tek ekranda gösterir ve birkaç saniyede bir kendiliğinden yenilenir (**canlı · 5 sn**).

## Kartları düzenleme

Sayfadaki her bölüm bir karttır ve düzeni sana göre ayarlanır; seçimlerin hesabına kaydedilir, başka bir yöneticinin düzenini etkilemez.

- **Taşıma:** kart başlığının solundaki noktalı tutamaçtan tutup başka bir kartın üzerine sürükle. Fare kullanmıyorsan kartın **⋯** menüsündeki **Öne taşı / Geriye taşı** ile de sıralayabilirsin.
- **Küçültme:** başlıktaki ok kartın içeriğini gizler, yalnızca başlığı bırakır; tekrar tıklayınca açılır.
- **Gizleme:** **⋯ → Kartı gizle** kartı sayfadan kaldırır. Gizlenen kartlar sağ üstteki **Kartlar** düğmesinde listelenir; oradan **Göster** ile geri getirirsin.
- **Varsayılan düzene dön** (Kartlar menüsünde) sırayı, gizlenenleri ve küçültülenleri sıfırlar.

## Sunucu sağlığı ve dikkat gerektirenler

Solda 0–100 arası bir **sağlık puanı** vardır (**Mükemmel**, **İyi**, **Dikkat**, **Kritik**). Puan, sağdaki listede kalan maddelere göre düşer: kritik bir madde 20, uyarı 8, bilgi 2 puan götürür.

Liste, ilgilenmen gereken her şeyi önem sırasıyla tek yerde toplar ve her maddenin yanında doğrudan düğmesi vardır:

- **Servis çalışmıyor:** açılışta başlaması gereken bir servis durmuş. **Başlat** ya da **Günlükler**. Bekçi vazgeçtiyse bu da yazar.
- **PHP x sunucuda yok, ama n hesap kullanıyor:** o sürümü kullanan sitelerde PHP çalışmıyor; sürümü yeniden kur ya da hesapları başka sürüme taşı ([PHP](php)).
- **Disk dolmak üzere:** bir disk %85'i (kritik: %95) geçmiş.
- **Sunucuda kayıtlarla uyuşmayan n durum var:** panel dışında değiştirilmiş dosya, izin ya da servis ([Tutarlılık denetimi](tutarlilik)).
- **Sunucu adı DNS'te bu sunucuyu göstermiyor:** sunucu adı internette bu sunucunun IP'sine çözülmüyor; panel sunucu adıyla açılmaz, sunucu adına SSL alınamaz, e-postalar spama düşebilir. Denetim herkese açık DNS sunucularıyla (1.1.1.1, 8.8.8.8) yapılır; sunucunun kendi `/etc/hosts` dosyası hesaba katılmaz. Bölge bu sunucudaysa **Kaydı ekle** A kaydını tek tıkla ekler; değilse kaydın nereye, hangi IP ile açılacağı yazar. **Yeniden denetle** sonucu hemen yeniler.
- **Son yedek başarısız / uyarılı ya da 2 günden eski** ([Yedekleme](yedekleme)).
- **Güvenlik güncellemesi bekliyor:** **Güvenlik güncellemelerini kur** onay penceresini açar.
- **E-posta gönderimi ayarlı değil:** SMTP sunucusu girilmemiş; bildirim, hesap açılış ve sipariş e-postaları gitmez ([Bildirimler](bildirimler)).
- **Yeniden başlatma gerekiyor**, **yeni NonePanel sürümü**, **posta kuyruğu birikti** (20 ve üstü), **işlemci %90 / bellek %90 üstünde**.

Her maddenin saat simgesiyle onu **24 saat** ya da **7 gün** gizleyebilirsin (erteleme). Ertelenen madde süre dolunca kendiliğinden geri gelir; bu sürede puana da sayılmaz. Erteleme yalnızca senin görünümünü etkiler, bildirimler yine gider.

## Süren işler

Arka planda bir iş çalışırken (sistem güncellemesi, virüs taraması, bileşen ya da PHP kurulumu, yedekleme, geri yükleme…) sağlık kartının altında ilerleme çubuğuyla bir kart belirir; iş bitince kart kendiliğinden kalkar. **Ayrıntı** ilgili sayfayı açar.

Hesap, alan adı, posta kutusu, veritabanı, süreç ve posta kuyruğu sayıları sağlık kartının sağ üstündedir; sayıya tıklayınca ilgili sayfa açılır.

## Kaynaklar ve nabız

- **İşlemci, bellek, disk:** kullanım yüzdeleri. Disk satırında kota açık mı, görünür.
- **Yük ortalaması (1 · 5 · 15 dk):** çekirdek sayısına göre değerlendirilir; **İyi** ya da **Yoğun** olarak yazılır. Yük sürekli çekirdek sayısının üstündeyse sunucu yetişemiyor demektir.

## Sunucu

Sunucu bilgisi, ağ ve güncellemeler tek karttadır:

- **Sunucu bilgisi:** hostname, ana IP, paylaşılan IP, nameserver'lar, **senin IP'n**, son girişin (aynı IP'den mi), dağıtım, kernel, platform (fiziksel sunucu / sanal makine), işlemci, çalışma süresi ve saat dilimi. Başlıkta sunucunun saati yazar. "Ayarlanmadı" yazan bir alan varsa ilgili ayar sayfasından tamamla.
- **Ağ:** arayüz, hız ve IP; **gelen / giden** anlık trafik (Mbit/s); **dinlenen portlar** (üzerine gelince "yalnızca sunucu içinden erişilebilir" ya da "dışarıdan erişilebilir (firewall izin veriyorsa)" yazar; yerel olanlarda **yerel** etiketi vardır); **Firewall** satırı güvenlik duvarının açık olup olmadığını ve izin kuralı sayısını ([Güvenlik duvarı](guvenlik-duvari)), en altta açılıştan beri toplam trafik.
- **Güncellemeler:** bekleyen paket sayısı, kaçının güvenlik güncellemesi olduğu, kernel güncellemesi varsa **yeniden başlatma** etiketi ve ilk birkaç paket. **Şimdi kontrol et** bekleyen paketleri sorgular. **Yalnızca güvenlik** yalnızca güvenlik güncellemelerini kurar (önerilen, düzenli yap); **Tümünü güncelle** bütün paketleri günceller. İkisi de onay ve iki adımlı doğrulama kodu ister, arka planda sürer; bittiğinde bildirim gelir. Paket listesi ve geçmiş: [Sistem güncellemeleri](guncellemeler).

## Servisler

Kart sayfanın tam genişliğindedir ve servisleri dört sekmede gösterir: **Sistem**, **Web ve PHP**, **Veritabanı**, **E-posta**. Sekme adının yanında o gruptaki servis sayısı yazar; sorunlu servisi olan sekme işaretlenir. Seçtiğin sekme hatırlanır. Başlıkta kaç servisin çalıştığı ve kaçının durdurulduğu yazar. Her servisin durumu: **çalışıyor**, **başlıyor**, **duruyor**, **hata**, **durduruldu**.

- **Yeniden başlat / Durdur / Başlat** düğmeleri onay ister; pencerede o servisin durmasının etkisi yazar (ör. "siteler kısa süreliğine yanıt vermez").
- Web sunucusu (nginx), PHP-FPM ve NoneCore yeniden başlatıldığında işlem arka planda yürür; servisin altında bir durum şeridi belirir ve servis yeniden ayağa kalkınca sonuç bildirilir.
- **Kilitli** işaretli servisler (panelin kendisinin üzerinden çalıştığı servisler) durdurulamaz, yalnızca yeniden başlatılabilir.
- Ayrıntılı servis yönetimi: [Servisler ve bileşenler](servisler).

## Sunucu canlı

Kart sunucunun o anki durumunu canlı gösterir. Ortada sunucu simgesi (üzerine gelince sunucu adı), çevresinde her kurulu servis bir nokta olarak döner: iç halkada web ve PHP, ortada veritabanı, DNS, FTP ve e-posta, dışta sistem servisleri.

- **Nokta rengi:** yeşil çalışıyor, kırmızı (yanıp söner) durdu, gri bilerek kapatılmış. **Nokta boyutu** servisin kullandığı belleği gösterir.
- **Dönüş hızı** işlemci yüküyle artar; ortadaki halka yük %60'ı geçince sarı, %85'i geçince kırmızı olur.
- **Akan küçük noktalar** ağ trafiğidir (gelen ve giden ayrı renkte); trafik arttıkça çoğalır.
- **Ortadan yayılan dalga** NoneCore her 5 saniyede bir yanıt verdikçe çıkar. Yanıt gelmezse hareket durur, her şey griye döner ve başlık **Sunucu yanıt vermiyor** olur.
- Bir noktanın üzerine gelince servisin adı, belleği ve ne kadar süredir çalıştığı görünür. Altta çalışma süresi, işlemci ve ağ değerleri yazar.

## Bekçi

Bekçi, NoneCore'un içinde çalışan küçük bir nöbetçidir. Dakikada bir, açılışta başlaması gereken servislere bakar; beklenmedik şekilde duran (çöken) bir servisi iki ardışık denetimde durmuş görürse yeniden başlatır ve kalktığını doğrular.

- Senin bilerek durdurduğun servislere dokunmaz; yalnızca hata ile duranları ele alır.
- Bir servisi bir saat içinde en fazla **3 kez** dener. Kalkmazsa vazgeçer, seni uyarır (**Bekçi servisi ayağa kaldıramadı** bildirimi, varsayılan olarak e-postayla da) ve servis elle düzeltilip çalışana kadar yeniden denemez.
- Her başarılı kurtarma için **Bekçi çöken servisi yeniden başlattı** bildirimi düşer (varsayılan olarak yalnızca panelde).
- Güncelleme ya da bileşen kurulumu gibi bir iş sürerken bekler.
- Kartta izlenen servis sayısı, son 24 saatteki kurtarmalar, vazgeçilenler ve son olaylar görünür. **Bekçiyi duraklat / aç** ile kapatıp açabilirsin (ör. bakım yaparken).

## Güvenlik

Son 24 saatteki başarısız SSH girişleri, otomatik engellenmiş (geçici) ve kalıcı engelli IP sayısı, güvenlik duvarının açık olup olmadığı, senin iki adımlı doğrulamanın durumu ve bekleyen güvenlik güncellemeleri. Ayrıntı için [Güvenlik duvarı](guvenlik-duvari), [Otomatik engelleme](otomatik-engelleme) ve [SSH](ssh).

## Bakım ve yedek

Son yedeğin zamanı ve sonucu, zamanlanmış yedeğin açık olup olmadığı (ve saati), otomatik SSL'in durumu, kurulu NonePanel sürümü (yeni sürüm varsa yanında yazar) ve bekleyen sistem paketi sayısı.

## En çok kaynak kullananlar ve diskler

- **En çok kaynak kullananlar:** işlemciyi en çok kullanan 5 süreç; süreç adı ve numarası, kullanıcısı, işlemci yüzdesi ve belleği.
- **Diskler:** sunucudaki her bölüm (`/`, `/boot`, `/home`…) ayrı çubukla; aygıt, dosya sistemi, dolu / toplam alan. %85'te sarı, %95'te kırmızı olur.

## MariaDB

Veritabanı sunucusunun durumu: veritabanı ve bağlantı sayısı, saniyedeki sorgu, InnoDB tampon havuzu doluluğu, başlangıçtan beri yavaş sorgu sayısı. Yavaş sorgu sayısı hızla artıyorsa sitelerin sorgularını incele ([MySQL sunucusu](mysql-sunucu)).

## Son işlemler

MariaDB kartının yanındadır. Panelden, asistandan, API'den ya da komut satırından yapılan son işlemler: zaman, işlem, kanal ve sonuç (**başarılı**, **reddedildi**). Tamamı için [Audit kayıtları](audit).
