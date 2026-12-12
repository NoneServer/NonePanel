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
        $uid = null;
        if (property_exists($event, 'credentials') && is_array($event->credentials)) {
            $user = (string) ($event->credentials['email'] ?? $event->credentials['username'] ?? '');
        }
        if (property_exists($event, 'user') && $event->user) {
            $user = $user ?: (string) ($event->user->email ?? $event->user->username ?? '');
            $uid = (int) $event->user->id;
        }
        // giriş geçmişi (karar #104): 2FA hatası Fortify olayı ya da müşteri 2FA'sında kimliği bilinen Failed
        $twoFa = $event instanceof \Laravel\Fortify\Events\TwoFactorAuthenticationFailed || ($uid && ! empty($event->credentials['2fa']));
        \App\Support\LoginTracker::failed(\App\Support\Panel::isUser() ? 'user' : 'root', $user, $uid, $twoFa);
        try {
            $this->core->call('autoban.report', ['source' => 'panel', 'ip' => (string) request()->ip(), 'user' => mb_substr($user, 0, 80)], timeout: 5);
        } catch (NoneCoreException|\Throwable) {
            // engelleme bildirimi giriş hatasını değiştirmemeli
        }
    }
}
