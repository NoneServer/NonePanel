---
title: Terminal ve hazır komutlar
section: Araçlar
order: 101
routes: terminal.index
summary: Tarayıcıdan hesap kabuğu ya da root kabuğu; durum, sorun giderme ve kurtarma için hazır komutlar.
---
Tarayıcıdan çalışan bir komut satırı. İki tür kabuk açılabilir:

- **Hesap kabuğu:** üstte **Hesap** seç, **Bağlan**. O hesabın kullanıcısı olarak, kendi klasörüne kapalı çalışır: diğer hesaplar ve sunucu dosyaları görünmez, sistem dosyaları değiştirilemez; bellek, işlem ve süre sınırlıdır.
- **Sunucu (root) kabuğu:** sunucunun tamamında yetkilidir. Açmak için doğrulama uygulamandaki kodu girmen gerekir; açılması [audit kaydına](audit) yazılır.

Yazdıkların kaydedilmez. 30 dakika işlem yapılmazsa oturum kapanır. **Bağlantıyı kes** oturumu kapatır.

## Hazır komutlar

Sağdaki **Hazır komutlar** listesinde sık gereken komutlar kategorilere ayrılmıştır. Bir komuta tıklayınca terminale yazılır; **çalıştırmak için Enter'a sen basarsın** (önce okuyup gerekirse düzenleyebilirsin). **değiştirir** etiketli komutlar sunucuda değişiklik yapar. `{hesap}` geçen komutlarda üstte seçili hesabın adı kendiliğinden yazılır. Terminal bağlı değilse komut panoya kopyalanır.

| Kategori | Örnekler |
|---|---|
| Durum | Genel özet (yük, bellek, disk), çalışmayan servisler, en çok CPU/bellek kullananlar, dinlenen portlar, saat eşitlemesi, NoneCore durumu. |
| Web sunucusu ve PHP | `nginx -t`, nginx'i güvenle yeniden yükleme, nginx hata günlüğü, hesabın site ve PHP hataları, siteye en çok istek atan IP'ler, PHP-FPM durumu, panelin PHP-FPM'ini yeniden başlatma. |
| Veritabanı | MariaDB durumu, çalışan sorgular, en büyük veritabanları, MariaDB günlüğü. |
| Disk | En büyük hesaplar, günlük klasörü boyutu, inode doluluğu, sistem günlüğünü küçültme, paket önbelleğini temizleme. |
| Ağ ve güvenlik | Güvenlik duvarı kuralları, son girişler, başarısız SSH denemeleri, açık HTTPS bağlantıları, SELinux engellemeleri. |
| Kurtarma | Sunucu kayıtlarla uyumlu mu / uyumsuzlukları düzelt (`nonecore call system.reconcile`), bir IP'nin engelini kaldırma, NoneCore'u yeniden başlatma, hesap dosya izinlerini (SELinux) onarma, bekleyen güvenlik güncellemeleri. |
| Hesap | Hesap kabuğunda çalışır: klasör boyutları, PHP hataları, son 1 saatte değişen PHP dosyaları, PHP sürümü, WordPress durumu ve önbellek temizliği (`wp`), Composer, Git durumu. |

## Sık durumlar

- **Site 500 hatası veriyor:** "Hesabın PHP hataları".
- **Site 403 veriyor:** "Hesap dosya izinlerini onar", sonra "Hesabın site hataları".
- **Panel işlemleri yanıt vermiyor:** "NoneCore durumu", gerekirse "NoneCore'u yeniden başlat".
- **Disk doldu:** "En büyük hesaplar", "Günlük klasörü boyutu", "Sistem günlüğünü küçült".
