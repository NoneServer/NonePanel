---
title: SSL sertifikaları
section: Alan adları ve siteler
order: 31
routes: domains.ssl
summary: Let's Encrypt ile ücretsiz sertifika, otomatik SSL, joker sertifika, kendi sertifikanı yükleme ve HTTPS yönlendirmesi.
---
Her site için Let's Encrypt'ten ücretsiz sertifika alınabilir; sertifika 90 gün geçerlidir ve bitişine 30 gün kala kendiliğinden yenilenir. İstersen kendi aldığın sertifikayı da yükleyebilirsin.

Bu sayfa sitelerin sertifikalarını yönetir. Panelin kendi adresinin (4643 / 4644 portları) sertifikası [Sunucu adı](sunucu-ayarlari) sayfasındadır.

## SSL ayarları (ilk iş)

Sertifika almadan önce sayfanın üstündeki **SSL ayarları**'nı aç:

- **Sağlayıcı:**
  - **Let's Encrypt:** gerçek, tarayıcıların güvendiği ücretsiz sertifika. Normalde bunu seç.
  - **Let's Encrypt test ortamı:** denemeler için; tarayıcı güvenmez ama hız sınırı yok.
  - **Özel ACME sunucusu:** kurum içi CA ya da başka bir sağlayıcı. **ACME dizin adresi** ve isteğe bağlı **Güvenilen CA dosyası** gerekir.
- **Otomatik SSL:** açıkken (varsayılan) sertifikası olmayan alan adlarına, bu sunucuyu gösterdikleri anda kendiliğinden sertifika alınır (aşağıda).
- **E-posta:** sağlayıcı önemli duyuruları ve süre uyarılarını bu adrese gönderir. **Zorunlu.** Hiç girilmediyse ilk hesap ya da alan adı eklenirken yöneticinin e-posta adresi yazılır; buradan değiştirebilirsin.

Bu ayarlar tüm hesaplar için ortaktır.

## Otomatik SSL

Hesap ya da alan adı ekleyince, hesabın IP'si değişince ve ayrıca saatte bir, sertifikası olmayan her alan adı denetlenir:

- Alan adı (Let's Encrypt'te internetteki DNS'e göre) bu sunucuyu gösteriyorsa sertifika birkaç dakika içinde alınır; `www` de bu sunucuyu gösteriyorsa sertifikaya eklenir.
- Göstermiyorsa Let's Encrypt'e hiç gidilmez (hız sınırı boşa harcanmaz); satırda **Otomatik SSL bekliyor** yazar. DNS yayılınca kendiliğinden alınır.
- Let's Encrypt reddederse hata satırda görünür ve aynı alan adı 6 saat sonra yeniden denenir.
- Sertifikasını elle **kaldırdığın** alan adına otomatik SSL dokunmaz; yeniden almak için **Let's Encrypt ile al**'a bas.
- Askıdaki hesaplar atlanır. Kapatmak için **SSL ayarları → Otomatik SSL** işaretini kaldır.

## Liste ve filtreler

Filtreler: **Tümü**, **Sertifikasız**, **Yakında doluyor**, **Sorunlu**. **Alan adı ara** ile tek siteyi bul.

Her sitenin sertifika durumu:

| Durum | Anlamı |
|---|---|
| Geçerli · n gün | Sertifika var, n gün geçerli. |
| n gün kaldı | Bitişe az kaldı; otomatik yenileme açıksa yenilenecek. |
| Sertifika yok | Site yalnızca HTTP ile açılıyor; tarayıcılar "güvenli değil" uyarısı gösterir. |
| Süresi dolmuş | Sertifika geçersiz, yenile. |
| Yenileme başarısız | Son otomatik yenileme olmadı; **Son deneme** satırındaki hatayı oku. |
| Sertifika dosyası yok | Kayıt var ama dosya diskte yok; yeniden al. |
| Joker sertifika (alanadi.com) | Alt alan adı kendi sertifikası yerine joker sertifikayı kullanıyor. |

Sertifikanın türü **Otomatik (ACME)** ya da **Yüklenen sertifika** olarak yazar.

## Let's Encrypt ile sertifika almak

1. Sitenin satırında **Let's Encrypt ile al**'a bas.
2. Pencerede ön koşullar yazar:
   - Alan adının DNS kaydı (A / AAAA) bu sunucuyu göstermeli; önce bu denetlenir.
   - Sunucunun 80 portu internete açık olmalı (doğrulama bu porttan yapılır).
   - `www` kaydı bu sunucuyu göstermiyorsa sertifikadan otomatik çıkarılır.
3. **Sertifika al**. "Alınıyor…" 1 dakikayı bulabilir. Bitince geçerlilik tarihi yazar.

Hata alırsan genellikle DNS henüz yayılmamıştır ya da 80 portu kapalıdır ([Güvenlik duvarı](guvenlik-duvari)).

### Joker sertifika

Birincil alan adlarında **joker sertifika** (`*.ornek.com`) seçeneği vardır. Tüm alt alan adlarını tek sertifikayla kapsar; kendi sertifikası olmayan alt alan adları bunu kullanır.

- DNS doğrulamasıyla alınır: alan adının DNS'i **bu sunucuda** (ya da bağlı [Cloudflare](cloudflare)'da) olmalı.
- 80 portu ve A kaydı gerekmez.
- 1–3 dakika sürebilir.

## Sertifika seçenekleri

- **HTTPS'e yönlendir:** HTTP ile gelen ziyaretçileri HTTPS'e yönlendirir. Sertifika aldıktan sonra açman önerilir.
- **Otomatik yenile:** yalnızca Let's Encrypt sertifikalarında. Kapatırsan sertifikayı kendin yenilemelisin.
- **Yenile:** sertifikayı hemen yeniler.

## Kendi sertifikanı yüklemek

**Sertifika yükle**'ye bas ve PEM biçiminde yapıştır:

- **Sertifika (CRT)**
- **Özel anahtar (KEY)**
- **Ara sertifikalar (CA bundle)** — isteğe bağlı ama çoğu sağlayıcıda gerekir.

Yüklenen sertifika otomatik yenilenmez; bitmeden yenisini yükle.

## Sertifikayı kaldırmak

**Sertifikayı kaldır**: site yalnızca HTTP ile yayınlanır. HTTPS yönlendirmesi açık olduysa ziyaretçilerin tarayıcısı bir süre (HSTS nedeniyle) siteyi açmayabilir; kaldırmak yerine yeniden sertifika almak daha iyidir.

## Kendi sertifikan (ücretli, OV, EV)

Başka bir firmadan sertifika alacaksan (kurumsal OV, EV ya da joker) sitenin satırında **Kendi sertifikan (CSR)** düğmesine tıkla:

1. **CSR oluştur:** ülke kodu (TR), il, ilçe ve OV/EV için kurum adını yaz. Oluşan CSR'yi kopyalayıp sertifika firmasına ver. Özel anahtar sunucuda üretilir ve sunucudan çıkmaz.
2. **Sertifikayı kur:** firmadan gelen sertifikayı (.crt) ve ara sertifikaları (CA bundle) yapıştır, **Sertifikayı kur**. CSR'yi panelde oluşturduysan anahtar istenmez. Sertifikan ve anahtarın zaten elindeyse 1. adımı atla ve anahtarı da yapıştır.

Bu sertifika otomatik yenilenmez; süresi dolmadan firmadan yenisini alıp aynı yerden kurarsın.
