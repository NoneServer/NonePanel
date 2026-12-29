<?php

namespace App\Models;

use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Account extends Model implements AuthenticatableContract
{
    use Authenticatable;

    /** webhook olayları (0.1.4): panelden, API'den ya da komutlardan yapılan değişikliklerin hepsi */
    protected static function booted(): void
    {
        static::created(fn (self $a) => \App\Services\Webhooks::dispatch('account.created', \App\Services\Webhooks::accountData($a)));
        static::updated(function (self $a) {
            if ($a->wasChanged('status')) {
                $ev = $a->status === 'suspended' ? 'account.suspended' : ($a->getOriginal('status') === 'suspended' ? 'account.unsuspended' : null);
                if ($ev) {
                    \App\Services\Webhooks::dispatch($ev, \App\Services\Webhooks::accountData($a));
                }
                // askıya alınan hesabın açık müşteri paneli oturumları kapanır (karar #158)
                if ($a->status === 'suspended') {
                    \App\Services\CustomerTokens::revokeAccount($a->id);
                }
            }
            if ($a->wasChanged('package_id')) {
                \App\Services\Webhooks::dispatch('account.package_changed', \App\Services\Webhooks::accountData($a->load('package')) + ['previous_package_id' => $a->getOriginal('package_id')]);
            }
        });
        static::deleted(fn (self $a) => \App\Services\Webhooks::dispatch('account.deleted', ['username' => $a->username, 'domain' => $a->domain]));
    }

    // müşteri paneli girişi (karar #89): parola panelde bcrypt olarak; SFTP parolasıyla aynı tutulur
    public function getAuthPasswordName()
    {
        return 'panel_password';
    }

    protected $hidden = ['panel_password', 'two_factor_secret', 'two_factor_recovery_codes', 'ai'];

    public function getRememberTokenName()
    {
        return ''; // "beni hatırla" yok
    }

    protected $fillable = ['username', 'domain', 'package_id', 'email', 'php', 'uid', 'status', 'suspend_reason', 'created_by',
        'billing_cycle', 'starts_at', 'expires_at', 'on_expire', 'grace_days', 'expired_suspended', 'features', 'delete_at', 'delete_by'];

    /** Süresi dolduğu için askıya alınmış ama ödeyip açılabilir (0.1.7): müşteri yalnızca Ödemeler sayfasına girebilir */
    public function canPayWhileSuspended(): bool
    {
        return $this->status === 'suspended' && $this->expired_suspended && ! $this->delete_at && \App\Services\Billing::enabled();
    }

    public const CYCLES = ['none' => 'Süresiz', 'monthly' => 'Aylık', 'yearly' => 'Yıllık', 'custom' => 'Özel tarih'];

    protected function casts(): array
    {
        return ['two_factor_confirmed_at' => 'datetime', 'starts_at' => 'date', 'expires_at' => 'date', 'expired_suspended' => 'boolean', 'grace_days' => 'integer', 'features' => 'array', 'delete_at' => 'datetime'];
    }

    /** Müşteri 2FA açık mı (karar #95). Müşteri sürecinde sır görünmez; onay zamanı yeterli (karar #158) */
    public function hasTwoFactor(): bool
    {
        if (\App\Support\Panel::isCustomerPool()) {
            return $this->two_factor_confirmed_at !== null;
        }

        return $this->two_factor_secret !== null && $this->two_factor_confirmed_at !== null;
    }

    /** Müşteri sürecinde hesap kaydı salt okunurdur (karar #158): değişiklikler aracı işlemleriyle */
    public function save(array $options = [])
    {
        if (\App\Support\Panel::isCustomerPool()) {
            throw new \LogicException('Account müşteri sürecinde kaydedilemez');
        }

        return parent::save($options);
    }

    /** TOTP kodunu ya da kurtarma kodunu doğrular; kullanılan kurtarma kodu silinir, aynı TOTP kodu iki kez geçmez */
    public function verifyTwoFactor(string $code): bool
    {
        if (! $this->two_factor_secret) {
            return false;
        }
        $digits = preg_replace('/\D/', '', $code);
        if (preg_match('/^[\d\s-]+$/', trim($code)) && strlen($digits) === 6) {
            $secret = decrypt($this->two_factor_secret);
            if (app(\Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider::class)->verify($secret, $digits)) {
                return \Illuminate\Support\Facades\Cache::add('u2fa-used:'.$this->id.':'.$digits, 1, 150);
            }

            return false;
        }
        $code = strtolower(trim($code));
        $codes = $this->recoveryCodes();
        foreach ($codes as $i => $c) {
            if ($code !== '' && hash_equals($c, $code)) {
                unset($codes[$i]);
                $this->forceFill(['two_factor_recovery_codes' => encrypt(json_encode(array_values($codes)))])->save();

                return true;
            }
        }

        return false;
    }

    public function recoveryCodes(): array
    {
        return $this->two_factor_recovery_codes ? (json_decode(decrypt($this->two_factor_recovery_codes), true) ?: []) : [];
    }

    public static function newRecoveryCodes(): array
    {
        return collect(range(1, 8))->map(fn () => strtolower(\Illuminate\Support\Str::random(5).'-'.\Illuminate\Support\Str::random(5)))->all();
    }

    public function twoFactorQrSvg(): string
    {
        $url = app(\Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider::class)
            ->qrCodeUrl('NonePanel '.gethostname(), $this->username.' ('.$this->domain.')', decrypt($this->two_factor_secret));
        $svg = (new \BaconQrCode\Writer(new \BaconQrCode\Renderer\ImageRenderer(
            new \BaconQrCode\Renderer\RendererStyle\RendererStyle(192, 0, null, null, \BaconQrCode\Renderer\RendererStyle\Fill::uniformColor(
                new \BaconQrCode\Renderer\Color\Rgb(255, 255, 255), new \BaconQrCode\Renderer\Color\Rgb(20, 18, 31))),
            new \BaconQrCode\Renderer\Image\SvgImageBackEnd)))->writeString($url);

        return trim(substr($svg, strpos($svg, "\n") + 1));
    }

    /** Bitişe kalan gün (negatif: geçti). Süresizse null */
    public function daysLeft(): ?int
    {
        return $this->expires_at ? (int) now()->startOfDay()->diffInDays($this->expires_at->copy()->startOfDay(), false) : null;
    }

    /** Dönem kadar uzatır: süresi geçmişse bugünden, geçmemişse mevcut bitişten itibaren */
    public function extend(string $by): void
    {
        $from = $this->expires_at && $this->expires_at->isFuture() ? $this->expires_at->copy() : now()->startOfDay();
        $this->expires_at = $by === 'year' ? $from->addYearNoOverflow() : $from->addMonthNoOverflow();
    }

    public function package(): BelongsTo
    {
        return $this->belongsTo(Package::class);
    }
}
