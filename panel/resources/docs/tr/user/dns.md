---
title: DNS kayıtları
section: Siteler
order: 25
routes: u.dns, u.dns.zone
summary: Alan adlarının DNS kayıtlarını düzenleme: e-posta, doğrulama kodları, alt alan adları.
---
Alan adlarının DNS kayıtları: e-posta (MX, SPF, DKIM), Google ya da Microsoft doğrulama kodları, alt alan adlarını başka sunuculara yönlendirme. Değişiklikler birkaç dakika içinde yayılır.

Listede her alan adının kayıt sayısı görünür. **Kayıtları düzenle** bölgeyi açar. "Bu alan adının DNS'i bu sunucuda tutulmuyor" yazıyorsa kayıtlar alan adını aldığın firmada (ya da başka bir DNS hizmetinde) yönetilir.

## Nameserver denetimi

Bölge açılınca alan adının internette hangi nameserver'ları kullandığı denetlenir:

- **Alan adı bu sunucuyu kullanıyor:** buradaki kayıtlar geçerli.
- **Alan adı başka nameserver'ları kullanıyor:** buradaki kayıtlar etkili değil. Alan adı firmasında gösterilen nameserver'ları yaz; yayılması birkaç saat sürebilir.

## Kayıt eklemek ve düzenlemek

**Kayıt ekle** ya da kaydın **Düzenle** düğmesi:

- **Ad:** `@` alan adının kendisi; `www`, `mail` gibi bir ad alt adı belirtir.
- **Tür**, **Değer** (her satıra bir değer), **TTL**.

| Tür | Ne için |
|---|---|
| A / AAAA | Adın IPv4 / IPv6 adresi. |
| CNAME | Bu ad başka bir adın takma adı olur. Aynı adda başka kayıt olamaz. |
| MX | E-postayı hangi sunucunun alacağı: `öncelik sunucu`. |
| TXT | SPF, DKIM, DMARC, doğrulama kodları. |
| SRV | Bir hizmetin sunucusu: `öncelik ağırlık port hedef`. |
| CAA | Hangi kuruluşların SSL sertifikası verebileceği. |
| NS | Bir alt alan adını başka DNS sunucularına devretmek için. |

Alan adının kendi SOA ve NS kayıtları kilitlidir.

## Hazır kayıtlar

Bir hizmetin gerektirdiği kayıtları tek tıkla yazar: **Google Workspace (Gmail)**, **Microsoft 365 (Outlook)**, **Yandex 360**, **Bu sunucunun e-postası**, **Yalnızca Let's Encrypt sertifika verebilsin (CAA)**. Aynı ad ve türdeki eski kayıtların yerini alır; SPF birleştirilir.

> Sitenin A kaydını değiştirirsen siten başka sunucuyu gösterir. Emin değilsen değiştirme.
