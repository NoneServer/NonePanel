<?php

return [
    // Panel → NoneCore: yalnızca mTLS. Sertifikalar installer'ın 30-panel-stack adımında hazırlanır.
    'url' => env('NONECORE_URL', 'https://127.0.0.1:7443'),
    'cert' => env('NONECORE_CERT', '/etc/nonepanel/panel/panel.crt'),
    'key' => env('NONECORE_KEY', '/etc/nonepanel/panel/panel.key'),
    'ca' => env('NONECORE_CA', '/etc/nonepanel/panel/ca.crt'),
    'timeout' => (int) env('NONECORE_TIMEOUT', 15),
];
