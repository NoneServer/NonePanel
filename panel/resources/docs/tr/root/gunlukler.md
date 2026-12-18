---
title: Sistem günlükleri
section: Sunucu
order: 95
routes: server.logs
summary: Servislerin, çekirdeğin ve hesapların PHP'sinin kayıtlarını arama ve canlı izleme.
---
Servislerin ve çekirdeğin kayıtları (journal). En yeniler üstte.

## Filtreler

- **Kaynak:** **Tüm sistem**, **Çekirdek (kernel)**, **Servisler** (tek bir servis seçilebilir), **Hesapların PHP'si**.
- **Önem:** **hata**, **uyarı**, **önemli**, **bilgi**, **ayıklama** ve daha önemli olanlar.
- **Günlüklerde ara:** metin ara.
- **Zaman aralığı:** son 15 dakika, 1 saat, 1 gün…
- **Canlı izle:** 5 saniyede bir yeni kayıtları getirir.
- **Daha eski kayıtlar:** listenin sonundan geriye doğru yükler.

## Ne zaman bakılır

- Bir paket işlemi (PHP kurulumu, bileşen, sistem güncellemesi) "başarısız" dediğinde.
- Bir servis başlamıyorsa (servisi seç, **hata** önemiyle süz).
- Bir sitenin PHP'si hata veriyorsa (**Hesapların PHP'si**). Apache modundaki sitelerin hataları ayrıca [Apache modu](apache) sayfasındadır.

Panelde yapılan işlemlerin kaydı burada değil, [Audit kayıtları](audit)'ndadır.
