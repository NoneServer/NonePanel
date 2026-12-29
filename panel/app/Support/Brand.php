<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Görünüm ve marka (karar #101): panel adı, logo, vurgu rengi, varsayılan tema ve müşteri paneli destek
 * bilgileri. Hem root hem müşteri panelinde uygulanır. Ayarlar Setting('appearance')'ta.
 */
class Brand
{
    /** tasarım sistemindeki vurgu seçenekleri (docs/design/tokens.json → preset-*) */
    public const ACCENTS = [
        'kirmizi' => ['Kırmızı', '#D91F27'],
        'turuncu' => ['Turuncu', '#C2410C'],
        'amber' => ['Kehribar', '#A15C07'],
        'yesil' => ['Yeşil', '#15803D'],
        'turkuaz' => ['Turkuaz', '#0F766E'],
        'mavi' => ['Mavi', '#1D4ED8'],
        'mor' => ['Mor', '#6D28D9'],
        'pembe' => ['Pembe', '#BE185D'],
    ];

    public const DEFAULTS = ['name' => '', 'logo' => null, 'accent' => 'kirmizi', 'theme' => 'dark',
        'support_email' => '', 'support_url' => '', 'support_phone' => '', 'customer_headline' => '', 'customer_text' => ''];

    private static ?array $cache = null;

    public static function all(): array
    {
        return self::$cache ??= array_merge(self::DEFAULTS, (array) Setting::get('appearance', []));
    }

    public static function forget(): void
    {
        self::$cache = null;
    }

    public static function get(string $k): mixed
    {
        return self::all()[$k] ?? null;
    }

    /** panel adı ("" → NonePanel kelime işareti) */
    public static function name(): string
    {
        return trim((string) self::get('name')) ?: 'NonePanel';
    }

    public static function custom(): bool
    {
        return trim((string) self::get('name')) !== '';
    }

    public static function logoPath(): ?string
    {
        $f = self::get('logo');

        if (Panel::isCustomerPool()) { // logo yönetici depolamasında; müşteri portunda ön kapı sunar (karar #158)
            return $f && preg_match('/^logo-[a-f0-9]{16}\.(png|jpg|webp)$/', $f) ? $f : null;
        }

        return $f && preg_match('/^logo-[a-f0-9]{16}\.(png|jpg|webp)$/', $f) && is_file(storage_path('app/brand/'.$f)) ? storage_path('app/brand/'.$f) : null;
    }

    public static function logoUrl(): ?string
    {
        if (! self::logoPath()) {
            return null;
        }

        return '/_np/marka/'.self::get('logo');
    }

    public static function theme(): string
    {
        return self::get('theme') === 'light' ? 'light' : 'dark';
    }

    /** vurgu rengini temaya göre türetir; varsayılan (kırmızı) için boş */
    public static function accentCss(): string
    {
        $k = self::get('accent');
        if (! isset(self::ACCENTS[$k]) || $k === 'kirmizi') {
            return '';
        }
        $base = self::ACCENTS[$k][1];
        $mix = function (string $a, string $b, float $t): string {
            $p = fn ($h) => array_map('hexdec', str_split(ltrim($h, '#'), 2));
            [$r1, $g1, $b1] = $p($a);
            [$r2, $g2, $b2] = $p($b);

            return sprintf('#%02X%02X%02X', round($r1 + ($r2 - $r1) * $t), round($g1 + ($g2 - $g1) * $t), round($b1 + ($b2 - $b1) * $t));
        };
        $light = ['accent' => $base, 'accent-soft' => $mix($base, '#FFFFFF', 0.88), 'accent-text' => $mix($base, '#000000', 0.12), 'signal' => $base];
        $dark = ['accent' => $base, 'accent-soft' => $mix('#14121F', $base, 0.22), 'accent-text' => $mix($base, '#FFFFFF', 0.45), 'signal' => $mix($base, '#FFFFFF', 0.15)];
        $css = fn ($v) => implode('', array_map(fn ($k, $x) => "--{$k}:{$x};", array_keys($v), $v));

        return ':root,[data-theme="light"]{'.$css($light).'}[data-theme="dark"]{'.$css($dark).'}';
    }

    public static function support(): array
    {
        return array_filter(['email' => self::get('support_email'), 'url' => self::get('support_url'), 'phone' => self::get('support_phone')]);
    }
}
