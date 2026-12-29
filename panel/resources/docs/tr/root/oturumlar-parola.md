---
title: Oturumlar, giriş geçmişi ve parola politikası
section: Güvenlik
order: 86
routes: security.sessions, security.passwords
summary: Yönetici ve müşteri oturumları, giriş geçmişi, yeni cihaz bildirimi ve parola kuralları.
---
## Panel oturumları

Panele kimlerin, hangi cihazlardan girdiği. Tanımadığın bir oturumu kapat ve parolayı değiştir. Daha önce kullanılmamış bir cihazdan giriş yapılınca giriş yapan kişiye e-posta gider.

Sekmeler:

- **Yönetici oturumları:** tüm yöneticilerin açık oturumları (tarayıcı, IP, son etkinlik). Senin oturumun **bu oturum** olarak işaretlidir. **Kapat** tek oturumu, **Diğer oturumlarımı kapat** senin diğer oturumlarını kapatır ("beni hatırla" ile hatırlanan cihazlar da yeniden giriş ister).
- **Müşteri oturumları:** müşterilerin açık oturumları. **yönetici görüntülemesi** etiketi, bir yöneticinin "Müşteri paneline gir" ile açtığı oturumdur. **Tüm müşteri oturumlarını kapat** hepsini kapatır. Bir hesabı askıya aldığında o hesabın açık oturumları kendiliğinden kapanır; müşteri parolasını değiştirince diğer oturumları kapanır. **Müşteriye yeni cihazdan girişi e-postayla bildir** seçeneği (hesapta e-posta varsa).
- **Giriş geçmişi:** zaman, panel (yönetici/müşteri), kim, IP, cihaz, sonuç (**Başarılı**, **Hatalı parola**, **Hatalı doğrulama kodu**) ve **yeni cihaz** etiketi. **Sonuç** ve **Yeni cihazdan** filtreleri. Kayıtlar 90 gün saklanır. Hatalı denemeler ayrıca [Otomatik engelleme](otomatik-engelleme)'ye sayılır.

## Parola politikası

Yönetici parolaları ile müşteri parolaları (panel/SFTP ve FTP) için kurallar. Var olan parolalar etkilenmez; kurallar yeni belirlenen parolalarda geçerlidir. Panelin ürettiği parolalar her zaman kurallara uyar.

| Kural | Açıklama |
|---|---|
| Yönetici / Müşteri: en az uzunluk | En az 12 (SFTP ve sistem tarafının alt sınırı). Harf ve rakam her zaman zorunlu. Uzunluk, karmaşıklıktan daha çok koruma sağlar. |
| Büyük ve küçük harf zorunlu | |
| Sembol zorunlu | `! ? #` gibi; iki nokta (`:`) kullanılamaz. |
| Zayıf parolaları engelle | Kullanıcı adı, alan adı ya da e-posta içeren; yaygın kelime (parola, admin, takım ve şehir adları…) üzerine kurulu; `123456` / `qwerty` gibi diziler içeren parolalar reddedilir. |
| Sızmış parolaları engelle | Parola, veri sızıntılarında görülmüş parolalar listesinde (HaveIBeenPwned) aranır. Parolanın kendisi gönderilmez: yalnızca SHA-1 özetinin ilk 5 karakteri gider. Servise ulaşılamazsa parola reddedilmez. |

**Kaydet**. Sağda **Geçerli kurallar** özetlenir.

**Bir parolayı dene:** kimin için (yönetici/müşteri) seç, parola yaz, **Dene**. Deneme kaydedilmez.
