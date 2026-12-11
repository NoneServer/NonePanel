<?php

namespace App\Support;

use Illuminate\Translation\Translator as Base;

/**
 * Tekil/çoğul: çeviride {ad:tekil|çoğul} yazılırsa :ad değeri 1 ise tekil,
 * değilse çoğul seçilir. Örnek (en.json): ":n {n:account|accounts}".
 * Türkçede isimler sayıyla çoğul olmadığı için Türkçe anahtarlarda kullanılmaz.
 */
class Translator extends Base
{
    public function get($key, array $replace = [], $locale = null, $fallback = true)
    {
        $line = parent::get($key, $replace, $locale, $fallback);
        if (! is_string($line) || ! str_contains($line, '{')) {
            return $line;
        }

        return preg_replace_callback('/\{([a-z_]+):([^|{}]*)\|([^{}]*)\}/', function ($m) use ($replace) {
            $v = $replace[$m[1]] ?? null;

            return is_numeric($v) && abs((float) $v) == 1 ? $m[2] : $m[3];
        }, $line);
    }
}
