<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

$app = Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        // aracı (karar #158): oturumsuz, CSRF'siz; kimlik her istekte müşteri belirteciyle (BrokerController)
        then: function () {
            if (\App\Support\Panel::isBroker()) {
                \Illuminate\Support\Facades\Route::middleware([])->group(__DIR__.'/../routes/broker.php');
            }
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->alias(['2fa' => \App\Http\Middleware\EnsureTwoFactorEnabled::class, 'customer' => \App\Http\Middleware\CustomerAuth::class, 'api.auth' => \App\Http\Middleware\ApiAuth::class, 'api.idem' => \App\Http\Middleware\ApiIdempotency::class]);
        // Panel yalnızca kendi nginx'inin arkasında çalışır
        $middleware->trustProxies(at: '127.0.0.1');
        $middleware->web(prepend: [\App\Http\Middleware\PanelGate::class, \App\Http\Middleware\TrustedPanelHost::class], append: [\App\Http\Middleware\SetLocale::class]);
        $middleware->encryptCookies(except: ['np_locale']);
        // ödeme sağlayıcılarının dönüşleri (0.1.7): CSRF yerine sağlayıcı imzası / sunucudan doğrulama
        $middleware->validateCsrfTokens(except: ['_np/odeme/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
        // Süresi dolmuş form (ör. uzun süre açık kalan giriş sayfası): çıplak "419 Page Expired"
        // yerine giriş ekranına bilgilendirme ile dön. Livewire istekleri JS tarafında modal'a düşer.
        $exceptions->render(function (\Symfony\Component\HttpKernel\Exception\HttpException $e, Request $request) {
            if ($e->getStatusCode() !== 419 || $request->hasHeader('X-Livewire') || $request->expectsJson()) {
                return null;
            }

            if (\App\Support\Panel::isUser()) {
                return redirect()->route('u.login')->with('status', __('Oturumun süresi doldu, lütfen yeniden giriş yap.'));
            }

            return redirect()->route('login')->with('status', __('Oturumun süresi doldu, lütfen yeniden giriş yap.'));
        });
    })->create();

// müşteri paneli süreci (karar #158): kendi .env'i (/etc/nonepanel/customer) ve kendi depolama klasörü
if (\App\Support\Panel::isCustomerPool()) {
    $app->useEnvironmentPath('/etc/nonepanel/customer');
    $app->useStoragePath('/var/lib/nonepanel-c/storage');
}

return $app;
