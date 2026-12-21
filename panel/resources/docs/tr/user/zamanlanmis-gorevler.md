---
title: Zamanlanmış görevler (cron)
section: Uygulamalar
order: 52
routes: u.cron
summary: Belirlediğin zamanlarda kendiliğinden çalışan komutlar.
---
Belirlediğin zamanlarda kendiliğinden çalışan komutlar (cron). Görevler hesabının kullanıcısıyla, paketinin kaynak sınırları içinde çalışır. Bir görev en fazla 1 saat sürer. Çıktısı `logs/cron.log` dosyasına eklenir (**Dosya yöneticisinde aç**).

## Görev eklemek

1. **Görev ekle**.
2. **Ad** (isteğe bağlı, ör. "WordPress cron").
3. **Ne sıklıkla:** Her dakika, Her 5 dakikada, Her 15 dakikada, Her saat başı, Her gün 03:00, Her pazartesi 03:00, Her ayın 1'i 03:00 ya da **Özel (cron ifadesi)**: sırasıyla dakika, saat, ayın günü, ay, haftanın günü (ör. `30 2 * * *` = her gün 02:30). Saatler sunucu saatine göredir.
4. **Komut:** hesabının klasöründe çalışır. Örnek: `php ~/public_html/wp-cron.php`.
5. **Kaydet**.

## Liste

Her görevde zaman, komut, **Son çalışma** (başarılı ya da çıkış kodu, süre). Düğmeler: **Şimdi çalıştır**, **Durdur / Etkinleştir**, **Düzenle**, **Sil** (günlükteki eski çıktılar silinmez).

## Görev eklerken

- **Hazır şablon:** PHP betiği çalıştır, bir adresi çağır, Laravel zamanlayıcısı, eski geçici dosyaları sil ya da klasörü arşivle. Şablon komutu senin hesabına göre doldurur; istediğin gibi değiştirebilirsin.
- **Ne sıklıkla:** hazır sıklıklardan seç ya da **Özel zamanlama** ile beş alanı (dakika, saat, ayın günü, ay, haftanın günü) kendin yaz. `*` her biri, `*/10` her 10 birimde, `1-5` aralık, `1,15` liste demektir.
- Pencerenin altında zamanlamanın okunur hâli (ör. "Hafta içi her gün 08:30") ve sonraki üç çalışma zamanı görünür; ifade geçersizse uyarır.
- Listede her görevin zamanlaması, son çalışma sonucu ve sonraki çalışma zamanı yazar.
