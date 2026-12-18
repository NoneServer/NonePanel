---
title: DNSSEC
section: DNS ve ağ
order: 41
routes: dns.dnssec
summary: Bölgeleri imzalama, DS kaydını alan adı firmasına girme ve güvenle kapatma.
---
DNSSEC, alan adının DNS yanıtlarını imzalar; araya giren biri sahte bir IP döndüremez. Yalnızca bu sunucuda tutulan bölgeler için geçerlidir.

Liste: bölgeler ve durumları (**İmzalı** / **İmzasız**). **Alan adı ara** ile süz.

## Açmak

1. Bölgenin satırında **Aç**. Bölge ECDSA P-256 anahtarıyla imzalanır.
2. Çıkan **DS kaydı** değerlerini alan adını aldığın firmanın panelinde DNSSEC / DS kaydı bölümüne gir. Çoğu firma ayrı alanlar ister: **Anahtar etiketi**, **Algoritma**, **Özet türü**, **Özet**.

DS kaydı girilmezse imza kullanılmaz ama zarar da vermez. DS değerlerini sonradan **DS kaydı** düğmesiyle yeniden görebilirsin.

## Kapatmak (dikkat)

1. **Önce** alan adı firmasındaki DS kaydını sil ve **en az 1–2 gün bekle**.
2. Sonra **Kapat**, "DS kaydını alan adı firmasından kaldırdım (ya da hiç eklemedim)" kutusunu işaretle ve onayla.

DS kaydı dururken imza kaldırılırsa DNSSEC denetleyen çözücüler (Google, Cloudflare…) alan adını bulamaz: site ve e-posta bu kullanıcılar için kesilir.
