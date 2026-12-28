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

    /**
     * E-postalardaki bağlantılar için panelin herkese açık kökü: panelin Let's Encrypt sertifikası varsa onun adı
     * (APP_URL kurulumda IP'dir ve tarayıcı uyarır), yoksa APP_URL. Bir saat önbellekte.
     */
    public static function publicRoot(): string
    {
        $app = rtrim((string) config('app.url'), '/');

        return \Illuminate\Support\Facades\Cache::remember('np.panel.public_root', 3600, function () use ($app) {
            $pc = rescue(fn () => app(\App\Services\NoneCore::class)->call('panel.cert.status', timeout: 10)['cert'] ?? [], [], false);
            $name = $pc['names'][0] ?? '';
            if (($pc['type'] ?? '') !== 'acme' || ! preg_match('/^[a-z0-9.-]+$/', $name)) {
                return $app;
            }
            $port = parse_url($app, PHP_URL_PORT) ?: 4643;

            return 'https://'.$name.':'.$port;
        });
    }

    /** Müşterilere verilecek sunucu adı: panelin sertifikalı adı, yoksa APP_URL'deki ad (çoğu zaman IP) */
    public static function publicHost(): string
    {
        return (string) (parse_url(self::publicRoot(), PHP_URL_HOST) ?: request()->getHost());
    }

    /** Müşteri panelinin müşteriye verilecek adresi (e-posta, hesap bilgileri) */
    public static function userPublicUrl(string $path = '/'): string
    {
        $h = self::publicHost();
        if (str_contains($h, ':')) {
            $h = '['.trim($h, '[]').']';
        }

        return 'https://'.$h.':'.self::userPort().'/'.ltrim($path, '/');
    }

    /** Panel içi bir adresi (ör. zamanlanmış görevin APP_URL ile ürettiği) herkese açık köke taşır */
    public static function publicUrl(?string $url): ?string
    {
        $local = \App\Services\Alerts::local($url);

        return $local === null ? null : self::publicRoot().$local;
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
