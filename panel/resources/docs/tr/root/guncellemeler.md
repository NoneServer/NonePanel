---
title: Sistem güncellemeleri
section: Sunucu
order: 92
routes: updates.index
summary: İşletim sistemi ve paket güncellemelerini denetleme, kurma ve geçmiş.
---
İşletim sistemi ve kurulu paketlerin (dnf) güncellemeleri.

## Durum

- **Son denetim** ve **Şimdi denetle** (depolar okunur; yavaş bağlantıda birkaç dakika sürebilir).
- **Bekleyen** güncelleme sayısı, **Güvenlik güncellemesi** sayısı.
- **Yeniden başlatma:** **Gerekiyor →** (tıklayınca [Güç](sunucu-ayarlari) sayfası açılır) ya da **Gerekmiyor**. Çekirdek güncellemesi varsa kurulunca yeniden başlatma gerekir.

## Kurmak

- **Yalnızca güvenlik:** yalnızca güvenlik güncellemeleri. Düzenli olarak yapman önerilir.
- **Tümünü güncelle:** bütün paketler.

Arka planda çalışır, birkaç dakika sürebilir. Güncellenen servisler (ör. web sunucusu, PHP) kısa süreliğine yeniden başlayabilir. İlerleme aşamaları: Hazırlanıyor → Paketler indiriliyor → Paketler kuruluyor → Kurulum doğrulanıyor. Sayfadan ayrılabilirsin; bitince bildirim gelir. **Bu sırada sunucuyu yeniden başlatma.** Hata olursa [Günlükler](gunlukler)'e bak.

## Paketler

Bekleyen paketlerin listesi; **Tümü** / **Güvenlik** filtreleri. Güvenlik güncellemeleri **güvenlik** etiketlidir.

## Geçmiş

dnf işlem geçmişi: tarih ve tür (**Kurulum**, **Kaldırma**, **Güncelleme**, **Yeniden kurulum**, **Sürüm düşürme**, **Eskiyen paket**) ile paket sayısı.

Bekleyen güncellemeler [Genel bakış](genel-bakis)'ta da görünür ve oradan da kurulabilir.
