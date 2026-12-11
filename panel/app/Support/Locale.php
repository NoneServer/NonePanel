<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;

/** Panel dilleri (karar #68). Kaynak metinler Türkçedir; İngilizce lang/en.json'dan gelir. */
class Locale
{
    public const SUPPORTED = ['tr' => 'Türkçe', 'en' => 'English'];

    /**
     * Cümleyi tek parça çevirir, içine HTML parçaları yerleştirir: metin kaçışlanır,
     * $html değerleri olduğu gibi girer (yalnızca sabit/kaçışlanmış HTML ver).
     * Örnek: Locale::html('Onaylamak için :x yaz', ['x' => '<code>'.e($u).'</code>'])
     */
    public static function html(string $key, array $html = [], array $text = []): string
    {
        $tokens = [];
        $i = 0;
        foreach ($html as $k => $v) {
            $tokens[$k] = '@@'.($i++).'@@';
        }
        $out = e(__($key, $tokens + $text));
        foreach ($html as $k => $v) {
            $out = str_replace($tokens[$k], $v, $out);
        }

        return $out;
    }

    /**
     * Bağlama göre çeviri: aynı Türkçe sözcüğün farklı yerlerde farklı karşılığı
     * olduğunda ("Özel" → Custom / Dedicated). en.json'da "Özel @yetki" aranır,
     * yoksa düz "Özel" çevrilir.
     */
    public static function c(string $key, string $ctx, array $replace = []): string
    {
        $k = $key.' @'.$ctx;
        $t = __($k, $replace);

        return $t === $k ? __($key, $replace) : $t;
    }

    /** Sayıyı geçerli dilin ayraçlarıyla yazar (tr: 1.234,5 · en: 1,234.5). */
    public static function num(float|int $v, int $decimals = 0): string
    {
        return app()->getLocale() === 'en' ? number_format($v, $decimals) : number_format($v, $decimals, ',', '.');
    }

    public static function default(): string
    {
        $d = Setting::get('panel.locale');

        return isset(self::SUPPORTED[$d]) ? $d : 'tr';
    }

    /** Bir kullanıcının (yoksa panelin) dili */
    public static function for(?object $user): string
    {
        $l = $user->locale ?? null;

        return isset(self::SUPPORTED[$l]) ? $l : self::default();
    }

    public static function apply(string $locale): void
    {
        App::setLocale($locale);
        Carbon::setLocale($locale);
    }

    /** Bir kod bloğunu geçici olarak başka dilde çalıştırır (ör. e-postayı alıcının dilinde üretmek) */
    public static function using(string $locale, callable $fn): mixed
    {
        $prev = App::getLocale();
        self::apply($locale);
        try {
            return $fn();
        } finally {
            self::apply($prev);
        }
    }
}
