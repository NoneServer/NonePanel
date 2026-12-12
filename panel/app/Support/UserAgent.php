<?php

namespace App\Support;

/** Tarayıcı kimliğinden kısa, okunur açıklama: "Chrome · Windows" (karar #104) */
class UserAgent
{
    public static function describe(?string $ua): string
    {
        $ua = (string) $ua;
        if ($ua === '') {
            return __('Bilinmeyen cihaz');
        }
        $browser = match (true) {
            str_contains($ua, 'Edg/') => 'Edge',
            str_contains($ua, 'OPR/') || str_contains($ua, 'Opera') => 'Opera',
            str_contains($ua, 'YaBrowser') => 'Yandex',
            str_contains($ua, 'SamsungBrowser') => 'Samsung Internet',
            str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') || str_contains($ua, 'CriOS/') => 'Chrome',
            str_contains($ua, 'Safari/') => 'Safari',
            str_contains($ua, 'curl/') => 'curl',
            default => __('Tarayıcı'),
        };
        $os = match (true) {
            str_contains($ua, 'Android') => 'Android',
            str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Windows') => 'Windows',
            str_contains($ua, 'Mac OS X') || str_contains($ua, 'Macintosh') => 'macOS',
            str_contains($ua, 'CrOS') => 'ChromeOS',
            str_contains($ua, 'Linux') => 'Linux',
            default => '',
        };

        return $os !== '' ? $browser.' · '.$os : $browser;
    }

    /** Oturum yöneticinin "müşteri paneline gir"iyle mi açıldı (oturum verisi şifreli: SESSION_ENCRYPT) */
    public static function impersonated(string $payload): bool
    {
        try {
            $raw = base64_decode($payload, true);
            $data = config('session.encrypt') ? \Illuminate\Support\Facades\Crypt::decryptString((string) $raw) : (string) $raw;

            return str_contains($data, 'np_impersonator');
        } catch (\Throwable) {
            return false;
        }
    }
}
