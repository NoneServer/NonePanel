# NoneCore — İşlem Beyaz Listesi (v0.1 taslak)

NoneCore **yalnızca** bu listedeki işlemleri kabul eder. Listede olmayan her istek `unknown_op` hatasıyla reddedilir.
Serbest komut çalıştırma, dosya yolu alma veya shell string'i kabul etme **yoktur**.

## Genel kurallar
- **Taşıma:** Panel → NoneCore: mTLS (TCP 7443, yalnızca panel sertifikası). Yerel CLI → NoneCore: Unix socket `/run/nonecore/nonecore.sock` (root:root 0600).
- **İstek:** `{ "op": "account.create", "request_id": "<uuid>", "params": {...} }`
- **Doğrulama:** Her parametre tipli ve regex'li. Kullanıcı adı / domain / PHP sürümü kuralları OpenAPI ile **aynı** desenlerdir.
- **Çalıştırma:** Komutlar `execve` argüman dizisiyle; ortam değişkenleri temizlenir; tam yol kullanılır (`/usr/sbin/useradd`).
- **Config dosyaları:** Yalnızca gömülü şablonlardan üretilir; önce geçici dosyaya yazılır → test edilir → atomik `rename`.
- **Geri alma:** Her işlem adımlardan oluşur; bir adım başarısız olursa tamamlanan adımlar ters sırada geri alınır.
- **İdempotent:** Aynı `request_id` ikinci kez gelirse ilk sonucun kaydı döner.
- **Audit:** Her istek `/var/log/nonepanel/audit.jsonl` dosyasına yazılır (op, request_id, parametre özeti — parolalar maskeli —, sonuç, süre).
- **Kilit:** Aynı hesap üzerinde aynı anda tek işlem (hesap bazlı mutex).

## İşlemler

| Op | API ucu | Adımlar | Geri alma |
|---|---|---|---|
| `system.info` | `GET /servers/{id}` | OS, CPU seviyesi, kaynaklar, servis durumları (salt okunur) | — |
| `php.list` | `GET /servers/{id}/php-versions` | Kurulu Remi/AppStream PHP sürümleri, `full`/`limited` mod (salt okunur) | — |
| `account.create` | `POST /accounts` | 1) ayrılmış ad + çakışma kontrolü 2) `useradd` (shell: `/sbin/nologin`) 3) home `0710`, `public_html`, `logs`, `tmp` 4) XFS kullanıcı + proje kotası 5) systemd slice (CPU/RAM/IO/pids) 6) PHP-FPM pool (sandbox drop-in) 7) nftables çıkış kuralları (skuid) 8) birincil vhost (`vhost.write`) | Ters sırada: vhost, nft, pool, slice, kota, home, kullanıcı |
| `account.suspend` | `POST /accounts/{id}/suspend` | vhost'ları "askıda" şablonuna çevir → pool durdur → slice'taki süreçleri durdur → nft çıkışını tamamen kapat → SFTP kilitle | Unsuspend adımları |
| `account.unsuspend` | `POST /accounts/{id}/unsuspend` | Suspend adımlarının tersi | Tekrar suspend |
| `account.delete` | `DELETE /accounts/{id}` | 1) son yedek (Faz 5'e kadar: home tar.zst arşivi) 2) suspend 3) vhost'lar, pool, slice, nft, kota 4) `userdel` 5) home'u karantinaya taşı (7 gün sonra kalıcı silinir) | Karantinadan geri yükleme (manuel) |
| `vhost.write` | `POST /accounts/{id}/domains`, `PATCH /domains/{id}`, IP ataması | nginx şablonu üret → `nginx -t` → atomik yerleştir → `reload` | Eski dosyayı geri koy → `reload` |
| `vhost.remove` | `DELETE /domains/{id}` | nginx dosyasını kaldır → `nginx -t` → `reload` (birincil domain reddedilir) | Dosyayı geri koy |
| `ssl.issue` | `POST /domains/{id}/ssl` | ACME HTTP-01 (webroot) → sertifikayı `/etc/nonepanel/ssl/<domain>/` → `vhost.write` (443) | Eski sertifika / sadece HTTP |
| `ip.add` | `POST /ips` | Adres doğrulama → `nmcli connection modify +ipv4.addresses` → `nmcli up` → erişilebilirlik testi | `nmcli ... -ipv4.addresses` |
| `ip.remove` | `DELETE /ips/{id}` | Atanmış domain yoksa `nmcli ... -ipv4.addresses` (ana IP reddedilir) | Adresi geri ekle |

## Faz 1'de eklenenler
`service.list`, `service.action`, `net.info`, `mysql.info`, `system.updates.check`, `system.updates.apply`, `audit.recent` — uygulandı (core/internal/ops). Başarılı salt-okunur işlemler audit'e yazılmaz (panelin periyodik okumaları kaydı doldurmasın); reddedilen/başarısız her şey yazılır.

**Hesap işlemleri (uygulandı):** `account.create` (kullanıcı → home+ACL → SELinux → parola → kota → slice'lar → PHP-FPM → nft → vhost → kayıt; herhangi bir adım başarısız olursa tümü ters sırada geri alınır), `account.list` (kota, bellek, işlem, FPM durumu), `account.suspend` / `account.unsuspend` (nft → giriş kilidi `usermod -e 1` → FPM → süreçler → "askıda" vhost), `account.password` (stdin ile chpasswd), `account.update` (limits ve/veya php; slice sınırları canlı cgroup'a `systemctl set-property --runtime` ile uygulanır çünkü `daemon-reload` uygulamaz; yeni PHP ile FPM başlamazsa eski yapılandırmaya dönülür; askıdaki hesapta FPM kapalı kalır), `account.delete` (`confirm` = kullanıcı adı; home root'a devredilip `/home/.nonepanel-quarantine`'e taşınır). Hesap işlemleri istemci bağlantısı kopsa da yarıda kesilmez ve tek tek sıraya girer. NoneCore açılışta ağ kurallarını hesap kayıtlarından yeniden üretir.

**Sunucu işlemleri (uygulandı):** `system.power.status` / `system.power` (reboot·poweroff·cancel; `delay_min` ya da `at`, en fazla 31 gün; zamanlı işlem `shutdown +N` ile — `/run/systemd/shutdown/scheduled`'dan okunur, son 5 dakikada yeni girişler engellenir; "hemen" yanıt panele ulaşsın diye 5 sn sonraya kurulur; OS güncellemesi sürerken `force` olmadan reddedilir), `system.time` / `system.time.set` (saat dilimi, NTP sunucuları `sourcedir /etc/nonepanel/chrony` ile — chrony.conf'taki havuz satırı silinmez, yorumlanır; `sync_now` = `chronyc makestep`), `system.hostname.set` (hostnamectl; NoneCore `ProtectHostname=yes` ile kendi UTS ad alanında çalıştığı için ad her yerde hostnamed'den okunur), `cron.list/add/remove/toggle` (root crontab; ortam satırları ve elle eklenen satırlar korunur, etiket `# np:` satırı, devre dışı `#np-off# ` öneki; alan aralıkları doğrulanır, `%` kabul edilmez), `system.logs` (journald, salt okunur; birim beyaz listesi: servisler + hesap FPM'leri + çekirdek; arama düz metin, regex kaçırılır).

**PHP yönetimi (uygulandı):** `php.versions` (depodaki ve kurulu sürümler, destek bitişi, kullanan hesaplar, panelin kullandığı sürüm, iş durumu), `php.install` / `php.update` / `php.remove` (arka planda `systemd-run` + dnf; aynı anda tek paket işi; bitince sürümün FPM'leri `try-reload-or-restart`; kullanımdaki ya da panelin sürümü kaldırılamaz, `confirm` gerekir), `php.extensions` (depo + kurulu paketler, ini dosyalarından modül durumu; depo listesi 1 saat önbellek), `php.extension.set` (install/remove arka planda; enable/disable ini satırını `; NonePanel kapattı:` ile yorumlar, PHP açılışta uyarırsa geri alır; temel paketler kaldırılamaz), `php.ini.get` / `php.ini.set` (beyaz listedeki 21 ayar, `php.d/99-nonepanel.ini`; değerler ini dosyalarından okunur çünkü CLI bazılarını ezer). Not: sunucu dnf 4 kullanır (`--setopt=strict=0`; `--skip-unavailable` dnf 5'e özgü).

**Hesap veritabanları (uygulandı):** `db.list` (tüm ya da bir hesabın veritabanları: boyut, tablo, bağlı kullanıcılar ve yetki seviyesi; kullanıcılar ve yetkili olduğu veritabanları), `db.create` (utf8mb4_unicode_ci), `db.delete` (`confirm` = tam ad; önce `mariadb-dump --single-transaction` → karantina `.sql.gz`, sonra DROP), `db.user.create` / `db.user.password` (12–128 yazdırılabilir ASCII, stdin ile), `db.user.delete`, `db.grant` (`all` · `readonly` · `none`; önce o veritabanındaki tüm yetkiler kaldırılır). Adlar `<hesap>_<ad>` (ad: `^[a-z0-9][a-z0-9_]{0,31}$`), hesap kayıtlı olmalı. `account.delete` sonucu `db_backups` döner.

**IP havuzu (uygulandı):** `ip.list` (havuzdaki ve sunucuda tanımlı adresler; ana IP, sunucuda var mı, atanmış hesaplar — ana IP'de IP'si atanmamış hesaplar da; eklenebilecek arayüzler), `ip.add` (address, prefix, iface, type, note; sunucuda varsa yalnızca havuza alır; yoksa ağ geçidi/ağ/yayın reddi → `arping -D` → `nmcli connection modify +ipvX.addresses` → `ip addr add … noprefixroute`, hata olursa geri alınır), `ip.remove` (ana/atanmış IP reddedilir; `keep_on_system`), `ip.set` (tür/not; tür değişince atanmış hesapların vhost ve snat kuralları yeniden üretilir; ana IP özel yapılamaz, birden fazla hesabı olan IP özel yapılamaz), `ip.assign` (username, address — boş ya da ana IP = varsayılan; özel IP başka hesaptaysa reddedilir; vhost → nginx -t/reload → durum → nft, hata olursa eski duruma dönülür). Hesap durumunda `ip`, `dedicated_ip`.

**SSL (uygulandı):** `ssl.config` / `ssl.config.set` (environment production·staging·custom, email, custom için directory + ca_bundle), `ssl.status` (hesap başına sertifika durumu, kalan gün), `ssl.issue` (username, include_www; Let's Encrypt'te DNS ön denetimi; en fazla 4 dk), `ssl.install` (cert, key, chain — PEM), `ssl.set` (force_https, auto_renew), `ssl.remove`. Hesap durumunda `ssl`. `account.delete` sertifika klasörünü siler. Arka planda yenileyici (12 saat).

**Tutarlılık ve karantina (uygulandı):** `system.reconcile` (salt okunur; issues: id, account, area, severity, message, hint, fixable), `system.reconcile.fix` (ids ya da all; güncel durumdan yeniden hesaplar, gerekirse daemon-reload, servis yeniden başlatma, nginx reload, nft; kalan sorunları döner), `quarantine.list`, `quarantine.purge` (ids ya da expired — yalnızca listedeki öğeler), `quarantine.config.set` (retention_days 0–365). `db.grant` artık `level: custom` + `privileges` kabul eder; `db.list` her bağ için `privileges` ve yetki kataloğunu döner. Arka planda: karantina temizliği (24 saat).

**Alan adları ve yönlendirmeler (uygulandı):** `domain.list` (username isteğe bağlı; her hesap için birincil + ek + alt alan adları: tür, www, klasör, SSL durumu, klasör var mı, tümden yönlendirilmiş mi; yönlendirmeler), `domain.add` (username, name, kind `addon`·`sub`, www — ek alan adında varsayılan açık; ad ve www.ad tüm hesaplarda benzersiz; alt alan adı hesabın alan adlarından birinin tek seviye altında olmalı; klasör `/home/<hesap>/<ad>/public_html`, sahibi hesap, 0755, SELinux `httpd_user_rw_content_t`; klasör zaten varsa dosyalar korunur, symlink reddedilir; nginx testi geçmezse geri alınır), `domain.remove` (`confirm` = ad; birincil kaldırılamaz; altında alt alan adı olan ek alan adı kaldırılamaz; sertifikası ve yönlendirmeleri silinir; `delete_files` ile klasör `/home/.nonepanel-quarantine/domains/`'e taşınır), `redirect.add` (username, host, path — `/` tüm site, code 301·302, to — tam URL ya da `/yol`, keep_path yalnızca tüm sitede; boşluk, tırnak, `; { } $` reddedilir, site kendisine yönlendirilemez), `redirect.remove` (username, id). SSL işlemlerine `domain` parametresi eklendi (boş = birincil); sertifikalar `/etc/nonepanel/ssl/<hesap>/d/<ad>/`. `ssl.status` her alan adı için bir satır döner (`kind`). Yenileyici tüm alan adlarını tarar. Tutarlılık denetimi alan adı klasörlerini ve sertifika dosyalarını da denetler.

**Alan adı klasörü ve web kuralları (uygulandı):** `domain.add` ve yeni `domain.set` (username, name, docroot — ana dizine göre, boş = `<ad>/public_html`; www) özel klasörü kabul eder (`public_html/...` ya da noktalı adla başlayan klasör; symlink izlenmeden oluşturulur). `domain.rules.set` (username, host, rules: static_cache, security_headers, block_xmlrpc, upload_mb, deny_ips, custom) — boş kural seti kaldırılır; nginx testi geçmezse eski hal. `domain.list` her hesap için `rules` döner. Tüm sitelerde `disable_symlinks if_not_owner`.

**MySQL yönetimi (uygulandı):** `mysql.processlist` (id, user, account, host, db, command, time, state, info, system), `mysql.kill` (id, query_only; korunan kullanıcılar reddedilir), `mysql.config` (çalışan değerler, dosyadaki değerler, profil, profillerin RAM'e göre değerleri, durum sayaçları), `mysql.config.set` (profile light·balanced·heavy·custom + values; yeniden başlatma, başarısızsa geri alma), `mysql.remote.list` / `mysql.remote.add` (username, user, source, note, anywhere, hours — karar #78) / `mysql.remote.remove`, `mysql.pma.status`, `mysql.pma.token` (username → tek kullanımlık token; ya da `all: true` → tüm veritabanları, 1 saat, karar #75). `db.user.password`, `db.grant`, `db.user.delete` artık kullanıcının tüm host kayıtlarına uygulanır. Arka planda: phpMyAdmin geçici kullanıcı temizliği (10 dk).

**Güvenlik duvarı ve SSH (uygulandı, karar #76):** `fw.status` (servisler, portlar ve korunanlar, kara/beyaz liste, SSH portları, panel portu, ssh_rate), `fw.port.add` (port ya da aralık, proto tcp·udp, source isteğe bağlı → rich rule, note), `fw.port.remove`, `fw.block.add` (entries ≤500, note, hours 0 = kalıcı, client_ip), `fw.block.remove` (net), `fw.allow.add` (entries, note, client_ip), `fw.allow.remove`, `fw.guard.set` (ssh_rate 0 ya da 3–120). `ssh.status`, `ssh.set` (port, root_login yes·prohibit-password·no, password_auth → 3 dakikalık deneme), `ssh.confirm`, `ssh.revert`, `ssh.keys.list`, `ssh.keys.add` (public_key, comment), `ssh.keys.generate` (comment → openssh, ppk, public; yalnızca yanıtta), `ssh.keys.remove` (fingerprint). Arka planda (30 sn): süresi dolan kara liste kayıtları, onaylanmamış SSH değişikliği. Dosyalar: `/etc/nonepanel/firewall.json`, `/etc/nonepanel/ssh.json`, `/etc/nonepanel/nft/guard.nft`, `/etc/ssh/sshd_config.d/00-nonepanel.conf`.

**DNS (uygulandı, karar #81):** `dns.status` (kurulu, çalışıyor, sürüm, ayarlar, sunucu IP'si), `dns.settings.set` (nameservers [{name, ip}], hostmaster, default_ttl, auto_zone, template [{name, type, content, ttl}]), `dns.zone.list`, `dns.zone.get` (zone → rrsets: name, fqdn, type, ttl, records, raw, editable), `dns.zone.create` (zone, ip?), `dns.zone.delete` (yedekler), `dns.zone.reset` (şablondan, yedekler), `dns.rrset.set` (zone, name, type, ttl, records — boş = sil), `dns.check` (zone → public_ns, our_ns, delegated, public_ips). Kancalar: account.create / account.delete / domain.add / domain.remove. 2. tur (#82): `dns.dnssec.get` / `dns.dnssec.set` (zone, enabled → ds, dnskey, algorithm), `dns.secondary.set` (servers [{ip, note}] → tüm bölgelere uygulanır), `dns.ptr.status` (sunucu IP'leri: ptr, forward_ok, match_host, local_zone), `dns.ptr.set` (ip, host — boş = sil).

## Planlanan işlemler (Faz 1)

| Op | Açıklama |
|---|---|
| `system.info` (genişletilir) | + dağıtım adı, platform/sanallaştırma (`systemd-detect-virt`), sunucu saati ve saat dilimi, nameserver'lar, giriş yapan IP (panel iletir) |
| `system.updates.check` / `system.updates.apply` | `dnf check-update` / güvenlik veya tümü; yeniden başlatma gerekiyorsa bildirir (`needs-restarting -r`) |
| `service.list` | Beyaz listedeki servislerin durumu, PID, bellek, çalışma süresi |
| `service.action` | `start` / `stop` / `restart` / `reload` — yalnızca beyaz listedeki servisler; `nonecore` için yalnızca `restart`; `sshd` `stop` ek onay ister |
| `mysql.info` | Sürüm, çalışma süresi, bağlantı sayısı, veritabanı sayısı ve boyutu, sorgu/sn, yavaş sorgular |
| `net.info` | Arayüzler, IPv4/IPv6, trafik sayaçları, dinlenen portlar, firewall bölgeleri |

**Servis beyaz listesi:** nginx, php*-php-fpm (kurulu sürümler), mariadb, DNS sunucusu, sshd, FTP sunucusu, crond,
postfix, dovecot, rspamd, firewalld, chronyd, nonecore.

## Ayrılmış kullanıcı adları
`root, admin, administrator, nonepanel, nonecore, nginx, apache, mysql, mariadb, postfix, dovecot, named, pdns, ftp, mail, www, www-data, nobody, daemon, bin, sys, sync, operator, games, systemd*, sshd, chrony, polkitd, test, demo, backup, support`
ve `/etc/passwd`'da zaten var olan her ad.

## Açık sorular
- NoneCore ↔ panel arasında ters bağlantı (node NAT arkasındaysa) gerekecek mi? → Faz 0'da basit tutuluyor: panel NoneCore'a bağlanır.
- ~~ACME istemcisi~~ → Karar #15: NoneCore'a gömülü, `golang.org/x/crypto/acme`.

### Ülke engelleme / GeoIP (karar #85)

| Op | Parametreler | Açıklama |
|---|---|---|
| `geo.status` | `ip?` | ayarlar, veritabanı bilgisi (ay, satır, ülke → aralık sayısı), son indirme hatası, yönetim portları, düşürülen paket sayısı; `ip` verilirse `client_country`, `client_blocked` |
| `geo.settings.set` | `mode` (off/deny/allow), `scope` (admin/all), `countries[]`, `auto_update`, `client_ip` | veritabanı yoksa indirir; yöneticinin adresi engellenecekse `lockout` |
| `geo.update` | — | DB-IP Lite'ı şimdi indirir (ay değiştiyse kuralları yeniden yükler) |
| `geo.lookup` | `ips[]` (≤1000, CIDR de olur) | adres → ülke kodu ("" = bilinmiyor/özel) |

### Yedekleme (karar #86)

| Op | Parametreler | Açıklama |
|---|---|---|
| `backup.status` | — | ayarlar, süren iş (günlükle), son 40 iş (son satır), dizin diski, `same_disk`, hesaplar, son zamanlanmış gün |
| `backup.settings.set` | `local`, `dir`, `time` (SS:DD), `keep_daily/weekly/monthly`, `files`, `databases`, `server`, `exclude[]` | |
| `backup.run` | `accounts[]?` | elle yedek (boş = dahil tüm hesaplar + sunucu ayarları); arka planda, `job` döner |
| `backup.runs` | `account?` | çalıştırmalar ve manifestleri (boyut, sha256, veritabanları, ana dizin öğeleri) |
| `backup.restore` | `run`, `account`, `what` (all/files/db), `path?`, `db?` | arka planda; arşiv sha256 ile doğrulanır |
| `backup.delete` | `run` | çalıştırmayı tümüyle siler |
| `backup.job` | `id` | işin tam günlüğü |

### Dış yedek hedefleri (karar #87)

| Op | Parametreler | Açıklama |
|---|---|---|
| `backup.oauth.get` / `.set` | `google_id`, `google_secret` (boş = değiştirme), `clear_google`, `ms_id` | uygulama kayıtları; gizli anahtar geri okunmaz |
| `backup.dest.auth.start` | `provider` (gdrive/onedrive), `owner?` | cihaz kodu: `auth_id`, `user_code`, `verification_url`, `interval`, `expires_in` |
| `backup.dest.auth.poll` | `auth_id` | `pending` / `ok` (+`login`) / `denied` / `expired` |
| `backup.dest.create` | `auth_id`, `name`, `folder?`, `time`, `keep_*`, `all_accounts`, `accounts[]`, `server`, `enabled`, `password?` | depo oluşturur (`password` döner, bir kez) ya da `password` ile var olana bağlanır |
| `backup.dest.list` | `owner?` | hedefler + uygulama kaydı durumu |
| `backup.dest.update` / `.delete` | `id` (+ ayarlar) | kaldırma buluttaki yedeklere dokunmaz |
| `backup.dest.run` | `id`, `accounts[]?` | arka planda |
| `backup.dest.snapshots` | `id`, `account?` | anlık görüntüler (tür, hesap, sunucu adı, boyut) |
| `backup.dest.restore` | `id`, `snapshot`, `what` (all/files/db), `path?`, `db?` | arka planda |

### Cloudflare (karar #88)

| Op | Parametreler | Açıklama |
|---|---|---|
| `cf.status` | — | anahtarlar (son 4 karakter), bağlı bölgeler (durum, NS, proxy listesi, son eşitleme/hata), gerçek IP |
| `cf.token.add` / `.remove` | `label`, `token` / `id` | ekleme bölge listesiyle doğrulanır; kullanımdaki anahtar silinmez |
| `cf.zones` | `token_id` | Cloudflare bölgeleri + yerel bölgelerle eşleşme |
| `cf.link` / `cf.unlink` | `zone`, `token_id`, `create?` / `zone` | bağlarken ilk eşitleme yapılır |
| `cf.sync` | `zone` | durum + NS tazelenir, eşitlenir |
| `cf.proxy.set` | `zone`, `name` (göreli), `type`, `proxied` | |
| `cf.settings.get` / `.set` | `zone` (+ `key`, `value`) | ssl, always_use_https, automatic_https_rewrites, min_tls_version, development_mode |
| `cf.purge` | `zone` | tüm önbellek |
| `cf.realip.set` | `enabled` | nginx real_ip + ülke engellemede Cloudflare uçları |
