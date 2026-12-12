<?php

namespace App\Support;

use App\Mail\NpMail;
use App\Models\Account;
use App\Models\Setting;
use App\Models\User;
use App\Services\Alerts;
use App\Services\MailTemplates;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

/**
 * Giriş geçmişi ve yeni cihaz bildirimi (karar #104). Cihaz, girişte verilen uzun ömürlü rastgele bir
 * çerezle tanınır (veritabanında yalnızca SHA-256'sı): IP değişince yanlış uyarı vermez, çerezi
 * olmayan (yeni ya da temizlenmiş) tarayıcı "yeni cihaz" sayılır. Hesabın ilk girişinde uyarı yok.
 */
class LoginTracker
{
    public static function cookieName(string $panel): string
    {
        return $panel === 'user' ? 'np_dev_u' : 'np_dev_r';
    }

    public static function success(string $panel, User|Account $u): void
    {
        $req = request();
        $ua = mb_substr((string) $req->userAgent(), 0, 300);
        $ip = (string) $req->ip();
        $cookie = (string) $req->cookie(self::cookieName($panel), '');
        $hash = $cookie !== '' && strlen($cookie) === 40 ? hash('sha256', $cookie) : null;
        $dev = $hash ? DB::table('login_devices')->where(['panel' => $panel, 'user_id' => $u->id, 'token_hash' => $hash])->first() : null;
        $new = false;
        if ($dev) {
            DB::table('login_devices')->where('id', $dev->id)->update(['last_seen' => now(), 'last_ip' => $ip, 'user_agent' => $ua]);
        } else {
            $known = DB::table('login_devices')->where(['panel' => $panel, 'user_id' => $u->id])->exists();
            $token = Str::random(40);
            DB::table('login_devices')->insert(['panel' => $panel, 'user_id' => $u->id, 'token_hash' => hash('sha256', $token), 'user_agent' => $ua,
                'last_ip' => $ip, 'first_seen' => now(), 'last_seen' => now()]);
            // 400 gün (tarayıcı üst sınırı), yalnızca HTTPS, JS okuyamaz
            Cookie::queue(Cookie::make(self::cookieName($panel), $token, 400 * 24 * 60, '/', null, true, true, false, 'lax'));
            $new = $known; // ilk cihaz bildirilmez
        }
        DB::table('login_events')->insert(['panel' => $panel, 'user_id' => $u->id, 'name' => mb_substr($u instanceof User ? $u->email : $u->username, 0, 190),
            'ip' => $ip, 'user_agent' => $ua, 'result' => 'ok', 'new_device' => $new, 'created_at' => now()]);
        self::prune();
        if ($new) {
            app()->terminating(fn () => self::notify($panel, $u, $ip, $ua));
        }
    }

    public static function failed(string $panel, ?string $name, ?int $userId, bool $twoFactor = false): void
    {
        try {
            DB::table('login_events')->insert(['panel' => $panel, 'user_id' => $userId, 'name' => $name !== null ? mb_substr($name, 0, 190) : null,
                'ip' => (string) request()->ip(), 'user_agent' => mb_substr((string) request()->userAgent(), 0, 300),
                'result' => $twoFactor ? '2fa_failed' : 'failed', 'new_device' => false, 'created_at' => now()]);
        } catch (\Throwable) {
            // kayıt girişi engellemesin
        }
    }

    private static function prune(): void
    {
        if (random_int(1, 50) === 1) {
            DB::table('login_events')->where('created_at', '<', now()->subDays(90))->delete();
            DB::table('login_devices')->where('last_seen', '<', now()->subDays(400))->delete();
        }
    }

    private static function notify(string $panel, User|Account $u, string $ip, string $ua): void
    {
        $vars = ['ip' => $ip, 'cihaz' => UserAgent::describe($ua), 'zaman' => now()->translatedFormat('j F Y H:i')];
        try {
            if ($panel === 'root') {
                // panel içi bildirim (tüm yöneticiler görür); e-posta yalnızca giriş yapan yöneticiye
                Alerts::raise('login_new_device', 'login:'.$u->id.':'.now()->format('YmdHis').':'.substr(md5($ua.$ip), 0, 8),
                    Alerts::tr('Yeni cihazdan panel girişi: :u', ['u' => $u->email]),
                    Alerts::tr(':u, :d cihazından (:ip) panele giriş yaptı.', ['u' => $u->email, 'd' => $vars['cihaz'], 'ip' => $ip]));
                if (! Alerts::mailConfigured() || ! $u->email) {
                    return;
                }
                Alerts::applyMailConfig();
                $r = Locale::using($u->locale ?: Locale::default(), fn () => MailTemplates::render('login_new_device', $vars + ['kullanici' => $u->email], url('/guvenlik/oturumlar')));
                Mail::to($u->email)->send(new NpMail($r));
            } else {
                if (! Setting::get('notify.customer_login', true) || ! $u->email || ! Alerts::mailConfigured()) {
                    return;
                }
                Alerts::applyMailConfig();
                $r = Locale::using(Locale::default(), fn () => MailTemplates::render('customer_login_new_device', $vars + ['alan_adi' => $u->domain]));
                Mail::to($u->email)->send(new NpMail($r));
            }
        } catch (\Throwable $e) {
            Log::warning('yeni cihaz bildirimi gönderilemedi: '.$e->getMessage());
        }
    }
}
