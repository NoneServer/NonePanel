---
title: Otomatik engelleme
section: Güvenlik
order: 82
routes: security.autoban
summary: Art arda yanlış parola deneyen IP adreslerini süreli olarak kara listeye alma.
---
Art arda yanlış parola deneyen IP adresleri belirli bir süre kara listeye alınır; bu sürede sunucuya hiçbir yoldan bağlanamazlar. Aynı IP yeniden denerse süre her seferinde iki katına çıkar. Beyaz listedeki adresler ve sunucunun kendisi hiç engellenmez.

İzlenen girişler: **SSH / SFTP**, **Panel girişi** (root ve müşteri paneli, API anahtarı denemeleri dahil), **E-posta** (IMAP, POP3, SMTP gönderim girişi), **Webmail** ve **FTP**. Her biri için sınır ayrı ayarlanır.

## Durum

Açık/kapalı, şu an otomatik engelli IP sayısı ve izlenen IP sayısı.

## Ayarlar

| Ayar | Anlamı |
|---|---|
| Otomatik engelleme açık | Kapalıyken denemeler sayılmaz; var olan engeller süreleri dolunca kalkar. |
| Başarısız deneme | Kaç yanlış denemede engellensin (ör. 5). |
| Süre içinde (dakika) | Denemelerin sayıldığı zaman aralığı (ör. 10 dakikada 5 deneme). |
| Engel süresi (dakika) | İlk engelin süresi. |
| Tekrar edende süreyi iki katına çıkar | 1 saat → 2 saat → 4 saat… (30 gün içindeki engeller sayılır). |
| En uzun engel (saat) | İki katına çıkma bu süreyi geçmez. |

**Kaydet**.

## Son olaylar

Her olayda IP, ülke (ülke veritabanı indirildiyse), hangi giriş, kaçıncı engel, başarısız deneme sayısı ve denenen kullanıcı adı. Engellenmeyen olayların nedeni yazar: **yerel adres**, **sunucunun kendi adresi**, **beyaz listede**, **Cloudflare adresi**.

- **Engeli kaldır:** IP'yi kara listeden hemen çıkarır.
- **beyaz listeye:** IP'yi [Beyaz liste](guvenlik-duvari)'ye ekler (yalnızca sabit ve güvendiğin adresler için).

> Kendini yanlışlıkla engellediysen başka bir ağdan (ör. telefonun mobil verisi) panele girip **Engeli kaldır**'a bas. Panele hiç ulaşamıyorsan sunucunun konsolundan (sağlayıcının web konsolu) root olarak `nonecore call fw.block.remove '{"net":"IP-ADRESİN"}'` çalıştır. Bu komut [Terminal](terminal) → **Kurtarma** bölümünde de hazırdır.
