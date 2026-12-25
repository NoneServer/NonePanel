---
title: Ters DNS (PTR)
section: DNS ve ağ
order: 43
routes: dns.ptr
summary: IP adreslerinin ters kayıtlarını denetleme ve düzenleme.
---
Ters kayıt (PTR), bir IP adresinin hangi ada ait olduğunu söyler. E-posta sunucuları gönderen IP'nin ters kaydına bakar; ters kayıt yoksa ya da sunucu adıyla uyuşmuyorsa giden e-postalar spam'e düşer ya da reddedilir.

Sayfa açılınca sunucunun IP'lerinin internetteki ters kayıtları denetlenir. Her IP için:

- **İnternetteki ters kayıt** ve durum: **ad bu IP'ye çözülüyor** / **çözülmüyor**, **sunucu adıyla aynı** / **farklı**, ya da **Ters kayıt yok**.
- **özel ağ** etiketli adreslerin (192.168.x.x gibi) internette ters kaydı olmaz.

**Yeniden denetle** denetimi tekrarlar.

## Ters kaydı düzeltmek

Ters kaydı çoğunlukla **IP'yi veren sağlayıcı** (sunucu firması) yönetir. Sağlayıcının panelinde "Reverse DNS / PTR" bölümünden IP için sunucunun adını (hostname, ör. `sunucu.ornek.com`) yaz. Bu ad da A kaydıyla aynı IP'yi göstermeli.

[E-posta](eposta) sayfası da e-postanın çıktığı IP'nin ters kaydını denetler ve sorun varsa uyarır. Sağlayıcı ters kayıt vermiyorsa e-postayı [dış SMTP ile gönderim](eposta) ayarıyla Gmail, Brevo, Amazon SES gibi bir servis üzerinden gönderebilirsin.

Sağlayıcı IP bloğunun ters bölgesini bu sunucuya devrettiyse **Bu sunucuda yönet** ile ters bölge burada açılır ve **Düzenle** ile **Ters kayıt adı** yazılıp kaydedilir.
