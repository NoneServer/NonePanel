<?php

namespace App\Listeners;

use App\Services\NoneCore;
use App\Services\NoneCoreException;

/**
 * Başarısız panel girişlerini (parola ya da 2FA kodu) NoneCore'un otomatik engellemesine bildirir (karar #83).
 * NoneCore sayar; sınır aşılınca IP'yi kara listeye süreli ekler. Bildirim başarısız olsa da giriş akışı etkilenmez.
 */
class ReportFailedLogin
{
    public function __construct(private NoneCore $core) {}

    public function handle(object $event): void
    {
        $user = '';
        if (property_exists($event, 'credentials') && is_array($event->credentials)) {
            $user = (string) ($event->credentials['email'] ?? '');
        } elseif (property_exists($event, 'user') && $event->user) {
            $user = (string) ($event->user->email ?? '');
        }
        try {
            $this->core->call('autoban.report', ['source' => 'panel', 'ip' => (string) request()->ip(), 'user' => mb_substr($user, 0, 80)], timeout: 5);
        } catch (NoneCoreException|\Throwable) {
            // engelleme bildirimi giriş hatasını değiştirmemeli
        }
    }
}
