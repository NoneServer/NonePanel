---
title: PostgreSQL
section: Veritabanları
order: 31
routes: u.pg
summary: PostgreSQL veritabanı ve kullanıcıları, yetkiler ve bağlantı bilgileri.
---
PostgreSQL veritabanların ve kullanıcıların. Veritabanı yalnızca bu sunucudaki sitelere ve uygulamalara açıktır; yedeklemeye dahildir. Veritabanı sınırı MySQL ile ortaktır. "PostgreSQL bu sunucuda kurulu değil" yazıyorsa hizmet sağlayıcınla görüş.

## Veritabanı oluşturmak

1. **Yeni veritabanı**, **Ad** (küçük harf, rakam, `_`; hesap öneki eklenir).
2. **Aynı adda tam yetkili bir kullanıcı da oluştur** (önerilir).
3. **Oluştur**. Parola **bir kez** gösterilir; kopyala.

## Kullanıcılar ve yetkiler

- **Yeni kullanıcı:** ad, parola (**Yeni parola üret**), isteğe bağlı tam yetki verilecek veritabanı.
- Veritabanının **Yetkiler** düğmesi: her kullanıcı için **Tam yetki**, **Salt okuma** ya da **Erişim yok**.
- **Parola değiştir:** unutulan parola gösterilemez, yenisi belirlenir.
- **Sil:** kullanıcının açık bağlantıları kesilir.

Tam yetkili kullanıcılar tabloları ortak sahiplikle oluşturur. Salt okuma kullanıcısı yalnızca okur. `pgcrypto`, `uuid-ossp`, `hstore`, `citext` gibi eklentiler tam yetkili kullanıcıyla `CREATE EXTENSION` ile açılabilir.

## Bağlantı bilgileri

**Sunucu** `127.0.0.1`, **Port** `5432`. Uzaktan bağlantı kapalıdır; gerekirse SSH tüneli kullan. PHP sitelerin için sunucuda `pgsql` eklentisi kurulu olmalı; yoksa hizmet sağlayıcınla görüş.

## Silmek

**Sil**: silmeden önce bir döküm alınır ve sunucuda saklanır. Onay için tam adı yaz.
