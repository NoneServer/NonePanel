<?php

// Müşteri paneli menüsü (karar #89). Yapısı config/menu.php ile aynı; 'route' yoksa "yakında".
return [
    ['key' => 'dashboard', 'label' => 'Genel bakış', 'icon' => 'home', 'route' => 'u.dashboard'],
    ['key' => 'stats', 'label' => 'Ziyaretçi istatistikleri', 'icon' => 'list', 'route' => 'u.stats'],
    ['key' => 'ai', 'label' => 'Asistan', 'icon' => 'sparkle', 'route' => 'u.ai', 'feature' => 'ai_assistant'],
    ['key' => 'u-support', 'label' => 'Destek', 'icon' => 'mail', 'route' => 'u.support'],
    ['key' => 'domains', 'label' => 'Alan adları', 'icon' => 'globe', 'children' => [
        ['label' => 'Alan adları ve SSL', 'route' => 'u.domains'],
        ['label' => 'Yönlendirmeler', 'route' => 'u.redirects'],
        ['label' => 'Erişim koruması', 'route' => 'u.access'],
        ['label' => 'IP engelleme ve hata sayfaları', 'route' => 'u.sitetools'],
        ['label' => 'Apache modu', 'route' => 'u.apache', 'feature' => 'apache_compat'],
        ['label' => 'DNS kayıtları', 'route' => 'u.dns'],
    ]],
    ['key' => 'databases', 'label' => 'Veritabanları', 'icon' => 'db', 'route' => 'u.databases'],
    ['key' => 'postgresql', 'label' => 'PostgreSQL', 'icon' => 'db', 'route' => 'u.pg', 'feature' => 'postgresql'],
    ['key' => 'php', 'label' => 'PHP', 'icon' => 'code', 'route' => 'u.php'],
    ['key' => 'webapps', 'label' => 'Uygulama kurulumu', 'icon' => 'box', 'route' => 'u.webapps', 'feature' => 'webapps'],
    ['key' => 'apps', 'label' => 'Python uygulamaları', 'icon' => 'code', 'route' => 'u.apps', 'feature' => 'python'],
    ['key' => 'git', 'label' => 'Git ile yayınlama', 'icon' => 'refresh', 'route' => 'u.git', 'feature' => 'git'],
    ['key' => 'files', 'label' => 'Dosya yöneticisi', 'icon' => 'folder', 'route' => 'u.files', 'feature' => 'file_manager'],
    ['key' => 'terminal', 'label' => 'Terminal', 'icon' => 'terminal', 'route' => 'u.terminal', 'feature' => 'terminal'],
    ['key' => 'ftp', 'label' => 'FTP hesapları', 'icon' => 'folder', 'route' => 'u.ftp', 'feature' => 'ftp'],
    ['key' => 'cron', 'label' => 'Zamanlanmış görevler', 'icon' => 'clock', 'route' => 'u.cron', 'feature' => 'cron'],
    ['key' => 'backups', 'label' => 'Yedekler', 'icon' => 'box', 'route' => 'u.backups', 'also' => ['u.backups.*']],
    ['key' => 'mail', 'label' => 'E-posta', 'icon' => 'mail', 'route' => 'u.mail', 'feature' => 'mail'],
    ['key' => 'malware', 'label' => 'Virüs taraması', 'icon' => 'shield', 'route' => 'u.malware', 'feature' => 'malware_scan'],
    ['key' => 'payments', 'label' => 'Ödemeler', 'icon' => 'card', 'route' => 'u.payments', 'billing' => true],
    ['key' => 'password', 'label' => 'Parola ve güvenlik', 'icon' => 'key', 'route' => 'u.password'],
    ['key' => 'help', 'label' => 'Yardım', 'icon' => 'info', 'route' => 'u.help'],
];
