<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Yönetici metinleri için güvenli Markdown (0.1.8): sözleşmeler, e-posta teması alt bilgisi.
 * HTML girişi kaçışlanır, javascript: gibi güvensiz bağlantılar düşürülür; tek satır sonu korunur
 * (düz metin olarak girilmiş eski sözleşmeler de aynı görünür).
 */
class SafeMarkdown
{
    public static function html(?string $text): string
    {
        $text = trim((string) $text);
        if ($text === '') {
            return '';
        }

        return Str::markdown($text, [
            'html_input' => 'escape',
            'allow_unsafe_links' => false,
            'max_nesting_level' => 20,
            'renderer' => ['soft_break' => "<br>\n"],
        ]);
    }
}
