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
        // Önce ham satır alınır, çoğul blokları seçilir, yer tutucular EN SON yazılır.
        // (Tersi olursa ":a" yer tutucusu "{a:account|…}" içindeki ":account"ı bozar → "{a2ccount|…}".)
        $line = parent::get($key, [], $locale, $fallback);
        if (! is_string($line)) {
            return $line;
        }
        if (str_contains($line, '{')) {
            $line = preg_replace_callback('/\{([a-z_]+):([^|{}]*)\|([^{}]*)\}/', function ($m) use ($replace) {
                $v = $replace[$m[1]] ?? null;

                return is_numeric($v) && abs((float) $v) == 1 ? $m[2] : $m[3];
            }, $line);
        }

        return $replace ? $this->makeReplacements($line, $replace) : $line;
    }
}
