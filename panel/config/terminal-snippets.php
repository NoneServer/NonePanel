<?php

// Terminal hazır komutları (karar #117). Tıklayınca komut terminale yazılır, Enter'a kullanıcı basar.
// [başlık, komut, açıklama, kapsam (root = sunucu kabuğu, account = hesap kabuğu / müşteri), değiştirir mi]
// {hesap} yer tutucusu üstte seçili hesapla değiştirilir (seçili değilse kullanıcı düzenler).
return [
    'Durum' => [
        ['Genel özet', 'uptime; free -h; df -hT -x tmpfs -x devtmpfs', 'Yük ortalaması, bellek ve disk doluluğu.', 'root', false],
        ['Çalışmayan servisler', 'systemctl --failed --no-pager', 'Hata verip durmuş servisler.', 'root', false],
        ['En çok CPU kullananlar', 'top -b -n1 -o %CPU | head -25', 'Şu an işlemciyi en çok kullanan süreçler.', 'root', false],
        ['En çok bellek kullananlar', 'ps aux --sort=-%mem | head -15', 'Belleği en çok kullanan süreçler.', 'root', false],
        ['Dinlenen portlar', 'ss -tulpn', 'Hangi servis hangi portu dinliyor.', 'root', false],
        ['Saat eşitlemesi', 'chronyc tracking', 'Sunucu saati doğru mu (SSL ve 2FA için önemli).', 'root', false],
        ['NoneCore durumu', 'nonecore version; systemctl status nonecore --no-pager -n 20', 'Panelin root ajanı çalışıyor mu, son kayıtları.', 'root', false],
    ],
    'Web sunucusu ve PHP' => [
        ['nginx yapılandırma denetimi', 'nginx -t', 'Yapılandırmada hata var mı; yeniden yüklemeden önce çalıştır.', 'root', false],
        ['nginx yeniden yükle', 'nginx -t && systemctl reload nginx', 'Bağlantıları kesmeden yapılandırmayı yeniden okur (önce denetler).', 'root', true],
        ['nginx hata günlüğü', 'tail -n 60 /var/log/nginx/error.log', 'Sunucu geneli son nginx hataları.', 'root', false],
        ['Hesabın site hataları', 'tail -n 60 /var/log/nginx/vhosts/{hesap}.error.log', 'Seçili hesabın sitelerindeki 403/404/502 hataları.', 'root', false],
        ['Hesabın PHP hataları', 'tail -n 60 /home/{hesap}/logs/php-error.log', 'Seçili hesabın PHP hataları (500 hatalarının nedeni çoğunlukla burada).', 'root', false],
        ['Siteye en çok istek atan IP\'ler', "awk '{print \$1}' /var/log/nginx/vhosts/{hesap}.access.log | sort | uniq -c | sort -rn | head -20", 'Saldırı ya da aşırı yük şüphesinde.', 'root', false],
        ['PHP-FPM durumu', "systemctl status 'php*-php-fpm' --no-pager -n 0", 'Kurulu tüm PHP sürümlerinin FPM servisleri.', 'root', false],
        ['Panelin PHP-FPM\'ini yeniden başlat', 'systemctl restart php84-php-fpm', 'Panel takılırsa. Panel birkaç saniye yanıt vermez.', 'root', true],
    ],
    'Veritabanı' => [
        ['MariaDB durumu', 'systemctl status mariadb --no-pager -n 20; mariadb-admin status', 'Servis durumu, bağlantı ve sorgu sayıları.', 'root', false],
        ['Çalışan sorgular', 'mariadb -e "SHOW FULL PROCESSLIST"', 'Uzun süren ya da takılan sorgular.', 'root', false],
        ['Veritabanı boyutları', 'mariadb -e "SELECT table_schema AS db, ROUND(SUM(data_length+index_length)/1024/1024,1) AS mb FROM information_schema.tables GROUP BY 1 ORDER BY 2 DESC LIMIT 20"', 'En büyük 20 veritabanı (MB).', 'root', false],
        ['MariaDB günlüğü', 'journalctl -u mariadb -n 60 --no-pager', 'Açılmıyorsa ya da çöküyorsa nedeni burada.', 'root', false],
    ],
    'Disk' => [
        ['En büyük hesaplar', 'du -xh --max-depth=1 /home 2>/dev/null | sort -rh | head -20', '/home altında en çok yer kaplayanlar.', 'root', false],
        ['Günlük klasörü boyutu', 'du -xh --max-depth=1 /var/log 2>/dev/null | sort -rh | head -15', 'Büyüyen günlük dosyaları.', 'root', false],
        ['Inode doluluğu', 'df -i -x tmpfs -x devtmpfs', 'Disk boş görünse de "yer yok" hatası alınıyorsa.', 'root', false],
        ['Sistem günlüğünü küçült', 'journalctl --disk-usage; journalctl --vacuum-size=500M', 'journald kayıtlarını 500 MB\'a indirir.', 'root', true],
        ['Paket önbelleğini temizle', 'dnf clean all', 'İndirilmiş paket dosyalarını siler.', 'root', true],
    ],
    'Ağ ve güvenlik' => [
        ['Güvenlik duvarı kuralları', 'firewall-cmd --list-all', 'Açık portlar ve servisler.', 'root', false],
        ['Son girişler', 'last -n 20', 'Sunucuya son SSH girişleri.', 'root', false],
        ['Başarısız SSH denemeleri', "journalctl -u sshd --since '-24h' --no-pager | grep -iE 'failed|invalid' | tail -30", 'Son 24 saatte hatalı giriş denemeleri.', 'root', false],
        ['Açık HTTPS bağlantıları', "ss -Htn state established '( sport = :443 )' | wc -l", 'Şu an kaç ziyaretçi bağlantısı var.', 'root', false],
        ['SELinux engellemeleri', 'getenforce; ausearch -m avc -ts recent 2>/dev/null | tail -30', 'Bir servis "Permission denied" veriyorsa nedeni çoğunlukla SELinux.', 'root', false],
    ],
    'Kurtarma' => [
        ['Sunucu kayıtlarla uyumlu mu', 'nonecore call system.reconcile', 'Hesap, site ve servis yapılandırmalarını kayıtlarla karşılaştırır (değiştirmez).', 'root', false],
        ['Uyumsuzlukları düzelt', 'nonecore call system.reconcile.fix', 'Eksik ya da bozuk yapılandırmaları kayıtlardan yeniden üretir.', 'root', true],
        ['Bir IP\'nin engelini kaldır', "nonecore call fw.block.remove '{\"net\":\"203.0.113.10\"}'", 'Kendini ya da bir müşteriyi yanlışlıkla engellediysen: IP\'yi yazıp çalıştır (kara listeden ve otomatik engelden çıkar).', 'root', true],
        ['NoneCore\'u yeniden başlat', 'systemctl restart nonecore', 'Panel işlemleri yanıt vermiyorsa. Birkaç saniye sürer.', 'root', true],
        ['Hesap dosya izinlerini onar', 'restorecon -R /home/{hesap}', 'Seçili hesabın SELinux etiketlerini düzeltir (site 403 veriyorsa).', 'root', true],
        ['Güvenlik güncellemeleri', 'dnf check-update --security', 'Bekleyen güvenlik güncellemeleri (kurmaz).', 'root', false],
    ],
    'Hesap' => [
        ['Klasör boyutları', 'du -sh ~/* 2>/dev/null | sort -rh | head -20', 'Hesabında en çok yer kaplayan klasörler.', 'account', false],
        ['PHP hataları', 'tail -n 60 ~/logs/php-error.log', 'Sitenin son PHP hataları (500 hatası nedeni).', 'account', false],
        ['Son 1 saatte değişen PHP dosyaları', 'find ~/public_html -name "*.php" -mmin -60 -ls 2>/dev/null | head -50', 'Beklenmedik değişiklik (zararlı yazılım) şüphesinde.', 'account', false],
        ['PHP sürümü ve eklentiler', 'php -v; php -m', 'Komut satırındaki PHP sürümü ve yüklü eklentiler.', 'account', false],
        ['WordPress durumu', 'cd ~/public_html && wp core version && wp plugin list --update=available', 'WordPress sürümü ve güncellemesi olan eklentiler.', 'account', false],
        ['WordPress önbelleğini temizle', 'cd ~/public_html && wp cache flush', 'Değişiklik sitede görünmüyorsa.', 'account', true],
        ['Composer bağımlılıkları', 'cd ~/public_html && composer install --no-dev --optimize-autoloader', 'Laravel ve benzeri projelerde vendor klasörünü kurar.', 'account', true],
        ['Git durumu', 'git -C ~/public_html status -sb', 'Site klasöründe depoyla farklılaşan dosyalar.', 'account', false],
    ],
];
