---
title: PHP sürümü
section: Siteler
order: 24
routes: u.php
summary: Sitenin PHP sürümünü değiştirme.
---
Sitenin hangi PHP sürümüyle çalışacağını seçersin. Değişiklik tüm alan adlarında birlikte uygulanır.

1. **Şu anki sürüm** yazar.
2. Listeden **Sürüm** seç (yalnızca paketine izin verilen, sunucuda kurulu sürümler).
3. **Uygula**. Site birkaç saniye içinde yeni sürümle çalışır.

Önce sitenin (ör. WordPress ve eklentilerinin) yeni sürümü desteklediğinden emin ol. Sorun çıkarsa eski sürüme geri dönebilirsin.

"Paketinde PHP sürümünü değiştirme izni yok" yazıyorsa farklı bir sürüm için hizmet sağlayıcınla görüş. Eklenti ya da `php.ini` ayarı gerekiyorsa da hizmet sağlayıcın yardımcı olur; bazı ayarları sitenin klasörüne koyacağın `.user.ini` dosyasıyla kendin de değiştirebilirsin (ör. `upload_max_filesize = 64M`).

## PHP eklentileri

Sunucuda kurulu eklentilerden sitende hangilerinin yükleneceğini seçersin. İşaretini kaldırdığın eklenti yalnızca senin hesabında kapanır; kullanmadıklarını kapatmak belleği azaltır. Başka eklentilerin ihtiyaç duyduğu bir eklentiyi (ör. mysqlnd → mysqli) kapatamazsın; panel hangilerinin bağlı olduğunu söyler. Listede olmayan bir eklenti gerekiyorsa hizmet sağlayıcın sunucuya kurabilir. **Tümünü aç** hepsini geri açar.

## PHP ayarları

Bellek sınırı, en büyük dosya yükleme, form gönderimi, çalışma süresi, form alanı sayısı, oturum ömrü, saat dilimi, hataları gösterme, kısa açılış etiketi ve adresten dosya açma. Boş bırakılan ayar sunucunun değerini kullanır (kutunun içinde görünür). Bellek sınırı paketinin belleğini aşamaz. Yükleme boyutunu artırınca web sunucusunun sınırı da otomatik açılır. **Sunucu değerlerine dön** tüm ayarlarını siler.

Bu iki bölümü değiştirmek için paketinde PHP sürüm seçici açık olmalı.
