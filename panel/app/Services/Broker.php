<?php

namespace App\Services;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Müşteri paneli sürecinin (nonepanel-c) aracı istemcisi (karar #158). Müşteri süreci NoneCore'a, yönetici
 * veritabanı tablolarına ve şifreleme anahtarına erişemez; ihtiyaç duyduğu her şeyi buradan, oturumdaki müşteri
 * belirteciyle (np_ct) ister. Aracı hesabı belirteçten çıkarır; buradan gönderilen hesap bilgisi yok sayılır.
 */
class Broker
{
    private static ?array $me = null;

    private static ?array $meta = null;

    /**
     * @throws NoneCoreException  (alan hataları için BrokerException)
     */
    public static function call(string $action, array $data = [], ?int $timeout = null): array
    {
        $req = request();
        try {
            $res = Http::timeout(($timeout ?? 30) + 5)->acceptJson()->withHeaders([
                'X-NP-Token' => (string) session('np_ct', ''),
                'X-NP-Client-IP' => (string) $req->ip(),
                'X-NP-Client-UA' => mb_substr((string) $req->userAgent(), 0, 300),
                'X-NP-Locale' => app()->getLocale(),
            ])->post(rtrim((string) config('nonepanel.broker_url'), '/').'/_b/'.$action, (object) $data);
        } catch (ConnectionException $e) {
            throw new NoneCoreException('unreachable', __('Panel hizmetine bağlanılamadı; biraz sonra yeniden dene.'), 0, $e);
        }
        $body = $res->json() ?? [];
        if (! ($body['ok'] ?? false)) {
            $code = (string) ($body['error']['code'] ?? 'http_'.$res->status());
            if ($code === 'unauthenticated') {
                self::$me = null;
            }
            throw new BrokerException($code, (string) ($body['error']['message'] ?? __('Beklenmeyen yanıt.')), (array) ($body['error']['fields'] ?? []));
        }

        return (array) ($body['result'] ?? []);
    }

    /** Oturumdaki hesap (istek başına bir kez sorulur). Belirteç geçersizse null. */
    public static function me(bool $fresh = false): ?array
    {
        if ($fresh || self::$me === null) {
            if (! session('np_ct')) {
                return null;
            }
            try {
                self::$me = self::call('me', [], 15);
            } catch (NoneCoreException $e) {
                if ($e->errorCode === 'unauthenticated') {
                    return null;
                }
                throw $e;
            }
        }

        return self::$me ?: null;
    }

    public static function forget(): void
    {
        self::$me = null;
    }

    /** Oturumdan bağımsız genel bilgiler (saat dilimi, panelin herkese açık adresi); 10 dakika önbellekte */
    public static function meta(): array
    {
        return self::$meta ??= (array) rescue(fn () => \Illuminate\Support\Facades\Cache::remember('np.broker.meta', 600, fn () => self::call('meta', [], 10)), [], false);
    }
}
