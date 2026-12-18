---
title: PostgreSQL
section: Veritabanları
order: 62
routes: pg.index
summary: Hesaplar için PostgreSQL veritabanı ve kullanıcıları, yetkiler, bağlantı bilgileri.
---
PostgreSQL isteğe bağlı bir bileşendir. Kurulu değilse sayfada uyarı çıkar: [Bileşenler](servisler)'den PostgreSQL'i kur. NoneCore güvenli ayarlarla yapılandırır: yalnızca `127.0.0.1`, SCRAM parolalar. Müşterilerin kullanabilmesi için pakette **PostgreSQL veritabanları** özelliği açık olmalı; veritabanı sınırı MySQL ile ortaktır.

Sunucu yalnızca bu sunucudaki sitelere ve uygulamalara açıktır; her hesap yalnızca kendi veritabanlarını görür. Veritabanları [yedeklemeye](yedekleme) dahildir.

Üstte **Hesap** seç.

## Veritabanı oluşturmak

1. **Yeni veritabanı**.
2. **Ad:** küçük harf, rakam ve `_` (en fazla 32 karakter). Hesap öneki kendiliğinden eklenir.
3. **Aynı adda tam yetkili bir kullanıcı da oluştur** (önerilir). Parola otomatik üretilir ve **bir kez** gösterilir.
4. **Oluştur**.

## Kullanıcılar

**Yeni kullanıcı**: **Ad**, **Parola** (**Yeni parola üret**), isteğe bağlı **Tam yetki verilecek veritabanı**.

- **Parola değiştir:** unutulan parola görüntülenemez; yenisi belirlenir.
- **Sil:** bu kullanıcıyla açık bağlantılar kesilir; kullanıcıyı kullanan siteler bağlanamaz.
- **Giriş kapalı** etiketi: kullanıcının girişi kapatılmış (ör. hesap askıda).

## Yetkiler

Veritabanının **Yetkiler** düğmesi, her kullanıcı için: **Tam yetki**, **Salt okuma** ya da **Erişim yok**.

- Tam yetkili kullanıcılar tabloları ortak sahiplikle oluşturur: aynı veritabanındaki diğer tam yetkili kullanıcı da değiştirebilir.
- Salt okuma kullanıcısı yalnızca okur (sonradan oluşturulan tablolar dahil).
- Güvenilir eklentiler (`pgcrypto`, `uuid-ossp`, `hstore`, `citext`…) tam yetkili kullanıcıyla `CREATE EXTENSION` ile açılabilir.

## Bağlantı bilgileri

Sayfadaki **Bağlantı bilgileri** kutusu: **Sunucu** `127.0.0.1`, **Port** `5432` ve örnek bağlantı adresi.

- Uzaktan (sunucu dışından) bağlantı kapalıdır; gerekirse SSH tüneli kullan.
- PHP sitelerinin bağlanması için [PHP → Eklentiler](php)'den `pgsql` eklentisini kur.

## Silmek

**Sil**: silmeden önce bir döküm alınır ve [Karantina](karantina)'da saklanır. Kullanıcılar silinmez, yalnızca bu veritabanındaki yetkileri kalkar. Onay için tam adı yaz.
