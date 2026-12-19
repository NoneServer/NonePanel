---
title: E-posta
section: Alan adları ve siteler
order: 45
routes: mail.index
summary: E-posta bileşeni, kutular, yönlendirmeler, webmail (mail.alanadı), DKIM/SPF/DMARC, gönderim sınırı ve kuyruk.
---
E-posta için önce **Servisler → Bileşenler**'den **E-posta** bileşenini kur. Birlikte kurulanlar:

- **Postfix:** e-posta alma (25) ve gönderme (465 SSL, 587 STARTTLS; yalnızca kutu parolasıyla, yalnızca kutunun kendi adresinden).
- **Dovecot:** IMAP (993, 143), POP3 (995, 110), kota, filtreler ve otomatik yanıt (Sieve).
- **Rspamd:** spam süzgeci ve DKIM imzası. Spam sayılanlar kutunun **Junk** klasörüne düşer; çok yüksek puanlılar reddedilir. ClamAV kuruluysa ekler virüs için de taranır.
- **Roundcube:** webmail, her alan adında `https://mail.alanadı`.

Kutular hesabın kendi klasöründe (`/home/hesap/mail/alanadı/kutu`) ve hesabın kimliğiyle durur: hesabın disk kotasından düşer, yedeğe girer. Siteler (PHP) ve diğer hesaplar kutuları okuyamaz.

## Kutular ve yönlendirmeler

Sayfa: **E-posta**. Hesap seç; her alan adı (ana, ek ve alt alan adları) ayrı bir kartta görünür.

- **Kutu ekle:** adres, parola (güçlü bir parola önerilir) ve kota. Parola yalnızca o an gösterilir; panelde saklanmaz. Kutu açılınca IMAP/SMTP bilgileri de gösterilir.
- **Parola**, **Kota**, **Kapat/Aç** (kapalı kutu e-posta almaya devam eder ama giriş yapamaz), **Sil** (iletiler 30 gün [Karantina](karantina)'da).
- **Yönlendirme ekle:** bir adrese gelen e-postayı bir ya da birkaç adrese (bu sunucudaki kutular ya da dış adresler, en fazla 20) iletir. Yönlendirme adresiyle yalnızca hedefi bu hesaptaki kutular gönderebilir.
- **Yönlendir** (kutu satırında): kutuya gelenleri en fazla 10 adrese de iletir; **Kutuda da bir kopyası kalsın** kapalıysa yalnızca iletir.
- **Webmail** düğmesi parola sormadan o kutunun webmail'ini açar (tek kullanımlık, 60 saniyelik bağlantı; kapalı kutu ya da askıdaki hesapta açılmaz). Kutu sahipleri parolalarını webmail'de **Ayarlar → Parola**'dan değiştirir.
- Satırda kullanım (MB, ileti sayısı) ve son bir saatte gönderilen alıcı sayısı görünür.
- Alan adında son kutu ve yönlendirme silinince **E-postayı kapat** düğmesi çıkar (DKIM anahtarı ve mail. sertifikası silinir).

## Alan adında postanın açılması

Bir alan adındaki ilk kutu ya da yönlendirmeyle o alan adında posta açılır:

- **DKIM** anahtarı üretilir (seçici `np`); alan adının DNS'i bu sunucudaysa `np._domainkey` TXT kaydı eklenir. **MX**, **mail** A, **SPF** ve **DMARC** kayıtları yoksa eklenir; var olanlara dokunulmaz.
- `mail.alanadı` için Let's Encrypt sertifikası alınır (DNS'te bu sunucuyu göstermeli). Alınamazsa kartta uyarı ve **Şimdi al** düğmesi çıkar; yenileyici günde bir yeniden dener, süresi dolmadan yeniler. Sertifika gelene kadar sunucunun kendi sertifikası kullanılır (istemciler uyarı gösterebilir).
- DNS başka yerdeyse **Bağlantı ve DNS** penceresindeki kayıtları alan adı firmasında ekle. Genel DNS'te MX başka sunucuyu gösteriyorsa kartta uyarı çıkar (e-postalar buraya gelmez).

**Bağlantı bilgileri** (Outlook, telefon): gelen `mail.alanadı` IMAP 993 SSL ya da POP3 995 SSL; giden `mail.alanadı` 465 SSL ya da 587 STARTTLS, kimlik doğrulamalı; kullanıcı adı tam e-posta adresi.

## Sınırlar

[Hesap özellikleri](ozellikler)'nde **E-posta** grubu: e-posta açık/kapalı, kutu sayısı, kutu başına en çok MB, yönlendirme sayısı, kutu başına saatlik gönderim (alıcı). -1 sınırsız. Paket için ya da tek hesap için ayarlanır; NoneCore da denetler. Saatlik sınır aşılınca e-posta geçici olarak reddedilir (istemci sonra yeniden dener): parolası çalınan bir kutunun spam göndermesini ve sunucunun IP'sinin kara listeye girmesini önler.

Hesap askıya alınınca ya da e-posta özelliği kapatılınca kutular giriş yapamaz ve gönderemez, e-posta almaya devam eder.

## Kuyruk

Sayfanın üstündeki **Kuyruk** gönderilemeyip bekleyen iletileri, nedenleriyle gösterir: **Hepsini yeniden dene**, tek tek sil ya da **Kuyruğu boşalt**.

## Teslim edilebilirlik

- Sunucunun IP'si için **ters DNS (PTR)** kaydı sunucu adını göstermeli; yoksa gönderilen e-postalar spama düşebilir (bunu barındırma firması ayarlar).
- SPF, DKIM ve DMARC kayıtları yerinde olmalı. DMARC `p=none` ile başlar; sorun yoksa `p=quarantine` yapılabilir.
- Siteler e-postayı PHP `mail()` ile ya da tercihen bir kutunun bilgileriyle SMTP (587) üzerinden gönderebilir.

CWP'den taşırken kutular iletileri ve eski parolalarıyla taşınır: [Eski sunucudan taşıma](tasima).
