<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Package;

/** Hesap özellikleri: tanımlar, paket/hesap değerleri, uygulanabilenlerin NoneCore'a aktarılması (karar #24) */
class Features
{
    /** NoneCore'da şu an uygulanan anahtarlar → account.access parametresi */
    public const ENFORCED = ['sftp' => 'sftp', 'outbound_db' => 'outbound_db', 'outbound_mail' => 'outbound_mail', 'cron' => 'cron', 'ftp' => 'ftp'];

    /** ENFORCED dışında NoneCore'a aktarılanlar (apply içinde ayrıca) */
    public const MAIL = ['mail', 'mail_accounts', 'mail_box_mb', 'mail_aliases', 'mail_send_hour'];

    /** anahtar → [ad, açıklama, tür, varsayılan, durum, grup] */
    public static function all(): array
    {
        $out = [];
        foreach (config('features') as $group => $items) {
            foreach ($items as $k => $d) {
                $out[$k] = [...$d, $group];
            }
        }

        return $out;
    }

    public static function packageValue(?Package $p, string $key): mixed
    {
        if ($key === 'php_versions') {
            return $p?->php_versions; // null = tüm kurulu sürümler
        }

        return $p?->features[$key] ?? self::all()[$key][3];
    }

    /** Hesabın etkin değeri: hesap ezmesi > paket > varsayılan */
    public static function effective(Account $a, string $key): mixed
    {
        $ov = $a->features ?? [];

        return array_key_exists($key, $ov) ? $ov[$key] : self::packageValue($a->package, $key);
    }

    public static function normalize(string $key, mixed $v): mixed
    {
        return match (self::all()[$key][2]) {
            'bool' => (bool) $v,
            'int' => max(-1, min(100000, (int) $v)),
            'php' => $v === null ? null : array_values(array_filter((array) $v, fn ($x) => preg_match('/^\d\.\d$/', $x))),
        };
    }

    /** Uygulanan özellikleri sunucuya aktarır (SFTP, dış veritabanı) */
    public static function apply(NoneCore $core, Account $a): void
    {
        $params = ['username' => $a->username];
        foreach (self::ENFORCED as $key => $param) {
            if (! in_array($key, ['cron', 'ftp'], true)) { // ayrı işlemlerle aşağıda
                $params[$param] = (bool) self::effective($a, $key);
            }
        }
        $params['backup_days'] = max(0, (int) self::effective($a, 'backups')); // 0/-1 = sunucunun genel saklama kuralı (karar #136)
        $params['php_mail_hour'] = (int) self::effective($a, 'php_mail_hour'); // PHP mail() (karar #144)
        $core->call('account.access', $params, timeout: 60);
        // müşteri zamanlanmış görevleri: özellik kapalıysa duraklatılır, kayıtlar kalır (karar #96)
        $core->call('acron.pause', ['username' => $a->username, 'paused' => ! self::effective($a, 'cron')], timeout: 30);
        // FTP hesapları: özellik kapalıysa bağlantılar reddedilir (karar #99)
        $core->call('ftp.access', ['username' => $a->username, 'allowed' => (bool) self::effective($a, 'ftp')], timeout: 60);
        self::applyMail($core, $a);
    }

    /** E-posta sınırları (karar #124): NoneCore da denetler; -1 sınırsız */
    public static function applyMail(NoneCore $core, Account $a): void
    {
        $core->call('mail.limits', ['username' => $a->username, 'limits' => [
            'enabled' => (bool) self::effective($a, 'mail'),
            'boxes' => (int) self::effective($a, 'mail_accounts'),
            'box_mb' => (int) self::effective($a, 'mail_box_mb'),
            'aliases' => (int) self::effective($a, 'mail_aliases'),
            'send_hour' => (int) self::effective($a, 'mail_send_hour'),
        ]], timeout: 30);
    }
}
