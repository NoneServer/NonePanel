---
title: FTP hesapları
section: Dosyalar
order: 41
routes: u.ftp
summary: Belirli bir klasöre kapalı FTP kullanıcıları oluşturma.
---
FTP hesabı bir klasöre kapalıdır ve yalnızca o klasörü görür (ör. bir tasarımcıya yalnızca `public_html/tema` klasörünü açmak için). Dosyalar senin hesabının dosyası olarak yazılır, disk kotana sayılır. Kendin için **SFTP** kullan (bilgileri [Genel bakış](baslangic)'ta); FTP yalnızca SFTP desteklemeyen eski programlar içindir.

"FTP şu an kullanılamıyor" ya da "FTP sunucusu kurulu değil" yazıyorsa hizmet sağlayıcınla görüş.

## Bağlantı bilgileri

**Sunucu**, **Port** (21), **Şifreleme** ve **Pasif portlar** sayfada yazar. FileZilla'da: Şifreleme "Açık TLS üzerinden FTP gerektir", aktarım modu "Pasif". Sunucu olarak hesabın **alan adı** yazar (alan adı bu sunucuyu göstermeli). Alan adının SSL sertifikası varsa (SSL sayfası) FTP bağlantısı da o sertifikayı kullanır ve uyarı çıkmaz. Sertifika yoksa ilk seferde onaylaman istenir ("Bu sertifikaya her zaman güven"); uyarı istemiyorsan sayfada yazan sunucu adıyla bağlan.

## FTP hesabı eklemek

1. **FTP hesabı ekle**.
2. **Kullanıcı adı** (hesap adınla birleştirilir).
3. **Klasör (ana klasöre göre):** boşsa ana klasörün tamamı. Klasör var olmalı.
4. **Parola:** en az 10 karakter (**Yeni parola üret**). Panelde saklanmaz.
5. **Kaydet**. Bilgiler bir kez gösterilir.

Satır düğmeleri: **Klasör**, **Yeni parola**, **Sil** (bu hesapla bir daha bağlanılamaz; dosyalar silinmez). Kaç FTP hesabı açabileceğin paketine bağlıdır.
