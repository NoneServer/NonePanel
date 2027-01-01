---
title: Paketler
section: Hesaplar
order: 21
routes: accounts.packages
summary: Hesapların kaynak sınırlarını (disk, CPU, RAM, işlem, PHP) belirleyen paketler.
---
Paket, bir hesabın kaynak sınırlarıdır. Hesap açarken paket seçilir; paketi değiştirdiğinde istersen onu kullanan hesaplara da uygulayabilirsin. Paketin özellikleri (SFTP, dosya yöneticisi, alan adı sayısı…) ayrı bir sayfadadır: [Özellikler](ozellikler).

## Liste

Her paketin adı, açıklaması, sınırları ve kaç hesabın kullandığı görünür. **varsayılan** etiketi yeni hesap formunda önceden seçili gelen paketi gösterir.

## Paket oluşturmak ya da düzenlemek

**Yeni paket** ya da paketin **Düzenle** düğmesi:

| Alan | Anlamı |
|---|---|
| Paket adı, Açıklama | Hesap formunda ve müşteri panelinde görünür. |
| Ad / Açıklama (English) | Panel İngilizce kullanılırken gösterilir. Boşsa Türkçesi görünür. |
| Disk | Hesabın disk kotası. |
| CPU | Yüzde olarak; 100 = 1 çekirdek, 200 = 2 çekirdek. |
| RAM | Hesabın bütün süreçlerinin toplam belleği. |
| Dosya sayısı | En fazla dosya (inode) sayısı. |
| İşlem sınırı | Hesabın aynı anda çalıştırabileceği en fazla işlem. |
| PHP işçisi | Aynı anda işlenebilecek PHP isteği (eşzamanlı istek). Yoğun siteler için artır; RAM'i de buna göre ver. |
| Disk G/Ç önceliği | 1–10000, varsayılan 100. Yüksek değer disk erişiminde öncelik verir. |
| Müşterinin seçebileceği PHP sürümleri | Tek tek seç ya da **Tüm kurulu sürümler** (yeni kurulanlar dahil). |
| Varsayılan paket | Yeni hesap formunda önceden seçili gelir. |
| Bu paketi kullanan n hesaba da uygula | İşaretlersen yeni sınırlar o hesaplara hemen uygulanır. |

**Sınırsız:** Disk, RAM, CPU, Dosya sayısı ve İşlem sınırı alanlarının yanındaki **Sınırsız** kutusu o sınırı kaldırır; **Disk, RAM, CPU, dosya ve işlem sınırını kaldır** beşini birden kaldırır. Sınırsız hesapta disk kotası konmaz ve hesap sunucunun bütün işlemcisini ve belleğini kullanabilir; bir hesabın sorunu (ör. kontrolden çıkan bir betik) bu durumda öteki sitelere de yansır. PHP işçisi ve disk G/Ç önceliği her zaman sayıdır. Hesap formundaki özel sınırlarda sınırsız için `-1` yazılır.

> Disk kotasını hesabın şu an kullandığından küçük yaparsan hesap yeni dosya yazamaz. Önce kullanımı kontrol et.

Kaydettikten sonra kaç hesaba uygulandığı yazılır; uygulanamayan hesap olursa adları listelenir.

## Satış (faturalama)

Paket formundaki **Satış (faturalama)** bölümünde paketin [sipariş sayfasında](faturalama) satılıp satılmayacağını ve fiyatlarını belirlersin:

- **Sipariş sayfasında satışta:** işaretliyse paket herkese açık sipariş sayfasında ve müşteri panelindeki **Ödemeler**'de görünür.
- **Aylık fiyat** / **Yıllık fiyat:** `249,90` biçiminde. Boş bıraktığın dönem satılmaz; satıştaki paket için en az biri gerekir.
- Fiyatın KDV dahil mi hariç mi girildiği Faturalama ayarlarında seçilir; formun altında hangisi olduğu yazar.
- Paket açıklaması (TR/EN) sipariş sayfasında paketin altında görünür ve API'deki `GET /packages` yanıtında döner.

## Hesaba özel sınırlar

Hesap açarken paket yerine **Özel** seçilirse o hesabın sınırları bu bölümde, ayrı bir kart olarak görünür (**Özel sınırlar (hesap adı)**). Seçim listelerinde (yeni hesap, taşıma, geri yükleme, API) çıkmaz; **Düzenle** ile sınırları değiştirebilir, [Hesap özellikleri](ozellikler) sayfasından özelliklerini ayarlayabilirsin. Hesap silinince kendiliğinden kaldırılır.

## Paket silmek

Bir paketi kullanan hesap varsa silinemez; önce hesapları başka pakete taşı. Kullanılmayan paket silindiğinde mevcut hesaplar etkilenmez.
