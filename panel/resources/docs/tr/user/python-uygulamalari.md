---
title: Python uygulamaları
section: Uygulamalar
order: 50
routes: u.apps
summary: Django, Flask, FastAPI uygulamalarını kurma, alan adına bağlama, başlatma ve günlükler.
---
Django, Flask, FastAPI gibi uygulamalar. Her uygulama hesabının kullanıcısıyla, ayrı bir serviste çalışır ve bağlı alan adında yayınlanır; SSL ve güvenlik ayarları geçerlidir. En fazla 10 uygulama açılabilir.

## Adım adım

1. **Yeni uygulama**: ad, Python sürümü, tür ve giriş noktası (aşağıda) → **Oluştur**. `~/apps/<ad>` klasörü oluşur.
2. Proje dosyalarını ve `requirements.txt`'yi bu klasöre yükle ([Dosya yöneticisi](dosya-yoneticisi), SFTP ya da [Git](git)).
3. **Kur**: sanal ortamı oluşturur ve bağımlılıkları kurar (**Kurulumu izle**).
4. **Başlat**.

## Alanlar

| Alan | Açıklama |
|---|---|
| Ad | Küçük harf, rakam ve tire. |
| Klasör | Boşsa `apps/<ad>`; `~/apps/` altında olmalı. Sonradan değişmez. |
| Python sürümü | Sunucuda kurulu sürümler. |
| Tür | **WSGI** (Django, Flask — gunicorn) ya da **ASGI** (FastAPI, Starlette — uvicorn). |
| Giriş noktası | Django: `proje.wsgi:application` · Flask: `app:app` · FastAPI: `main:app` · Fabrika: `app:create_app()` |
| Alan adı | Uygulamanın yayınlanacağı alan adı; o alan adındaki PHP sitesinin **yerine** uygulama yayınlanır. "bağlama" seçilirse yalnızca arka planda çalışır. |
| İşçi sayısı | Her işçi ayrı süreç; paketinin bellek sınırından düşer. |
| Statik dosya adresi / klasörü | İsteğe bağlı; nginx doğrudan sunar (Django: `collectstatic`). |
| Ortam değişkenleri | Her satıra `ANAHTAR=değer`. Güvenli saklanır; uygulama yeniden başlayınca geçerli olur. |

## Düğmeler

**Başlat / Durdur / Yeniden başlat** (kod değişince yeniden başlat), **Günlük** (uygulama ve kurulum günlükleri), **Bağımlılıkları güncelle**, **Yeniden kur**, **Düzenle**, **Kaldır** (uygulama durur ve alan adından kaldırılır; dosyalar klasöründe kalır).
