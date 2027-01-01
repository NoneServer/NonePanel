---
title: Faturalama (siparişler ve ödeme)
section: Hesaplar
order: 24
routes: billing.orders, billing.settings
summary: Paket satışı: herkese açık sipariş sayfası, iyzico, PayTR, Stripe ve havale ile ödeme, KDV, ödeme sonrası otomatik hesap, süre uzatma ve makbuz.
---
NonePanel'in kendi faturalama bölümüyle, ayrı bir faturalama sistemi kurmadan barındırma paketi satabilirsin. Müşteri paketini seçer, öder; ödeme doğrulanınca hesabı kendiliğinden açılır ve parolasını belirleme bağlantısı e-postasına gider. Süresi biten müşteri, müşteri panelindeki **Ödemeler** sayfasından süresini uzatır.

Kart bilgisi bu sunucuya hiç gelmez: kartla ödeme, ödeme kuruluşunun (iyzico, PayTR, Stripe) kendi güvenli sayfasında alınır; NonePanel sonucu kuruluşa imzalı istekle sorarak doğrular.

> Bu bölüm ödeme makbuzu üretir, **fatura (e-Arşiv / e-Fatura) kesmez**. Faturanı mali müşavirinin ya da e-fatura sağlayıcının sistemiyle ayrıca düzenlemelisin. Mesafeli satış sözleşmesi, ön bilgilendirme formu ve KVKK aydınlatma metnini hukuki danışmanına hazırlatman önerilir; panel örnek metin içermez.

## Kurulum, adım adım

1. **Faturalama → Faturalama ayarları → Genel:** **Faturalama açık** kutusunu işaretle; para birimini, **KDV oranını** (ör. 20) ve fiyatları nasıl gireceğini seç (aşağıda).
2. **Ödeme yöntemleri:** kullanacağın yöntemleri aç ve anahtarlarını gir (aşağıda).
3. **Firma bilgileri:** ünvan, adres, vergi dairesi ve numarası, MERSİS (isteğe bağlı), telefon ve e-posta. Makbuzda, sipariş sayfasında ve sözleşmelerde satıcı bilgisi olarak görünür.
4. **Sözleşmeler:** ön bilgilendirme formu, mesafeli satış sözleşmesi ve Gizlilik Politikası (KVKK aydınlatma) metinlerini yaz ya da yapıştır. Düzenleyicideki düğmelerle kalın, başlık, liste ve bağlantı eklenir, **Önizle** sonucu gösterir; HTML kodu çalıştırılmaz (Türkçe ve isteğe bağlı İngilizce; İngilizcesi boşsa Türkçesi gösterilir). Müşteri sipariş verirken bunları onaylar.
5. **Hesaplar → Paketler:** satacağın paketi düzenle, **Satış (faturalama)** bölümünde **Sipariş sayfasında satışta** kutusunu işaretle ve aylık ve/veya yıllık fiyatı gir ([Paketler](paketler)). Paket açıklaması sipariş sayfasında görünür.
6. Ödeme yöntemlerini veya anahtarları değiştirdiysen kaydederken iki adımlı doğrulama kodu istenir.
7. E-postaların gitmesi için SMTP ayarlı olmalı ([Bildirimler](bildirimler)). Ayarlı değilse Siparişler ve Faturalama ayarları sayfalarında uyarı çıkar; sipariş yine tamamlanır ama müşteriye e-posta gitmez ve siparişte **uyarı** etiketi görünür. E-postaların görünümü: Bildirimler → E-posta teması.

Kaydettiğinde kullanılabilir ödeme yöntemi yoksa uyarı çıkar; bu durumda sipariş sayfası ödeme almaz.

## KDV ve fiyatlar

**Fiyatlar nasıl girilir?**

- **KDV hariç** (önerilen): paket fiyatına KDV ayrıca eklenir. 100,00 ₺ ve %20 KDV → müşteri 120,00 ₺ öder; sipariş sayfasında "100,00 ₺ + %20 KDV · toplam 120,00 ₺" yazar.
- **KDV dahil:** girdiğin fiyat ödenecek toplamdır; KDV ondan ayrılarak gösterilir. 120,00 ₺ ve %20 KDV → 100,00 ₺ + 20,00 ₺.

Her iki durumda da ödeme ekranında, makbuzda ve e-postalarda **ara toplam, KDV ve toplam** ayrı satırlarda yazar. Tutar her zaman sunucuda, paketin o anki fiyatından hesaplanır; müşteri ya da API tutarı değiştiremez. Siparişteki tutar, sipariş oluşturulduğu anın fiyatıdır.

## Ödeme yöntemleri

| Yöntem | Ne gerekir | Not |
|---|---|---|
| **iyzico** | API anahtarı ve gizli anahtar (iyzico üye işyeri paneli → Ayarlar). Denemek için **Test ortamı (sandbox)** anahtarları. | Müşteri iyzico'nun ödeme sayfasına gider, tek çekim. Ek bildirim adresi gerekmez. |
| **PayTR** | Mağaza no, mağaza parolası, mağaza gizli anahtarı. Denemek için **Test modu**. | PayTR mağaza panelinde **Ayarlar → Bildirim URL** alanına sayfada yazan adresi (`https://sunucu:4644/_np/odeme/paytr`) gir. Ödeme sayfası müşteri panelinde PayTR çerçevesiyle açılır. |
| **Stripe** | Gizli anahtar (`sk_live_…` ya da `sk_test_…`). İsteğe bağlı webhook gizli anahtarı (`whsec_…`). | Yurt dışı kartlar için. Webhook eklersen Stripe panelinde **checkout.session.completed** olayı için sayfada yazan adresi gir; müşteri tarayıcıyı kapatsa bile ödeme tamamlanır. |
| **Havale / EFT** | Alıcı adı, banka, IBAN, isteğe bağlı not. | Müşteriye banka bilgileri ve sipariş numarası gösterilir. Ödemeyi hesabında görünce siparişi **Ödendi olarak işaretle** ile onaylarsın. |

Gizli anahtarlar veritabanında şifreli saklanır ve sayfada bir daha gösterilmez (**kayıtlı — değiştirmek için yenisini yaz**). Boş bırakırsan eskisi korunur.

Sipariş ve ödeme sayfaları müşteri panelinin adresinde (port 4644) çalışır. Ödeme kuruluşlarının bildirim gönderebilmesi için bu port internetten erişilebilir olmalı ve panelde geçerli bir SSL sertifikası olmalı ([Sunucu ayarları](sunucu-ayarlari)).

## Sipariş sayfası

Adres **Genel** sekmesinde yazar: `https://sunucu:4644/satin-al`. Kendi sitenden bu adrese bağlantı ver.

1. Müşteri satıştaki paketleri, aylık/yıllık fiyatı ve KDV'li toplamı görür, **Seç** der.
2. Alan adını, fatura bilgilerini (ad soyad, e-posta, telefon, adres, şehir; isteğe bağlı firma, TC/vergi no, vergi dairesi) ve ödeme yöntemini girer, sözleşmeleri onaylar → **Siparişi oluştur**.
3. Sipariş sayfasına gider (bağlantısı e-postasına da gelir) ve ödemeyi yapar. Kartla ödeme onaylanınca sayfa kendiliğinden güncellenir.
4. Hesap açılır, müşteriye **parolanı belirle** bağlantısı gider; sipariş sayfasında **Hesabın hazır** ve makbuz bağlantısı görünür.

Sayfanın altında sözleşmeler ve **Gizlilik Politikası** bağlantıları vardır. Sayfa üstteki **TR / EN** düğmesiyle İngilizceye geçer. Bu sunucuda zaten kullanılan bir alan adıyla sipariş verilemez; aynı alan adı için 2 saat içinde ikinci sipariş açılmaz (müşteri e-postasındaki bağlantıdan devam eder). Sipariş oluşturma ve ödeme denemeleri IP başına sınırlıdır. Ödenmeyen siparişler 3 gün sonra kendiliğinden iptal olur.

## Siparişler

Yeni bir sipariş gelince sana **Yeni sipariş**, ödemesi alınınca **Yeni ödeme** bildirimi düşer (SMTP ayarlıysa e-postayla da). Menüde **Faturalama → Siparişler**'in yanındaki sayı, ödeme bekleyen ve ödenip tamamlanamayan siparişleri gösterir.

**Faturalama → Siparişler** bütün siparişleri gösterir: numara, tür (yeni / yenileme), alan adı, paket ve dönem, müşteri, tutar, yöntem, durum ve tarih. Durum ve tür ile süz, numara, alan adı ya da e-postayla ara. Satıra tıklayınca ayrıntı açılır.

| Durum | Anlamı |
|---|---|
| **Ödeme bekliyor** | Sipariş oluştu, ödeme gelmedi. Kart reddedildiyse sipariş bu durumda kalır, hata ayrıntıda yazar ve müşteri yeniden deneyebilir. |
| **Ödendi** | Ödeme doğrulandı ama hesap açılamadı ya da süre uzatılamadı (hata ayrıntıda yazar; sana kritik bildirim gelir). |
| **Tamamlandı** | Hesap açıldı ya da süre uzadı. |
| **İptal** | Sen iptal ettin ya da 3 gün içinde ödenmedi. |

Sipariş numarasının yanındaki **hata** etiketi tamamlanamayan siparişi, **uyarı** etiketi ise tamamlanmış ama bir notu olan siparişi gösterir (ör. müşteriye e-posta gönderilemedi). Ayrıntı pencerede yazar.

- **Ödendi olarak işaretle** (havale için; iki adımlı doğrulama kodu ister): hesap hemen açılır ya da süre uzar, müşteriye e-posta gider.
- **Yeniden dene:** ödenmiş ama tamamlanamamış siparişte hesap açmayı ya da süre uzatmayı yeniden dener (ör. sorunu giderdikten sonra).
- **İptal:** müşteri bu siparişle artık ödeme yapamaz.
- **Ödeme bağlantısı:** bir hesabın süresini uzatmak için sipariş oluşturur ve bağlantısını müşteriye e-postayla gönderir.

Kart ödemesinde tutar ve para birimi siparişle karşılaştırılır; tutmazsa sipariş tamamlanmaz ve hata yazılır. Aynı ödeme bildirimi ikinci kez gelirse yok sayılır.

## Süre uzatma ve askıdaki hesaplar

- Hesabın bitiş tarihine 15, 7, 3 ve 1 gün kala müşteriye hatırlatma e-postası gider; faturalama açık ve paketi satıştaysa e-postada **Süreyi uzat** bağlantısı (müşteri panelindeki **Ödemeler**) bulunur.
- Müşteri **Ödemeler** sayfasında 1 ay / 1 yıl seçeneklerini net, KDV ve toplamla görür, **Öde ve uzat** der ve açılan sipariş sayfasında ödeme yöntemini seçer. Süre mevcut bitiş tarihinin (ya da geçmişse bugünün) üstüne eklenir.
- Süresi dolduğu için askıya alınan hesabın müşterisi panele girebilir ama yalnızca **Ödemeler** sayfasını görür; ödeme tamamlanınca hesap kendiliğinden açılır. Elle askıya aldığın ya da silinmek üzere işaretli hesaplar bu yolla açılmaz.

## Makbuz ve e-postalar

Ödeme alınınca müşteriye **Müşteri: ödeme alındı** e-postası gider; içinde makbuz bağlantısı vardır. Makbuz satıcı ve alıcı bilgilerini, ara toplam, KDV ve toplamı, ödeme yöntemini ve (kartta) ödeme kuruluşunun işlem numarasını gösterir; **Yazdır / PDF kaydet** ile kaydedilir. Sipariş oluşunca **Müşteri: sipariş alındı** e-postası gider. İki şablon da [Bildirimler](bildirimler) → E-posta şablonları'ndan düzenlenir. Her ödemede sana **Yeni ödeme** bildirimi düşer.

## Kendi siten ya da faturalama sistemin ile (API)

Sipariş sayfasını kullanmak istemezsen aynı işi API ile yaparsın ([API anahtarları](api-mcp), `orders:read` / `orders:write`):

- `POST /orders` siparişi oluşturur ve `payment_url` döner; müşteriyi bu adrese gönderirsen ödeme NonePanel'in ödeme yöntemleriyle alınır.
- Ödemeyi kendi sisteminde aldıysan `POST /orders/{no}/paid` ile bildir; hesap açılır ya da süre uzar.
