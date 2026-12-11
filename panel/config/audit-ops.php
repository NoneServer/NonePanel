<?php

// Audit kayıtlarında işlem adlarının Türkçesi. Listede olmayan işlem kendi adıyla gösterilir.
return [
    'areas' => [
        'account.' => 'Hesaplar', 'db.' => 'Veritabanları', 'php.' => 'PHP', 'ssl.' => 'SSL', 'ip.' => 'IP adresleri',
        'service.' => 'Servisler', 'system.' => 'Sunucu', 'cron.' => 'Zamanlanmış görevler', 'quarantine.' => 'Karantina',
        'fw.' => 'Güvenlik duvarı', 'autoban.' => 'Otomatik engelleme', 'geo.' => 'Ülke engelleme', 'backup.' => 'Yedekleme', 'cf.' => 'Cloudflare', 'dns.' => 'DNS', 'ssh.' => 'SSH', 'mysql.' => 'MySQL',
    ],
    'ops' => [
        'account.create' => 'Hesap oluşturma', 'account.delete' => 'Hesap silme', 'account.suspend' => 'Hesap askıya alma',
        'account.unsuspend' => 'Hesabı açma', 'account.password' => 'SFTP parolası değiştirme', 'account.update' => 'Hesap/paket güncelleme',
        'account.access' => 'Hesap özellikleri (SFTP, dış veritabanı)',
        'db.create' => 'Veritabanı oluşturma', 'db.delete' => 'Veritabanı silme', 'db.grant' => 'Veritabanı yetkisi',
        'db.user.create' => 'Veritabanı kullanıcısı oluşturma', 'db.user.delete' => 'Veritabanı kullanıcısı silme', 'db.user.password' => 'Veritabanı parolası değiştirme',
        'php.install' => 'PHP sürümü kurma', 'php.update' => 'PHP sürümü güncelleme', 'php.remove' => 'PHP sürümü kaldırma',
        'php.extension.set' => 'PHP eklentisi', 'php.ini.set' => 'php.ini ayarı', 'php.ini.raw.set' => 'php.ini metin düzenleme', 'php.ini.raw.restore' => 'php.ini yedekten geri yükleme',
        'ssl.issue' => 'SSL sertifikası alma', 'ssl.install' => 'SSL sertifikası yükleme', 'ssl.set' => 'SSL ayarı', 'ssl.remove' => 'SSL sertifikası kaldırma', 'ssl.config.set' => 'SSL sağlayıcı ayarı',
        'ip.add' => 'IP ekleme', 'ip.remove' => 'IP kaldırma', 'ip.set' => 'IP türü/notu', 'ip.assign' => 'Hesaba IP atama',
        'service.action' => 'Servis işlemi',
        'fw.port.add' => 'Port açma', 'fw.port.remove' => 'Port kapatma', 'fw.block.add' => 'Kara listeye ekleme', 'fw.block.remove' => 'Kara listeden çıkarma',
        'fw.allow.add' => 'Beyaz listeye ekleme', 'fw.allow.remove' => 'Beyaz listeden çıkarma', 'fw.guard.set' => 'SSH kaba kuvvet sınırı',
        'ssh.set' => 'SSH ayarı değiştirme', 'ssh.confirm' => 'SSH ayarını onaylama', 'ssh.revert' => 'SSH ayarını geri alma',
        'ssh.keys.add' => 'Root SSH anahtarı ekleme', 'ssh.keys.generate' => 'Root SSH anahtarı üretme', 'ssh.keys.remove' => 'Root SSH anahtarı silme',
        'mysql.pma.token' => 'phpMyAdmin girişi',
        'dns.zone.create' => 'DNS bölgesi oluşturma', 'dns.zone.delete' => 'DNS bölgesi silme', 'dns.zone.reset' => 'DNS bölgesini şablondan kurma',
        'dns.rrset.set' => 'DNS kaydı değiştirme', 'dns.settings.set' => 'DNS ayarları',
        'dns.dnssec.set' => 'DNSSEC aç/kapat', 'dns.secondary.set' => 'İkincil DNS sunucuları', 'dns.ptr.set' => 'Ters DNS kaydı',
        'autoban.settings.set' => 'Otomatik engelleme ayarları',
        'cf.token.add' => 'Cloudflare anahtarı ekleme', 'cf.token.remove' => 'Cloudflare anahtarı kaldırma', 'cf.link' => 'Cloudflare\'e bağlama', 'cf.unlink' => 'Cloudflare bağlantısını kesme', 'cf.sync' => 'Cloudflare eşitleme', 'cf.proxy.set' => 'Cloudflare proxy', 'cf.settings.set' => 'Cloudflare bölge ayarı', 'cf.purge' => 'Cloudflare önbellek temizleme', 'cf.realip.set' => 'Gerçek ziyaretçi IP\'si',
        'backup.settings.set' => 'Yedekleme ayarları', 'backup.run' => 'Elle yedek', 'backup.restore' => 'Yedekten geri yükleme', 'backup.delete' => 'Yedek silme', 'backup.oauth.set' => 'Yedekleme uygulama kaydı', 'backup.dest.create' => 'Dış yedek hedefi ekleme', 'backup.dest.update' => 'Dış yedek hedefi ayarları', 'backup.dest.delete' => 'Dış yedek hedefi kaldırma', 'backup.dest.run' => 'Dış yedek (elle)', 'backup.dest.restore' => 'Dış yedekten geri yükleme', 'backup.dest.auth.start' => 'Bulut hesabı bağlama',
        'geo.settings.set' => 'Ülke engelleme ayarları', 'geo.update' => 'Ülke veritabanı güncelleme',
        'system.power' => 'Güç (yeniden başlat / kapat)', 'system.time.set' => 'Saat ayarı', 'system.hostname.set' => 'Sunucu adı değiştirme',
        'system.updates.apply' => 'Sistem güncellemesi', 'system.reconcile.fix' => 'Tutarlılık onarımı',
        'cron.add' => 'Zamanlanmış görev ekleme', 'cron.remove' => 'Zamanlanmış görev silme', 'cron.toggle' => 'Zamanlanmış görev aç/kapat',
        'quarantine.purge' => 'Karantinadan kalıcı silme', 'quarantine.config.set' => 'Karantina saklama süresi',
    ],
];
