<?php

// Root panel menüsü VERİ olarak tanımlanır (karar #42). Yeni modül = yeni satır.
// Alt öğe: metin (yakında) ya da ['label' => ..., 'route' => ...]. 'route' tanımlı değilse öğe "yakında" olarak gösterilir.
return [
    ['key' => 'dashboard', 'label' => 'Genel bakış', 'icon' => 'home', 'route' => 'dashboard'],
    ['key' => 'accounts', 'label' => 'Hesaplar', 'icon' => 'users', 'children' => [
        ['label' => 'Hesap listesi', 'route' => 'accounts.index'],
        ['label' => 'Yeni hesap', 'route' => 'accounts.create'],
        ['label' => 'Paketler', 'route' => 'accounts.packages'],
        ['label' => 'Hesap özellikleri', 'route' => 'accounts.features'],
    ]],
    ['key' => 'domains', 'label' => 'Alan adları', 'icon' => 'globe', 'children' => [
        ['label' => 'Alan adları', 'route' => 'domains.index'],
        ['label' => 'Alt alan adları', 'route' => 'domains.subs'],
        ['label' => 'Yönlendirmeler', 'route' => 'domains.redirects'],
        ['label' => 'SSL sertifikaları', 'route' => 'domains.ssl'],
        ['label' => 'Web sunucusu kuralları', 'route' => 'domains.rules'],
    ]],
    ['key' => 'dns', 'label' => 'DNS', 'icon' => 'dns', 'children' => [
        ['label' => 'DNS bölgeleri', 'route' => 'dns.zones'],
        ['label' => 'Kayıt şablonları', 'route' => 'dns.templates'],
        ['label' => 'Nameserver ayarları', 'route' => 'dns.nameservers'],
        ['label' => 'DNSSEC', 'route' => 'dns.dnssec'],
        ['label' => 'İkincil DNS', 'route' => 'dns.secondary'],
        ['label' => 'Ters DNS (PTR)', 'route' => 'dns.ptr'],
        ['label' => 'Cloudflare', 'route' => 'dns.cloudflare'],
    ]],
    ['key' => 'ips', 'label' => 'IP adresleri', 'icon' => 'server', 'route' => 'ips.index'],
    ['key' => 'php', 'label' => 'PHP', 'icon' => 'code', 'children' => [
        ['label' => 'Sürümler', 'route' => 'php.versions'],
        ['label' => 'Eklentiler', 'route' => 'php.extensions'],
        ['label' => 'php.ini ayarları', 'route' => 'php.ini'],
        ['label' => 'PHP bilgisi (phpinfo)', 'route' => 'php.info'],
    ]],
    ['key' => 'mysql', 'label' => 'MySQL / MariaDB', 'icon' => 'db', 'children' => [
        ['label' => 'Veritabanları', 'route' => 'mysql.databases'],
        ['label' => 'Kullanıcılar ve yetkiler', 'route' => 'mysql.users'],
        ['label' => 'Uzaktan erişim', 'route' => 'mysql.remote'],
        ['label' => 'Süreç listesi', 'route' => 'mysql.processes'],
        ['label' => 'Ayarlar ve performans profilleri', 'route' => 'mysql.settings'],
        ['label' => 'phpMyAdmin', 'route' => 'mysql.phpmyadmin'],
    ]],
    ['key' => 'backup', 'label' => 'Yedekleme', 'icon' => 'box', 'children' => [
        ['label' => 'Yedekler ve geri yükleme', 'route' => 'backup.index'],
        ['label' => 'Yedekleme ayarları', 'route' => 'backup.settings'],
        ['label' => 'Dış yedekleme (Drive / OneDrive)', 'route' => 'backup.remote'],
        ['label' => 'Uygulama kayıtları', 'route' => 'backup.apps'],
    ]],
    ['key' => 'security', 'label' => 'Güvenlik', 'icon' => 'shield', 'children' => [
        ['label' => 'Güvenlik duvarı', 'route' => 'security.firewall'],
        ['label' => 'Kara liste', 'route' => 'security.block'],
        ['label' => 'Beyaz liste', 'route' => 'security.allow'],
        ['label' => 'Otomatik engelleme', 'route' => 'security.autoban'],
        ['label' => 'Ülke engelleme', 'route' => 'security.geo'],
        ['label' => 'Zararlı yazılım taraması', 'route' => 'security.malware'],
        ['label' => 'SSH ayarları', 'route' => 'security.ssh'],
    ]],
    ['key' => 'services', 'label' => 'Servisler', 'icon' => 'cog', 'children' => [
        ['label' => 'Tüm servisler', 'route' => 'services.index'],
        ['label' => 'Bileşenler', 'route' => 'services.components'],
        ['label' => 'FTP', 'route' => 'services.ftp'],
    ]],
    ['key' => 'server', 'label' => 'Sunucu işlemleri', 'icon' => 'server', 'children' => [
        ['label' => 'Güç yönetimi', 'route' => 'server.power'],
        ['label' => 'Saat ve saat dilimi', 'route' => 'server.time'],
        ['label' => 'Sunucu adı', 'route' => 'server.hostname'],
        ['label' => 'Zamanlanmış görevler', 'route' => 'server.cron'],
        ['label' => 'Sistem günlükleri', 'route' => 'server.logs'],
        ['label' => 'Tutarlılık denetimi', 'route' => 'server.reconcile'],
        ['label' => 'Karantina', 'route' => 'server.quarantine'],
    ]],
    ['key' => 'notifications', 'label' => 'Bildirimler', 'icon' => 'bell', 'children' => [
        ['label' => 'Tüm bildirimler', 'route' => 'notifications'],
        ['label' => 'E-posta ayarları', 'route' => 'notifications.settings'],
        ['label' => 'E-posta şablonları', 'route' => 'notifications.templates'],
    ]],
    ['key' => 'files', 'label' => 'Dosya yöneticisi', 'icon' => 'folder', 'route' => 'files.index'],
    ['key' => 'terminal', 'label' => 'Terminal', 'icon' => 'terminal', 'route' => 'terminal.index'],
    ['key' => 'updates', 'label' => 'Güncellemeler', 'icon' => 'refresh', 'route' => 'updates.index'],
    ['key' => 'api', 'label' => 'API anahtarları', 'icon' => 'key', 'route' => 'api.keys'],
    ['key' => 'audit', 'label' => 'Audit kayıtları', 'icon' => 'list', 'route' => 'audit.index'],
    ['key' => 'appearance', 'label' => 'Görünüm', 'icon' => 'palette', 'route' => 'appearance'],
];
