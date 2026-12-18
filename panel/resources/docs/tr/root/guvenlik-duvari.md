---
title: Güvenlik duvarı, kara liste ve beyaz liste
section: Güvenlik
order: 80
routes: security.firewall, security.block, security.allow
summary: Portları açıp kapatma, IP adreslerini engelleme ya da güvenilir listeye alma.
---
Sunucunun güvenlik duvarı (firewalld) dışarıdan hangi portlara bağlanılabileceğini belirler. Listede olmayan her port kapalıdır. Sayfanın sekmeleri: **Güvenlik duvarı**, **Kara liste**, **Beyaz liste**.

Güvenlik duvarı çalışmıyorsa sayfada uyarı çıkar; [Servisler](servisler)'den başlat.

## Açık servisler ve portlar

- **Açık servisler:** kurulumla açılan standart servisler (web 80/443, panel 4643, müşteri paneli 4644, DNS 53, FTP…). **SSH portu** [SSH ayarları](ssh)'ndan değiştirilir. "Kapatılırsa sunucuya erişim kaybolur" uyarılı portları kapatma.
- **Açık portlar:** senin açtığın portlar; **herkese açık** ya da yalnızca bir IP/ağa.

### Port açmak

1. **Port aç**.
2. **Port ya da aralık** (ör. `3000` ya da `8000-8010`), **Protokol** (TCP/UDP).
3. **Yalnızca bu IP ya da ağa** (boşsa herkese açılır).
4. **Not** (ör. "Node.js uygulaması") → **Aç**.

Port açmak yalnızca güvenlik duvarına izin verir; o portta bir programın dinliyor olması gerekir. Veritabanı portlarını (3306, 5432) buradan açma; [Uzaktan erişim](mysql-sunucu) sayfasını kullan.

**Kapat** portu kapatır.

## Kara liste

Bu adreslerden gelen her bağlantı düşürülür: siteler, panel, SSH, e-posta. Açık oturumları da hemen kesilir.

**Adres ekle**:

- **IP adresleri ya da ağlar:** her satıra bir adres (virgülle de ayırabilirsin). Tek IP ya da ağ; en geniş IPv4 /8, IPv6 /32. Tek seferde en fazla 500 adres.
- **Süre:** süreli engellenen kayıt süresi dolunca kendiliğinden kalkar; ya da **kalıcı**.
- **Not** (ör. "giriş denemesi yapan bot"), doğrulama kodu → **Ekle**.

Listede **otomatik** etiketli kayıtları [Otomatik engelleme](otomatik-engelleme) eklemiştir. **IP ya da not ara**, **Çıkar** (birden fazla seçip toplu çıkarılabilir).

> Kendi bağlandığın IP'yi kara listeye ekleme; panele erişimin kesilir.

## Beyaz liste

Bu adresler güvenlik duvarına takılmaz: tüm portlara bağlanabilir ve SSH kaba kuvvet sınırından, otomatik engellemeden muaftır. Yalnızca güvendiğin **sabit** adresleri ekle (ör. ofis, yedekleme sunucusu). Dinamik ev IP'lerini ekleme; adres başkasına geçebilir. Ekleme biçimi kara listeyle aynıdır.

Yalnızca tek bir siteye erişimi engellemek için [Web sunucusu kuralları](kurallar)'ndaki **Engellenen IP'ler**'i, ülke bazında engellemek için [Ülke engelleme](ulke-engelleme)'yi kullan.
