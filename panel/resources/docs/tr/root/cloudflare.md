---
title: Cloudflare
section: DNS ve ağ
order: 44
routes: dns.cloudflare
summary: Bölgeleri Cloudflare'e bağlama, turuncu bulut, SSL modu, önbellek ve gerçek ziyaretçi IP'si.
---
Alan adını Cloudflare'e bağlarsan kayıtları burada yönetmeye devam edersin; her değişiklik Cloudflare'e kendiliğinden gönderilir. Turuncu bulutla trafiği Cloudflare üzerinden geçirebilir, SSL modunu ve önbelleği buradan ayarlayabilirsin.

## 1. API anahtarı eklemek

Global API Key değil, yalnızca gerekli izinleri olan bir anahtar (token) kullan.

1. [dash.cloudflare.com/profile/api-tokens](https://dash.cloudflare.com/profile/api-tokens) adresini aç → **Create Token** → en alttaki **Create Custom Token** → **Get started**.
2. Ad: `NonePanel`. Permissions bölümüne şu satırları ekle:
   - Zone → Zone → Read
   - Zone → DNS → Edit
   - Zone → Zone Settings → Edit
   - Zone → Cache Purge → Purge
   - İsteğe bağlı, panelden Cloudflare'de yeni bölge açabilmek için: Zone → Zone → Edit ve Account → Account Settings → Read
3. Zone Resources: **Include → All zones** (ya da yalnızca bağlayacağın alan adları). Gerisini olduğu gibi bırak → **Continue to summary** → **Create Token**.
4. Panelde **Anahtar ekle**: **Ad** ve **API anahtarı (token)** yapıştır → **Doğrula ve ekle**. Cloudflare anahtarı bir daha göstermez; sunucuda yalnızca root okuyabilir.

## 2. Alan adı bağlamak

1. **Alan adı bağla**, anahtarı seç. Listede alan adının durumu görünür (bu sunucuda DNS bölgesi yoksa bağlanamaz).
2. **Bağla** (Cloudflare'de bölge varsa) ya da **Cloudflare'de oluştur ve bağla**.
3. Bağlanınca buradaki kayıtlar Cloudflare'e gönderilir. Cloudflare'de aynı ad ve türde kayıt varsa buradakiyle değiştirilir; Cloudflare'de elle eklenmiş diğer kayıtlara dokunulmaz.
4. Alan adı firmasında nameserver olarak Cloudflare'in verdiği adları yaz (bölge sayfasında gösterilir). Cloudflare alan adını etkinleştirene kadar durum **bekliyor**'dur.

Durumlar: **etkin**, **bekliyor**, **hazırlanıyor**, **taşınmış**, **kapalı**.

## Bağlı alan adı düğmeleri

- **Şimdi eşitle:** bekleyen değişiklikleri hemen gönderir. **Son eşitleme** zamanı ve değişiklik sayısı yazar.
- **Ayarlar:**
  - **SSL/TLS modu:** Kapalı, Esnek (sunucuya HTTP), Tam, **Tam (katı) — önerilen**. Sunucuda geçerli bir sertifika varsa (Let's Encrypt) "Tam (katı)" seç; "Esnek" yönlendirme döngüsüne yol açabilir.
  - **Her zaman HTTPS:** HTTP istekleri Cloudflare'de HTTPS'e yönlendirilir.
  - **Otomatik HTTPS dönüştürme:** sayfadaki `http://` bağlantıları mümkünse `https://` yapılır.
  - **En düşük TLS sürümü:** 1.2 önerilir.
  - **Geliştirme modu:** önbelleği 3 saat atlar; tasarım değişikliklerini hemen görmek için.
  - **Önbelleği temizle:** Cloudflare'deki tüm kopyalar silinir.
- **Bağlantıyı kes:** eşitleme durur. Cloudflare'deki kayıtlar silinmez; alan adı Cloudflare nameserver'larını kullanıyorsa buradaki değişiklikler artık yansımaz.

Turuncu bulutu (proxy) kayıt bazında bölgenin kayıt sayfasından açıp kapatırsın ([DNS](dns)).

## Gerçek ziyaretçi IP'si

Turuncu bulut açıkken siteye gelen istekler Cloudflare'in adreslerinden gelir. Bu ayar açıkken sitelerin günlüklerinde ve PHP'de ziyaretçinin gerçek IP'si görünür (yalnızca Cloudflare'in kendi adreslerinden gelen başlığa güvenilir; adres listesi haftalık güncellenir). Ülke engelleme de Cloudflare uçlarını 80/443'te engellemez.

## Anahtarı kaldırmak

**Anahtarı kaldır**: anahtar sunucudan silinir. Cloudflare'de de geçersiz kılmak için Cloudflare → Profil → API Tokens'tan sil.
