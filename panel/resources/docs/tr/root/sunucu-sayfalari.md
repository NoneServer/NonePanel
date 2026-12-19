---
title: Sunucu sayfaları (hata, karşılama, site yok)
section: Sunucu
order: 94
routes: server.pages
summary: Ziyaretçilerin gördüğü hata sayfaları, yeni site karşılama sayfası ve sunucu adında görünen "site yok" sayfasını düzenleme.
---
**Sunucu işlemleri → Sunucu sayfaları**, NonePanel'in ziyaretçilere gösterdiği sayfaları düzenler:

| Sayfa | Ne zaman görünür |
|---|---|
| Yeni site karşılama sayfası | Yeni açılan her sitenin `public_html/index.html` dosyası; site sahibi kendi dosyalarını yükleyene kadar |
| Bu adreste site yok | Sunucu adı, IP adresi ya da sunucuda tanımlı olmayan bir alan adıyla gelindiğinde |
| 404, 403, 50x | nginx'in kendi ürettiği hatalarda (uygulamaların kendi hata sayfalarına dokunulmaz) |
| Askıya alınmış site | Askıya alınan hesabın tüm alan adlarında |
| Panel yanıt vermiyor | Panelin PHP servisi çalışmadığında panel adresinde |

Soldan bir sayfa seç. Üç sekme var:

- **Düzenle ve önizle:** HTML'i düzenle, sağda anında önizle. Önizlemede alan adı ve hata kodu yerine örnek değerler görünür.
- **Yayındaki sayfa:** şu an ziyaretçilerin gördüğü sayfa.
- **Varsayılan sayfa:** NonePanel'in varsayılan sayfası.

**Kaydet ve yayınla** sayfayı hemen yayına alır. Özel sayfalar listede **özel** etiketiyle görünür; NonePanel güncellemeleri özel sayfanın üzerine yazmaz. **Varsayılana dön** özel sayfayı siler. **Varsayılanı düzenleyiciye yükle** varsayılan sayfayı düzenleyiciye getirir, kendi sayfanı ona göre yazmak için başlangıç olur.

## Yazarken

- Tek dosya HTML yaz; CSS'i `<style>` ile sayfanın içine koy. JavaScript ve dış dosyalar sitenin güvenlik ayarlarına takılabilir.
- Karşılama sayfasında `{{alan_adi}}` yazdığın yere sitenin alan adı gelir.
- Diğer sayfalarda istenen alan adı için `<!--# echo var="host" -->`, hata kodu için `<!--# echo var="status" -->` kullanabilirsin.

## Mevcut sitelere uygulamak

Karşılama sayfasını kaydederken **Hâlâ karşılama sayfasını gösteren mevcut sitelere de uygula** işaretliyse, `index.html`'i hâlâ NonePanel karşılama sayfası olan siteler de güncellenir. Kendi dosyasını yüklemiş sitelere dokunulmaz. Müşteriler kendi siteleri için hata sayfalarını kendi panellerindeki **IP engelleme ve hata sayfaları** sayfasından ayrıca belirleyebilir.
