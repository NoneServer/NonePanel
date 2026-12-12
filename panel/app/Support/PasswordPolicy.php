<?php

namespace App\Support;

use App\Models\Setting;
use App\Rules\WeakPassword;
use Illuminate\Validation\Rules\Password;

/**
 * Parola politikası (karar #105). Yöneticiler ve müşteri parolaları (panel/SFTP, FTP) için en az uzunluk ve
 * karakter türleri, zayıf/kişisel parola engeli ve sızmış parola denetimi (HaveIBeenPwned: yalnızca SHA-1'in
 * ilk 5 karakteri gönderilir; servis yanıt vermezse parola reddedilmez). Kurallar yeni belirlenen parolalara
 * uygulanır; panelin ürettiği parolalar her zaman politikaya uyar.
 */
class PasswordPolicy
{
    public const DEFAULTS = ['admin_min' => 12, 'customer_min' => 12, 'mixed_case' => false, 'symbols' => false, 'block_weak' => true, 'pwned' => true];

    public static function get(): array
    {
        $s = (array) Setting::get('password_policy', []);

        return array_merge(self::DEFAULTS, array_intersect_key($s, self::DEFAULTS));
    }

    public static function min(string $for): int
    {
        $p = self::get();

        return max(12, (int) ($for === 'admin' ? $p['admin_min'] : $p['customer_min']));
    }

    /** Laravel doğrulama kuralları. $context: kullanıcı adı, alan adı, e-posta gibi parolada geçmemesi gerekenler */
    public static function rules(string $for, array $context = [], bool $required = true): array
    {
        $p = self::get();
        $rule = Password::min(self::min($for))->letters()->numbers();
        if ($p['mixed_case']) {
            $rule->mixedCase();
        }
        if ($p['symbols']) {
            $rule->symbols();
        }
        if ($p['pwned']) {
            $rule->uncompromised();
        }
        $out = [$required ? 'required' : 'nullable', 'string', 'max:128', 'not_regex:/[:\r\n]/', $rule];
        if ($p['block_weak']) {
            $out[] = new WeakPassword($context);
        }

        return $out;
    }

    /** Kullanıcıya gösterilecek kısa özet */
    public static function describe(string $for): string
    {
        $p = self::get();
        $parts = [__('en az :n karakter', ['n' => self::min($for)]), $p['mixed_case'] ? __('büyük ve küçük harf') : __('en az bir harf'), __('en az bir rakam')];
        if ($p['symbols']) {
            $parts[] = __('en az bir sembol');
        }

        return ucfirst(implode(', ', $parts)).'.';
    }

    /** Politikaya her zaman uyan rastgele parola (karışan karakterler yok, ':' yok) */
    public static function generate(int $len = 20): string
    {
        $lower = 'abcdefghjkmnpqrstuvwxyz';
        $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ';
        $digit = '23456789';
        $all = $lower.$upper.$digit;
        do {
            $out = '';
            for ($i = 0; $i < $len; $i++) {
                $out .= $all[random_int(0, strlen($all) - 1)];
                if ($i === 4 || $i === 9 || $i === 14) {
                    $out .= '-';
                }
            }
        } while (! preg_match('/[a-z]/', $out) || ! preg_match('/[A-Z]/', $out) || ! preg_match('/[0-9]/', $out));

        return $out;
    }
}
