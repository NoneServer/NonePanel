<?php

namespace App\Listeners;

use Illuminate\Auth\Events\Login;

/** Her başarılı girişte bir önceki girişi saklar: ana sayfada "Son giriş" olarak gösterilir. */
class RecordLogin
{
    public function handle(Login $event): void
    {
        $u = $event->user;
        $u->forceFill([
            'previous_login_at' => $u->last_login_at,
            'previous_login_ip' => $u->last_login_ip,
            'last_login_at' => now(),
            'last_login_ip' => request()->ip(),
        ])->saveQuietly();
    }
}
