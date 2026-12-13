<?php

// Yapay zekâ asistanı (karar #114)
return [
    // Yalnızca geliştirme/test: tüm sağlayıcı isteklerini sahte sunucuya yönlendirir. Üretimde boş.
    'mock_url' => env('NP_AI_MOCK_URL', ''),
];
