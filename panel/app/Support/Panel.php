<?php

namespace App\Support;

/**
 * Hangi panel (karar #89): root paneli (4643) ve müşteri paneli (4644) aynı uygulamadır; nginx müşteri
 * portunda NP_PANEL=user geçirir. Rotalar, rota önbelleği, oturum çerezi, kimlik doğrulama koruması ve
 * Livewire bileşenleri bu bilgiyle ayrılır.
 */
class Panel
{
    public static function isUser(): bool
    {
        return ($_SERVER['NP_PANEL'] ?? getenv('NP_PANEL') ?: '') === 'user';
    }

    public static function userPort(): int
    {
        return (int) config('nonepanel.user_port', 4644);
    }

    /** Root panelinin tam adresi (APP_URL). Müşteri portunda root rotaları yüklenmediği için route() kullanılamaz. */
    public static function rootUrl(string $path = '/'): string
    {
        return rtrim((string) config('app.url'), '/').'/'.ltrim($path, '/');
    }

    /** Müşteri panelinin bu istekteki sunucu adıyla tam adresi */
    public static function userUrl(string $path = '/'): string
    {
        $host = request()->getHost();
        if (str_contains($host, ':')) {
            $host = '['.trim($host, '[]').']';
        }

        return 'https://'.$host.':'.self::userPort().'/'.ltrim($path, '/');
    }
}
