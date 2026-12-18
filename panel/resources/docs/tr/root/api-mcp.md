---
title: API anahtarları ve MCP
section: Araçlar
order: 103
routes: api.keys
summary: Faturalama sistemleri ve betikler için REST API; yapay zekâ istemcileri için MCP bağlantısı.
---
Faturalama sistemin (ör. WHMCS) ya da kendi betiklerin hesap açıp askıya alabilsin diye API anahtarı oluşturursun. Aynı anahtarlar Claude, Cursor gibi yapay zekâ istemcilerinin **MCP** ile bağlanması için de kullanılır.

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
| packages:read | Paket listesi. |
| server:read | Sürüm, yük, bellek ve disk özeti. |
| mcp:read | MCP istemcisi sunucu durumuna, günlüklere, hesaplara ve güvenlik olaylarına bakabilir (gizli değerler maskelenir). |
| mcp:write | MCP istemcisi servis yeniden başlatma, SSL alma, IP engelleme gibi değişiklikleri de yapabilir (silme yok). mcp:read ile birlikte verilmeli. |

4. **İzinli IP adresleri** (isteğe bağlı ama önerilir) ve **Bitiş tarihi** (isteğe bağlı).
5. Doğrulama kodu → **Oluştur**. Anahtar **bir kez** gösterilir; kopyalayıp kullanacağın sisteme kaydet. Kaybedersen iptal edip yenisini oluştur.

Listede her anahtarın son kullanımı, IP kısıtı, bitişi ve durumu (**iptal edildi**, **süresi doldu**) görünür. **İptal et**: bu anahtarı kullanan sistemler hemen erişimini kaybeder; geri alınamaz.

## REST API

Sayfadaki **API belgeleri** bölümünde adres ve uç noktalar yazar.

- Adres: `https://sunucu:4643/api/v1/…`
- Kimlik: `Authorization: Bearer <anahtar>` başlığı. İstek ve yanıt JSON. Anahtar başına dakikada 120 istek.
- Yanıt: `{"ok": true, "data": …}` ya da `{"ok": false, "error": {"code": …, "message": …}}`. Hata kodları: `unauthorized` (401), `forbidden` / `ip_not_allowed` (403), `not_found` (404), `conflict` (409), `invalid_params` (422), `rate_limited` (429).

| Yöntem ve yol | Yetki | Açıklama |
|---|---|---|
| GET /accounts | accounts:read | Hesap listesi (`?status=active\|suspended`, `?domain=`). |
| GET /accounts/{kullanıcı} | accounts:read | Hesap ayrıntısı ve kullanım. |
| POST /accounts | accounts:write | Hesap aç: `domain`, `package` (ad ya da kimlik), isteğe bağlı `username`, `php`, `email`, `password`. Parola gönderilmezse üretilir ve yanıtta döner. |
| POST /accounts/{kullanıcı}/suspend | accounts:write | Askıya al (`reason`). |
| POST /accounts/{kullanıcı}/unsuspend | accounts:write | Askıdan çıkar. |
| POST /accounts/{kullanıcı}/password | accounts:write | Yeni SFTP/panel parolası. |
| POST /accounts/{kullanıcı}/package | accounts:write | Paket değiştir (`package`). |
| DELETE /accounts/{kullanıcı} | accounts:delete | Hesabı sil (`confirm` = kullanıcı adı). |
| POST /accounts/{kullanıcı}/login | accounts:login | Müşteri paneline 60 sn geçerli tek kullanımlık giriş adresi. |
| GET /packages | packages:read | Paket listesi. |
| GET /server | server:read | Sunucu özeti. |

Sayfada bir "hesap aç" örneği (curl) de vardır.

## MCP: yapay zekâ istemcilerini bağlamak

Claude, Cursor ya da MCP destekleyen başka bir istemci sunucuya `https://sunucu:4643/api/mcp` adresinden bağlanır.

- Taşıma: Streamable HTTP. Kimlik: `Authorization: Bearer <anahtar>` (en az `mcp:read`).
- Panel içindeki [asistan](asistan)la aynı araçlar sunulur. Değişiklik araçları için `mcp:write` gerekir ve onayı istemci sorar. Silme, parola ve kabuk işlemleri yoktur.
- MCP ile yapılan işlemler audit kayıtlarına "· MCP" ekiyle yazılır.
- Sayfada örnek istemci ayarı (JSON) vardır.

> Panel kurulumda üretilen sertifikayı kullanıyorsa bazı istemciler bağlanmayı reddeder; [Sunucu adı](sunucu-ayarlari) sayfasından panele Let's Encrypt sertifikası al ve istemcide sunucu adını kullan. Anahtara IP kısıtı koyman önerilir.
