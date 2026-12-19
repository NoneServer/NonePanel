---
title: IP engelleme ve hata sayfaları
section: Siteler
order: 23
routes: u.sitetools
summary: Sitene belirli IP adreslerinden erişimi kapatma; sunucunun hata sayfaları yerine kendi sayfalarını gösterme.
---
Sayfa: **Alan adları → IP engelleme ve hata sayfaları**. Üstten siteyi seç.

## IP engelleme

Yazdığın adreslerden gelen ziyaretçiler siteyi açamaz (403). Tek adres (`203.0.113.7`) ya da ağ (`203.0.113.0/24`, IPv6 da olur), her satıra bir tane, en fazla 200. Boş kaydedersen engeller kalkar. Saldırı yapan adresleri [Ziyaretçi istatistikleri](istatistikler)'nde ya da site günlüklerinde görebilirsin.

## Hata sayfaları

403, 404, 500, 502 ve 503 için sitendeki bir `.html` dosyasının yolunu yaz (ör. `/hata/404.html`) ve dosyayı [Dosya yöneticisi](dosya-yoneticisi)'yle sitenin klasörüne yükle. Boş bırakılan kodlarda sunucunun sayfası gösterilir.

WordPress gibi uygulamalar kendi 404 sayfalarını kendileri gösterir; buradaki sayfalar web sunucusunun ürettiği hatalar içindir (bulunamayan dosya, erişim engeli, uygulama yanıt vermediğinde).
