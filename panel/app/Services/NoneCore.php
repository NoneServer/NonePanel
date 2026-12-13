<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * NoneCore istemcisi. Panel root komutu ÇALIŞTIRMAZ; her işlem NoneCore'un
 * beyaz listesindeki bir işleme (op) dönüşür ve mTLS üzerinden gönderilir.
 */
class NoneCore
{
    /** audit'te aktöre eklenecek kanal (ör. "AI": işlem asistan üzerinden onaylandı) */
    public static ?string $via = null;

    public function call(string $op, array $params = [], ?string $requestId = null, ?int $timeout = null): array
    {
        $cfg = config('nonecore');

        try {
            $res = Http::timeout($timeout ?? $cfg['timeout'])
                ->withOptions([
                    'cert' => $cfg['cert'],
                    'ssl_key' => $cfg['key'],
                    'verify' => $cfg['ca'],
                    'crypto_method' => STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT,
                ])
                ->acceptJson()
                ->post(rtrim($cfg['url'], '/').'/v1/op', [
                    'op' => $op,
                    'request_id' => $requestId ?? (string) Str::uuid(),
                    'params' => (object) $params,
                    // audit kaydında kimin yaptığı görünsün (zamanlanmış işler: "zamanlayıcı")
                    'actor' => $this->actor().(self::$via ? ' · '.self::$via : ''),
                    'lang' => app()->getLocale() === 'en' ? 'en' : 'tr',
                ]);
        } catch (ConnectionException $e) {
            throw new NoneCoreException('unreachable', __('NoneCore\'a bağlanılamadı.'), 0, $e);
        }

        $body = $res->json() ?? [];

        if (! ($body['ok'] ?? false)) {
            throw new NoneCoreException(
                $body['error']['code'] ?? 'http_'.$res->status(),
                $body['error']['message'] ?? __('NoneCore beklenmeyen yanıt verdi.'),
            );
        }

        return $body['result'] ?? [];
    }

    /** audit kaydında kimin yaptığı (zamanlanmış işler: "zamanlayıcı") */
    protected function actor(): string
    {
        if ($t = request()->attributes->get('np_api')) {
            return 'api:'.$t->name.'#'.$t->id.' · '.request()->ip(); // API anahtarı (karar #100)
        }
        if (auth()->guard('web')->check()) {
            return auth()->guard('web')->user()->email.' · '.request()->ip();
        }

        return app()->runningInConsole() ? __('zamanlayıcı') : '';
    }
}
