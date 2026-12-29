<?php

namespace App\Services;

use App\Models\Account;
use App\Models\Package;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Contracts\Auth\UserProvider;

/**
 * Müşteri paneli sürecinin hesap sağlayıcısı (karar #158). Oturumdaki hesap kimliği tek başına bir şey ifade etmez:
 * hesap kaydı aracıdan, oturumdaki belirteçle gelir; kimlikler tutmazsa oturum yok sayılır. Kayıt salt okunurdur
 * (müşteri süreci accounts tablosuna yazamaz; değişiklikler aracı işlemleriyle).
 */
class BrokerUserProvider implements UserProvider
{
    public function retrieveById($identifier): ?Authenticatable
    {
        $me = Broker::me();
        if (! $me || (int) ($me['account']['id'] ?? 0) !== (int) $identifier) {
            return null;
        }

        return self::hydrate($me);
    }

    public static function hydrate(array $me): Account
    {
        $attrs = (array) $me['account'];
        foreach (['features'] as $j) {
            if (array_key_exists($j, $attrs) && is_array($attrs[$j])) {
                $attrs[$j] = json_encode($attrs[$j]);
            }
        }
        $a = (new Account)->newFromBuilder($attrs);
        $p = $me['package'] ?? null;
        if (is_array($p)) {
            foreach (['features', 'php_versions'] as $j) {
                if (array_key_exists($j, $p) && is_array($p[$j])) {
                    $p[$j] = json_encode($p[$j]);
                }
            }
        }
        $a->setRelation('package', is_array($p) ? (new Package)->newFromBuilder($p) : null);

        return $a;
    }

    public function retrieveByToken($identifier, $token)
    {
        return null;
    }

    public function updateRememberToken(Authenticatable $user, $token): void {}

    public function retrieveByCredentials(array $credentials)
    {
        return null; // giriş ön kapıda (yönetici havuzu)
    }

    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        return false;
    }

    public function rehashPasswordIfRequired(Authenticatable $user, array $credentials, bool $force = false): void {}
}
