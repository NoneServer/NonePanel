<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // tekil/çoğul desteği olan çevirmen (App\Support\Translator)
        $this->app->extend('translator', function ($t) {
            $tr = new \App\Support\Translator($t->getLoader(), $t->getLocale());
            $tr->setFallback($t->getFallback());

            return $tr;
        });

        // ön kapı (karar #158): müşteri portunun giriş istekleri yönetici havuzunda işlenir ama oturum ve çerezler
        // müşteri sürecinin anahtarıyla şifrelenir (müşteri süreci bunları okuyabilmeli; yönetici anahtarını hiç görmez).
        // Uygulama anahtarı değişmez: veritabanındaki şifreli değerler (2FA sırları vb.) yönetici anahtarıyla kalır.
        if (\App\Support\Panel::isFront()) {
            $this->app->singleton('np.customer.encrypter', function () {
                $k = (string) config('nonepanel.customer_key');
                if ($k === '') {
                    throw new \RuntimeException('CUSTOMER_APP_KEY yok');
                }
                $k = str_starts_with($k, 'base64:') ? base64_decode(substr($k, 7)) : $k;

                return new \Illuminate\Encryption\Encrypter($k, (string) config('app.cipher'));
            });
            $this->app->singleton('session', fn ($app) => new \App\Support\CustomerSessionManager($app));
            foreach ([\Illuminate\Cookie\Middleware\EncryptCookies::class, \Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class,
                \Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class] as $c) {
                $this->app->when($c)->needs(\Illuminate\Contracts\Encryption\Encrypter::class)->give(fn ($app) => $app['np.customer.encrypter']);
            }
        }
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // RecordLogin (Login olayı) Laravel'in dinleyici keşfiyle kaydolur; burada ayrıca kaydedilirse iki kez çalışır (#104)
        // başarısız giriş ve 2FA denemeleri → NoneCore otomatik engelleme (karar #83)
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, \App\Listeners\ReportFailedLogin::class);
        \Illuminate\Support\Facades\Event::listen(\Laravel\Fortify\Events\TwoFactorAuthenticationFailed::class, \App\Listeners\ReportFailedLogin::class);

        // müşteri paneli süreci (karar #158): hesap kaydı aracıdan (veritabanında accounts tablosuna erişimi yok)
        \Illuminate\Support\Facades\Auth::provider('np-broker', fn () => new \App\Services\BrokerUserProvider);

        // Panel saatleri sunucunun saat dilimiyle gösterir (Sunucu işlemleri → Saat'te değişebilir)
        // Önbellek veritabanında; ilk kurulumda (tablo yokken, package:discover) okunamaz: o zaman varsayılan kalır
        $tz = \App\Support\Panel::isCustomerPool()
            ? (app()->runningInConsole() ? null : (\App\Services\Broker::meta()['tz'] ?? null))
            : rescue(fn () => \Illuminate\Support\Facades\Cache::get('np.server_tz'), null, false);
        if ($tz && in_array($tz, timezone_identifiers_list(), true)) {
            config(['app.timezone' => $tz]);
            date_default_timezone_set($tz);
        }
    }
}
