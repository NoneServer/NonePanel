---
title: E-posta
section: Alan adları ve siteler
order: 45
routes: mail.index
summary: E-posta bileşeni, kutular, yönlendirmeler, webmail (mail.alanadı), DKIM/SPF/DMARC, gönderim sınırı, kuyruk, ters DNS uyarısı, dış SMTP ile gönderim ve Google Workspace / Microsoft 365 ile kullanım.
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

## Google Workspace, Microsoft 365 ya da başka bir sağlayıcı

Kutular bu sunucuda değil de Google Workspace, Microsoft 365, Zoho gibi bir sağlayıcıda olacaksa, alan adının kartında **Google / Microsoft kullan**'a bas (alan adında burada kutu ya da yönlendirme yoksa görünür):

- **Google Workspace:** MX kaydı `smtp.google.com` olur, SPF'e `include:_spf.google.com` eklenir.
- **Microsoft 365:** MX kaydı Microsoft 365 yönetim merkezindeki değer olur (önerilen değer `alanadi-com.mail.protection.outlook.com`, çoğu kiracıda doğrudur), SPF'e `include:spf.protection.outlook.com`, ayrıca `autodiscover` kaydı eklenir.
- **Başka sağlayıcı:** sağlayıcının verdiği MX kayıtları ve isteğe bağlı SPF eklentisi (ör. `include:zoho.eu`).

Alan adının DNS'i bu sunucudaysa kayıtlar kendiliğinden güncellenir; sunucunun e-posta programı kayıtları (autoconfig, SRV) kaldırılır. DNS başka yerdeyse kartta alan adı firmasında yapılacak kayıtlar listelenir. Bundan sonra:

- Bu alan adına gelen e-posta sağlayıcıya gider; bu sunucudaki sitelerin o adreslere gönderdikleri de.
- Burada o alan adı için kutu ya da yönlendirme açılmaz.
- Sitelerin bu alan adıyla gönderdiği e-postalar için SPF'teki `a` korunur.
- **DKIM**'i sağlayıcının panelinde aç ve verdiği kaydı DNS'e ekle (Google: `google._domainkey` TXT; Microsoft: iki CNAME).

**Sağlayıcıyı değiştir** ile başka sağlayıcıya geçilir (eski SPF eklentisi çıkarılır). **Sunucunun e-postasını kullan** MX'i yeniden `mail.alanadı` yapar, sağlayıcının SPF eklentisini çıkarır ve e-posta programı kayıtlarını geri ekler; ardından burada kutu açılabilir. Sağlayıcıdaki iletileri önce taşı.

## Sınırlar

[Hesap özellikleri](ozellikler)'nde **E-posta** grubu: e-posta açık/kapalı, kutu sayısı, kutu başına en çok MB, yönlendirme sayısı, kutu başına saatlik gönderim (alıcı). -1 sınırsız. Paket için ya da tek hesap için ayarlanır; NoneCore da denetler. Saatlik sınır aşılınca e-posta geçici olarak reddedilir (istemci sonra yeniden dener): parolası çalınan bir kutunun spam göndermesini ve sunucunun IP'sinin kara listeye girmesini önler.

Hesap askıya alınınca ya da e-posta özelliği kapatılınca kutular giriş yapamaz ve gönderemez, e-posta almaya devam eder.

## Kuyruk

Sayfanın üstündeki **Kuyruk** gönderilemeyip bekleyen iletileri, nedenleriyle gösterir: **Hepsini yeniden dene**, tek tek sil ya da **Kuyruğu boşalt**.

## Teslim edilebilirlik

- Sunucunun IP'si için **ters DNS (PTR)** kaydı sunucu adını göstermeli; yoksa Gmail, Outlook ve Hotmail iletileri reddeder (`450 4.7.25 … cannot find your hostname`) ya da istenmeyenlere atar. Bunu barındırma firması ayarlar. E-posta sayfası, e-postanın çıktığı IP'nin ters kaydını denetler ve sorun varsa sayfanın üstünde uyarır: kayıt yok, bu IP'ye çözülmüyor ya da sunucu adıyla aynı değil. Uyarıda sağlayıcıdan istemen gereken kayıt (`IP → sunucu adı`) yazar; **Yeniden denetle** düzelttikten sonra tekrar bakar. Ayrıntı: [Ters DNS](ters-dns).
- SPF, DKIM ve DMARC kayıtları yerinde olmalı. DMARC `p=none` ile başlar; sorun yoksa `p=quarantine` yapılabilir.
- Siteler e-postayı PHP `mail()` ile ya da tercihen bir kutunun bilgileriyle SMTP (587) üzerinden gönderebilir.

## Dış SMTP ile gönderim

Sağlayıcın ters kayıt vermiyorsa ya da iletiler yine de istenmeyenlere düşüyorsa, e-postayı doğrudan sunucudan değil güvenilir bir servis üzerinden gönderebilirsin. Sayfadaki **Dış SMTP ile gönderim** kartında **Ayarla**:

- **Servis:** Gmail / Google Workspace, Microsoft 365, Brevo, Amazon SES, Mailgun, SendGrid, Zoho Mail ya da **Özel SMTP**. Seçince sunucu adresi ve port dolar (Amazon SES ve Mailgun'da bölgene göre değiştir).
- **Kullanıcı adı** ve **parola**. Gmail'de hesapta 2 adımlı doğrulama açık olmalı ve parola yerine bir **uygulama şifresi** girilir. SendGrid'de kullanıcı adı `apikey`'dir. Amazon SES'te SMTP kimlik bilgileri SES panelinden oluşturulur.
- **Hangi e-postalar?** **Sunucudan çıkan tüm e-posta** ya da **yalnızca seçtiğin alan adları** (ör. bir müşterinin alan adı kendi Google Workspace'inden gider, diğerleri doğrudan sunucudan).
- **Dene ve kaydet:** panel servise şifreli bağlanıp kullanıcı adı ve parolayı dener; kabul edilmezse ayar kaydedilmez ve servisin yanıtı yazılır. Parola panelde saklanmaz, bir daha gösterilmez.
- Açıkken aynı pencereden **Deneme iletisi gönder** ile bir adrese deneme gönderilir ve sonuç (gönderildi, reddedildi, yeniden denenecek) gösterilir.
- **Kapat** e-postayı yeniden doğrudan sunucudan göndermeye döndürür; ayarlar saklanır.

Dikkat edilecekler:

- Gmail, Microsoft 365 ve Zoho yalnızca hesabın kendi adresinden (ve hesapta onaylanmış takma adlardan) gönderir; başka adreslerden gönderilen iletilerin göndereni bu hesapla değiştirilir ve günlük gönderim sınırı vardır. Birçok müşteri alan adı için Brevo, Amazon SES, Mailgun ya da SendGrid gibi bir servis kullan ve gönderen alan adlarını servisin panelinde doğrula.
- Microsoft, Aralık 2026 sonundan itibaren parola ile SMTP girişini varsayılan olarak kapatıyor; Microsoft 365'te Exchange yöneticisinin bu posta kutusu için SMTP AUTH'u açması gerekir.
- Gönderen alan adlarının **SPF** kaydına servisi ekle; pencerede örneği yazar (ör. `v=spf1 mx a include:_spf.google.com ~all`). DKIM imzası sunucuda atılmaya devam eder.
- Tüm e-posta dış servisten çıkıyorsa ters DNS uyarısı gösterilmez.

CWP'den taşırken kutular iletileri ve eski parolalarıyla taşınır: [Eski sunucudan taşıma](tasima).
