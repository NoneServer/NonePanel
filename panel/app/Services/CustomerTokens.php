<?php

namespace App\Services;

use App\Models\Account;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Müşteri oturum belirteçleri (karar #158). Müşteri paneli süreci (nonepanel-c) kimliği kendisi belirleyemez:
 * yalnızca ön kapının (yönetici havuzu) giriş, 2FA, yönetici girişi ya da etkinleştirme sonrası ürettiği belirteci
 * taşır. Aracı her istekte hesabı bu belirteçten çıkarır; istekteki hesap adı hiçbir zaman kullanılmaz.
 * Müşteri süreci ele geçirilse bile yalnızca o anda oturumu açık hesaplar, kendi sınırları içinde etkilenebilir.
 *
 * Süre: son kullanımdan itibaren oturum süresi (session.lifetime) ve en fazla 24 saat (yönetici girişinde 2 saat).
 */
class CustomerTokens
{
    public const MAX_HOURS = 24;
    public const IMP_HOURS = 2;

    public static function issue(Account $a, ?int $impersonator, string $ip, ?string $ua): string
    {
        $raw = Str::random(64);
        DB::table('customer_tokens')->insert([
            'hash' => hash('sha256', $raw),
            'account_id' => $a->id,
            'impersonator_id' => $impersonator,
            'ip' => mb_substr($ip, 0, 45),
            'user_agent' => $ua !== null ? mb_substr($ua, 0, 300) : null,
            'created_at' => now(),
            'last_used_at' => now(),
            'expires_at' => now()->addHours($impersonator ? self::IMP_HOURS : self::MAX_HOURS),
        ]);
        // eski kayıtlar
        DB::table('customer_tokens')->where('expires_at', '<', now())->delete();

        return $raw;
    }

    /** Geçerli belirtecin kaydı (account yüklü) ya da null. Kullanım zamanı dakikada bir güncellenir. */
    public static function resolve(?string $raw): ?object
    {
        if (! is_string($raw) || ! preg_match('/^[A-Za-z0-9]{64}$/', $raw)) {
            return null;
        }
        $t = DB::table('customer_tokens')->where('hash', hash('sha256', $raw))->first();
        if (! $t) {
            return null;
        }
        $idle = (int) config('session.lifetime', 120);
        if (now()->greaterThan($t->expires_at) || ($t->last_used_at && now()->subMinutes($idle)->greaterThan($t->last_used_at))) {
            DB::table('customer_tokens')->where('id', $t->id)->delete();

            return null;
        }
        $a = Account::with('package')->find($t->account_id);
        if (! $a) {
            return null;
        }
        if (! $t->last_used_at || now()->subMinute()->greaterThan($t->last_used_at)) {
            DB::table('customer_tokens')->where('id', $t->id)->update(['last_used_at' => now()]);
        }
        $t->account = $a;

        return $t;
    }

    public static function revoke(?string $raw): void
    {
        if (is_string($raw) && $raw !== '') {
            DB::table('customer_tokens')->where('hash', hash('sha256', $raw))->delete();
        }
    }

    /** Hesabın belirteçlerini siler (parola değişince, hesap askıya alınınca). $exceptId: korunacak belirteç */
    public static function revokeAccount(int $accountId, ?int $exceptId = null, bool $keepAdmin = false): int
    {
        return DB::table('customer_tokens')->where('account_id', $accountId)
            ->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->when($keepAdmin, fn ($q) => $q->whereNull('impersonator_id'))
            ->delete();
    }

    /** Açık oturumlar (son kullanım süresi içinde) */
    public static function active(?int $accountId = null)
    {
        return DB::table('customer_tokens')->where('expires_at', '>', now())
            ->where('last_used_at', '>=', now()->subMinutes((int) config('session.lifetime', 120)))
            ->when($accountId, fn ($q) => $q->where('account_id', $accountId))
            ->orderByDesc('last_used_at');
    }
}
