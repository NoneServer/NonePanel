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

        // Panel saatleri sunucunun saat dilimiyle gösterir (Sunucu işlemleri → Saat'te değişebilir)
        // Önbellek veritabanında; ilk kurulumda (tablo yokken, package:discover) okunamaz: o zaman varsayılan kalır
        $tz = rescue(fn () => \Illuminate\Support\Facades\Cache::get('np.server_tz'), null, false);
        if ($tz && in_array($tz, timezone_identifiers_list(), true)) {
            config(['app.timezone' => $tz]);
            date_default_timezone_set($tz);
        }
    }
}
