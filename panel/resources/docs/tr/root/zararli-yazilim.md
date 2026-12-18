---
title: Virüs ve kötü amaçlı yazılım taraması
section: Güvenlik
order: 84
routes: security.malware
summary: Hesapları ClamAV ve PHP web shell kalıplarına karşı tarama, karantina ve zamanlanmış tarama.
---
Dosyalar ClamAV ile ve PHP web shell kalıplarına karşı taranır. Tarama hesabın kendi kullanıcısıyla, kapalı bir ortamda yapılır. Bulunan dosyalar **otomatik silinmez**; sen karantinaya alırsın.

ClamAV kurulu değilse yalnızca PHP kalıpları aranır; virüs imzalarıyla tarama için [Bileşenler](servisler)'den ClamAV'i kur. ClamAV imzalarının son güncellenme zamanı sayfada yazar.

## Tarama türleri

- **Hızlı tara:** son 8 günde değişen dosyalar.
- **Tam tara:** tüm dosyalar.

Her hesabın satırında bu iki düğme vardır; üstteki **Tüm hesapları hızlı / tam tara** hepsini sırayla tarar. Tarama arka planda sürer; sayfayı kapatabilirsin. **Durdur**: taranan hesapların sonuçları kalır, sıradakiler taranmaz.

## Ne aranır

ClamAV virüs imzalarının yanında şu PHP kalıpları:

- Şifrelenmiş kod çalıştırma (eval + kod çözme)
- Ziyaretçiden gelen veriyi komut/kod olarak çalıştırma
- Ziyaretçiden gelen veriyle dinamik fonksiyon çağrısı
- `preg_replace /e` ile kod çalıştırma
- Bilinen web shell izi
- Uzun şifrelenmiş blok + dinamik kod
- Yükleme klasöründe PHP dosyası
- Resim/metin dosyasında gizlenmiş PHP kodu

## Sonuçlar

Hesap satırında son tarama, **Tehlikeli**, **Şüpheli** ve **Karantinada** sayıları. **Ayrıntı** bulunan dosyaları açar. Her dosya için:

- **Karantinaya al:** dosya sitenden kaldırılıp erişilemeyen bir yerde saklanır. Site bu dosyayı kullanıyorsa bozulabilir; gerekirse geri yüklersin.
- **Yok say:** yanlış alarm; dosya değişmedikçe yeniden uyarılmaz. **Yok sayılanlar** listesinden **Yeniden uyar**.
- **Klasörü aç:** dosyanın klasörünü [Dosya yöneticisi](dosya-yoneticisi)'nde açar.

**Karantina** bölümünde: **Geri yükle** (dosya eski yerine döner) ya da **Kalıcı sil** (geri alınamaz).

> "Şüpheli" her zaman zararlı demek değildir; bazı eklentiler meşru olarak şifrelenmiş kod kullanır. Karantinaya almadan önce dosyanın ne olduğuna bak.

## Zamanlanmış tarama

**Sıklık:** Kapalı · Her gün hızlı (son 8 günde değişenler) · Her pazar tam · Her gün tam. **Saat** seç, **Kaydet**. Tüm hesaplar sırayla, düşük öncelikle taranır. Önerilen: her gün hızlı + ayda bir elle tam tarama, ya da her pazar tam.

**Son taramalar** listesinde türü (hızlı/tam), kim başlattı (elle/müşteri/zamanlanmış), dosya sayısı ve bulgu sayısı görünür. Müşteriler de **Virüs taraması** özelliği açıksa kendi hesaplarını tarayabilir.
