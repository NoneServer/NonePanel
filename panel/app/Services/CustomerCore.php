<?php

namespace App\Services;

use Illuminate\Support\Facades\Auth;
use RuntimeException;

/**
 * Müşteri panelinin NoneCore erişimi (karar #89). NoneCore root yetkisiyle çalıştığı için müşteri
 * portunda NoneCore bu sınıfa bağlanır (PanelGate): müşteri portundaki HER bileşen — root
 * bileşeninden türetilmiş olsa bile — yalnızca izin listesindeki işlemleri, yalnızca izinli
 * parametrelerle çağırabilir; hesap adı her zaman oturumdan ZORLA yazılır, bölge (DNS) işlemlerinde
 * bölgenin hesaba ait olduğu denetlenir. İstemciden gelen hesap/bölge yok sayılır ya da reddedilir.
 */
class CustomerCore extends NoneCore
{
    /** işlem → [kapsam, izinli parametreler]. kapsam: username (hesap zorla) | zone (bölge sahipliği) | none */
    public const OPS = [
        'account.list' => ['none', []],              // sonuç yalnızca kendi kaydına süzülür
        'account.password' => ['username', ['password']],
        'account.update' => ['username', ['php']],  // yalnızca PHP sürümü; sınırlar asla
        'php.list' => ['none', []],
        'db.list' => ['username', []],
        'db.create' => ['username', ['name']],
        'db.delete' => ['username', ['name', 'confirm']],
        'db.user.create' => ['username', ['user', 'password']],
        'db.user.password' => ['username', ['user', 'password']],
        'db.user.delete' => ['username', ['user']],
        'db.grant' => ['username', ['db', 'user', 'level']],
        'domain.list' => ['username', []],
        'domain.add' => ['username', ['name', 'kind', 'www', 'docroot']],
        'domain.set' => ['username', ['name', 'www', 'docroot']],
        'domain.remove' => ['username', ['name', 'confirm', 'delete_files']],
        'redirect.add' => ['username', ['host', 'path', 'to', 'code', 'keep_path']],
        'redirect.remove' => ['username', ['id']],
        'ssl.issue' => ['username', ['domain', 'include_www']],
        'ssl.set' => ['username', ['domain', 'force_https', 'auto_renew']],
        'ssl.remove' => ['username', ['domain']],
        'dns.zone.get' => ['zone', ['zone']],
        'dns.check' => ['zone', ['zone']],
        'dns.rrset.set' => ['zone', ['zone', 'name', 'type', 'ttl', 'records']],
        'dns.zone.reset' => ['zone', ['zone']],
    ];

    private ?array $zones = null;

    public function username(): string
    {
        $a = Auth::guard('customer')->user();
        if (! $a) {
            throw new RuntimeException('müşteri oturumu yok');
        }

        return $a->username;
    }

    public function call(string $op, array $params = [], ?string $requestId = null, ?int $timeout = null): array
    {
        if (! array_key_exists($op, self::OPS)) {
            throw new NoneCoreException('forbidden', __('Bu işlem müşteri panelinde yapılamaz.'));
        }
        [$scope, $allowed] = self::OPS[$op];
        $params = array_intersect_key($params, array_flip($allowed));
        if ($scope === 'username') {
            $params['username'] = $this->username();
        } elseif ($scope === 'zone' && ! in_array(mb_strtolower((string) ($params['zone'] ?? '')), $this->ownZones(), true)) {
            throw new NoneCoreException('forbidden', __('Bu DNS bölgesi hesabına ait değil.'));
        }
        $r = parent::call($op, $params, $requestId, $timeout);
        if ($op === 'account.list') {
            $me = $this->username();
            $r['accounts'] = array_values(array_filter($r['accounts'] ?? [], fn ($a) => ($a['username'] ?? '') === $me));
        }

        return $r;
    }

    /** Hesabın DNS bölgeleri: birincil ve ek alan adları (alt alan adları üst bölgede) */
    public function ownZones(): array
    {
        if ($this->zones === null) {
            $acc = parent::call('domain.list', ['username' => $this->username()])['accounts'][0] ?? [];
            $this->zones = collect($acc['domains'] ?? [])->whereIn('kind', ['primary', 'addon'])->pluck('name')->map(fn ($n) => mb_strtolower($n))->values()->all();
        }

        return $this->zones;
    }

    /** Oturumdaki hesabın NoneCore kaydı (kullanım bilgileriyle) */
    public function account(): array
    {
        $a = $this->call('account.list', timeout: 30)['accounts'][0] ?? null;
        if (! $a) {
            throw new NoneCoreException('not_found', __('Hesap bulunamadı.'));
        }

        return $a;
    }

    protected function actor(): string
    {
        $a = Auth::guard('customer')->user();
        $by = session('np_impersonator') ? 'root#'.session('np_impersonator').' → ' : '';

        return $by.__('müşteri').':'.($a?->username ?? '?').' · '.request()->ip();
    }
}
