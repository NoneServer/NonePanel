---
title: Alan adları ve alt alan adları
section: Alan adları ve siteler
order: 30
routes: domains.index, domains.subs
summary: Hesaplara ek alan adı ve alt alan adı ekleme, klasör değiştirme ve kaldırma.
---
Her hesabın bir **birincil** alan adı vardır (hesap açarken girilen). Buna ek olarak **ek alan adları** ve **alt alan adları** eklenebilir. Her biri ayrı bir sitedir ve aynı hesap kullanıcısı, aynı PHP ayarlarıyla, kendi klasöründen yayınlanır.

Sayfanın iki sekmesi var: **Alan adları** ve **Alt alan adları**.

## Liste

- **Hesap** seçiciyle tek bir hesabın sitelerini, **Alan adı ara** ile belirli bir alan adını bul.
- Her satırda alan adı, türü (**birincil**, **ek alan adı**, **alt alan adı**), klasörü ve durumu görünür.
- Hesabın sınırı üstte yazar (ör. 2/5, **Sınırsız**). Sınır dolduysa [Hesap özellikleri](ozellikler)'nden artır.

Durum etiketleri:

| Etiket | Anlamı |
|---|---|
| özel klasör | Site varsayılan klasör yerine seçilmiş bir klasörden yayınlanıyor. |
| yönlendiriliyor / n yönlendirme | Siteye tanımlı yönlendirme var ([Yönlendirmeler](yonlendirmeler)). |
| hesap askıda | Hesap askıya alınmış; site "askıda" sayfası gösteriyor. |
| klasör yok | Sitenin klasörü diskte yok. [Tutarlılık denetimi](tutarlilik) sayfasından **Onar** ile düzeltilebilir. |

Satır düğmeleri: **Yönlendir** ([Yönlendirmeler](yonlendirmeler)), **Web sunucusu kuralları** ([Web sunucusu kuralları](kurallar)), **Düzenle** (klasör), **Kaldır**.

## Ek alan adı eklemek

1. **Alan adı ekle**'ye bas.
2. **Hesap** seç.
3. **Alan adı** yaz (ör. `ornek.com`). Türkçe karakterli alan adları için punycode (`xn--…`).
4. **www ile de yayınla** işaretliyse `www.ornek.com` da aynı siteyi açar.
5. **Klasör:** **Otomatik** seçersen `/home/<hesap>/<alan adı>/public_html` oluşturulur. **Özel klasör** seçersen `public_html` içinde (cPanel'deki gibi, ör. `public_html/blog`) ya da alan adı adlı bir klasörde olmalı. Klasör yoksa oluşturulur; varsa içindeki dosyalar korunur.
6. **Ekle**.

Eklenince sitenin hazır olduğu, dosyaların SFTP ile hangi klasöre yükleneceği yazar. Buradan doğrudan **SSL sertifikası al**'a geçebilirsin.

> Sitenin açılması için alan adının DNS kaydı (A / AAAA) bu sunucunun IP'sini göstermeli. DNS bu sunucudaysa kayıtlar otomatik oluşturulur ([DNS](dns)).

## Alt alan adı eklemek

**Alt alan adları** sekmesinde **Alt alan adı ekle**: hesabı ve hesabın alan adını seç, alt alan adının ön ekini yaz (ör. `blog` → `blog.ornek.com`). Yalnızca küçük harf, rakam ve tire kullanılabilir; tireyle başlayıp bitemez. `www` alt alan adı olarak eklenemez; alan adıyla birlikte yayınlanır. Klasör seçimi ek alan adındaki gibidir.

## Klasörü değiştirmek

**Düzenle** ile sitenin klasörünü değiştirebilirsin. Site yeni klasörden yayınlanır; eski klasördeki dosyalar **taşınmaz ve silinmez**.

## Kaldırmak

**Kaldır**: site yayından kalkar; sertifikası ve yönlendirmeleri silinir. Hesabın kendisi ve diğer siteleri etkilenmez. Onay için alan adını aynen yazman gerekir.

- **Klasörünü de kaldır** işaretlersen klasör [Karantina](karantina)'ya taşınır ve saklama süresi dolunca silinir.
- İşaretlemezsen dosyalar hesapta kalır.

Birincil alan adı buradan kaldırılamaz; hesabın kendisiyle birlikte silinir.
