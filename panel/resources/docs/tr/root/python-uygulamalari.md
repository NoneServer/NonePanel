---
title: Python uygulamaları
section: Alan adları ve siteler
order: 36
routes: apps.index
summary: Django, Flask, FastAPI gibi uygulamaları kurma, alan adına bağlama, başlatma ve günlükler.
---
Django, Flask, FastAPI gibi Python uygulamaları çalıştırılabilir. Her uygulama hesabın kendi kullanıcısıyla, ayrı bir serviste çalışır ve bağlı alan adında yayınlanır; SSL, güvenlik duvarı ve engeller geçerlidir. Hesap başına en fazla 10 uygulama açılabilir ve müşterinin kullanabilmesi için **Python uygulamaları** özelliği açık olmalıdır ([Özellikler](ozellikler)).

Sunucuda Python kurulu değilse sayfada uyarı çıkar; [Bileşenler](servisler)'den kur.

## Adım adım

1. Üstte **Hesap** seç, **Yeni uygulama**'ya bas.
2. Formu doldur (aşağıdaki tablo) ve **Oluştur**. `~/apps/<ad>` klasörü oluşur.
3. Proje dosyalarını ve `requirements.txt` dosyasını bu klasöre yükle ([Dosya yöneticisi](dosya-yoneticisi), SFTP ya da [Git](git)).
4. **Kur**: sanal ortamı (venv) oluşturur ve bağımlılıkları kurar. **Kurulumu izle** ile günlüğü canlı görebilirsin.
5. "Kurulum tamamlandı" yazınca **Başlat**.

## Form alanları

| Alan | Açıklama |
|---|---|
| Ad | Küçük harf, rakam ve tire. |
| Klasör | Boşsa `apps/<ad>`. `~/apps/` altında olmalı. Sonradan değişmez. |
| Python sürümü | Sunucuda kurulu sürümler. |
| Tür | **WSGI** — Django, Flask (gunicorn) · **ASGI** — FastAPI, Starlette, Django ASGI (uvicorn). |
| Giriş noktası | `modül:nesne`. Django: `proje.wsgi:application` · Flask: `app:app` · FastAPI: `main:app` · Fabrika işlevi: `app:create_app()` |
| Alan adı | Uygulamanın yayınlanacağı alan adı. Bağlanınca o alan adındaki PHP sitesinin **yerine** uygulama yayınlanır. "bağlama (yalnızca çalışsın)" seçilirse uygulama yalnızca arka planda çalışır. Apache modundaki ya da başka uygulamaya bağlı alan adları seçilemez. |
| İşçi sayısı | Her işçi ayrı süreçtir; bellek hesabın sınırından düşer. |
| Statik dosya adresi / klasörü | İsteğe bağlı. nginx bu klasörü doğrudan sunar (Django: `collectstatic` çıktısı). Ör. adres `/static/`, klasör `static`. |
| Ortam değişkenleri | Her satıra `ANAHTAR=değer`. Değerler sunucuda yalnızca root'un okuyabildiği bir dosyada saklanır; değişiklik uygulama yeniden başlayınca geçerli olur. |

## Durumlar ve düğmeler

Durumlar: **Kurulmadı**, **Kuruluyor**, **Başlıyor**, **Çalışıyor**, **Durdu**, **Hata**. "Son kurulum başarısız" görürsen günlüğe bak.

- **Başlat / Durdur / Yeniden başlat.** Kod değiştirdikten sonra yeniden başlat.
- **Günlük:** iki sekme, **Uygulama** (çalışırken yazılanlar, hatalar) ve **Kurulum**.
- **Bağımlılıkları güncelle:** `requirements.txt` değişince.
- **Yeniden kur:** sanal ortamı sıfırdan kurar.
- **Düzenle:** sürüm, tür, giriş noktası, alan adı, işçi, statik dosyalar, ortam değişkenleri.
- **Kaldır:** uygulama durdurulur, alan adından kaldırılır ve ortam değişkenleri silinir. Dosyalar (kod ve sanal ortam) klasöründe kalır.
