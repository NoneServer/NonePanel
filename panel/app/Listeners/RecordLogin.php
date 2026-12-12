<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;

/** Her başarılı girişte bir önceki girişi saklar (ana sayfada "Son giriş"); giriş geçmişi ve yeni cihaz bildirimi (#104). */
class RecordLogin
{
    public function handle(Login $event): void
    {
        $u = $event->user;
        if ($u instanceof \App\Models\Account) {
            // müşteri girişi (karar #104): yöneticinin "müşteri paneline gir"i sayılmaz
            if (! request()->attributes->get('np_impersonating')) {
                \App\Support\LoginTracker::success('user', $u);
            }

            return;
        }
        if (! $u instanceof \App\Models\User) {
            return;
        }
        // yalnızca giriş formundan ya da 2FA doğrulamasından gelen giriş; "beni hatırla" çereziyle oturum yenilemesi sayılmaz
        if (request()->routeIs('login.store', 'two-factor.login.store')) {
            \App\Support\LoginTracker::success('root', $u);
        }
        $u->forceFill([
            'previous_login_at' => $u->last_login_at,
            'previous_login_ip' => $u->last_login_ip,
            'last_login_at' => now(),
            'last_login_ip' => request()->ip(),
        ])->saveQuietly();
    }
}
