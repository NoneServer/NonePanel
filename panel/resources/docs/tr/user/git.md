---
title: Git ile yayınlama
section: Uygulamalar
order: 51
routes: u.git
summary: GitHub, GitLab, Bitbucket deposunu sitenin klasörüne elle ya da her push'ta otomatik yayınlama.
---
Bir Git deposunu sitenin klasörüne yayınlar; elle **Yayınla** ile ya da her `push`'ta webhook ile otomatik. Sunucuda elle değiştirilmiş dosyaların üzerine yazılmaz. En fazla 20 yayın tanımlanabilir.

## Yeni yayın

1. **Yeni yayın**.
2. **Ad**, **Depo adresi** (herkese açık depo: `https://…`; özel depo: `git@github.com:kullanici/depo.git`), **Dal** (ör. `main`).
3. **Hedef klasör:** boş ya da yalnızca karşılama sayfası olan bir klasör (ör. `public_html`). Sonradan değişmez.
4. İsteğe bağlı: **Python uygulaması** (yayından sonra bağımlılıklar kurulup uygulama yeniden başlar), **Yayından sonra composer install çalıştır** (Laravel, Symfony).
5. **Oluştur**, sonra **Yayınla**.

## Özel depo

**Deploy anahtarı oluştur** → açık anahtarı **Kopyala** → depoya ekle (yalnızca okuma yeterli). GitHub: depo → Settings → Deploy keys → Add deploy key. GitLab: Settings → Repository → Deploy keys. Başka Git sunucularında SSH kapalıdır; `https` adresi kullan.

## Otomatik yayın (webhook)

Karttaki webhook adresini depoya ekle (GitHub: Settings → Webhooks, yalnızca **push** olayı). Panelin sertifikası tarayıcıların tanıdığı bir sertifika değilse GitHub'da **SSL verification → Disable** seçmen gerekir. Adres gizli bir anahtar içerir; paylaşma. **Yeni adres oluştur** eskisini geçersiz kılar.

## Diğer

**Günlük / İzle** (yayın günlüğü), **Düzenle**, **Sıfırdan klonla** (klasörün şu anki hâli kenara alınır ve depo yeniden klonlanır), **Kaldır** (yayın tanımı silinir; dosyalar kalır).
