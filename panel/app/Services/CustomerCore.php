<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Müşteri panelinin NoneCore erişimi (karar #89). NoneCore root yetkisiyle çalıştığı için müşteri
 * bileşenleri NoneCore'u doğrudan çağırmaz: yalnızca izin listesindeki işlemler, hesap parametresi her
 * zaman oturumdaki hesapla ZORLA doldurularak çağrılır (istemciden gelen hesap adı yok sayılır).
 */
class CustomerCore
{
    /** işlem → hesabın yazılacağı parametre adı (null: hesap parametresi yok, salt okunur genel bilgi) */
    public const OPS = [
        'account.list' => null,          // yalnızca kendi kaydı süzülür (bkz. account())
        'account.password' => 'username',
        'db.list' => 'username',
        'db.create' => 'username',
        'db.delete' => 'username',
        'db.user.create' => 'username',
        'db.user.password' => 'username',
        'db.user.delete' => 'username',
        'db.grant' => 'username',
        'php.list' => null,
    ];

    public function __construct(private NoneCore $core) {}

    public function username(): string
    {
        $a = Auth::guard('customer')->user();
        if (! $a) {
            throw new RuntimeException('müşteri oturumu yok');
        }

        return $a->username;
    }

    public function call(string $op, array $params = [], ?int $timeout = null): array
    {
        if (! array_key_exists($op, self::OPS)) {
            throw new RuntimeException("müşteri panelinde izin verilmeyen işlem: $op");
        }
        if ($key = self::OPS[$op]) {
            $params[$key] = $this->username();
        }

        return $this->core->call($op, $params, timeout: $timeout);
    }

    /** Oturumdaki hesabın NoneCore kaydı (kullanım bilgileriyle) */
    public function account(): array
    {
        $me = $this->username();
        foreach ($this->core->call('account.list', timeout: 30)['accounts'] ?? [] as $a) {
            if (($a['username'] ?? '') === $me) {
                return $a;
            }
        }
        throw new NoneCoreException('not_found', __('Hesap bulunamadı.'));
    }
}
