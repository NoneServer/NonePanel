---
title: İkincil DNS
section: DNS ve ağ
order: 42
routes: dns.secondary
summary: Bölgelerin kopyasını başka bir DNS sunucusunda tutarak kesintiye karşı koruma.
---
Bölgelerin bir kopyası başka bir DNS sunucusunda tutulursa bu sunucu kapandığında da alan adları çözülmeye devam eder. Burada yazdığın sunucular bölgeleri bu sunucudan çekebilir (bölge aktarımı) ve her değişiklikte haberdar edilir.

## Kurulum

1. **Sunucu ekle**: ikincil sunucunun **IP adresi** ve isteğe bağlı **Not** (ör. "ns3 — ikinci sunucu").
2. **Kaydet ve uygula**. Bölgeler ikincil sunuculara açılır ve bildirim gönderilir.

İkincil sunucuda yapılacaklar:

- İkincil sunucu bu sunucunun **53/TCP** portuna ulaşabilmeli ([Güvenlik duvarı](guvenlik-duvari)'nda açık olmalı).
- İkincil sunucunun adını (ör. `ns3.ornek.com`) [Nameserver ayarları](dns)'na ekle; alan adı firmasında da nameserver olarak yaz.
- İkincil sunucuda bölgeleri "slave/secondary" olarak bu sunucunun IP'sinden çekecek şekilde tanımla.

Yeni bölgeler ikincil sunuculara kendiliğinden açılır. Aktarım yalnızca yazdığın IP'lere izinlidir. Bütün sunucuları kaldırıp kaydedersen ikincil DNS kapanır ve aktarım izinleri kaldırılır.
