---
title: Virüs taraması
section: Güvenlik
order: 70
routes: u.malware
summary: Hesabını virüs ve PHP web shell kalıplarına karşı tarama, karantina ve geri yükleme.
---
Dosyaların ClamAV ile (sunucuda kuruluysa) ve PHP web shell kalıplarına karşı taranır. Bulunan dosyalar **otomatik silinmez**; sen karantinaya alırsın.

## Taramak

- **Hızlı tara:** son 8 günde değişen dosyalar.
- **Tam tara:** tüm dosyalar.

Tarama arka planda sürer; sayfayı kapatabilirsin. Saatte en fazla bir tarama başlatabilirsin. Hizmet sağlayıcın da zamanlanmış taramalar yapabilir; sonuçları burada görünür.

## Ne aranır

Virüs imzalarının yanında: şifrelenmiş kod çalıştırma (eval + kod çözme), ziyaretçiden gelen veriyi kod olarak çalıştırma, bilinen web shell izleri, yükleme klasöründe PHP dosyası, resim ya da metin dosyasında gizlenmiş PHP kodu ve benzerleri.

## Sonuçlar

Bulunan her dosyada tür (**Tehlikeli** / **Şüpheli**), açıklama ve son değişiklik zamanı:

- **Karantinaya al:** dosya sitenden kaldırılıp erişilemeyen bir yerde saklanır. Site bu dosyayı kullanıyorsa bozulabilir; gerekirse geri yüklersin.
- **Yok say:** yanlış alarm; dosya değişmedikçe yeniden uyarılmaz (**Yok sayılanlar** → **Yeniden uyar**).
- **Klasörü aç:** dosyayı dosya yöneticisinde gösterir.

**Karantina** bölümünde **Geri yükle** ya da **Kalıcı sil**.

> Zararlı bir dosya bulunduysa yalnızca silmek yetmeyebilir: WordPress ve eklentilerini güncelle, tüm parolaları (panel, veritabanı, WordPress yöneticisi) değiştir ve gerekirse temiz bir yedeğe dön.
