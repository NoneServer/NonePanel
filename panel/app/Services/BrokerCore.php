<?php

namespace App\Services;

/**
 * Müşteri paneli sürecinde NoneCore istemcisi (karar #158): mTLS sertifikası yoktur; işlem aracıya gider ve
 * aracıda CustomerCore (izin listesi, paket özellikleri, hesap adı belirteçten) uygulanır.
 * Buradaki denetimler yalnızca kullanıcıya erken ve anlaşılır hata vermek içindir; güvenlik sınırı aracıdadır.
 */
class BrokerCore extends CustomerCore
{
    private ?array $zonesCache = null;

    public function call(string $op, array $params = [], ?string $requestId = null, ?int $timeout = null): array
    {
        if (! array_key_exists($op, self::OPS)) {
            throw new NoneCoreException('forbidden', __('Bu işlem müşteri panelinde yapılamaz.'));
        }
        $t = $timeout ?? (int) config('nonecore.timeout', 30);

        return Broker::call('core.call', ['op' => $op, 'params' => (object) $params, 'timeout' => $t, 'via' => NoneCore::$via], $t);
    }

    public function backupExcluded(): bool
    {
        return (bool) (Broker::call('core.excluded', [], 30)['excluded'] ?? false);
    }

    public function ownZones(): array
    {
        return $this->zonesCache ??= (array) (Broker::call('core.zones', [], 30)['zones'] ?? []);
    }
}
