<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Idempotency-Key (0.1.4): değişiklik yapan isteklerde aynı anahtarla gelen tekrar, işlemi yeniden yapmaz;
 * ilk yanıt 24 saat saklanır ve aynen döner (Idempotent-Replayed: true). Aynı anahtar başka bir gövdeyle
 * gelirse 422, ilk istek hâlâ sürüyorsa 409. Anahtar isteğe bağlıdır; API anahtarı başına ayrı tutulur.
 */
class ApiIdempotency
{
    public function handle(Request $request, Closure $next)
    {
        $k = (string) $request->header('Idempotency-Key', '');
        if ($k === '' || $request->isMethodSafe()) {
            return $next($request);
        }
        if (! preg_match('/^[A-Za-z0-9._:-]{8,100}$/', $k)) {
            return $this->fail(422, 'invalid_idempotency_key', __('Idempotency-Key 8–100 karakter olmalı; harf, rakam ve . _ : - kullanılabilir.'));
        }
        $tok = $request->attributes->get('np_api');
        $base = 'api-idem:'.($tok?->id ?? 0).':'.hash('sha256', $k);
        $fp = hash('sha256', $request->method().' '.$request->path().' '.$request->getContent());
        if ($done = Cache::get($base)) {
            if ($done['fp'] !== $fp) {
                return $this->fail(422, 'idempotency_mismatch', __('Bu Idempotency-Key başka bir istekle kullanılmış.'));
            }

            return response(\Illuminate\Support\Facades\Crypt::decryptString($done['body']), $done['status'])->header('Content-Type', 'application/json')->header('Idempotent-Replayed', 'true');
        }
        $lock = Cache::lock($base.':lock', 300);
        if (! $lock->get()) {
            return $this->fail(409, 'idempotency_in_progress', __('Bu Idempotency-Key ile gelen ilk istek hâlâ sürüyor.'));
        }
        try {
            $res = $next($request);
            // sunucu hatası olmayan yanıtlar saklanır (5xx yeniden denenebilsin)
            if ($res->getStatusCode() < 500) {
                // yanıt üretilen parolalar içerebilir: önbellekte şifreli durur
                Cache::put($base, ['fp' => $fp, 'status' => $res->getStatusCode(), 'body' => \Illuminate\Support\Facades\Crypt::encryptString($res->getContent())], now()->addDay());
            }

            return $res;
        } finally {
            $lock->release();
        }
    }

    private function fail(int $status, string $code, string $message)
    {
        return response()->json(['ok' => false, 'error' => ['code' => $code, 'message' => $message]], $status);
    }
}
