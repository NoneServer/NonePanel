<?php

// Müşteri paneli menüsü (karar #89). Yapısı config/menu.php ile aynı; 'route' yoksa "yakında".
return [
    ['key' => 'dashboard', 'label' => 'Genel bakış', 'icon' => 'home', 'route' => 'u.dashboard'],
    ['key' => 'domains', 'label' => 'Alan adları', 'icon' => 'globe', 'children' => [
        'Alan adları ve alt alan adları',
        'Yönlendirmeler',
        'SSL sertifikaları',
        'DNS kayıtları',
    ]],
    ['key' => 'databases', 'label' => 'Veritabanları', 'icon' => 'db', 'route' => 'u.databases'],
    ['key' => 'php', 'label' => 'PHP', 'icon' => 'code'],
    ['key' => 'files', 'label' => 'Dosya yöneticisi', 'icon' => 'folder'],
    ['key' => 'terminal', 'label' => 'Terminal', 'icon' => 'terminal'],
    ['key' => 'backups', 'label' => 'Yedekler', 'icon' => 'box'],
    ['key' => 'mail', 'label' => 'E-posta', 'icon' => 'mail'],
    ['key' => 'password', 'label' => 'Parola', 'icon' => 'key', 'route' => 'u.password'],
];
