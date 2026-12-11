# NonePanel — sunucuya kurulum (Faz 1 test kurulumu)

Bu belge, bir dedicated sunucuya NonePanel'i sıfırdan kurmak içindir. Faz 7'deki herkese açık kurulum
(imzalı RPM deposu, kurulum sihirbazı) gelene kadar kurulum bir **paket dosyası** ile yapılır.

## 1. Sunucu gereksinimleri

| | Gerekli | Not |
|---|---|---|
| İşletim sistemi | **AlmaLinux 10** (minimal), x86_64 | Başka panel kurulu olmamalı |
| CPU / RAM | 2 çekirdek, 2 GB | 4 GB önerilir |
| Disk | `/` en az 10 GB boş | |
| **/home** | **Ayrı bölüm, XFS** | Hesap disk kotası için şart. İşletim sistemini kurarken bölümlendirmede `/home`'u ayrı oluştur (sağlayıcının hazır imajında yoksa destekten iste ya da özel bölümlendirme seç). |
| Sunucu adı | FQDN, ör. `node1.ornek.com` | `hostnamectl set-hostname node1.ornek.com` |
| IP | Statik | Ek IP'ler sonradan panelden eklenir |
| SELinux | Enforcing | AlmaLinux'ta varsayılan |
| Açık portlar | 22, 80, 443, 4643 | Sağlayıcının kendi güvenlik duvarı varsa oradan da aç |

SSL denemek için bir test alan adının **A kaydını** sunucunun IP'sine yönlendir (ör. `test.ornek.com`).

## 2. Tek komutla kurulum (CWP tarzı)

Sunucuya root olarak bağlan (PuTTY ya da terminal) ve şunu çalıştır:

```bash
cd /usr/local/src
curl -fsSLO https://nonepanel.noneserver.com/install.sh
sh install.sh
```

Betik sistemi denetler (root, AlmaLinux 10, x86_64), son paketi indirir, SHA-256 özetini doğrular,
`/usr/local/src/nonepanel-<sürüm>` altına açar ve kurulumu başlatır. Kurulum sonunda panel yöneticisi
oluşturulur ve panel adresi yazılır. Ek seçenekler kuruluma geçer: `sh install.sh --yes`.

Paketi başka bir adresten indirmek için: `NP_BASE=https://ornek.com/dl sh install.sh`.
Sunucudaki bir paketle (internete çıkmadan): `NP_FILE=/root/nonepanel.tar.gz sh install.sh`
(yanında `nonepanel.tar.gz.sha256` varsa o da doğrulanır).

`install.sh` GitHub Pages'ten (`site/` klasörü, `nonepanel.noneserver.com`) yayınlanır; paket
(`nonepanel.tar.gz` + `.sha256`) GitHub Releases'teki son sürümden indirilir.

## 2b. Elle kurulum: paketi hazırla (geliştirme makinesinde)

```bash
./installer/build-bundle.sh
# → dist/nonepanel-<sürüm>.tar.gz ve .sha256
```

## 3. Sunucuya kopyala ve kur

```bash
scp dist/nonepanel-<sürüm>.tar.gz* root@SUNUCU:/root/
ssh root@SUNUCU
cd /root && sha256sum -c nonepanel-<sürüm>.tar.gz.sha256
tar xzf nonepanel-<sürüm>.tar.gz && cd nonepanel-<sürüm>
./installer/install.sh
```

- Önce **ön kontrol** (preflight) çalışır; engelleyici bir sorun varsa kurulum başlamaz ve ne yapılacağını yazar.
- `/home` kotası ilk kez açılıyorsa yeniden başlatma isteyebilir. Yeniden başlattıktan sonra aynı klasörde
  `./installer/install.sh --from=20` ile devam edilir.
- Kurulum sonunda yönetici hesabı sorulur (ad, e-posta, parola). İlk girişte iki adımlı doğrulama kurulur.
- Her adım idempotenttir: yarıda kalırsa ya da sonradan yeni sürüm gelirse aynı komut yeniden çalıştırılır
  (mevcut kurulumda **güncelleme** olarak davranır; hesaplar, veritabanları ve ayarlar korunur).
- Günlük: `/var/log/nonepanel/install-<zaman>.log`.

## 4. Kurulumdan sonra

```bash
/usr/libexec/nonepanel/steps/../preflight.sh   # (isteğe bağlı) tekrar ön kontrol
bash installer/verify.sh                       # her şey yerinde mi — 40'a yakın denetim
```

1. Tarayıcıda `https://SUNUCU_IP:4643` — sertifika NonePanel'in kendi CA'sıyla imzalı; uyarıyı geçebilir ya da
   `/etc/nonepanel/pki/web-ca.crt` dosyasını bilgisayarına güvenilir olarak ekleyebilirsin.
2. **Alan adları → SSL sertifikaları → SSL ayarları:** önce **Let's Encrypt test ortamı** ile dene, sorunsuzsa
   **Let's Encrypt**'e geç (gerçek ortamda başarısız denemelerin hız sınırı vardır).
3. Sunucuyu bir kez yeniden başlat ve `verify.sh`'i tekrar çalıştır (her şeyin açılışta geldiğini doğrular).
4. `docs/TEST-LIST.md` üzerinden son kontrol.

## Önerilen güvenlik ayarları (kurulum bunları kendisi değiştirmez)

- SSH'a anahtarla giriyorsan: `/etc/ssh/sshd_config.d/` altında `PermitRootLogin prohibit-password`
- Cockpit kullanmıyorsan: `systemctl disable --now cockpit.socket; firewall-cmd --permanent --remove-service=cockpit; firewall-cmd --reload`
