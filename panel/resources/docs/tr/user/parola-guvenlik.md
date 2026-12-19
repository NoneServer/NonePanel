---
title: Parola ve güvenlik
section: Başlangıç
order: 11
routes: u.password
summary: Panel ve SFTP parolasını değiştirme, iki aşamalı doğrulama, açık oturumlar ve son girişler.
---
## Parolayı değiştirmek

Panel girişi ve SFTP aynı parolayı kullanır; buradan değiştirince ikisi birlikte değişir.

1. **Mevcut parola**, **Yeni parola**, **Yeni parola (tekrar)**.
2. **Parolayı değiştir**.

Kurallar: kullanıcı adını ya da alan adını içeremez, en az bir harf ve bir rakam içermeli, iki nokta (`:`) içeremez; hizmet sağlayıcının belirlediği en az uzunluk geçerlidir. Değiştirdikten sonra SFTP programındaki parolayı da güncelle.

## İki aşamalı doğrulama

Parolan ele geçse bile hesabına girilemesin: girişte telefonundaki kimlik doğrulama uygulaması (Google Authenticator, Microsoft Authenticator vb.) bir kod da ister.

**Açmak:**

1. **Aç**.
2. Uygulamayla ekrandaki QR kodunu tara (ya da **Anahtar**'ı elle gir).
3. Uygulamanın gösterdiği 6 haneli kodu yaz → **Onayla ve aç**.
4. **Kurtarma kodların** gösterilir: telefonunu kaybedersen bu kodlarla girersin; her biri bir kez kullanılır. Güvenli bir yere kaydet; bu ekran bir daha gösterilmez.

Kod kabul edilmiyorsa telefonunun saati yanlış olabilir; saati otomatik yap.

**Açıkken:** kalan kurtarma kodu sayısı yazar. **Yeni kurtarma kodları** üretebilir ya da **Kapat** ile kapatabilirsin; ikisi de uygulamadaki kodu ya da bir kurtarma kodunu ister.

Telefonunu ve kurtarma kodlarını birlikte kaybettiysen hizmet sağlayıcın kimliğini doğruladıktan sonra iki aşamalı doğrulamayı kapatabilir.

## SFTP anahtarları

Parola yerine SSH anahtarıyla SFTP girişi (FileZilla, WinSCP, terminal). **Yeni açık anahtar** kutusuna `.pub` dosyasının içeriğini (ör. `ssh-ed25519 AAAA… ad`) yapıştır, isteğe bağlı bir ad ver ve **Anahtar ekle**. En fazla 20 anahtar; ed25519, ECDSA ya da en az 2048 bit RSA. **Özel anahtarını asla paylaşma.** Parolayla giriş açık kalır. Kaldırmak için anahtarın yanındaki çöp kutusu.

Anahtarın yoksa bilgisayarında: `ssh-keygen -t ed25519` (Windows'ta PowerShell'de de çalışır); oluşan `id_ed25519.pub` dosyasının içeriğini ekle.

## Açık oturumlar

Hesabınla açık oturumlar (tarayıcı, IP, son etkinlik). Kullandığın oturum **bu oturum** olarak işaretlidir. **hizmet sağlayıcın** etiketi, hizmet sağlayıcının destek için panelini açtığını gösterir. **Diğer oturumları kapat**: bu tarayıcı dışındaki tüm oturumlar kapanır.

## Son girişler

Girişlerin listesi: zaman, IP, cihaz ve sonuç (**Başarılı**, **Hatalı parola**, **Hatalı doğrulama kodu**), **yeni cihaz** etiketi. Tanımadığın bir giriş görürsen hemen parolanı değiştir ve diğer oturumları kapat.
