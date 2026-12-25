---
title: E-posta
section: Alan adları
order: 30
routes: u.mail
summary: Alan adlarında e-posta kutuları ve yönlendirmeler, webmail, Outlook ve telefon ayarları; Google Workspace / Microsoft 365 ile kullanım.
---
Sayfa: **E-posta**. Her alan adın (ana, ek ve alt alan adları) ayrı bir kartta görünür. Üstte paketinin sınırları yazar: kutu sayısı, yönlendirme sayısı, kutu başına en çok boyut ve saatlik gönderim.

- **Kutu ekle:** adres (ör. `info`), alan adı, parola ve kota. Parola yalnızca o an gösterilir; panelde saklanmaz, not al. Kutular hesabının disk alanından düşer.
- **Parola** değiştirince telefon, Outlook ve webmail'deki açık oturumlar kapanır; yeni parolayla gir.
- **Kota**, **Kapat/Aç** (kapalı kutu e-posta almaya devam eder ama giriş yapamaz), **Sil** (iletiler 30 gün saklanır; geri almak için destek talebi aç).
- **Yönlendir** (kutu satırında): kutuya gelen e-postaları başka adreslere de ilet (en fazla 10). **Kutuda da bir kopyası kalsın** kapalıysa e-postalar yalnızca iletilir.
- **Yönlendirme ekle:** bir adrese gelen e-postaları bir ya da birkaç adrese iletir (ör. `satis@` → iki çalışanın kutusu ya da bir Gmail adresi).

## Otomatik yanıt, filtreler, catch-all

- **Otomatik yanıt** (kutu satırında): tatil ya da izin mesajı. Konu, mesaj, isteğe bağlı başlangıç–bitiş tarihi ve aynı kişiye ne sıklıkla yanıt gideceği (günde bir, 3 günde bir, haftada bir). Spam, toplu e-posta ve otomatik iletilere yanıt gönderilmez.
- **Filtreler** (kutu satırında): spam sayılan e-postalar ne olsun (**Önemsiz klasörüne taşı** — önerilen, **Gelen kutusuna bırak** ya da **Sil**); **Her zaman kabul et** listesindeki göndericiler spam sayılmaz; **Engelle** listesindekilerin e-postaları sessizce silinir. Adres (`ali@ornek.com`) ya da alan adı (`@ornek.com`), her satıra bir tane.
- **Catch-all** (alan adı kartında): o alan adında olmayan bir adrese gelen e-postalar seçtiğin kutuya düşer. Açık olması daha çok spam almana yol açabilir.
- Webmail'deki **Ayarlar → Filtreler** de çalışmaya devam eder; buradaki ayarlardan sonra uygulanır.

## Webmail ve programlar

- **Webmail:** `https://mail.alanadın` — kullanıcı adı tam e-posta adresi (yalnızca `info` yazman da yeter). Klasörler, filtreler ve **otomatik yanıt** (Ayarlar → Filtreler / Tatil) buradan.
- Kutu satırındaki **Webmail** düğmesi parola sormadan o kutunun webmail'ini yeni sekmede açar.
- Kutu sahibi parolasını kendisi değiştirebilir: webmail'de **Ayarlar → Parola**. Yeni parola en az 10 karakter, harf ve rakam içermeli.
- **Otomatik ayar:** Outlook ve Thunderbird adresini ve parolanı yazınca sunucu ayarlarını kendileri bulur. iPhone / iPad için **Bağlantı ve DNS** penceresinden kutunun ayar dosyasını indirip aç (Ayarlar → İndirilen profil), sonra parolayı gir.
- **Outlook / telefon:** gelen sunucu `mail.alanadın` — IMAP 993 SSL (önerilen) ya da POP3 995 SSL; giden sunucu `mail.alanadın` — 465 SSL ya da 587 STARTTLS, **kimlik doğrulama açık**; kullanıcı adı tam e-posta adresi.
- **Sitenden e-posta gönderme** (iletişim formu, WordPress vb.): sitenin e-posta ayarına (ör. WP Mail SMTP eklentisi) sunucu `mail.alanadın`, port 587 (STARTTLS) ya da 465 (SSL), kullanıcı adı olarak bir kutunun tam adresini ve parolasını yaz. Siteler güvenlik için sunucuya kimliksiz e-posta bırakamaz.
- Kartta **Bağlantı ve DNS** bu bilgileri ve DNS kayıtlarını gösterir.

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

## DNS

Alan adının DNS'i bu sunucudaysa e-posta kayıtları (MX, SPF, DKIM, DMARC) kendiliğinden eklenir. Alan adı firmasındaysa **Bağlantı ve DNS** penceresindeki kayıtları orada ekle. Kartta "MX kaydı başka bir sunucuyu gösteriyor" uyarısı varsa e-postalar buraya gelmez.

Spam sayılan e-postalar **Junk** (Önemsiz) klasörüne düşer. Bir kutu saatte paketindeki sınırdan fazla alıcıya gönderemez; sınır dolunca e-posta biraz sonra yeniden denenir.
