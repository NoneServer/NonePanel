<?php

namespace App\Http\Middleware;

use App\Support\Locale;
use Closure;
use Illuminate\Http\Request;

/** Dil: giriş yapmış kullanıcının seçimi → (girişsiz) çerez → panelin varsayılanı */
class SetLocale
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();
        $cookie = $request->cookie('np_locale');
        // kullanıcının kayıtlı seçimi → çerez → panelin varsayılanı (müşteri paneli de; yönetici müşteri panelini görüntülerken çerez öncelikli)
        $saved = $user->locale ?? null;
        if (session('np_impersonator') && isset(Locale::SUPPORTED[$cookie])) {
            $saved = $cookie;
        }
        $locale = isset(Locale::SUPPORTED[$saved]) ? $saved : (isset(Locale::SUPPORTED[$cookie]) ? $cookie : Locale::default());
        Locale::apply($locale);

        return $next($request);
    }
}
