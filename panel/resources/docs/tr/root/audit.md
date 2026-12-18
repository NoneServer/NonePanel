---
title: Audit kayıtları
section: Araçlar
order: 104
routes: audit.index
summary: Panelden, asistandan, API'den ve komut satırından yapılan her işlemin kaydı.
---
NoneCore'a giden her işlemin kaydı: kim, ne zaman, hangi kanaldan, hangi işlemi yaptı ve sonuç ne oldu. Kayıtlar değiştirilemez.

## Filtreler

- **Alan:** işlem grubu (hesaplar, alan adları, DNS, güvenlik…).
- **Sonuç:** **Başarılı**, **Başarısız**, **Reddedildi** (yetki ya da doğrulama nedeniyle yapılmadı).
- **Ara:** hesap, alan adı, kullanıcı, işlem adı.
- **Daha eski kayıtlar** listenin sonundan geriye doğru yükler.

## Kayıt satırı

Zaman, işlemi yapan, işlem ve sonuç. İşlemi yapan şunlardan biri olabilir:

- Yönetici (e-postası). Asistan üzerinden yapıldıysa "· AI", MCP ile yapıldıysa "· MCP" eki.
- Müşteri (hesap adı). Yönetici "Müşteri paneline gir" ile yaptıysa yöneticinin kimliği de yazılır.
- **zamanlayıcı:** otomatik işler (yedek, yenileme, tarama…).
- **sunucudan (root komut satırı):** sunucuda `nonecore call …` ile yapılanlar.

**tekrar** etiketi, aynı isteğin yeniden gönderildiğini (ve ikinci kez yapılmadığını) gösterir.

Sunucu servislerinin teknik günlükleri için [Sistem günlükleri](gunlukler)'ne bak.
