<?php

namespace App\Support;

/** ISO 3166 ülke kodu → panel dilinde ad (intl). */
class Country
{
    public static function name(?string $cc): string
    {
        if (! $cc || ! preg_match('/^[A-Z]{2}$/', $cc)) {
            return '';
        }
        $n = class_exists(\Locale::class) ? \Locale::getDisplayRegion('-'.$cc, app()->getLocale()) : '';

        return ($n && $n !== $cc) ? $n : $cc;
    }

    /** @param array<string> $codes @return array<string,string> kod → ad, ada göre sıralı */
    public static function names(array $codes): array
    {
        $out = [];
        foreach ($codes as $c) {
            $out[$c] = self::name($c);
        }
        $coll = class_exists(\Collator::class) ? new \Collator(app()->getLocale()) : null;
        $coll ? uasort($out, fn ($a, $b) => $coll->compare($a, $b)) : asort($out);

        return $out;
    }
}
