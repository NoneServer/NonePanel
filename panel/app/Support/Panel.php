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
     * Müşteri paneli ayrı süreçte (0.1.4, karar #158): nonepanel-c kullanıcısıyla, kendi .env'i, kendi APP_KEY'i ve
     * yetkisi kısıtlı veritabanı kullanıcısıyla çalışır. NoneCore sertifikasına, panelin .env'ine ve yönetici
     * tablolarına erişemez; her şeyi oturumdaki müşteri belirteciyle aracı (broker) üzerinden ister.
     */
    public static function isCustomerPool(): bool
    {
        return ($_SERVER['NP_ROLE'] ?? getenv('NP_ROLE') ?: '') === 'customer';
    }

    /**
     * Ön kapı (karar #158): müşteri portundaki giriş, 2FA, yönetici girişi, etkinleştirme, dil ve logo/ek istekleri
     * nginx'te doğrudan yönetici havuzuna gider (gerçek istemci IP'si, hız sınırı ve otomatik engelleme güvenilir kalır).
     * Değer nginx'in fastcgi parametresidir; istemci başlığıyla gelemez. Müşteri havuzunda her zaman false.
     */
    public static function isFront(): bool
    {
        return ! self::isCustomerPool() && ($_SERVER['NP_FRONT'] ?? '') === '1';
    }

    /** Aracı (karar #158): 127.0.0.1:7445 → yönetici havuzu; yalnızca müşteri belirteciyle çalışan /_b/* işlemleri */
    public static function isBroker(): bool
    {
        return ! self::isCustomerPool() && ($_SERVER['NP_BROKER'] ?? getenv('NP_BROKER') ?: '') === '1';
    }

    /** Ön kapının işlediği müşteri rotaları (müşteri havuzunda bunlar 404) */
    public const FRONT_ROUTES = ['u.login', 'u.login.post', 'u.login.2fa', 'u.login.2fa.post', 'u.impersonate', 'u.activate',
        'u.activate.post', 'u.brand.logo', 'u.support.file', 'u.locale.set',
        'u.shop', 'u.shop.form', 'u.shop.store', 'u.shop.order', 'u.shop.pay', 'u.shop.receipt', 'u.shop.terms', 'u.pay.iyzico', 'u.pay.stripe', 'u.pay.stripe.hook', 'u.pay.paytr'];

    /**
     * E-postalardaki bağlantılar için panelin herkese açık kökü: panelin Let's Encrypt sertifikası varsa onun adı
     * (APP_URL kurulumda IP'dir ve tarayıcı uyarır), yoksa APP_URL. Bir saat önbellekte.
     */
    public static function publicRoot(): string
    {
        $app = rtrim((string) config('app.url'), '/');
        if (self::isCustomerPool()) {
            return \App\Services\Broker::meta()['public_root'] ?? $app;
        }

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

    /** Müşterilerin SFTP ile bağlanacağı port: SSH'nin ilk portu (10 dk önbellek; SSH ayarı değişince silinir) */
    public static function sftpPort(): int
    {
        // salt okunur sorgu; ön kapıda app(NoneCore) kısıtlı olduğu için tam istemci (müşteri sürecinde önbellekteki değer ya da 22)
        if (self::isCustomerPool()) {
            return (int) (\Illuminate\Support\Facades\Cache::get('np.sftp_port') ?: 22);
        }

        return (int) \Illuminate\Support\Facades\Cache::remember('np.sftp_port', 600, fn () => rescue(
            fn () => (int) (((new \App\Services\NoneCore)->call('ssh.status', timeout: 10)['ports'] ?? [22])[0] ?? 22), 22, false));
    }

    /** E-posta bileşeni kurulu mu (10 dk önbellek) */
    public static function mailInstalled(): bool
    {
        if (self::isCustomerPool()) {
            return (bool) \Illuminate\Support\Facades\Cache::get('np.mail_installed');
        }

        return (bool) \Illuminate\Support\Facades\Cache::remember('np.mail_installed', 600, fn () => rescue(
            fn () => ! empty((new \App\Services\NoneCore)->call('mail.status', timeout: 10)['installed']), false, false));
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
