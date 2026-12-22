<?php

// Hesap özellikleri (karar #24): paket varsayılanı belirler, hesap bazında ezilebilir.
// tür: bool | int (sınır, 0 = yok, -1 = sınırsız) | php (izinli sürümler)
// durum: now = sunucuda uygulanıyor · later = henüz uygulanmıyor (yeni özellik, sunucu tarafı yazılana kadar)
return [
    'Erişim' => [
        'sftp' => ['SFTP erişimi', 'Dosyaları SFTP ile yükleme. Hesap yalnızca kendi klasörünü görür.', 'bool', true, 'now'],
        'ftp' => ['FTP erişimi', 'Müşteri kendi FTP hesaplarını açabilir (sunucuda FTP bileşeni kuruluysa). Kapatılınca mevcut FTP hesapları bağlanamaz.', 'bool', true, 'now'],
        'file_manager' => ['Dosya yöneticisi', 'Müşteri panelinden dosya düzenleme, yükleme, indirme, arşivleme ve arşiv açma (hesabın kendi izinleriyle).', 'bool', true, 'now'],
        'phpmyadmin' => ['phpMyAdmin', 'Müşteri panelinden tek tıkla, yalnızca kendi veritabanlarıyla phpMyAdmin. Kapalıyken veritabanlarına yalnızca kendi kullanıcı adı ve parolasıyla bağlanılır.', 'bool', true, 'now'],
        'malware_scan' => ['Virüs taraması', 'Müşteri kendi hesabını tarayabilir (saatte bir), sonuçları görür, dosyaları karantinaya alır ya da geri yükler. Root taramaları ve zamanlanmış tarama bundan bağımsızdır.', 'bool', true, 'now'],
        'backup_restore' => ['Yedekten geri yükleme', 'Müşteri, sunucu yedeklerinden kendi hesabının dosyalarını ve veritabanlarını kendisi geri yükleyebilir. Hesabın yedeklemeye dahil olup olmadığı Yedekleme → Ayarlar\'dan belirlenir.', 'bool', true, 'now'],
        'backup_remote' => ['Kendi Drive / OneDrive yedeği', 'Müşteri kendi Google Drive ya da OneDrive hesabını bağlayıp hesabını oraya şifreli olarak yedekler (bulut alanı müşterinin).', 'bool', true, 'now'],
        'terminal' => ['Web terminali', 'Kafesli kabuk: yalnızca kendi klasörü ve kaynak sınırları içinde komut çalıştırma.', 'bool', false, 'now'],
        'ai_assistant' => ['Yapay zekâ asistanı', 'Müşteri kendi Claude, Gemini ya da OpenAI anahtarını bağlayarak asistanı kullanır (NonePanel ücret almaz). Asistan yalnızca müşterinin kendi hesabını görür; değişiklikleri müşterinin onayıyla, müşterinin yapabildiği işlemlerle yapar.', 'bool', true, 'now'],
    ],
    'Web' => [
        'php_versions' => ['İzinli PHP sürümleri', 'Müşterinin PHP sayfasında seçebileceği sürümler; yeni hesap formu da bunlarla süzülür. Yönetici her sürümü seçebilir.', 'php', null, 'now'],
        'php_selector' => ['PHP sürüm seçici', 'Müşteri sitesinin PHP sürümünü ve izinli eklentileri kendisi değiştirebilir.', 'bool', true, 'now'],
        'cron' => ['Zamanlanmış görevler', 'Müşteri kendi cron görevlerini ekleyebilir; görevler hesap kullanıcısıyla, paketin kaynak sınırları içinde ve kafeste çalışır. Kapatılınca mevcut görevler duraklatılır.', 'bool', true, 'now'],
        'ssl' => ['Ücretsiz SSL', 'Müşteri kendi alan adları için Let\'s Encrypt sertifikası alabilir. Kapatılınca yeni sertifika alamaz; var olan sertifikalar yenilenmeye devam eder (yönetici her zaman alabilir).', 'bool', true, 'now'],
        'python' => ['Python uygulamaları', 'Django, Flask, FastAPI gibi uygulamaları çalıştırma (hesap başına en fazla 10; her uygulama hesabın kaynak sınırları içinde). Kapatılınca çalışan uygulamalar durmaz; müşteri yalnızca durdurup kaldırabilir.', 'bool', false, 'now'],
        'postgresql' => ['PostgreSQL veritabanları', 'Müşteri kendi PostgreSQL veritabanlarını ve kullanıcılarını açar (sunucuda PostgreSQL bileşeni kuruluysa). Veritabanı sınırı MySQL ile toplam sayılır. Kapatılınca mevcut veritabanları çalışmaya devam eder; müşteri yalnızca silebilir.', 'bool', false, 'now'],
        'webapps' => ['Uygulama kurulumu', 'WordPress, WooCommerce, OpenCart, PrestaShop, Joomla, Drupal, Laravel, Nextcloud ve phpBB\'yi tek tıkla kurma ve güncelleme (resmi kaynaktan, özeti doğrulanarak). Her kurulum bir veritabanı açar ve veritabanı sınırından düşer. Kapatılınca yeni kurulum ve güncelleme yapılamaz; müşteri kurulu uygulamaları kaldırabilir.', 'bool', true, 'now'],
        'git' => ['Git ile yayınlama', 'Depodan (GitHub, GitLab, Bitbucket…) sitenin klasörüne yayınlama; elle ya da webhook ile otomatik (hesap başına en fazla 20). Kapatılınca yeni yayın başlatılamaz; müşteri tanımlarını kaldırabilir.', 'bool', false, 'now'],
        'apache_compat' => ['Apache modu (.htaccess)', 'Müşteri sitelerini kendisi Apache arkasına alabilir, .htaccess dosyalarını denetleyip düzeltebilir ve hazır kurallar yazabilir (sunucuda Apache bileşeni kuruluysa). Kapatılınca açık siteler çalışmaya devam eder; müşteri yalnızca nginx\'e döndürebilir.', 'bool', false, 'now'],
    ],
    'Ağ' => [
        'outbound_db' => ['Dış veritabanı bağlantısı', 'Başka sunuculardaki SQL Server (1433), MySQL (3306) ve PostgreSQL (5432) veritabanlarına bağlanma. Kapalıyken dışarıya yalnızca web (80/443) açık.', 'bool', false, 'now'],
        'outbound_mail' => ['Doğrudan e-posta gönderimi', 'Açıkken siteler dış SMTP sunucularına (Gmail, Yandex, SendGrid vb.; 25/465/587/2525) bağlanabilir. Kapalıyken e-postayı yalnızca sunucunun kendi posta servisi üzerinden, bir kutu parolasıyla gönderir (spam koruması).', 'bool', false, 'now'],
    ],
    'E-posta' => [
        'mail' => ['E-posta', 'Müşteri kendi alan adlarında e-posta kutuları ve yönlendirmeler açar (sunucuda e-posta bileşeni kuruluysa). Kutular hesabın klasöründe durur, disk kotasından düşer. Kapatılınca kutular e-posta almaya devam eder ama giriş yapılamaz ve gönderilemez.', 'bool', true, 'now'],
        'mail_accounts' => ['E-posta hesabı', 'Hesabın açabileceği en fazla e-posta kutusu (tüm alan adları toplam). -1 sınırsız.', 'int', 10, 'now'],
        'mail_box_mb' => ['Kutu başına en çok (MB)', 'Müşterinin bir kutuya verebileceği en büyük kota. -1 sınırsız (kotasız kutu da açılabilir). Kutular yine hesabın disk kotası içinde kalır.', 'int', 1024, 'now'],
        'mail_aliases' => ['Yönlendirme', 'Hesabın açabileceği en fazla yönlendirme (takma ad) adresi. -1 sınırsız.', 'int', 10, 'now'],
        'mail_send_hour' => ['Saatlik gönderim (hesap başına)', 'Bir kutunun bir saatte gönderebileceği en fazla alıcı. Parolası çalınan kutunun spam göndermesini ve sunucunun IP\'sinin kara listeye girmesini önler. -1 sınırsız (önerilmez).', 'int', 300, 'now'],
        'php_mail_hour' => ['PHP mail() gönderimi (saatlik)', 'Sitelerin PHP mail() ile (iletişim formları, şifre sıfırlama, sipariş e-postaları) bir saatte gönderebileceği en fazla alıcı. Gönderen hesabın alan adı değilse noreply@ana alan adı olur, asıl adres yanıt adresine taşınır. 0 kapalı, -1 sınırsız (önerilmez).', 'int', 100, 'now'],
    ],
    'Sınırlar' => [
        'domains' => ['Ek alan adı', 'Birincil alan adına ek olarak açılabilecek en fazla alan adı. -1 sınırsız.', 'int', 0, 'now'],
        'subdomains' => ['Alt alan adı', 'Hesabın açabileceği en fazla alt alan adı. -1 sınırsız.', 'int', 10, 'now'],
        'databases' => ['Veritabanı', 'Hesabın açabileceği en fazla veritabanı. -1 sınırsız.', 'int', 5, 'now'],
        'remote_db_ips' => ['Uzaktan veritabanı erişimi (IP)', 'Veritabanı kullanıcılarına uzaktan bağlanma izni verilebilecek en fazla IP ya da ağ. 0 kapalı, -1 sınırsız. "Her yerden" izni bu sınıra girmez; onu yalnızca sunucu yöneticisi verebilir.', 'int', 5, 'now'],
        'ftp_accounts' => ['FTP hesabı', 'Hesabın açabileceği en fazla FTP hesabı. -1 sınırsız.', 'int', 2, 'now'],
        'backups' => ['Yedek tutma (gün)', 'Hesabın sunucu yedeklerindeki arşivlerinin en fazla kaç gün saklanacağı. Yedekleme ayarlarındaki genel saklama kuralı ayrıca geçerlidir (hangisi önce dolarsa). 0 ya da -1: yalnızca genel kural.', 'int', 0, 'now'],
    ],
];
