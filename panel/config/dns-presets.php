<?php

// DNS hazır kayıtları (karar #81): bölge düzenleyicide tek tıkla uygulanır. Her öğe bir ya da daha çok
// kayıt kümesini (ad + tür) DEĞİŞTİRİR. {domain} bölgenin adı. Kaynak: sağlayıcıların resmî belgeleri.
return [
    'google' => [
        'label' => 'Google Workspace (Gmail)',
        'note' => 'MX kayıtları Google\'a yönlenir ve SPF Google\'ı içerir. Doğrulama TXT kaydını Google yönetici panelinden ayrıca ekle.',
        'sets' => [
            ['name' => '@', 'type' => 'MX', 'records' => ['1 smtp.google.com.']],
            ['name' => '@', 'type' => 'TXT', 'merge_spf' => 'include:_spf.google.com'],
        ],
    ],
    'microsoft' => [
        'label' => 'Microsoft 365 (Outlook)',
        'note' => 'MX, SPF ve autodiscover kayıtları. Doğrulama TXT kaydını Microsoft 365 yönetim merkezinden ayrıca ekle.',
        'sets' => [
            ['name' => '@', 'type' => 'MX', 'records' => ['0 {mx365}.mail.protection.outlook.com.']],
            ['name' => '@', 'type' => 'TXT', 'merge_spf' => 'include:spf.protection.outlook.com'],
            ['name' => 'autodiscover', 'type' => 'CNAME', 'records' => ['autodiscover.outlook.com.']],
        ],
    ],
    'yandex' => [
        'label' => 'Yandex 360',
        'note' => 'MX ve SPF kayıtları.',
        'sets' => [
            ['name' => '@', 'type' => 'MX', 'records' => ['10 mx.yandex.net.']],
            ['name' => '@', 'type' => 'TXT', 'merge_spf' => 'include:_spf.yandex.net'],
        ],
    ],
    'local_mail' => [
        'label' => 'Bu sunucunun e-postası',
        'note' => 'MX bu sunucuya (mail.{domain}) döner; SPF bu sunucuya izin verir. Şablondaki varsayılan kayıtlar.',
        'sets' => [
            ['name' => 'mail', 'type' => 'A', 'records' => ['{ip}']],
            ['name' => '@', 'type' => 'MX', 'records' => ['10 mail.{domain}.']],
            ['name' => '@', 'type' => 'TXT', 'replace_spf' => 'v=spf1 a mx ~all'],
        ],
    ],
    'letsencrypt_caa' => [
        'label' => 'Yalnızca Let\'s Encrypt sertifika verebilsin (CAA)',
        'note' => 'Başka sertifika kuruluşlarının bu alan adına sertifika vermesini engeller.',
        'sets' => [
            ['name' => '@', 'type' => 'CAA', 'records' => ['0 issue "letsencrypt.org"']],
        ],
    ],
];
