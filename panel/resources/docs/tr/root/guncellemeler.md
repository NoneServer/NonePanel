---
title: Güncellemeler
section: Sunucu
order: 92
routes: updates.index
summary: NonePanel'in kendi güncellemesi ve geri alma; işletim sistemi ve paket güncellemeleri.
---
Sayfanın üstünde NonePanel'in kendi sürümü, altında işletim sistemi ve kurulu paketlerin (dnf) güncellemeleri.

## NonePanel

- **Kurulu sürüm** ve **Son denetim**. Sunucu birkaç saatte bir yeni sürüm olup olmadığına kendisi bakar; **Sürümü denetle** hemen bakar. Yeni sürüm çıkınca bildirim gelir (güvenlik düzeltmesiyse belirtilir). Kendiliğinden kurulmaz.
- **Güncelle:** önce bir **geri dönüş noktası** alınır (NonePanel ve panel kodu + panel veritabanı), sonra yeni sürüm kurulur ve panel denetlenir. Bu sırada panel birkaç dakika yanıt vermeyebilir; siteler, e-postalar ve veritabanları çalışmaya devam eder. Sayfa bitince kendiliğinden yenilenir.
- Kurulum ya da denetim başarısız olursa panel **kendiliğinden önceki sürüme döner**; hiçbir veri kaybolmaz. Sonuç sayfada ve bildirimde görünür; **Ayrıntılı günlük** kurulum çıktısını açar.
- Kurulum sürerken sunucu kapanır ya da elektrik giderse, NoneCore açılışta yarım kalan kurulumu fark eder ve geri dönüş noktasına kendiliğinden döner.
- **Güvenlik:** her sürüm NonePanel'in yayın anahtarıyla imzalanır; imzası tutmayan sürüm bilgisi yok sayılır, paket indirildikten sonra boyutu ve SHA-256 özeti imzalı bilgiyle karşılaştırılır. İndirme adresi ele geçirilse bile sahte sürüm kurulamaz.

### Geri dönüş noktaları

Her güncellemeden önce alınır, son 3 tanesi saklanır (`/var/lib/nonepanel/snapshots`). **Bu sürüme dön** panel kodunu ve **panel veritabanını** o ana döndürür. O andan sonra panelde değişiklik yapıldıysa (hesap, alan adı, e-posta kutusu vb.) pencere sayısını gösterir: bunların panel kayıtları kaybolur ama sunucudaki karşılıkları kalır; dönüşten sonra [Tutarlılık denetimi](tutarlilik)'ni çalıştır. Hesapların dosyaları, siteleri, e-postaları ve veritabanları geri dönüşten etkilenmez.

### Panel açılmıyorsa (SSH)

```
nonepanel update                    # durum ve geri dönüş noktaları
nonepanel update check              # yeni sürüm var mı
nonepanel update apply              # son sürümü kur
nonepanel update rollback <nokta>   # geri dön (nokta: listedeki kimlik)
```

Yayın adresleri varsayılan olarak NonePanel'in sitesi ve GitHub'dır; `/etc/nonepanel/update.json` içinde `{"sources": ["https://ayna.ornek.com/nonepanel/"]}` ile değiştirilebilir (imza yine denetlenir).

## İşletim sistemi ve paketler

### Durum

- **Son denetim** ve **Şimdi denetle** (depolar okunur; yavaş bağlantıda birkaç dakika sürebilir). **Şimdi denetle** NonePanel'in yeni sürümünü de birlikte denetler.
- **Bekleyen** güncelleme sayısı, **Güvenlik güncellemesi** sayısı.
- **Yeniden başlatma:** **Gerekiyor →** (tıklayınca [Güç](sunucu-ayarlari) sayfası açılır) ya da **Gerekmiyor**. Çekirdek güncellemesi varsa kurulunca yeniden başlatma gerekir.

### Kurmak

- **Yalnızca güvenlik:** yalnızca güvenlik güncellemeleri. Düzenli olarak yapman önerilir.
- **Tümünü güncelle:** bütün paketler.

Arka planda çalışır, birkaç dakika sürebilir. Güncellenen servisler (ör. web sunucusu, PHP) kısa süreliğine yeniden başlayabilir. İlerleme aşamaları: Hazırlanıyor → Paketler indiriliyor → Paketler kuruluyor → Kurulum doğrulanıyor. Sayfadan ayrılabilirsin; bitince bildirim gelir. **Bu sırada sunucuyu yeniden başlatma.** Paket indirmede ayna ya da ağ hatası olursa güncelleme kendiliğinden yeniden dener (önce dnf'in kendi denemeleri, sonra 15 saniye sonra bir tur daha). Servisler yeniden başlarken panel birkaç saniye yanıt vermeyebilir; "Panel birkaç saniyeliğine yanıt veremedi" bildirimi bu yüzdendir ve kendiliğinden geçer, güncelleme arka planda sürer. Yine de hata olursa [Günlükler](gunlukler)'e bak.

### Paketler

Bekleyen paketlerin listesi; **Tümü** / **Güvenlik** filtreleri. Güvenlik güncellemeleri **güvenlik** etiketlidir.

### Geçmiş

dnf işlem geçmişi: tarih ve tür (**Kurulum**, **Kaldırma**, **Güncelleme**, **Yeniden kurulum**, **Sürüm düşürme**, **Eskiyen paket**) ile paket sayısı.

Bekleyen güncellemeler [Genel bakış](genel-bakis)'ta da görünür ve oradan da kurulabilir.
