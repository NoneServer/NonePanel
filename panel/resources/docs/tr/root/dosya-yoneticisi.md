---
title: Dosya yöneticisi
section: Araçlar
order: 100
routes: files.index
summary: Hesapların dosyalarını düzenleme, yükleme, indirme, taşıma, izinler, zip/tar.gz arşivleme ve açma.
---
Seçtiğin hesabın dosyaları. İşlemler o hesabın kullanıcısıyla yapılır; ana klasörün (`/home/<hesap>`) dışına çıkılamaz. Dosya yöneticisi her zaman tek bir hesabın ana klasöründe çalışır.

## Başlarken

Üstte **Hesap** seç. **Konum** satırı bulunduğun klasörü gösterir; klasör adlarına tıklayarak yukarı çıkabilir, **Ana klasöre dön** ile başa dönebilirsin.

- **Gizli dosyalar:** `.htaccess`, `.env` gibi noktayla başlayan dosyaları gösterir.
- **Bu klasörde ara:** ada göre süzer.
- **Yenile.**

Klasörde 10.000'den fazla öğe varsa ilk 10.000'i gösterilir.

## Dosya ve klasör oluşturmak

**Yeni klasör** / **Yeni dosya**: ad yaz (eğik çizgi içeremez) → oluştur.

## Düzenlemek

Bir metin dosyasının adına ya da **Düzenle**'ye tıkla; düzenleyici açılır. **Kaydet**.

- Kaydetmeden kapatırsan "Kaydedilmemiş değişiklikler var" uyarısı çıkar.
- Sen düzenlerken dosya başka yerden değiştiyse (SFTP ya da sitenin kendisi) **Dosya başka bir yerden değişti** uyarısı çıkar. **Yine de kaydet** o değişikliği kaybettirir; emin değilsen düzenlemeye dönüp dosyayı yeniden aç.

## Yüklemek

**Yükle** ya da dosyaları sayfaya **sürükleyip bırak**. **Yüklemeler** bölümünde her dosyanın ilerlemesi görünür; **Temizle** listeyi boşaltır.

- **Aynı adlı dosyaların üzerine yaz** işaretli değilse aynı adlı dosya varsa yükleme reddedilir.
- Bir **zip** ya da **tar.gz** yüklenince "Şimdi açmak ister misin?" diye sorulur.

## İndirmek

Dosya satırındaki **İndir**. Klasörü indirmek için önce arşivle, sonra arşivi indir.

## Seçili öğelerle işlemler

Satırların başındaki kutularla seç (**Tümünü seç** de var); üstte "n seçili" yazar ve düğmeler açılır:

| Düğme | Ne yapar |
|---|---|
| Taşı | Hedef klasöre taşır (ana klasöre göre yol; klasör var olmalı). |
| Kopyala | Hedef klasöre kopyalar. |
| Arşivle | Seçilenleri tek bir zip dosyasında toplar. |
| İzinler | İzinleri değiştirir. Dosyalar için genelde **644**, klasörler için **755**. Herkesin yazabileceği izinler (ör. 777, 666) verilemez. |
| Sil | Seçilen öğeler ve klasörlerin içindeki her şey **kalıcı olarak** silinir; geri alınamaz. Yedeğin varsa oradan dönebilirsin. |

Tek öğede ayrıca **Yeniden adlandır**.

**Güvenlik kuralları:** herkesin yazabileceği izinler (ör. 777, 666) verilemez. Ana klasördeki `public_html`, `logs`, `tmp`, `apps` ve `.ssh` klasörleri panel tarafından kullanılır; silinemez, taşınamaz ve izinleri değiştirilemez (içlerindeki dosyalar serbest).

## Arşiv açmak

Zip ve tar.gz dosyalarının satırında **Arşivi aç**: **Hangi klasöre açılsın** (hedef klasör, ana klasöre göre yol) → aç. Güvenlik için arşivdeki sembolik bağlantılar ve klasör dışına çıkmaya çalışan girdiler atlanır.

**erişilemez** etiketli öğeler hesabın kullanıcısının okuyamadığı dosyalardır (ör. root'a ait); bunları [Terminal](terminal)'in root kabuğundan düzeltebilirsin.
