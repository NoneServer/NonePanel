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
        $locale = $user ? Locale::for($user) : (isset(Locale::SUPPORTED[$cookie]) ? $cookie : Locale::default());
        Locale::apply($locale);

        return $next($request);
    }
}
