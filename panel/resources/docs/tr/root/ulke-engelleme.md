---
title: Ülke engelleme
section: Güvenlik
order: 83
routes: security.geo
summary: Seçilen ülkeleri engelleme ya da yalnızca seçilen ülkelere izin verme.
---
Seçtiğin ülkelerden gelen bağlantıları engeller ya da yalnızca seçtiğin ülkelere izin verir. Beyaz listedeki adresler ve yerel ağ hiç etkilenmez.

## Ülke veritabanı

İlk iş **Şimdi güncelle** ile ülke veritabanını indir (durum: **İndirilmedi** ya da aralık sayısı). **Ülke veritabanını her ay otomatik güncelle** açık kalsın. [Otomatik engelleme](otomatik-engelleme) olaylarındaki ülke bilgisi de bu veritabanından gelir.

Sayfada **Bağlandığın adres** ve ülkesi görünür; kendini engellememek için kontrol et.

## Mod

- **Kapalı:** ülkeye göre hiçbir engel yok.
- **Seçilen ülkeleri engelle:** seçtiğin ülkelerden gelen bağlantılar düşürülür; diğerleri serbest.
- **Yalnızca seçilen ülkelere izin ver:** seçmediğin bütün ülkeler (ve konumu bilinmeyen adresler) düşürülür. En sıkı seçenek.

## Kapsam

- **Yalnızca yönetim portları (önerilen):** SSH, panel ve MySQL. Web siteleri ve e-posta herkese açık kalır; SSH ve panele yalnızca istediğin ülkelerden ulaşılır.
- **Tüm portlar:** sunucuya o ülkelerden hiçbir yoldan ulaşılamaz; siteler de açılmaz.

## Ülkeler

**Ülke ara** ile bul ve işaretle; seçilenler üstte listelenir, **kaldır** ile çıkar. **Kaydet**.

Durum satırında engellenen paket sayısı görünür. Cloudflare turuncu bulut kullanan sitelerde ziyaretçi Cloudflare üzerinden gelir; Cloudflare uçları 80/443'te engellenmez ([Cloudflare](cloudflare)).
