---
title: Yönlendirmeler
section: Siteler
order: 21
routes: u.redirects
summary: Bir alan adının tamamını ya da tek bir sayfayı başka adrese 301/302 ile yönlendirme.
---
Bir alan adının tamamını başka bir adrese taşımak ya da tek bir sayfayı yeni adresine göndermek için. Örnek: eski alan adını yenisine taşımak, silinen bir sayfayı yeni sayfaya yönlendirmek.

## Yönlendirme eklemek

1. **Yönlendirme ekle**, **Alan adı** seç.
2. **Ne yönlendirilsin?**
   - **Tüm site:** alan adına gelen her istek.
   - **Tek bir adres:** **Yol** `/` ile başlamalı (ör. `/eski-sayfa`).
3. **Hedef:** `https://` ile başlayan tam adres ya da (tek adreste) `/yeni-sayfa` gibi bir yol.
4. **Adres yolunu koru** (tüm sitede): açıksa `eski.com/hakkimizda` → `yeni.com/hakkimizda`; kapalıysa her istek hedefin kendisine gider.
5. **Tür:** **301 · kalıcı** (arama motorları yeni adresi kaydeder; taşınma için) ya da **302 · geçici**.
6. **Ekle**.

> 301 yönlendirmelerini tarayıcılar uzun süre hatırlar. Denerken 302 kullan, emin olunca 301'e çevir.

**Kaldır**: adres yeniden sitenin kendi içeriğini gösterir.
