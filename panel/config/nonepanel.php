<?php

return [
    // DNS › Nameserver ayarlarından yönetilecek (Faz 3). Boşsa ana sayfada "Ayarlanmadı" görünür.
    'nameservers' => array_filter(explode(',', (string) env('NONEPANEL_NAMESERVERS', ''))),

    // müşteri panelinin portu (kurulumda NONEPANEL_USER_PORT; karar #46, #89)
    'user_port' => (int) env('NP_USER_PORT', 4644),
];
