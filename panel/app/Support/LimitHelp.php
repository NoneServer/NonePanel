<?php

namespace App\Support;

/** Paket kaynak sınırlarının adları, birimleri ve "ne işe yarar" açıklamaları (#143) */
class LimitHelp
{
    public const FIELDS = [
        'disk_mb' => ['Disk', 'MB'],
        'memory_mb' => ['RAM', 'MB'],
        'cpu_percent' => ['CPU', '% (100 = 1 çekirdek)'],
        'inodes' => ['Dosya sayısı', 'adet'],
        'tasks' => ['İşlem sınırı', 'adet'],
        'fpm_children' => ['PHP işçisi', 'eşzamanlı istek'],
        'io_weight' => ['Disk G/Ç önceliği', '1–10000, varsayılan 100'],
    ];

    public const TEXT = [
        'disk_mb' => 'Hesabın dosyaları, veritabanları ve e-postaları için toplam disk alanı (kota). Dolunca yeni dosya yazılamaz, e-posta alınamaz.',
        'memory_mb' => 'Hesabın tüm süreçlerinin (PHP, zamanlanmış görevler, uygulamalar) birlikte kullanabileceği en fazla bellek. Aşılırsa en çok bellek kullanan süreç durdurulur; diğer hesaplar etkilenmez.',
        'cpu_percent' => 'İşlemci payı: 100 tam 1 çekirdek, 200 iki çekirdek demektir. Sınıra ulaşan hesap yavaşlar ama sunucudaki diğer siteleri yavaşlatamaz.',
        'inodes' => 'Hesabın sahip olabileceği en fazla dosya ve klasör sayısı (inode). Önbellek ve oturum dosyaları gibi çok sayıda küçük dosya sunucuyu yorar; bu sınır onu önler.',
        'tasks' => 'Hesabın aynı anda çalıştırabileceği en fazla süreç ve iş parçacığı (PHP işçileri, zamanlanmış görevler, terminal ve uygulamalar dahil). Kontrolden çıkan bir betiğin sunucuyu kilitlemesini önler; PHP işçisinden rahatça büyük olmalı.',
        'fpm_children' => 'Aynı anda işlenebilecek en fazla PHP isteği. Hepsi doluysa yeni ziyaretçiler kısa süre sıra bekler. Her işçi bellek kullanır (işçi başına yaklaşık 30–80 MB); RAM\'e göre ayarla.',
        'io_weight' => 'Disk yoğunken hesabın okuma/yazma payı. 100 normaldir; daha yüksek değer bu hesaba öncelik verir, düşük değer onu geri plana atar. Sınır değil, paylaşım önceliğidir.',
    ];

    /** Sınırsız olabilen alanlar (-1 = sınırsız, 0.1.8). PHP işçisi ve disk önceliği her zaman sayıdır. */
    public const UNLIMITABLE = ['disk_mb', 'memory_mb', 'cpu_percent', 'inodes', 'tasks'];

    /** İzin verilen aralıklar (NoneCore ile aynı) */
    public const RANGE = [
        'disk_mb' => [50, 4000000], 'inodes' => [1000, 50000000], 'cpu_percent' => [10, 6400], 'memory_mb' => [64, 262144],
        'tasks' => [16, 10000], 'io_weight' => [1, 10000], 'fpm_children' => [1, 500],
    ];

    /** Doğrulama kuralı: aralıktaki tam sayı ya da (izinliyse) -1 */
    public static function rule(string $f): array
    {
        [$lo, $hi] = self::RANGE[$f];

        return ['required', 'integer', function ($attr, $v, $fail) use ($f, $lo, $hi) {
            $v = (int) $v;
            if ($v === -1 && in_array($f, self::UNLIMITABLE, true)) {
                return;
            }
            if ($v < $lo || $v > $hi) {
                $fail(__(':lo ile :hi arasında olmalı.', ['lo' => \App\Support\Locale::num($lo), 'hi' => \App\Support\Locale::num($hi)]));
            }
        }];
    }

    public static function unlimited(mixed $v): bool
    {
        return (int) $v === -1;
    }

    /** Sınırı okunur yazar: 2 GB, 1,5 çekirdek, 150.000 … ya da Sınırsız */
    public static function fmt(string $f, mixed $v): string
    {
        $v = (int) $v;
        if ($v < 0) {
            return __('Sınırsız');
        }

        return match ($f) {
            'disk_mb', 'memory_mb' => $v >= 1024 ? rtrim(rtrim(Locale::num($v / 1024, 1), '0'), ',.').' GB' : $v.' MB',
            'cpu_percent' => __(':n çekirdek', ['n' => rtrim(rtrim(Locale::num($v / 100, 2), '0'), ',.')]),
            'inodes', 'tasks' => Locale::num($v),
            default => (string) $v,
        };
    }

    public static function text(string $f): string
    {
        return __(self::TEXT[$f] ?? '');
    }
}
