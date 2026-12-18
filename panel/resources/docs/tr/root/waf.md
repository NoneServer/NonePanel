---
title: Web güvenlik duvarı (WAF)
section: Güvenlik
order: 85
routes: security.waf
summary: ModSecurity ve OWASP CRS ile sitelere gelen saldırıları izleme ve engelleme, yanlış alarmları kapatma.
---
WAF, ModSecurity ve OWASP Core Rule Set ile sitelere gelen saldırıları (SQL enjeksiyonu, XSS, dosya yolu ve komut enjeksiyonu, tarayıcı botlar) nginx'te durdurur. Panel portları WAF'ın dışındadır.

## Kurulum

WAF kurulu değilse **Kur**. Sunucuda kaynak koddan derlenir (5–10 dakika); derleme araçları iş bitince kaldırılır, siteler bu sırada çalışmaya devam eder. İlk kurulumda **yalnızca izleme** modunda açılır: birkaç gün kayıtlara bakıp yanlış alarmları kapattıktan sonra engellemeye geç.

- **WAF geçici olarak kapalı:** nginx WAF modülünü yükleyemedi (genellikle nginx güncellemesinden sonra); siteler açık. **Yeniden derle** sorunu giderir.
- **Yeni sürüm var:** ModSecurity ya da CRS'nin yeni sürümü çıktıysa **Güncelle**.

## Genel ayar

- **Mod:**
  - **Kapalı:** WAF hiçbir siteye uygulanmaz.
  - **Yalnızca izle:** saldırılar kaydedilir ama engellenmez. Yeni kurulumda önerilir.
  - **Engelle:** eşiği aşan istekler 403 ile engellenir.
- **Hassasiyet:** 1 — standart (önerilen) · 2 — sıkı (daha çok yanlış alarm)…
- **Engelleme eşiği:** her eşleşen kural isteğe puan ekler; toplam eşiği aşarsa istek engellenir. 5 — sıkı (önerilen) … 15 — gevşek. Eşiği yükseltmek yanlış alarmı azaltır ama korumayı zayıflatır; tek tek kural kapatmak daha iyidir.
- **WordPress istisnaları:** WordPress'in yönetim panelinde bilinen yanlış alarmları önler.

**Uygula**.

## Siteler

Her site genel ayarı kullanır ya da kendine özel bir mod alabilir (Kapalı / Yalnızca izle / Engelle). **Kapatılan kurallar** sütununda bu sitede devre dışı bırakılan kural numaraları görünür; **Kuralı yeniden aç** ile geri açılır. Kural numarasını (6 haneli, ör. `942100`) elle yazıp **Ekle** ile de kapatabilirsin.

## Son olaylar

Tüm siteler ya da tek site için son olaylar: zaman, site, IP, istek, kural ve sonuç (**Engellendi**, **Engellenirdi** — izleme modunda, **Kaydedildi**). **Yenile**.

**Bu sitede kapat:** kural o sitede artık uygulanmaz. Yalnızca yanlış alarm olduğundan eminsen kapat; diğer kurallar korumaya devam eder.

## Yanlış alarm nasıl anlaşılır

Bir site sahibi "formu gönderince 403 alıyorum" diyorsa olaylar listesinde o siteyi süz. Kendi IP'nden, normal bir işlemle tetiklenen olay yanlış alarmdır; kuralı o sitede kapat.
