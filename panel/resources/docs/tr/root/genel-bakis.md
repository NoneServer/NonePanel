---
title: Genel bakış (ana sayfa)
section: Başlangıç
order: 11
routes: dashboard
summary: Sunucunun anlık durumu, süren işler, güncellemeler, servisler, ağ ve son işlemler.
---
Genel bakış, panele girince açılan sayfadır. Sunucunun o anki durumunu tek ekranda gösterir ve birkaç saniyede bir kendiliğinden yenilenir (**canlı · 5 sn**).

## Üst kısımdaki uyarılar

Bir sorun varsa sayfanın en üstünde renkli bir şerit çıkar; tıklayınca ilgili sayfaya gidersin:

- **PHP x sunucuda yok, ama n hesap kullanıyor:** bir PHP sürümü kaldırılmış ya da bozulmuş, o sürümü kullanan sitelerde PHP çalışmıyor. Tıklayıp sürümü yeniden kur ya da hesapları başka sürüme taşı ([PHP](php)).
- **Sunucu adı DNS'te bu sunucuyu göstermiyor:** sunucu adı (ör. `srv.ornek.com`) internette bu sunucunun IP'sine çözülmüyor; panel sunucu adıyla açılmaz, sunucu adına SSL alınamaz, e-postalar spama düşebilir. Denetim herkese açık DNS sunucularıyla yapılır. Alan adının bölgesi bu sunucudaysa **Kaydı ekle** A kaydını tek tıkla ekler; değilse kaydın nereye, hangi IP ile açılacağı yazar. **Yeniden denetle** sonucu hemen yeniler. Bundan sonra açılan bölgelerde sunucu adının kaydı kendiliğinden eklenir.
- **Sunucuda kayıtlarla uyuşmayan n durum var:** panel dışında (ör. SSH'tan elle) değiştirilmiş dosya, izin ya da servis bulundu. Ayrıntı ve **Onar** için [Tutarlılık denetimi](tutarlilik).

## Süren işler

Arka planda çalışan işler (sistem güncellemesi, virüs taraması, bileşen ya da PHP kurulumu, yedekleme, geri yükleme…) burada ilerleme çubuğuyla görünür. **Ayrıntı** ilgili sayfayı açar. Liste boşsa arka planda iş yoktur.

## Sunucu sağlığı ve nabzı

- **İşlemci, bellek, disk:** kullanım yüzdeleri. Disk satırında kota açık mı, görünür.
- **Yük ortalaması (1 · 5 · 15 dk):** çekirdek sayısına göre değerlendirilir; **İyi** ya da **Yoğun** olarak yazılır. Yük sürekli çekirdek sayısının üstündeyse sunucu yetişemiyor demektir.

## Sunucu bilgisi ve sistem bilgisi

Hostname, ana IP, paylaşılan IP, nameserver'lar, **senin IP'n**, son girişin (aynı IP'den mi), dağıtım, kernel, platform (fiziksel sunucu / sanal makine), işlemci, çalışma süresi ve saat dilimi. "Ayarlanmadı" yazan bir alan varsa ilgili ayar sayfasından tamamla.

## Güncellemeler

- **Şimdi kontrol et:** bekleyen sistem paketlerini sorgular.
- Bekleyen güncelleme varsa sayı ve kaçının güvenlik güncellemesi olduğu yazılır. Kernel güncellemesi varsa **Yeniden başlatma gerekecek** uyarısı çıkar.
- **Yalnızca güvenlik:** yalnızca güvenlik güncellemelerini kurar (önerilen, düzenli yap).
- **Tümünü güncelle:** bütün paketleri günceller.
- İkisi de onay ve iki adımlı doğrulama kodu ister, arka planda sürer; bittiğinde bildirim gelir. Hata olursa sunucuda `journalctl` ile kontrol etmen istenir.

Paket listesi ve güncelleme geçmişi: [Sistem güncellemeleri](guncellemeler).

## Servisler

Servisler gruplar halinde (web, PHP, veritabanı, DNS, FTP, güvenlik…) listelenir. Her servisin durumu: **çalışıyor**, **başlıyor**, **duruyor**, **hata**, **durduruldu**.

- **Yeniden başlat / Durdur / Başlat** düğmeleri onay ister; pencerede o servisin durmasının etkisi yazar (ör. "siteler kısa süreliğine yanıt vermez").
- Web sunucusu (nginx), PHP-FPM ve NoneCore yeniden başlatıldığında işlem arka planda yürür; servisin altında bir durum şeridi belirir ve servis yeniden ayağa kalkınca sonuç bildirilir.
- **Kilitli** işaretli servisler (panelin kendisinin üzerinden çalıştığı servisler) durdurulamaz, yalnızca yeniden başlatılabilir.
- Ayrıntılı servis yönetimi: [Servisler ve bileşenler](servisler).

## Sunucu canlı

Servislerin yanındaki kart sunucunun o anki durumunu canlı gösterir. Ortada sunucu, çevresinde her kurulu servis bir nokta olarak döner: iç halkada web ve PHP, ortada veritabanı, DNS, FTP ve e-posta, dışta sistem servisleri.

- **Nokta rengi:** yeşil çalışıyor, kırmızı (yanıp söner) durdu, gri bilerek kapatılmış. **Nokta boyutu** servisin kullandığı belleği gösterir.
- **Dönüş hızı** işlemci yüküyle artar; ortadaki halka yük %60'ı geçince sarı, %85'i geçince kırmızı olur.
- **Akan küçük noktalar** ağ trafiğidir (gelen ve giden ayrı renkte); trafik arttıkça çoğalır.
- **Ortadan yayılan dalga** NoneCore her 5 saniyede bir yanıt verdikçe çıkar. Yanıt gelmezse hareket durur, her şey griye döner ve başlık **Sunucu yanıt vermiyor** olur.
- Bir noktanın üzerine gelince servisin adı, belleği ve ne kadar süredir çalıştığı görünür. Altta çalışma süresi, işlemci ve ağ değerleri yazar.

## MariaDB

Veritabanı sunucusunun durumu: veritabanı ve bağlantı sayısı, saniyedeki sorgu, InnoDB tampon havuzu doluluğu, başlangıçtan beri yavaş sorgu sayısı. Yavaş sorgu sayısı hızla artıyorsa sitelerin sorgularını incele ([MySQL sunucusu](mysql-sunucu)).

## Ağ

- **Gelen / giden** anlık trafik (Mbit/s) ve açılıştan beri toplam trafik.
- **Dinlenen portlar:** sunucuda dinleyen her servis. "Yalnızca sunucu içinden erişilebilir" (yerel) ya da "Dışarıdan erişilebilir (firewall izin veriyorsa)".
- **Firewall** satırı güvenlik duvarının açık olup olmadığını ve kaç izin kuralı olduğunu gösterir ([Güvenlik duvarı](guvenlik-duvari)).

## Son işlemler

Panelden, asistandan, API'den ya da komut satırından yapılan son işlemler: zaman, işlem, kanal ve sonuç (**başarılı**, **reddedildi**). Tamamı için [Audit kayıtları](audit).
