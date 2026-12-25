---
title: Alan adları ve SSL
section: Siteler
order: 20
routes: u.domains
summary: Ek alan adı ve alt alan adı ekleme, klasör, kaldırma; ücretsiz SSL sertifikası ve HTTPS yönlendirmesi.
---
Birincil alan adın, ek alan adların ve alt alan adların. Her biri kendi klasöründen yayınlanır. Üstte paketindeki sınırlar yazar (ör. "Ek alan adı: 1 / 3 · Alt alan adı: 2 / 10"); dolarsa hizmet sağlayıcınla görüş.

## Ek alan adı eklemek

1. **Alan adı ekle**.
2. **Alan adı** (ör. `ornek.com`; Türkçe karakterli alan adları için punycode `xn--…`).
3. **www ile de açılsın** (önerilir).
4. **Klasör:** boş bırakırsan otomatik oluşturulur; istersen `public_html/blog` gibi bir klasör seç. Klasör varsa içindeki dosyalar korunur.
5. **Kaydet**.

Alan adının DNS kayıtları bu sunucuyu göstermeli: alan adını aldığın firmada nameserver olarak bu sunucunun nameserver'larını yaz (hizmet sağlayıcın verir).

## Alt alan adı eklemek

**Alt alan adı ekle**: alan adını seç, ön eki yaz (ör. `blog` → `blog.ornek.com`). Yalnızca küçük harf, rakam ve tire; tireyle başlayıp bitemez. `www` alt alan adı olarak eklenemez. Klasör seçimi ek alan adındaki gibidir.

## Düzenlemek ve kaldırmak

- **Düzenle:** klasörü değiştirir. Site yeni klasörden yayınlanır; eski dosyalar taşınmaz ve silinmez.
- **Kaldır:** site yayından kalkar. Onay için alan adını yaz. **Klasörünü de kaldır** işaretlersen klasör bir süre karantinada saklanıp silinir; işaretlemezsen dosyalar hesabında kalır.

Birincil alan adı kaldırılamaz. **klasör yok** etiketi görürsen sitenin klasörü silinmiştir; yeniden oluştur ya da hizmet sağlayıcınla görüş.

## SSL sertifikası

Her alan adının satırında SSL durumu yazar.

- **SSL sertifikası yok:** site yalnızca `http://` ile açılır ve tarayıcılar "güvenli değil" der. **Ücretsiz SSL al** → Let's Encrypt'ten ücretsiz sertifika alınır (birkaç saniye) ve süresi dolmadan kendiliğinden yenilenir. Alan adının DNS kaydı bu sunucuyu göstermeli. **www için de** seçeneği. Sunucuda otomatik SSL açıksa (varsayılan) alan adın bu sunucuyu gösterdiği anda sertifika kendiliğinden alınır; düğmeye basmana gerek kalmaz.
- **Joker sertifika (\*.alanadi):** tüm alt alan adlarını kapsar. Alan adının DNS'i bu sunucuda olmalı; 1–3 dakika sürebilir.
- Sertifika varken: geçerlilik tarihi, **HTTPS'e yönlendir** (önerilir; HTTP ile geleni HTTPS'e yönlendirir), **Otomatik yenile**, **Yenile**, **Kaldır**.
- Alt alan adı "joker sertifikasıyla korunuyor" yazıyorsa ayrı sertifikaya gerek yoktur; istersen **Kendi sertifikasını al**.

Sertifika alınamıyorsa genellikle DNS henüz bu sunucuyu göstermiyordur; birkaç saat bekleyip yeniden dene.

## Kendi sertifikan (ücretli, OV, EV)

Başka bir firmadan sertifika alacaksan (kurumsal OV, EV ya da joker) alan adının satırında **Kendi sertifikan** düğmesine tıkla:

1. **CSR oluştur:** ülke kodu (TR), il, ilçe ve OV/EV için kurum adını yaz. Oluşan CSR'yi kopyalayıp sertifika firmasına ver. Özel anahtar sunucuda üretilir ve sunucudan çıkmaz.
2. **Sertifikayı kur:** firmadan gelen sertifikayı (.crt) ve ara sertifikaları (CA bundle) yapıştır, **Sertifikayı kur**. CSR'yi panelde oluşturduysan anahtar istenmez. Sertifikan ve anahtarın zaten elindeyse 1. adımı atla ve anahtarı da yapıştır.

Bu sertifika otomatik yenilenmez; süresi dolmadan firmadan yenisini alıp aynı yerden kurarsın.
