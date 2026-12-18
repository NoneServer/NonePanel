---
title: Git ile yayınlama
section: Alan adları ve siteler
order: 37
routes: git.index
summary: GitHub, GitLab, Bitbucket deposunu sitenin klasörüne elle ya da webhook ile otomatik yayınlama.
---
Bir Git deposunu (GitHub, GitLab, Bitbucket ya da başka bir Git sunucusu) sitenin klasörüne yayınlar. Elle **Yayınla** düğmesiyle ya da her `push`'ta webhook ile otomatik. Sunucuda elle değiştirilmiş dosyaların üzerine yazılmaz. Hesap başına en fazla 20 yayın tanımlanabilir; müşterinin kullanması için **Git ile yayınlama** özelliği açık olmalı.

## Yeni yayın

1. Üstte **Hesap** seç, **Yeni yayın**.
2. Alanları doldur:

| Alan | Açıklama |
|---|---|
| Ad | Yayının adı. |
| Depo adresi | Herkese açık depo: `https://github.com/kullanici/depo.git`. Özel depo: `git@github.com:kullanici/depo.git` (deploy anahtarıyla). |
| Dal | Yayınlanacak dal, ör. `main`. |
| Hedef klasör | Boş ya da yalnızca NonePanel'in karşılama sayfasını içeren bir klasör olmalı (ör. `public_html` ya da `public_html/site`). Sonradan değişmez. |
| Python uygulaması | İsteğe bağlı. Seçilirse yayından sonra `requirements.txt` kurulur ve uygulama yeniden başlar ([Python uygulamaları](python-uygulamalari)). |
| Yayından sonra composer install çalıştır | `composer.json` varsa; Laravel, Symfony gibi PHP projeleri için. |

3. **Oluştur**.

## Özel depo: deploy anahtarı

1. Yayının kartında **Deploy anahtarı oluştur**.
2. Çıkan açık anahtarı **Kopyala**.
3. Depoya ekle (yalnızca okuma izni yeterli):
   - GitHub: depo → Settings → Deploy keys → Add deploy key.
   - GitLab: Settings → Repository → Deploy keys.
4. **Yayınla**.

GitHub, GitLab ve Bitbucket'a 443 portundan bağlanılır. Başka Git sunucularında SSH (22) dışarıya kapalıdır; `https` adresi kullan.

## İlk yayın ve sonrası

- **Yayınla:** ilk seferde depoyu klonlar, sonrakilerde son değişiklikleri çeker. Kartta **Son sürüm** (commit) ve durum görünür: **Henüz yayınlanmadı**, **Yayınlanıyor**, **Yayında**, **Son yayın başarısız**.
- **İzle / Günlük:** yayın günlüğü. Hata olursa nedeni burada yazar.

## Otomatik yayın (webhook)

1. Karttaki webhook adresini kopyala.
2. Depoya ekle. GitHub: Settings → Webhooks → Add webhook; içerik türü fark etmez, yalnızca **push** olayı.
3. Artık her push'ta site kendiliğinden güncellenir.

Adres gizli bir anahtar içerir; paylaşma. Sızdığını düşünürsen **Yeni adres oluştur**: eskisi hemen çalışmaz olur, depodaki ayarı güncelle.

> Panel hâlâ kurulumda üretilen sertifikayı kullanıyorsa GitHub bu adresi "güvenilmeyen sertifika" olarak görür; webhook eklerken **SSL verification → Disable** seçmen gerekir. [Sunucu adı](sunucu-ayarlari) sayfasından panele Let's Encrypt sertifikası alırsan buna gerek kalmaz.

## Diğer düğmeler

- **Düzenle:** ad, depo adresi, dal, Python uygulaması, composer seçeneği.
- **Sıfırdan klonla:** klasörün şu anki hâli [Karantina](karantina)'ya taşınır (silinmez, oradan geri yüklenebilir) ve depo yeniden klonlanır. Sunucuda elle değiştirilmiş dosyalar yeni hâlde yer almaz.
- **Kaldır:** yayın tanımı ve webhook adresi silinir. Sitenin dosyaları klasöründe kalır.
