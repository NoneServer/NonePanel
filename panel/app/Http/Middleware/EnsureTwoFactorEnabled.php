<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Root panelde iki adımlı doğrulama zorunludur: kurulmadan hiçbir sayfa açılmaz. */
class EnsureTwoFactorEnabled
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user && is_null($user->two_factor_confirmed_at) && ! $request->routeIs('security.two-factor', 'logout')) {
            return redirect()->route('security.two-factor');
        }

        return $next($request);
    }
}
