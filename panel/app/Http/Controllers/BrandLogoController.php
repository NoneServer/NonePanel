<?php

namespace App\Http\Controllers;

use App\Support\Brand;

/** Görünüm'de yüklenen logo (karar #101): giriş sayfasında da gerekir, kimlik istemez; adı içerikle değişir. */
class BrandLogoController
{
    public function __invoke(string $file)
    {
        $p = Brand::logoPath();
        abort_unless($p && basename($p) === $file, 404);
        $type = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($p, PATHINFO_EXTENSION)];

        return response()->file($p, ['Content-Type' => $type, 'Cache-Control' => 'public, max-age=31536000, immutable',
            'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'"]);
    }
}
