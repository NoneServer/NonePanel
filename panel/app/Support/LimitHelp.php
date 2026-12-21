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

    public static function text(string $f): string
    {
        return __(self::TEXT[$f] ?? '');
    }
}
