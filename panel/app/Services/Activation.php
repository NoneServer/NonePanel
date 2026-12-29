<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Hesap etkinleştirme bağlantısı (0.1.4): parolayı e-postayla göndermek yerine müşteriye tek kullanımlık,
 * 48 saat geçerli bir "parolanı belirle" bağlantısı gönderilir. Önbellekte yalnızca belirtecin karması durur;
 * yeni bağlantı eskisini geçersiz kılar. Ödeme sonrası otomatik hesap açmada önerilen yol budur.
 */
class Activation
{
    public const HOURS = 48;

    public static function issue(Account $a): string
    {
        $token = Str::random(64);
        if ($old = Cache::get('np-act-acc:'.$a->id)) {
            Cache::forget('np-act:'.$old);
        }
        $h = hash('sha256', $token);
        Cache::put('np-act:'.$h, $a->id, now()->addHours(self::HOURS));
        Cache::put('np-act-acc:'.$a->id, $h, now()->addHours(self::HOURS));

        return \App\Support\Panel::userPublicUrl('/_np/parola/'.$token);
    }

    public static function account(string $token): ?Account
    {
        $id = preg_match('/^[A-Za-z0-9]{64}$/', $token) ? Cache::get('np-act:'.hash('sha256', $token)) : null;

        return $id ? Account::find($id) : null;
    }

    public static function consume(string $token): void
    {
        $h = hash('sha256', $token);
        if ($id = Cache::pull('np-act:'.$h)) {
            Cache::forget('np-act-acc:'.$id);
        }
    }

    /** etkinleştirme e-postasını gönderir; hata olursa iletisini döner */
    public static function mail(Account $a, string $to): ?string
    {
        try {
            if (! Alerts::mailConfigured()) {
                return __('Panelde SMTP ayarlanmamış.');
            }
            Alerts::applyMailConfig();
            $url = self::issue($a);
            $r = \App\Support\Locale::using($a->locale ?: \App\Support\Locale::default(), fn () => MailTemplates::render('customer_activation', [
                'alan_adi' => $a->domain, 'kullanici' => $a->username, 'baglanti' => $url, 'sure' => (string) self::HOURS,
                'sftp_sunucu' => \App\Support\Panel::publicHost(), 'sftp_port' => (string) \App\Support\Panel::sftpPort(), 'panel_adresi' => \App\Support\Panel::userPublicUrl(), 'paket' => $a->package?->label() ?? '',
            ], $url));
            \Illuminate\Support\Facades\Mail::to($to)->send(new \App\Mail\NpMail($r));

            return null;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('etkinleştirme e-postası gönderilemedi: '.$e->getMessage());

            return __('Gönderilemedi: :e', ['e' => Str::limit($e->getMessage(), 160)]);
        }
    }
}
