---
title: API anahtarları ve MCP
section: Araçlar
order: 103
routes: api.keys
summary: Faturalama sistemleri ve betikler için REST API ve imzalı webhook'lar; yapay zekâ istemcileri için MCP bağlantısı.
---
Faturalama sistemin (ör. WHMCS) ya da kendi betiklerin hesap açıp askıya alabilsin diye API anahtarı oluşturursun. Ayrı bir faturalama sistemi kurmak istemezsen panelin kendi [Faturalama](faturalama) bölümünü kullanabilirsin. Aynı anahtarlar Claude, Cursor gibi yapay zekâ istemcilerinin **MCP** ile bağlanması için de kullanılır.

## Anahtar oluşturmak

1. **Anahtar oluştur**.
2. **Ad** (ör. "WHMCS").
3. **Yetkiler** — yalnızca gerekenleri ver:

| Yetki | Ne sağlar |
|---|---|
| accounts:read | Hesap listesi ve hesap ayrıntısı. |
| accounts:write | Hesap açma, askıya alma/açma, parola, paket değişikliği. |
| accounts:delete | Hesabı ve dosyalarını siler (dosyalar karantinaya alınır). |
| accounts:login | Tek kullanımlık, 60 saniyelik müşteri paneli giriş adresi (faturalama sistemindeki "panele git" düğmesi için). |
| packages:read | Paket listesi (ad, açıklama, sınırlar). |
| orders:read / orders:write | [Faturalama](faturalama) siparişlerini görme / sipariş oluşturma ve kendi ödeme sisteminden gelen ödemeyi "ödendi" olarak bildirme. |
| server:read | Sürüm, yük, bellek ve disk özeti. |
| domains:read / domains:write | Hesabın alan adlarını görme / ek ve alt alan adı ekleme, kaldırma. |
| ssl:read / ssl:write | Sertifikaları görme / Let's Encrypt sertifikası alma. |
| dns:read / dns:write | DNS bölgelerini görme / kayıt kümesi yazma ve silme. |
| databases:read / databases:write | Veritabanlarını görme / veritabanı ve kullanıcısı açma, silme. |
| mail:read / mail:write | E-posta kutularını görme (parolalar asla dönmez) / kutu açma, silme. |
| backup:read / backup:write | Yedekleme özeti ve alınmış yedekler / yedeği hemen başlatma. |
| jobs:read | Arka planda süren işler ve ilerlemesi. |
| mcp:read | MCP istemcisi sunucu durumuna, günlüklere, hesaplara ve güvenlik olaylarına bakabilir (gizli değerler maskelenir). |
| mcp:write | MCP istemcisi servis yeniden başlatma, SSL alma, IP engelleme gibi değişiklikleri de yapabilir (silme yok). mcp:read ile birlikte verilmeli. |

4. **İzinli IP adresleri** (isteğe bağlı ama önerilir; tek IP ya da `198.51.100.0/24` gibi ağ), **Bitiş tarihi** (isteğe bağlı) ve **Dakikada en fazla istek** (boşsa 120).
   Faturalama sistemi için **Faturalama şablonu** düğmesi önerilen yetkileri tek tıkla seçer (hesap açma, askıya alma, süre uzatma, panele giriş bağlantısı, paket listesi; **silme yok**) ve IP adresini zorunlu yapar.
5. Doğrulama kodu → **Oluştur**. Anahtar **bir kez** gösterilir; kopyalayıp kullanacağın sisteme kaydet. Kaybedersen iptal edip yenisini oluştur.

Listede her anahtarın son kullanımı, IP kısıtı, bitişi ve durumu (**iptal edildi**, **süresi doldu**) görünür. **İptal et**: bu anahtarı kullanan sistemler hemen erişimini kaybeder; geri alınamaz.

## REST API

Sayfadaki **API belgeleri** bölümünde adres ve uç noktalar yazar.

- Adres: `https://sunucu:4643/api/v1/…`
- Kimlik: `Authorization: Bearer <anahtar>` başlığı. İstek ve yanıt JSON. Anahtar başına dakikada 120 istek (anahtarda değiştirilebilir); aşılınca `429` ve `Retry-After` başlığı döner.
- **Tekrar güvenliği (Idempotency-Key):** değişiklik yapan isteklere (POST, PUT, DELETE) `Idempotency-Key: <benzersiz-değer>` başlığı ekle (8–100 karakter). Bağlantı koptuğunda aynı anahtarla yeniden gönderirsen işlem ikinci kez yapılmaz; ilk yanıt aynen döner ve `Idempotent-Replayed: true` başlığı eklenir. Aynı anahtar başka bir gövdeyle gelirse `422 idempotency_mismatch`, ilk istek hâlâ sürüyorsa `409 idempotency_in_progress`. Anahtarlar 24 saat saklanır (yanıtlar şifreli).
- Yanıt: `{"ok": true, "data": …}` ya da `{"ok": false, "error": {"code": …, "message": …}}`. Hata kodları: `unauthorized` (401), `forbidden` / `ip_not_allowed` (403), `not_found` (404), `conflict` (409), `invalid_params` (422), `rate_limited` / `bulk_limited` (429).

| Yöntem ve yol | Yetki | Açıklama |
|---|---|---|
| GET /accounts | accounts:read | Hesap listesi (`?status=active\|suspended`, `?domain=`). |
| GET /accounts/{kullanıcı} | accounts:read | Hesap ayrıntısı, kullanım ve `connection`: müşteri paneli adresi, SFTP (sunucu, port, kullanıcı, dizin), nameserver'lar ve e-posta kuruluysa webmail ile IMAP/POP3/SMTP sunucuları ve portları. |
| POST /accounts | accounts:write | Hesap aç: `domain`, `package` (ad ya da kimlik), isteğe bağlı `username`, `php`, `email`, `password`, `billing_cycle` (`none` \| `monthly` \| `yearly` \| `custom`), `expires_at` (YYYY-AA-GG), `notify` (`none` \| `activation` \| `password`). Parola gönderilmezse üretilir ve yanıtta döner (`notify=activation` ile e-posta gittiyse dönmez). Yanıtta `connection` ve `customer_panel` de döner; müşteriye bağlantı bilgilerini göstermek için kullan. |
| POST /accounts/{kullanıcı}/renew | accounts:write | Süreyi uzat: `period` (`monthly` \| `yearly`; boşsa hesabın dönemi) ya da `expires_at`. Bugünden ya da mevcut bitişten (hangisi ileriyse) uzatır; süresi dolduğu için askıya alınmış hesabı askıdan çıkarır. |
| POST /accounts/{kullanıcı}/activation | accounts:write | Yeni parola belirleme bağlantısı gönder (`email`; boşsa hesaptaki adres). Öncekini geçersiz kılar. |
| POST /accounts/{kullanıcı}/suspend | accounts:write | Askıya al (`reason`). |
| POST /accounts/{kullanıcı}/unsuspend | accounts:write | Askıdan çıkar. |
| POST /accounts/{kullanıcı}/password | accounts:write | Yeni SFTP/panel parolası. |
| POST /accounts/{kullanıcı}/package | accounts:write | Paket değiştir (`package`). |
| DELETE /accounts/{kullanıcı} | accounts:delete | Hesabı sil (`confirm` = kullanıcı adı). Bekleme süresi açıksa (varsayılan 7 gün) hesap hemen silinmez: askıya alınır, yanıt `202` ve `delete_at` döner; bu sürede `unsuspend` silmeyi iptal eder. |
| POST /accounts/{kullanıcı}/login | accounts:login | Müşteri paneline 60 sn geçerli tek kullanımlık giriş adresi. |
| GET /packages | packages:read | Paket listesi: ad, açıklama (`description`, `description_en`) ve sınırlar (`-1` = sınırsız). |
| GET /server | server:read | Sunucu özeti. |
| GET /accounts/{kullanıcı}/domains | domains:read | Hesabın alan adları. |
| POST /accounts/{kullanıcı}/domains | domains:write | Alan adı ekle: `name`, `kind` (`addon` \| `sub`), `www`, `docroot`. |
| DELETE /accounts/{kullanıcı}/domains/{ad} | domains:write | Alan adını kaldır (`confirm` = alan adı, `delete_files`). |
| GET /accounts/{kullanıcı}/ssl | ssl:read | Sertifikalar ve bitiş tarihleri. |
| POST /accounts/{kullanıcı}/ssl | ssl:write | Let's Encrypt sertifikası al: `domain`, `include_www`, `wildcard`. |
| GET /accounts/{kullanıcı}/databases | databases:read | Veritabanları ve kullanıcıları. |
| POST /accounts/{kullanıcı}/databases | databases:write | Veritabanı aç (`name`); `user` verilirse kullanıcısı da açılır ve tam yetki alır (`password` gönderilmezse üretilir, yanıtta döner). |
| DELETE /accounts/{kullanıcı}/databases/{ad} | databases:write | Veritabanını sil (`confirm` = tam ad); silinmeden önce karantinaya yedeklenir. |
| GET /accounts/{kullanıcı}/mailboxes | mail:read | E-posta kutuları ve kullanımı. |
| POST /accounts/{kullanıcı}/mailboxes | mail:write | Kutu aç: `domain`, `local`, `quota_mb`, `password` (gönderilmezse üretilir). |
| DELETE /accounts/{kullanıcı}/mailboxes/{adres} | mail:write | Kutuyu sil (`confirm` = adres). |
| GET /dns/zones | dns:read | DNS bölgeleri. |
| GET /dns/zones/{bölge} | dns:read | Bölgenin kayıtları. |
| PUT /dns/zones/{bölge}/records | dns:write | Kayıt kümesi yaz: `name`, `type`, `ttl`, `records` (boş liste = sil). |
| GET /backups | backup:read | Yedekleme ayarları özeti, işler ve alınmış yedekler. |
| POST /backups/run | backup:write | Yedeği hemen başlat (`accounts`: isteğe bağlı kullanıcı adı listesi). |
| GET /jobs | jobs:read | Arka planda süren işler. |
| GET /orders | orders:read | Siparişler (`?status=pending\|paid\|completed\|failed\|cancelled`, `?limit=`). |
| GET /orders/{no} | orders:read | Sipariş ayrıntısı. |
| POST /orders | orders:write | Sipariş oluştur: `kind` (`new` \| `renew`), yeni hesapta `package` ve `domain`, yenilemede `account`; `period` (`monthly` \| `yearly`), `customer` (`name`, `email`, `phone`…), `notify`. Tutar paketin fiyatından hesaplanır (gönderilen tutar yok sayılır). Yanıtta `payment_url` (müşteriyi göndereceğin ödeme sayfası) döner. |
| POST /orders/{no}/paid | orders:write | Ödemeyi kendi sisteminde aldıysan bildir (`reference`): yeni hesap açılır ya da süre uzar. Aynı sipariş ikinci kez bildirilirse `409`. |

Sayfada bir "hesap aç" örneği (curl) de vardır.

## Ödeme sonrası otomatik hesap

Kendi sitende ya da faturalama sisteminde ödeme onaylanınca hesabı NonePanel'de otomatik açmak için önerilen yol:

1. Yalnızca `accounts:write` (gerekiyorsa `accounts:read`) yetkili bir anahtar oluştur; **İzinli IP** olarak yalnızca siteni barındıran sunucunun IP'sini yaz ve isteği her zaman o sunucudan (tarayıcıdan değil) gönder.
2. Ödeme sağlayıcının **sunucudan sunucuya** bildirimi (callback/webhook) geldiğinde, ödemeyi sağlayıcının imzasıyla ve tutarıyla doğruladıktan sonra `POST /accounts` çağır: `domain`, ürüne karşılık gelen `package`, müşterinin `email`'i, `billing_cycle` ve `notify: "activation"`.
3. `Idempotency-Key` olarak sipariş numarasını gönder (ör. `order-1042`). Sağlayıcı bildirimi tekrarlarsa ya da bağlantı koparsa ikinci bir hesap açılmaz; ilk yanıt aynen döner.
4. Müşteriye parola gitmez: 48 saat geçerli, tek kullanımlık bir **parolanı belirle** bağlantısı gider (şablon: **Müşteri: hesap etkinleştirme**, [Bildirimler](bildirimler) → E-posta şablonları). Bağlantı kullanılınca müşteri kendi parolasıyla doğrudan paneline girer. Süresi dolarsa `POST /accounts/{kullanıcı}/activation` ile yenisini gönder.
5. Yenilemelerde `POST /accounts/{kullanıcı}/renew` çağır (yine sipariş numarasıyla `Idempotency-Key`).

Panelde SMTP ayarlı değilse e-posta gönderilemez; yanıttaki `warnings` bunu yazar ve parola yanıtta döner.

## Güvenlik önlemleri

Bir anahtar ya da onu kullanan faturalama sistemi ele geçirilirse verilecek zararı sınırlar. Sayfadaki **Güvenlik önlemleri** kartından ayarlanır (korumayı gevşetirken — bekleme süresini kısaltırken ya da sınırı artırırken — doğrulama kodu ister) ve bütün anahtarlara uygulanır:

- **API ile silinen hesap kaç gün sonra silinsin** (varsayılan 7, en fazla 90): `DELETE /accounts/…` hesabı hemen silmez, askıya alır ve [Hesaplar](hesaplar) listesinde **… tarihinde silinecek** etiketiyle gösterir; sana bildirim gelir. Bu sürede hesabı etkinleştirirsen silme iptal olur. **0** hemen siler (önerilmez).
- **Anahtar başına saatte en fazla hesap işlemi** (varsayılan 20): hesap açma, askıya alma ve silme sayılır. Aşılırsa o anahtarın bu istekleri bir saat `429 bulk_limited` ile reddedilir ve sana **kritik** bildirim gelir. Beklemediğin bir şeyse anahtarı hemen iptal et. **0** sınırsız.
- Faturalama sistemine **silme yetkisi verme** ve anahtara **IP kısıtı** koy (Faturalama şablonu bunu kendiliğinden yapar).

## Webhook'lar

Hesap açılınca, askıya alınınca, askıdan çıkınca, paketi değişince ya da silinince ve bir panel bildirimi oluşunca (kritik, uyarı, bilgi), NonePanel verdiğin adrese imzalı bir istek gönderir. Panelden, API'den ya da komut satırından yapılan değişikliklerin hepsi için çalışır.

1. **Webhook ekle** → **Ad**, **Adres** (yalnızca `https://`), **Olaylar**, doğrulama kodu → **Ekle**.
2. **İmza gizli anahtarı** (`whsec_…`) bir kez gösterilir; alıcı tarafa kaydet.
3. **Deneme gönder** hemen bir `ping` olayı yollar ve sonucu yazar. **Teslimler** son 20 teslimi (durum, deneme, HTTP kodu, süre) gösterir. **Kapat / Aç**, **Sil**.

İstek gövdesi: `{"id", "event", "created_at", "data"}`. Başlıklar: `X-NonePanel-Event`, `X-NonePanel-Delivery` (benzersiz; aynısı ikinci kez gelirse yok say) ve `X-NonePanel-Signature: t=<zaman>,v1=<imza>`. İmza, gizli anahtarla `"<zaman>.<ham gövde>"` metninin HMAC-SHA256 değeridir (onaltılık). Doğrularken zamanın 5 dakikadan eski olmadığına da bak; sayfada PHP örneği var.

- 2xx dışındaki yanıtlar ve 10 saniyelik zaman aşımı başarısız sayılır; 1, 5, 15, 60 ve 240 dakika sonra yeniden denenir. Art arda 50 başarısız teslimden sonra webhook kendiliğinden kapanır.
- Yönlendirmeler izlenmez. Adres iç ağa (10.x, 192.168.x, 127.x…) ya da bu sunucunun kendisine çıkamaz; bağlantı denetlenen IP'ye sabitlenir.
- Teslim kayıtları 30 gün saklanır. En fazla 20 webhook eklenebilir.

## MCP: yapay zekâ istemcilerini bağlamak

Claude, Cursor ya da MCP destekleyen başka bir istemci sunucuya `https://sunucu:4643/api/mcp` adresinden bağlanır.

- Taşıma: Streamable HTTP. Kimlik: `Authorization: Bearer <anahtar>` (en az `mcp:read`).
- Panel içindeki [asistan](asistan)la aynı araçlar sunulur. Değişiklik araçları için `mcp:write` gerekir ve onayı istemci sorar. Silme, parola ve kabuk işlemleri yoktur.
- MCP ile yapılan işlemler audit kayıtlarına "· MCP" ekiyle yazılır.
- Sayfada örnek istemci ayarı (JSON) vardır.

> Panel kurulumda üretilen sertifikayı kullanıyorsa bazı istemciler bağlanmayı reddeder; [Sunucu adı](sunucu-ayarlari) sayfasından panele Let's Encrypt sertifikası al ve istemcide sunucu adını kullan. Anahtara IP kısıtı koyman önerilir.
