<?php

namespace App\Support;

use App\Models\User;
use App\Services\NoneCore;
use App\Services\NoneCoreException;

/**
 * Otomatik SSL'in (NoneCore autossl.go) çalışması için ACME e-posta adresi gerekir. Kurulumdan sonra
 * SSL ayarlarına hiç girilmediyse ilk hesap / alan adı eklenirken yöneticinin e-postası kullanılır;
 * yönetici sonradan SSL ayarlarından değiştirebilir.
 */
class AutoSsl
{
    public static function ensureEmail(NoneCore $core): void
    {
        if (cache()->get('np.acme.email.ok')) {
            return;
        }
        try {
            $c = $core->call('ssl.config', timeout: 15);
            if (($c['email'] ?? '') === '') {
                $email = (string) User::orderBy('id')->value('email');
                if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    return;
                }
                $core->call('ssl.config.set', ['environment' => $c['environment'] ?? 'production', 'email' => $email,
                    'directory' => ($c['environment'] ?? '') === 'custom' ? ($c['directory'] ?? '') : '', 'ca_bundle' => $c['ca_bundle'] ?? ''], timeout: 15);
            }
            cache()->put('np.acme.email.ok', true, now()->addDay());
        } catch (NoneCoreException) {
            // SSL ayarları okunamadı: bir sonraki eklemede yeniden denenir
        }
    }
}
