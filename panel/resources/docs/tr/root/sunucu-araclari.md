---
title: Sunucu araçları
section: Sunucu
order: 94
routes: server.tools
summary: Çalışan süreçler ve onaylı sonlandırma, dinlenen portlar ve sahipleri, donanım bilgisi, 30 günlük trafik.
---
**Sunucu işlemleri → Sunucu araçları** dört sekmeden oluşur. Yalnızca yöneticiler görür.

## Süreçler

Sunucuda çalışan süreçler; işlemci ya da bellek kullanımına göre sıralanır ve **Canlı** açıkken 5 saniyede bir yenilenir. Çekirdek iş parçacıkları listelenmez. Arama kutusu komut, kullanıcı ve süreç numarasında arar.

Her satırda süreç numarası (PID), kullanıcı, işlemci yüzdesi, bellek, ne kadar süredir çalıştığı ve komut yazar.

**Sonlandır** bir onay penceresi açar:

- **Kapanmasını iste (SIGTERM):** süreç toparlanıp kendisi kapanır. Önerilen yöntem.
- **Zorla sonlandır (SIGKILL):** süreç hemen durdurulur; yanıt vermeyen süreçler için.
- root'a ait süreçlerde ve zorla sonlandırmada **iki adımlı doğrulama kodu** istenir.
- Pencere açıkken süreç numarası başka bir sürece geçmişse işlem yapılmaz ("listeyi yenile" uyarısı).

**Kilit simgeli** süreçler buradan sonlandırılamaz: çekirdek süreçleri, systemd, NoneCore, SSH dinleyicisi, panelin kendi süreçleri ve sistemin temel servisleri (journald, firewalld, chronyd…). Servisleri [Servisler](servisler) sayfasından yönet. Bir servise ait süreci sonlandırırsan systemd onu yeniden başlatabilir.

## Portlar

Sunucuda dinlenen her TCP ve UDP portu: adres, **yalnızca sunucu içi** mi yoksa **dışarıya açık** mı, hangi sürecin dinlediği ve sürecin kullanıcısı. Üstte güvenlik duvarının durumu ve izin verilen servisler/portlar yazar. "Dışarıya açık" bir portun internetten erişilebilmesi için [Güvenlik duvarı](guvenlik-duvari)'nın da izin vermesi gerekir.

## Donanım

- **İşlemci:** model, soket / çekirdek / iş parçacığı sayısı, hız, önbellek, önemli özellikler (AES, AVX2…). Sanal makinedeysen "sanal makine" etiketi görünür.
- **Bellek ve sistem:** toplam bellek, takas alanı, üretici/model, anakart ve BIOS.
- **Diskler:** her fiziksel ya da sanal disk; türü (NVMe, SSD, HDD, sanal disk) ve boyutu. Sanal sunucularda tür sağlayıcının bildirdiğidir.
- **Ağ kartları:** ad, MAC adresi, sürücü, bağlantı durumu ve hızı.

## Trafik

Son 30 günün ana ağ arayüzündeki gelen ve giden trafiği: üstte toplamlar, altta günlük grafik (bir günün üzerine gelince değerler görünür) ve **Tablo olarak göster**. Değerler [İzleme](izleme)'nin 2 saatlik ortalamalarından hesaplanır; sağlayıcının faturasındaki sayıyla birebir aynı olmayabilir.
