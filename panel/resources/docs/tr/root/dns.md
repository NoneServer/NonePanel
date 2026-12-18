---
title: DNS bölgeleri, kayıtlar ve nameserver'lar
section: DNS ve ağ
order: 40
routes: dns.zones, dns.zone, dns.nameservers, dns.templates
summary: Alan adlarının DNS kayıtlarını bu sunucuda tutma, kayıt düzenleme, hazır kayıtlar, nameserver ve şablon ayarları.
---
NonePanel'in DNS sunucusu (PowerDNS) alan adlarının kayıtlarını yanıtlayabilir. Bir alan adının buradaki kayıtlarının geçerli olması için alan adını aldığın firmada nameserver olarak bu sunucunun nameserver'ları yazılı olmalı.

DNS sunucusu çalışmıyorsa sayfada uyarı çıkar; [Servisler](servisler) sayfasından `pdns`'i başlat.

## İlk kurulum: nameserver'lar

**Nameserver ayarları** sekmesi (DNS bölgeleri sayfasındaki **Ayarlar** düğmesi de buraya götürür):

1. **Nameserver'lar:** bu sunucunun DNS'te görüneceği adlar ve IP'leri, ör. `ns1.ornek.com` ve `ns2.ornek.com`. **Nameserver ekle** ile çoğaltılır.
2. **Sorumlu e-posta (SOA):** DNS sorunlarında ulaşılacak adres; boşsa `hostmaster@<alan adı>`.
3. **Varsayılan TTL (saniye):** kayıtların önbellekte tutulma süresi; 3600 (1 saat) çoğu durum için uygun.
4. **Hesap ve ek alan adı açılınca DNS bölgesini kendiliğinden oluştur:** açık bırakman önerilir. Alt alan adı eklenince üst bölgeye A kaydı da eklenir; silinince kaldırılır.
5. **Kaydet**.

Nameserver'ları çalışır hale getirmek için:

1. Nameserver adları kendi alan adının altındaysa (ör. `ns1.ornek.com`), `ornek.com`'u aldığın firmanın panelinde **Child nameserver / Glue kaydı** bölümünden ns1 ve ns2 için bu sunucunun IP'sini kaydet.
2. `ornek.com`'un DNS bölgesinde `ns1` ve `ns2` için A kayıtları bu sunucunun IP'sini göstermeli (bölge buradaysa kayıt ekle).
3. Müşteri alan adlarında nameserver olarak bu adlar yazılınca kayıtlar bu sunucudan yanıtlanır.

> İki nameserver aynı IP'yi gösteriyorsa sunucu kapandığında alan adları çözülmez. Bunun için ikinci bir sunucuyu [İkincil DNS](ikincil-dns) olarak ekle.

## Kayıt şablonu

**Kayıt şablonu** sekmesi: yeni bir hesap, ek alan adı ya da DNS bölgesi açıldığında yazılacak kayıtlar (varsayılan: A, www, mail, MX, SPF, DMARC). Satırlarda **Tür**, **Ad**, **Değer** ve **TTL** (0 = varsayılan TTL) vardır. **Satır ekle**, **Varsayılanlara dön**, **Kaydet**. Var olan bölgeler değişmez.

## DNS bölgeleri

Bu sunucunun yanıtladığı alan adları. Üstte nameserver'lar yeniden hatırlatılır.

- **Alan adı ya da hesap ara.**
- Her bölgede hesap (ya da **hesaba bağlı değil**), seri numarası ve kayıt sayısı. **Kayıtlar** bölgeyi açar.
- **Bölgesi olmayan hesap alan adları:** otomatik oluşturma kapalıyken açılmış alan adları. Tıklayınca bölge şablondan oluşturulur.
- **Bölge ekle:** hesabı olmayan bir alan adı için de bölge açabilirsin. **Alan adı** ve isteğe bağlı **IP adresi** (boşsa hesabın ya da sunucunun IP'si).
- **Sil:** onay için alan adını aynen yaz. Kayıtlar sunucuda yedeklenir.

## Bir bölgenin kayıtları

Bölgeye girince üstte **nameserver denetimi** çalışır:

- **Alan adı bu sunucuyu kullanıyor:** her şey yolunda.
- **Alan adı başka nameserver'ları kullanıyor; buradaki kayıtlar etkili değil:** alan adı firmasında gösterilen adları yaz. Değişikliğin yayılması birkaç saat sürebilir. **Yeniden denetle**.
- **Alan adı internette bulunamadı ya da nameserver'ı yok.**

### Kayıt eklemek ve düzenlemek

**Kayıt ekle** ya da bir kaydın **Düzenle** düğmesi:

- **Ad:** `@` alan adının kendisi; `www` gibi bir ad alt adı belirtir. Sonu noktayla biten ad tam addır.
- **Tür** ve **Değer** (her satıra bir değer; aynı ad ve türde birden fazla değer olabilir), **TTL**.

| Tür | Ne için |
|---|---|
| A | Alan adının ya da alt adın IPv4 adresi. |
| AAAA | IPv6 adresi. |
| CNAME | Bu ad başka bir adın takma adı olur (ör. www → alan adı). Aynı adda başka kayıt olamaz. |
| MX | E-postayı hangi sunucunun alacağı: `öncelik sunucu`. Küçük sayı önce denenir. |
| TXT | Serbest metin: SPF, DKIM, DMARC, alan adı doğrulama kodları. Her satır ayrı bir TXT kaydı. |
| SRV | Bir hizmetin sunucusu: `öncelik ağırlık port hedef`. Ad, hizmet ve protokolü içerir (ör. `_sip._tcp`). |
| CAA | Bu alan adına hangi kuruluşların SSL sertifikası verebileceği: `bayrak etiket değer`. |
| NS | Bir alt alan adını başka DNS sunucularına devretmek için. Alan adının kendi NS kayıtları nameserver ayarlarından gelir ve buradan düzenlenmez. |

SOA ve alan adının kendi NS kayıtları "Nameserver ayarlarından yönetilir" olarak kilitlidir.

### Hazır kayıtlar

Bir hizmetin gerektirdiği kayıtları tek tıkla yazar: **Google Workspace (Gmail)**, **Microsoft 365 (Outlook)**, **Yandex 360**, **Bu sunucunun e-postası**, **Yalnızca Let's Encrypt sertifika verebilsin (CAA)**. Aynı ad ve türdeki eski kayıtların yerini alır; SPF birleştirilir (mevcut izinler korunur).

### Şablondan yeniden kur

Tüm kayıtlar silinir ve şablondaki varsayılan kayıtlar yazılır. Eski kayıtlar sunucuda yedeklenir. Elle eklediğin kayıtları (ör. Google doğrulama, DKIM) yeniden eklemen gerekir.

### Cloudflare'e bağlı bölgeler

Bölge [Cloudflare](cloudflare)'e bağlıysa üstte belirtilir; buradaki her değişiklik birkaç saniye içinde Cloudflare'e gönderilir. A, AAAA ve CNAME kayıtlarında **Proxy** (turuncu bulut) / **Yalnızca DNS** arasında tıklayarak geçiş yapılır.
