---
title: Barındırma hesapları
section: Hesaplar
order: 20
routes: accounts.index, accounts.create
summary: Hesap açma, düzenleme, süre, askıya alma, SFTP parolası, müşteri paneline giriş ve silme.
---
Her barındırma hesabı bir müşterinin (ya da bir sitenin) alanıdır. Her hesap **yalıtılmış** çalışır: ayrı bir Linux kullanıcısı, kendi PHP-FPM süreci, kaynak sınırları ve kısıtlı ağ erişimi vardır. Hesaplar birbirini göremez ve sistemi etkileyemez.

## Hesap listesi

Üstte toplam, etkin ve askıdaki hesap sayısı yazar.

- **Hesap ara:** kullanıcı adı, alan adı ya da e-postayla.
- **Duruma göre:** Tümü, Etkin, Askıda, Süresi doluyor.

Her satırda: kullanıcı adı ve birincil alan adı, durum (**etkin**, **askıda** ve askı nedeni), paket, IP (paylaşımlı ya da **özel**), PHP sürümü, bitiş tarihi (kalan gün), disk ve bellek kullanımı.

> **PHP x kurulu değil / PHP durdu** etiketi: hesabın PHP sürümü sunucuda yok, site PHP çalıştıramaz. Sürümü [PHP](php) sayfasından kur ya da hesabı düzenleyip başka sürüm seç.

Satırın sağındaki düğmeler:

| Düğme | Ne yapar |
|---|---|
| Müşteri paneline gir | Müşterinin panelini onun adına, parolasını bilmeden açar. Destek verirken kullanılır; yapılan işlemler audit'e senin adınla yazılır. |
| Düzenle | Paket, PHP sürümü, e-posta, süre ve müşterinin 2FA'sı. |
| SFTP parolasını yenile | Yeni parola üretir, eskisi hemen geçersiz olur. Yeni parola **yalnızca bir kez** gösterilir; panel saklamaz. Müşteriye güvenli bir kanaldan ilet. |
| Askıya al / Etkinleştir | Aşağıya bak. |
| Sil | Aşağıya bak. |

Bitiş tarihine tıklarsan **süreyi uzatma** penceresi açılır: yeni tarih seç ya da **+1 ay** / **+1 yıl** düğmelerini kullan. Hesap süre dolduğu için askıdaysa uzatınca kendiliğinden açılır.

## Yeni hesap açmak

1. **Yeni hesap**'a bas.
2. **Alan adı:** `ornek.com` gibi yaz; `www.` ve `http://` gerekmez, `www` otomatik eklenir. Türkçe karakterli alan adları için punycode (`xn--…`) kullan.
3. **Kullanıcı adı:** 3–16 karakter, küçük harfle başlar, yalnızca a–z ve 0–9. SFTP girişi ve sistem kullanıcısının adıdır; **sonradan değiştirilemez**.
4. **E-posta** (isteğe bağlı): kota dolması, SSL yenileme gibi bildirimler ve müşteri paneli için.
5. **Paket:** kaynak sınırları. Altında paketin disk, CPU, RAM, işlem ve PHP işçisi değerleri görünür. Paket yoksa önce [Paketler](paketler)'den oluştur. Paket seçmek istemiyorsan **Özel**'i seç ve disk, RAM, CPU, dosya sayısı, işlem sınırı, PHP işçisi ve disk önceliğini bu hesap için elle gir; diğer özellikler (e-posta, SFTP, yedek…) varsayılan paketten kopyalanır ve sonradan [Paketler](paketler) sayfasındaki **Hesaba özel sınırlar** bölümünden değiştirilebilir.
6. **PHP sürümü:** pakete izin verilen kurulu sürümler listelenir.
7. **IP adresi:** **Ana IP (paylaşımlı)** ya da boştaki **özel** bir IP ([IP adresleri](ip-adresleri)).
8. **SFTP parolası:** otomatik üretilir; göster/gizle ve **Yeni parola üret** düğmeleri var. Panel saklamaz, hesap oluşunca bir kez gösterilir; kaydet.
9. **Kullanım süresi** (isteğe bağlı): **Bitiş tarihi**, **Süre dolunca** (*Askıya al* ya da *Yalnızca uyar*) ve **Tolerans (gün)**: bitişten sonra askıya almadan önce beklenecek gün. Bitişe 15, 7, 3 ve 1 gün kala bildirim gelir.
10. **Hesap bilgilerini bu adrese e-postayla gönder** (4. adımdaki e-postanın altında; panelin e-posta gönderimi ayarlıysa görünür, varsayılan açık): hesap açılınca alan adı, kullanıcı adı, SFTP parolası ve panel adresi müşteriye "Müşteri: hesap bilgileri" şablonuyla gider ([E-posta şablonları](bildirimler)).
11. **Hesabı oluştur**'a bas. "Hesap oluşturuluyor…" sürer; bitince parolayla birlikte özet çıkar. Özetteki **Bilgileri müşteriye ilet** kutusundan bilgileri **.txt olarak indirebilir** ya da istediğin adrese **e-postayla gönderebilirsin**. **Bir hesap daha** ya da **Hesaplara git**.

Hesabın yalıtımı:

- **Dosya:** ayrı Linux kullanıcısı; diğer hesaplar dizinini göremez.
- **Süreç:** kendi PHP-FPM'i, sistem salt okunur, `/tmp` hesaba özel.
- **Kaynak:** CPU, RAM, işlem ve disk kotası.
- **Ağ:** dışarıya yalnızca web ve DNS; doğrudan e-posta (25) kapalı. Paket özellikleriyle açılabilir ([Özellikler](ozellikler)).
- **Erişim:** yalnızca kendi klasörüne kapalı SFTP, kabuk (shell) yok. Web terminali istenirse özellikten açılır.

Yeni sitenin kök klasörüne NonePanel'in "site hazır" sayfası konur; müşteri kendi dosyalarını yükleyince yerini alır. Alan adı bu sunucuyu gösteriyorsa SSL sertifikası [otomatik SSL](ssl) ile birkaç dakika içinde gelir.

## Hesabı düzenlemek

**Düzenle** penceresinde:

- **Paket:** değişirse yeni disk, RAM, CPU ve işlem sınırları hemen uygulanır. *Paketsiz (mevcut sınırlar korunur)* da seçilebilir.
- **PHP sürümü:** değişirse sitenin PHP'si birkaç saniye içinde yeniden başlar.
- **E-posta.**
- **Kullanım süresi**, **Süre dolunca**, **Tolerans (gün)**.
- **Müşterinin iki aşamalı doğrulamasını kapat:** müşteri telefonunu ve kurtarma kodlarını kaybettiyse. Kimliğinden emin olduktan sonra yap; müşteri panelinden yeniden açabilir.

## Askıya almak ve etkinleştirmek

**Askıya al**: site "askıda" sayfası gösterir, PHP durur, SFTP girişi ve dış bağlantılar kapanır. **Dosyalar ve veritabanları silinmez.** İsteğe bağlı bir **neden** yazabilirsin (ör. "ödeme gecikti"); listede görünür.

**Etkinleştir**: site, PHP, SFTP ve dış bağlantılar yeniden açılır.

Süresi dolan hesaplar, "Süre dolunca: Askıya al" seçiliyse tolerans bitince otomatik askıya alınır.

Süresi dolup askıya alınan hesabın müşterisi, [Faturalama](faturalama) açıksa ve paketi satıştaysa panele girebilir ama yalnızca **Ödemeler** sayfasını görür; ödeme yapınca süre uzar ve hesap kendiliğinden açılır.

**API ile silinen hesaplar** hemen silinmez: askıya alınır ve listede **… tarihinde silinecek** etiketiyle görünür (bekleme süresi [API anahtarları](api-mcp) → Güvenlik önlemleri'nde, varsayılan 7 gün). Bu sürede **Etkinleştir** dersen silme iptal olur. Süre dolunca hesap saatlik denetimde silinir.

## Hesabı silmek

**Sil**: site kapanır, kullanıcı ve tüm ayarları silinir. Onay için **kullanıcı adını aynen yazman** ve doğrulama kodu girmen gerekir.

Dosyalar ve veritabanı yedekleri silinmeden önce **karantinaya** alınır ([Karantina](karantina)); saklama süresi dolunca kalıcı olarak silinir. Yanlışlıkla sildiysen hesabı [yedekten yeniden oluştur](yedekleme).
