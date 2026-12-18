---
title: İzleme
section: Sunucu
order: 89
routes: monitoring.index
summary: CPU, bellek, yük, disk ve ağ geçmişi grafikleri; site erişilebilirlik denetimleri; eşik aşılınca bildirim.
---
Menüdeki **İzleme** sayfasının üç sekmesi var: **Sunucu**, **Siteler** ve **Uyarı eşikleri**.

## Sunucu

NoneCore her dakika CPU, bellek, sistem yükü, kök diskin doluluğu ve ağ trafiği (gelen/giden) örneği alır. Son 24 saat dakikalık, son 30 gün 15 dakikalık ortalamalarla saklanır; sunucu yeniden başlasa da geçmiş kaybolmaz.

- Aralık: **1 saat** (dakikalık), **24 saat** (5 dakikalık ortalama), **7 gün** (30 dakikalık), **30 gün** (2 saatlik).
- Her grafiğin üstünde şimdiki, ortalama ve en yüksek değer yazar. Fareyle grafiğin üzerinde gezinince o anın zamanı ve değeri görünür.
- Sistem yükü çekirdek sayısıyla birlikte okunmalı: 4 çekirdekte 4'e yakın yük tüm çekirdeklerin dolu olduğunu gösterir.
- Sunucu kapalıyken örnek alınmaz; grafikte o aralık boş kalır.

## Siteler

Eklenen her adres seçilen sıklıkta (her dakika, 5 ya da 15 dakikada bir) **bu sunucudan** açılır.

- **Site ekle:** adres (`https://` yazılmazsa eklenir), isteğe bağlı ad ve **anahtar kelime**. Anahtar kelime yazılırsa sayfada o metin de aranır; böylece açılıp hata sayfası gösteren site de yakalanır. Kaydedince hemen bir kez denenir.
- **Hesapları ekle:** sunucudaki her hesabın ana alan adını 5 dakikada bir denetlenecek şekilde ekler (zaten izlenenler atlanır).
- 2xx ve 3xx yanıtlar başarılıdır (en çok 5 yönlendirme izlenir). Zaman aşımı, DNS hatası, bağlantı reddi, geçersiz SSL sertifikası, 4xx/5xx yanıt ve bulunamayan anahtar kelime başarısızdır.
- **SSL sertifikasını doğrulama** yalnızca kendinden imzalı iç adresler içindir.
- Her sitenin satırında durum, son yanıt süresi, 24 saat / 7 gün / 30 gün erişilebilirlik yüzdesi, sertifikanın kalan günü ve son 24 saatin yarım saatlik şeridi (yeşil başarılı, kırmızı kesinti, gri veri yok) görünür.
- Düğmeler: **Şimdi dene**, **Duraklat/Sürdür**, **Düzenle**, **Sil** (denetim geçmişi de silinir).

Site, art arda başarısız deneme sayısı eşiğe ulaşınca (varsayılan 2) **erişilemiyor** sayılır ve bildirim gelir; ilk başarılı denemede **yeniden erişilebilir** bildirimi kesintinin süresiyle gelir. Denemeler bu sunucudan yapıldığından sunucunun kendi internet bağlantısı koparsa tüm siteler erişilemez görünebilir.

Denetim geçmişi 31 gün tutulur.

## Uyarı eşikleri

CPU, bellek ve sistem yükü (çekirdek başına) için eşik ve süre: ortalama, belirtilen dakika boyunca eşiğin üstünde kalırsa **Sunucu kaynak kullanımı yüksek** bildirimi gelir (aynı konu için saatte en fazla bir). Varsayılan: CPU %90, bellek %90, yük çekirdek başına 2 — her biri 10 dakika. Disk doluluğunun ayrı bildirimi zaten vardır.

Bildirimlerin e-postayla da gelmesi [Bildirimler](bildirimler) sayfasından seçilir (site erişilemiyor, yeniden erişilebilir, kaynak kullanımı yüksek).
