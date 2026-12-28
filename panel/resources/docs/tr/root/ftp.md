---
title: FTP
section: Sunucu
order: 91
routes: services.ftp
summary: FTP sunucusu ayarı (FTPS) ve hesaplar için FTP kullanıcıları.
---
FTP hesabı bir klasöre kapalıdır ve yalnızca o klasörü görür. Dosyalar hesabın kendi dosyası olarak yazılır, disk kotasına sayılır. Mümkünse SFTP kullan; FTP yalnızca eski programlar için.

FTP sunucusu kurulu değilse [Bileşenler](servisler)'den **FTP sunucusu**'nu kur.

## Bağlantı türü (sunucu ayarı)

- **Yalnızca FTPS (önerilen):** parola ve dosyalar her zaman şifreli gider.
- **FTP + FTPS:** şifrelemeyi desteklemeyen eski programlar için. Düz FTP'de parola ve dosyalar ağda şifrelenmeden gider; aynı ağdaki biri görebilir.

Sayfada bağlantı bilgileri yazar: **Sunucu**, **Port** (21), **Şifreleme**, **Pasif portlar**. FileZilla'da: Şifreleme "Açık TLS üzerinden FTP gerektir", aktarım modu "Pasif". Sunucu olarak hesabın **alan adı** yazar (alan adı bu sunucuyu göstermeli). Alan adının SSL sertifikası varsa (SSL sayfası) FTP bağlantısı da o sertifikayı kullanır ve uyarı çıkmaz. Sertifika yoksa ilk seferde onaylaman istenir ("Bu sertifikaya her zaman güven"); uyarı istemiyorsan sayfada yazan sunucu adıyla bağlan.

## FTP hesapları

1. **Hesap seç**. Hesabın FTP hesapları ve sınırı (ör. 1 / 2) görünür. Sınır pakettendir ([Özellikler](ozellikler)).
2. **FTP hesabı ekle**:
   - **Kullanıcı adı** (hesap adıyla birleştirilir).
   - **Klasör (ana klasöre göre):** boşsa ana klasörün tamamı. Klasör var olmalı.
   - **Parola:** en az 10 karakter; **Yeni parola üret**. Panelde saklanmaz, bir kez gösterilir.
3. **Kaydet**. **FTP bilgileri** penceresinde kullanıcı ve parola bir kez gösterilir.

Satır düğmeleri: **Klasör** (değiştir), **Yeni parola**, **Sil** (bu FTP hesabıyla bir daha bağlanılamaz; klasördeki dosyalar silinmez).

Müşteriler de **FTP erişimi** özelliği açıksa kendi FTP hesaplarını açabilir.
