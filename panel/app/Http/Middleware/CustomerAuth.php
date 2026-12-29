<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Müşteri paneli: giriş yapılmış ve askıda olmayan hesap (karar #89). */
class CustomerAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        $g = Auth::guard('customer');
        if (! $g->check()) {
            // belirteç geçersiz/süresi dolmuş (karar #158): oturumdaki eski hesap kimliği de temizlenir
            if ($request->hasSession()) {
                $request->session()->forget(['np_ct', $g->getName()]);
            }

            return $request->hasHeader('X-Livewire') ? abort(401) : redirect()->guest(route('u.login'));
        }
        $a = $g->user();
        $imp = \App\Support\Panel::isCustomerPool() ? (bool) (\App\Services\Broker::me()['impersonator'] ?? false) : $request->session()->has('np_impersonator');
        // süresi dolduğu için askıda: yalnızca Ödemeler sayfası (0.1.7)
        if ($a->status !== 'active' && ! $imp && $a->canPayWhileSuspended()) {
            return in_array($request->route()?->getName(), ['u.payments', 'u.logout'], true) || $request->hasHeader('X-Livewire')
                ? $next($request) : redirect()->route('u.payments');
        }
        if ($a->status !== 'active' && ! $imp) {
            if (\App\Support\Panel::isCustomerPool()) {
                rescue(fn () => \App\Services\Broker::call('auth.logout', [], 10), null, false);
            }
            $g->logout();
            $request->session()->invalidate();

            return redirect()->route('u.login')->with('status', __('Hesap askıda. Ayrıntı için hizmet sağlayıcınla görüş.'));
        }

        return $next($request);
    }
}
