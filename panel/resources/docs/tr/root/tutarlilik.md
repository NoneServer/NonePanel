---
title: Tutarlılık denetimi
section: Sunucu
order: 96
routes: server.reconcile
summary: Hesap kayıtlarını sunucuyla karşılaştırma ve panel dışında bozulanları onarma.
---
Hesap kayıtları sunucuyla karşılaştırılır: panel dışında silinen dosyalar, bozulan izinler, duran servisler, kaldırılan kurallar. Her 10 dakikada bir kendiliğinden de denetlenir; sorun varsa [Genel bakış](genel-bakis)'ta uyarı çıkar.

## Sonuçlar

Sorunlar **Sunucu geneli** ve hesap bazında gruplanır. Her sorunun önemi: **kritik**, **uyarı**, **bilgi**. **Son denetim** zamanı yazar. Sorun yoksa "Her şey kayıtlarla uyumlu".

Örnek sorunlar: hesabın PHP-FPM servisi durmuş, sitenin klasörü yok, vhost dosyası silinmiş, disk kotası kalkmış, güvenlik duvarı kuralı eksik, SELinux etiketi bozulmuş, sertifika dosyası kayıp.

## Onarmak

- **Onar:** tek bir sorunu düzeltir.
- **Tümünü onar:** tüm onarılabilir sorunları düzeltir.
- **Yeniden denetle:** denetimi hemen çalıştırır.

**Onar**, ilgili dosyayı ya da ayarı hesap kaydından yeniden üretir ve gerekirse servisleri yeniden başlatır. O dosyada elle yapılmış değişiklikler kaybolur. **elle incelenmeli** işaretli sorunlara dokunulmaz; bunları sunucuda kendin incelemelisin.

Gereksiz kalmış bir dosyayı kaldırması gerekirse onarım dosyayı silmez, [Karantina](karantina)'ya taşır.
