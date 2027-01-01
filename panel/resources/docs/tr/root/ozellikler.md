---
title: Hesap özellikleri
section: Hesaplar
order: 22
routes: accounts.features
summary: Paket ve hesap bazında açılıp kapanan özellikler ve sayı sınırları.
---
Özellikler, bir hesabın neleri kullanabileceğini belirler: SFTP, dosya yöneticisi, terminal, veritabanı sayısı gibi. **Paket** her özelliğin varsayılanını belirler; **tek bir hesap** için farklı ayarlanabilir.

Sayfanın iki sekmesi var: **Paketler** ve **Hesap bazında**.

## Paketler sekmesi

Her satır bir özellik, her sütun bir pakettir. Açık/Kapalı özellikler için anahtar, sayı sınırları için kutu vardır. Sayı sınırlarında **-1 sınırsız**, **0 yok** demektir. Paket adının altındaki **Tümünü aç / sınırsız** o paketin bütün özelliklerini açar ve sayı sınırlarını sınırsız yapar; saatlik e-posta gönderim sınırları (kutu başına ve PHP mail()) bilerek korunur, çünkü parolası çalınan bir kutu sunucunun IP'sini kara listeye sokabilir. Değişiklik **Kaydet**'e basınca uygulanır.

**Kaydet**'e basınca değişen paketlerdeki hesaplara hemen uygulanır. Hesap bazında farklı ayarlanmış özellikler etkilenmez.

## Hesap bazında sekmesi

1. **Hesap seç**.
2. Her özellik için **Paketten** (paketin değeri) ya da **Bu hesaba özel** seç ve değeri gir.
3. **Kaydet ve uygula**.

## Özellik listesi

| Özellik | Açıklama |
|---|---|
| SFTP erişimi | Dosyaları SFTP ile yükleme. Hesap yalnızca kendi klasörünü görür. |
| FTP erişimi | Müşteri kendi FTP hesaplarını açabilir (FTP bileşeni kuruluysa). Kapatılınca mevcut FTP hesapları bağlanamaz. |
| Dosya yöneticisi | Müşteri panelinden dosya düzenleme, yükleme, indirme, arşivleme ve arşiv açma (hesabın kendi izinleriyle). |
| phpMyAdmin | Müşteri panelinden tek tıkla, yalnızca kendi veritabanlarıyla phpMyAdmin. |
| Virüs taraması | Müşteri kendi hesabını tarayabilir (saatte bir), sonuçları görür, dosyaları karantinaya alır ya da geri yükler. |
| Yedekten geri yükleme | Müşteri sunucu yedeklerinden kendi dosyalarını ve veritabanlarını geri yükler. |
| Kendi Drive / OneDrive yedeği | Müşteri kendi Google Drive ya da OneDrive hesabını bağlayıp hesabını oraya şifreli yedekler. |
| Web terminali | Kafesli kabuk: yalnızca kendi klasörü ve kaynak sınırları içinde komut. Varsayılan kapalı. |
| Yapay zekâ asistanı | Müşteri kendi Claude, Gemini ya da OpenAI anahtarıyla asistanı kullanır; asistan yalnızca müşterinin kendi hesabında işlem yapabilir. |
| İzinli PHP sürümleri | Müşterinin seçebileceği PHP sürümleri. |
| PHP sürüm seçici | Müşteri sitesinin PHP sürümünü ve izinli eklentileri kendisi değiştirir. |
| Zamanlanmış görevler | Müşteri kendi cron görevlerini ekler; görevler kafeste ve kaynak sınırları içinde çalışır. |
| Ücretsiz SSL | Let's Encrypt sertifikası, otomatik yenileme. |
| Python uygulamaları | Django, Flask, FastAPI gibi uygulamalar (hesap başına en fazla 10). |
| PostgreSQL veritabanları | Müşteri kendi PostgreSQL veritabanlarını açar (bileşen kuruluysa). Veritabanı sınırı MySQL ile ortaktır. |
| Git ile yayınlama | Depodan sitenin klasörüne elle ya da webhook ile yayınlama (hesap başına en fazla 20). |
| Apache modu (.htaccess) | Müşteri sitelerini Apache arkasına alabilir, .htaccess dosyalarını denetleyip hazır kurallar yazabilir. |
| Dış veritabanı bağlantısı | Başka sunuculardaki SQL Server (1433), MySQL (3306), PostgreSQL (5432) veritabanlarına bağlanma. |
| Doğrudan e-posta gönderimi | Kapalıyken siteler e-postayı yalnızca sunucunun posta servisiyle gönderir (spam koruması). |
| Ek alan adı | Birincil alan adına ek en fazla alan adı. |
| Alt alan adı | En fazla alt alan adı. |
| Veritabanı | En fazla veritabanı (MySQL + PostgreSQL). |
| Uzaktan veritabanı erişimi (IP) | Veritabanı kullanıcılarına uzaktan bağlanma izni verilebilecek en fazla IP ya da ağ. 0 kapalı. |
| E-posta hesabı | E-posta bölümüyle gelecek. |
| FTP hesabı | En fazla FTP hesabı. |
| Yedek tutma (gün) | Otomatik yedeklerin kaç gün saklanacağı. |
