---
title: Zamanlanmış görevler (root cron)
section: Sunucu
order: 94
routes: server.cron
summary: Sunucuda root olarak belirli zamanlarda çalışan komutlar.
---
Sunucuda **root olarak** belirli zamanlarda çalışan komutlar (cron). Yedekleme, temizlik ya da bakım betikleri için. Komut root olarak çalışır; yalnızca güvendiğin komutları ekle.

Müşterilerin kendi görevleri ayrıdır: müşteri panelinde, hesap kullanıcısıyla ve kafeste çalışır.

## Görev eklemek

1. **Görev ekle**.
2. **Ne zaman?**
   - **Birkaç dakikada bir** → kaç dakikada bir.
   - **Her saat** → saatin kaçıncı dakikası.
   - **Her gün** → saat.
   - **Her hafta** → gün ve saat.
   - **Her ay** → ayın günü (1–28 arası; her ay çalışması için) ve saat.
   - **Özel cron ifadesi** → `dakika saat gün ay haftanın-günü` (ör. `30 2 * * 1-5` = hafta içi 02:30). `@reboot` sunucu her açıldığında çalışır.
3. **Komut:** tek satır olmalı ve `%` içermemeli; gerekirse komutu bir betik dosyasına yaz (ör. `/usr/local/bin/yedek.sh`).
4. **Etiket** (isteğe bağlı, ör. "Gece yedeği"), doğrulama kodu → **Ekle**.

## Liste

Her görevde zaman (okunur biçimde, ör. "Hafta içi her gün 02:30"), komut ve etiket. **Durdur / Etkinleştir** görevi silmeden açıp kapatır; **Sil** kaldırır.

**Sistem görevleri:** paketlerin kurduğu görevler (`/etc/cron.d`); salt okunurdur, bilgi için gösterilir.
