<?php

return [
    // DNS › Nameserver ayarlarından yönetilecek (Faz 3). Boşsa ana sayfada "Ayarlanmadı" görünür.
    'nameservers' => array_filter(explode(',', (string) env('NONEPANEL_NAMESERVERS', ''))),

    // müşteri panelinin portu (kurulumda NONEPANEL_USER_PORT; karar #46, #89)
    'user_port' => (int) env('NP_USER_PORT', 4644),

    // NonePanel ürün desteği sunucusu (karar #145); test için NP_VENDOR_URL
    'vendor_url' => env('NP_VENDOR_URL', 'https://noneserver.com/api/nonepanel'),

    // müşteri paneli ayrımı (karar #158)
    // müşteri sürecinin APP_KEY'i: yönetici havuzu yalnızca ön kapıda (giriş, 2FA) müşteri oturumunu yazmak için kullanır
    'customer_key' => env('CUSTOMER_APP_KEY'),
    // müşteri sürecinin aracı adresi (yönetici havuzu, yalnızca 127.0.0.1)
    'broker_url' => env('NP_BROKER_URL', 'http://127.0.0.1:7445'),
    // dosya yükleme/indirme ara klasörü: müşteri sürecinde /var/lib/nonepanel/cspool (NoneCore ayrıca denetler)
    'spool' => env('NP_SPOOL'),
];
