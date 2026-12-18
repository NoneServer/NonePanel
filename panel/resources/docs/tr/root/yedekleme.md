---
title: Yedekleme ve geri yükleme
section: Yedekleme
order: 70
routes: backup.index, backup.settings
summary: Hesapların otomatik ve elle yedeklenmesi, saklama, geri yükleme ve silinmiş hesabı yeniden oluşturma.
---
Her hesap için dosyalar, veritabanları (MySQL ve PostgreSQL) ve DNS kayıtları tek bir `.tar.gz` arşivinde saklanır (CWP'deki gibi). Bir hesabın tamamını, yalnızca bir klasörünü ya da tek bir veritabanını geri yükleyebilirsin.

> Bu yedekler hesaplarla **aynı diskte** durur. Yanlış silmeye ya da bozulan bir siteye karşı korur, ama disk arızasına karşı korumaz. Bunun için ayrıca bir [dış hedef](dis-hedefler) ekle.

## Ayarlar

**Ayarlar** düğmesi:

- **Her gün otomatik yedek al:** kapalıyken yalnızca elle yedek alınır.
- **Yedek dizini:** boş alan ve toplam alan görünür.
- **Saat:** sunucu saatiyle. Gece, sitelerin en sakin olduğu saat önerilir.
- **Saklama:** **Günlük kopya**, **Haftalık kopya**, **Aylık kopya**. Örnek: 7 + 4 + 3 = son 7 gün, son 4 hafta ve son 3 ay. Aynı yedek birden fazla sayılabilir; disk o kadar dolmaz. Eskiler kendiliğinden silinir.
- **Neler yedeklensin:**
  - **Dosyalar** (ana dizin; `tmp` hariç).
  - **Veritabanları ve veritabanı kullanıcıları.**
  - **Sunucu ayarları** (panel veritabanı, DNS, güvenlik duvarı, sertifikalar): sunucu tamamen giderse yeni sunucuya taşımak için gerekir. İçinde gizli anahtarlar var; dizin yalnızca root'a açıktır.
  - DNS kayıtları her hesap arşivine her zaman eklenir.
- **Sunucu yedeğine dahil hesaplar:** işareti kaldırılan hesap otomatik yedeğe girmez (elle yine yedeklenebilir). Yeni hesaplar kendiliğinden dahildir.

## Yedek listesi

Üstte zamanlama ("Her gün 03:00" ya da **Kapalı**), saklama ve yedek dizininin doluluğu. **Hesaba göre süz** ile tek hesabın yedeklerini gör.

Her yedekte tür (**Günlük**, **Haftalık**, **Aylık**, **Elle**), durum (**sürüyor**, **tamam**, **uyarılarla**, **başarısız**), hesap sayısı ve boyut. Hata varsa **Günlüğü göster**. Hesap satırlarında:

- **İndir:** hesabın arşivini bilgisayarına indirir.
- **Geri yükle:** aşağıya bak.
- **Yeniden oluştur:** hesap sunucuda artık yoksa (silinmişse).
- **Sunucu ayarları:** felaket kurtarma için; elle geri yüklenir.
- **Bu yedeği sil:** yedek ve içindeki tüm hesap arşivleri kalıcı olarak silinir.

**Son işler** bölümünde yedekleme ve geri yükleme işlerinin sonucu görünür.

## Elle yedek almak

**Şimdi yedekle**: **Yedeğe dahil tüm hesaplar ve sunucu ayarları** ya da **Seçtiğim hesaplar** → **Başlat**. Elle alınan yedeklerden en yeni 5 tanesi saklanır. İş arka planda sürer; sayfadan ayrılabilirsin (ilerleme [Genel bakış](genel-bakis)'ta da görünür).

## Geri yüklemek

Hesabın satırında **Geri yükle**:

- **Her şey:** tüm dosyalar ve tüm veritabanları.
- **Yalnızca dosyalar:** tümü ya da tek bir **Klasör**.
- **Tek veritabanı:** listeden seç.

Yedekteki dosyalar mevcutların **üzerine yazılır**; yedekte olmayan yeni dosyalar silinmez. Geri yüklenen veritabanının mevcut hâli önce [Karantina](karantina)'ya alınır. "Mevcut içeriğin üzerine yazılacağını anladım" kutusunu işaretleyip başlat.

## Silinmiş bir hesabı yeniden oluşturmak

Hesap silinmişse yedeğindeki satırda **Yeniden oluştur**:

1. **Paket** ve **PHP sürümü** seç (yedekteki seçili gelir; yedekteki PHP sunucuda yoksa başka bir sürüm seçilir).
2. **Oluştur ve geri yükle**.

Hesap aynı kullanıcı adı ve alan adıyla açılır; ek ve alt alan adları da eklenir, ardından tüm dosyalar ve veritabanları geri yüklenir. Yeni SFTP ve müşteri paneli parolası **bir kez** gösterilir. DNS bölgesi şablondan yeniden kurulur; SSL sertifikaları yeniden alınmalıdır.

Müşteriler de **Yedekten geri yükleme** özelliği açıksa kendi hesaplarını kendi panellerinden geri yükleyebilir.
