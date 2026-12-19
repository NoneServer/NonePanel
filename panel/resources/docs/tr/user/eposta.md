---
title: E-posta
section: Alan adları
order: 30
routes: u.mail
summary: Alan adlarında e-posta kutuları ve yönlendirmeler, webmail, Outlook ve telefon ayarları.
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

## DNS

Alan adının DNS'i bu sunucudaysa e-posta kayıtları (MX, SPF, DKIM, DMARC) kendiliğinden eklenir. Alan adı firmasındaysa **Bağlantı ve DNS** penceresindeki kayıtları orada ekle. Kartta "MX kaydı başka bir sunucuyu gösteriyor" uyarısı varsa e-postalar buraya gelmez.

Spam sayılan e-postalar **Junk** (Önemsiz) klasörüne düşer. Bir kutu saatte paketindeki sınırdan fazla alıcıya gönderemez; sınır dolunca e-posta biraz sonra yeniden denenir.
