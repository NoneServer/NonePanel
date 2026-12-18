---
title: SSH ayarları
section: Güvenlik
order: 81
routes: security.ssh
summary: SSH portu, root girişi, parolayla giriş, root SSH anahtarları ve kaba kuvvet koruması.
---
Sunucuya SSH ile nasıl girileceğini belirler. Hesapların SFTP girişi bu ayarlardan etkilenmez.

## Güvenli deneme (3 dakika kuralı)

SSH ayarı değişiklikleri önce **denemeye** açılır:

1. **Uygula…** → onay ve doğrulama kodu. Ayarlar hemen uygulanır; açık SSH oturumların kapanmaz.
2. Sayfada "Yeni SSH ayarları deneniyor" kutusu ve geri sayım çıkar. **Bu oturumu kapatmadan** yeni bir terminal aç ve gösterilen komutla girmeyi dene. Eski port onaylayana kadar açık kalır.
3. Girebiliyorsan **Girebiliyorum, onayla**. Ayarlar kalıcı olur.
4. Onaylamazsan ya da **Geri al**'a basarsan 3 dakika sonunda eski ayarlara kendiliğinden dönülür.

Böylece yanlış bir ayarla sunucuya erişimini kaybetmezsin.

## Ayarlar

| Ayar | Seçenekler |
|---|---|
| SSH portu | 22 dışında bir port (ör. 2222, 22022) otomatik taramaları büyük ölçüde azaltır. SELinux ve güvenlik duvarı kendiliğinden ayarlanır. |
| Root girişi | **Parola ya da anahtarla** (varsayılan, en az korumalı) · **Yalnızca SSH anahtarıyla** (önerilen; root parolası bilinse bile giriş yapılamaz; önce bir anahtar ekle) · **Kapalı** (root ile doğrudan girilemez; wheel grubundaki bir kullanıcıyla girip `sudo` kullanılır). |
| Parolayla giriş | Kapatılırsa yönetici kullanıcılar yalnızca SSH anahtarıyla girer. Hesapların SFTP girişi parolayla çalışmaya devam eder. |

Panel, kilitlenmeye yol açacak seçimlere izin vermez: root için kayıtlı anahtar yoksa "Yalnızca SSH anahtarıyla", wheel grubunda kullanıcı yoksa "Kapalı" seçilemez.

## Root SSH anahtarları

Bu anahtarlarla root olarak parolasız girilir.

- **Anahtar ekle:** bilgisayarındaki **açık** anahtarı yapıştır: OpenSSH satırı (`ssh-ed25519 …`, `ssh-rsa …`) ya da PuTTYgen'in "Public key" kutusundaki metin. Özel anahtarı (`.ppk`, `id_ed25519`) yapıştırma. İsteğe bağlı **Açıklama** (ör. "ofis bilgisayarı").
- **Yeni anahtar üret:** sunucuda yeni bir Ed25519 anahtar çifti üretilir, açık anahtar root'a eklenir. Özel anahtar **yalnızca bir kez** gösterilir ve sunucuda saklanmaz. **PuTTY için (.ppk)** ya da **OpenSSH için** indir.
  - PuTTY: Session → Host Name = sunucu adı, Port = SSH portu · Connection → SSH → Auth → Credentials: indirdiğin `.ppk` · Connection → Data: Auto-login username = `root`.
  - Terminal: `ssh -i indirilen-dosya -p PORT root@sunucu`.
- **Sil:** anahtar artık girişte kullanılamaz.

## Kaba kuvvet koruması

Bir IP adresinin SSH portuna dakikada açabileceği yeni bağlantı sayısı. Aşan bağlantılar düşürülür; beyaz listedeki adresler muaftır. SFTP programları birkaç bağlantı birden açabildiği için 10 iyi bir başlangıçtır. **Dakikada en fazla** değerini seç ve **Kaydet**; kapatmak da mümkündür.

Tekrar eden başarısız girişler ayrıca [Otomatik engelleme](otomatik-engelleme) tarafından engellenir.
