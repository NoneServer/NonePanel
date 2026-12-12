<?php

namespace App\Http\Middleware;

use App\Support\Panel;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Root ve müşteri panellerini ayırır (karar #89). Oturumdan önce çalışır:
 *  - müşteri portunda oturum çerezi ayrı (np_user_session): iki panelde aynı anda oturum, birbirine geçmez
 *  - müşteri portunda yalnızca "u." rotaları; root portunda "u." rotaları yok (paket rotaları: Fortify vb.)
 *  - Livewire güncellemelerinde bileşen adı denetlenir: müşteri portunda yalnızca customer.*, root'ta customer.* yok
 */
class PanelGate
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = Panel::isUser();
        if ($user) {
            config(['session.cookie' => 'np_user_session', 'session.table' => 'customer_sessions']); // #104: ayrı oturum tablosu
            auth()->shouldUse('customer');
            // müşteri portunda NoneCore her zaman kapsamlı istemci (izin listesi + hesap zorla)
            app()->singleton(\App\Services\NoneCore::class, fn () => new \App\Services\CustomerCore);
            app()->singleton(\App\Services\CustomerCore::class, fn ($app) => $app->make(\App\Services\NoneCore::class));
        }
        $name = (string) $request->route()?->getName();
        // Livewire'ın kendi rotaları (livewire-<hash>/update, js, upload …)
        $livewire = str_starts_with((string) $request->route()?->uri(), 'livewire');
        if ($user && ! $livewire && ! str_starts_with($name, 'u.')) {
            abort(404);
        }
        if (! $user && str_starts_with($name, 'u.')) {
            abort(404);
        }
        if ($livewire && $request->isMethod('post')) {
            foreach ((array) $request->input('components', []) as $c) {
                $snap = json_decode((string) ($c['snapshot'] ?? ''), true);
                $comp = (string) ($snap['memo']['name'] ?? '');
                if ($comp === '' || $user !== str_starts_with($comp, 'customer.')) {
                    abort(403);
                }
            }
        }

        return $next($request);
    }
}
