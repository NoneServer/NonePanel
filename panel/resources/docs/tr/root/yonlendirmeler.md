---
title: Yönlendirmeler
section: Alan adları ve siteler
order: 32
routes: domains.redirects
summary: Bir alan adının tamamını ya da tek bir sayfayı başka adrese 301/302 ile yönlendirme.
---
Bir alan adının tamamını başka bir adrese taşımak ya da tek bir sayfayı yeni adresine göndermek için kullanılır. Örnek: eski alan adını yenisine taşımak, silinen bir sayfayı yeni sayfaya yönlendirmek.

## Liste

**Hesap** ve **Alan adı** seçicileriyle süz. Her satırda kaynak, hedef ve tür (**kalıcı** / **geçici**) ile kapsam yazar:

- **Tüm site, adres yolu korunur**
- **Tüm site, hedefin kendisine**
- **Yalnızca bu adres**

## Yönlendirme eklemek

1. **Yönlendirme ekle**.
2. **Hesap** ve **Alan adı** seç.
3. **Ne yönlendirilsin?**
   - **Tüm site:** alan adına gelen her istek.
   - **Tek bir adres:** yalnızca bir yol. **Yol** `/` ile başlamalı (ör. `/eski-sayfa`). Tüm siteyi yönlendirmek için yol yerine "Tüm site"yi seç.
4. **Hedef:** `https://` ile başlayan tam bir adres ya da (tek adreste) aynı site içinde `/yeni-sayfa` gibi bir yol.
5. **Adres yolunu koru** (yalnızca tüm sitede): açıksa `eski.com/hakkimizda` → `yeni.com/hakkimizda`. Kapalıysa her istek hedefin kendisine gider.
6. **Tür:**
   - **301 · kalıcı:** arama motorları yeni adresi kaydeder. Taşınma için bunu seç.
   - **302 · geçici:** kısa süreli yönlendirmeler için.
7. **Ekle**.

> 301 yönlendirmeleri tarayıcılar uzun süre hatırlar. Denerken 302 kullan, emin olunca 301'e çevir.

## Kaldırmak

**Kaldır**: adres yeniden sitenin kendi içeriğini gösterir.
