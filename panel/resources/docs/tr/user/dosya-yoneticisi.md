---
title: Dosya yöneticisi
section: Dosyalar
order: 40
routes: u.files
summary: Dosya düzenleme, yükleme, indirme, taşıma, izinler, zip/tar.gz arşivleme ve açma.
---
Sitenin dosyaları. Düzenle, yükle, indir, arşivle ya da arşiv aç; tüm işlemler hesabının izinleriyle yapılır ve ana klasörünün dışına çıkılamaz.

## Gezinme

**Konum** satırı bulunduğun klasörü gösterir; klasör adlarına tıklayarak yukarı çıkabilir, **Ana klasöre dön** ile başa dönebilirsin. Sitenin dosyaları genellikle `public_html` içindedir.

- **Gizli dosyalar:** `.htaccess`, `.env`, `.user.ini` gibi noktayla başlayan dosyaları gösterir.
- **Bu klasörde ara**, **Yenile**.

## Oluşturmak ve düzenlemek

- **Yeni klasör**, **Yeni dosya**.
- Bir metin dosyasının adına ya da **Düzenle**'ye tıkla → düzenle → **Kaydet**.
- Sen düzenlerken dosya başka yerden değiştiyse (SFTP ya da siten) uyarı çıkar; **Yine de kaydet** o değişikliği kaybettirir.

## Yüklemek ve indirmek

- **Yükle** ya da dosyaları sayfaya **sürükleyip bırak**. **Aynı adlı dosyaların üzerine yaz** seçeneği.
- Bir **zip** ya da **tar.gz** yükleyince "Şimdi açmak ister misin?" diye sorulur.
- Dosya satırındaki **İndir**. Klasörü indirmek için önce **Arşivle**.

## Seçerek toplu işlem

Satırların başındaki kutularla seç (**Tümünü seç**):

| Düğme | Ne yapar |
|---|---|
| Taşı / Kopyala | Hedef klasöre (ana klasöre göre yol; klasör var olmalı). |
| Arşivle | Seçilenleri bir zip dosyasında toplar. |
| İzinler | Dosyalar için genelde **644**, klasörler için **755**. 777 ve 666 gibi herkesin yazabileceği izinler verilemez. |
| Sil | **Kalıcı olarak** siler; geri alınamaz. Yedekten dönebilirsin ([Yedekler](yedekler)). |

Tek öğede **Yeniden adlandır**. Zip/tar.gz satırında **Arşivi aç**: hedef klasörü seç. Arşivdeki sembolik bağlantılar ve klasör dışına çıkmaya çalışan girdiler güvenlik için atlanır.

**Güvenlik kuralları:** herkesin yazabileceği izinler (ör. 777, 666) verilemez. Ana klasördeki `public_html`, `logs`, `tmp`, `apps` ve `.ssh` klasörleri panel tarafından kullanılır; silinemez, taşınamaz ve izinleri değiştirilemez (içlerindeki dosyalar serbest).
