<?php

namespace App\Http\Middleware;

use App\Models\ApiToken;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;

/**
 * API kimlik doğrulama (karar #100): "Authorization: Bearer np_..." ve yetki denetimi (api:<yetki>).
 * Hatalı anahtar denemeleri IP başına sınırlanır ve otomatik engellemeye bildirilir.
 */
class ApiAuth
{
    public function handle(Request $request, Closure $next, string $ability)
    {
        $ip = $request->ip();
        $key = 'api-bad:'.$ip;
        if (RateLimiter::tooManyAttempts($key, 10)) {
            return $this->deny(429, 'too_many_attempts', __('Çok fazla hatalı deneme. :s saniye sonra yeniden dene.', ['s' => RateLimiter::availableIn($key)]));
        }
        $plain = (string) $request->bearerToken();
        $t = $plain !== '' ? ApiToken::findPlain($plain) : null;
        if (! $t || ! $t->usable()) {
            RateLimiter::hit($key, 300);
            event(new \Illuminate\Auth\Events\Failed('api', null, ['token' => substr($plain, 0, 11)]));

            return $this->deny(401, 'unauthorized', __('API anahtarı geçersiz, süresi dolmuş ya da iptal edilmiş.'));
        }
        if (! $t->allowsIp($ip)) {
            return $this->deny(403, 'ip_not_allowed', __('Bu API anahtarı bu IP adresinden kullanılamaz: :ip', ['ip' => $ip]));
        }
        if (! $t->can($ability)) {
            return $this->deny(403, 'forbidden', __('Bu API anahtarının ":a" yetkisi yok.', ['a' => $ability]));
        }
        $rk = 'api-rate:'.$t->id;
        $limit = max(1, (int) ($t->rate_limit ?: 120));
        if (RateLimiter::tooManyAttempts($rk, $limit)) {
            return $this->deny(429, 'rate_limited', __('İstek sınırı aşıldı (dakikada :n).', ['n' => $limit]))->header('Retry-After', RateLimiter::availableIn($rk));
        }
        RateLimiter::hit($rk, 60);
        if (! $t->last_used_at || $t->last_used_at->lt(now()->subMinute()) || $t->last_used_ip !== $ip) {
            $t->forceFill(['last_used_at' => now(), 'last_used_ip' => $ip])->saveQuietly();
        }
        $request->attributes->set('np_api', $t);

        return $next($request);
    }

    private function deny(int $status, string $code, string $message)
    {
        return response()->json(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }
}
