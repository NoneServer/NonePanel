---
title: Yedekler ve geri yükleme
section: Yedekler
order: 60
routes: u.backups
summary: Sunucunun aldığı yedeklerden dosyalarını ve veritabanlarını geri yükleme ya da indirme.
---
Sunucunun aldığı yedeklerde hesabının dosyaları ve veritabanları birlikte saklanır. Bir şey ters giderse sitenin tamamını, yalnızca bir klasörünü ya da tek bir veritabanını eski hâline döndürebilirsin.

Üstteki **Sunucu yedeği** kutusu, sunucunun kendi yedeğinin ne zaman alındığını (ör. "Her gün 03:00") ve saklamayı (günlük, haftalık, aylık kopya sayısı) gösterir. Bu yedeği yalnızca hizmet sağlayıcın açar ya da kapatır; senin bir ayarın yoktur.

- "Bu sunucuda alınmıyor" ya da "Hesabın sunucu yedeklemesine dahil değil" yazıyorsa hizmet sağlayıcınla görüş. Bu arada [kendi Drive / OneDrive yedeğini](bulut-yedek) alabilirsin.
- "Paketinde kendi kendine geri yükleme yok" yazıyorsa yedekleri görebilir ve indirebilirsin, ama geri yüklemek için hizmet sağlayıcınla görüşmelisin.

## Yedek listesi

Her yedekte tarih, tür (**Günlük**, **Haftalık**, **Aylık**, **Elle**), durum, dosya boyutu ve veritabanları. **İndir** arşivi bilgisayarına indirir.

## Geri yüklemek

1. Yedeğin **Geri yükle** düğmesi.
2. Ne geri yüklensin:
   - **Her şey:** tüm dosyalar ve tüm veritabanları.
   - **Yalnızca dosyalar:** tümü ya da tek bir **Klasör** (ör. `public_html/wp-content`).
   - **Tek veritabanı.**
3. "Mevcut içeriğin üzerine yazılacağını anladım" kutusunu işaretle ve başlat.

Yedekteki dosyalar mevcutların **üzerine yazılır**; yedekte olmayan yeni dosyalar silinmez. Geri yüklenen veritabanının mevcut hâli önce kenara alınır. İş arka planda sürer; bitince haber verilir, hata olursa **Günlüğü göster**.
