<?php

return [
    // DNS › Nameserver ayarlarından yönetilecek (Faz 3). Boşsa ana sayfada "Ayarlanmadı" görünür.
    'nameservers' => array_filter(explode(',', (string) env('NONEPANEL_NAMESERVERS', ''))),
];
