<?php

// Veritabanı yetkileri (NoneCore dbPrivs ile aynı sıra ve adlar). [grup, Türkçe ad, açıklama]
return [
    'SELECT' => ['Veri', 'Okuma (SELECT)', 'Tablolardaki verileri okur. Her site için gerekli.'],
    'INSERT' => ['Veri', 'Ekleme (INSERT)', 'Tablolara yeni kayıt ekler (yeni üye, sipariş, yorum).'],
    'UPDATE' => ['Veri', 'Güncelleme (UPDATE)', 'Var olan kayıtları değiştirir.'],
    'DELETE' => ['Veri', 'Silme (DELETE)', 'Kayıt siler.'],
    'LOCK TABLES' => ['Veri', 'Tablo kilitleme (LOCK TABLES)', 'Tutarlı yedek almak için tabloları kısa süre kilitler; yedekleme araçları ister.'],
    'CREATE TEMPORARY TABLES' => ['Veri', 'Geçici tablo (CREATE TEMPORARY TABLES)', 'Sorgu sırasında geçici tablo oluşturur; raporlar ve büyük sorgular kullanır.'],
    'DELETE HISTORY' => ['Veri', 'Geçmiş silme (DELETE HISTORY)', 'Sürüm geçmişi tutulan (system-versioned) tablolarda eski kayıtları temizler. Nadiren gerekir.'],

    'CREATE' => ['Yapı', 'Tablo oluşturma (CREATE)', 'Yeni tablo ve veritabanı nesnesi oluşturur. Kurulum ve eklentiler için gerekli.'],
    'ALTER' => ['Yapı', 'Tablo değiştirme (ALTER)', 'Tabloya sütun ekler/değiştirir. Güncellemeler ve eklentiler için gerekli.'],
    'DROP' => ['Yapı', 'Tablo silme (DROP)', 'Tabloyu içindeki verilerle birlikte siler.'],
    'INDEX' => ['Yapı', 'İndeks (INDEX)', 'İndeks ekler/kaldırır; sorguları hızlandırır.'],
    'REFERENCES' => ['Yapı', 'Yabancı anahtar (REFERENCES)', 'Tablolar arası ilişki (foreign key) tanımlar.'],
    'CREATE VIEW' => ['Yapı', 'Görünüm oluşturma (CREATE VIEW)', 'Kayıtlı sorgu (view) oluşturur.'],
    'SHOW VIEW' => ['Yapı', 'Görünüm tanımını okuma (SHOW VIEW)', 'View tanımlarını görür; yedekleme araçları ister.'],

    'CREATE ROUTINE' => ['Gelişmiş', 'Saklı yordam oluşturma (CREATE ROUTINE)', 'Veritabanında çalışan prosedür ve fonksiyon yazar.'],
    'ALTER ROUTINE' => ['Gelişmiş', 'Saklı yordam değiştirme (ALTER ROUTINE)', 'Prosedür ve fonksiyonları değiştirir/siler.'],
    'EXECUTE' => ['Gelişmiş', 'Saklı yordam çalıştırma (EXECUTE)', 'Prosedür ve fonksiyonları çalıştırır.'],
    'TRIGGER' => ['Gelişmiş', 'Tetikleyici (TRIGGER)', 'Kayıt eklenince/değişince otomatik çalışan kural tanımlar.'],
    'EVENT' => ['Gelişmiş', 'Zamanlanmış olay (EVENT)', 'Veritabanı içinde zamanlanmış iş tanımlar (sunucuda olay zamanlayıcısı açıksa çalışır).'],
];
