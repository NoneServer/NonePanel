<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;
use Laravel\Fortify\Fortify;

/** Kritik işlemler (SSH durdurma, hesap silme) için anlık 2FA kodu doğrulaması. */
trait VerifiesTwoFactor
{
    protected function verifyOtp(string $code, string $field = 'otp'): bool
    {
        $key = 'critical-2fa:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError($field, __('Çok fazla deneme. Bir dakika sonra tekrar dene.'));

            return false;
        }
        RateLimiter::hit($key, 60);

        $user = auth()->user();
        $secret = Fortify::currentEncrypter()->decrypt($user->two_factor_secret);
        if (! app(TwoFactorAuthenticationProvider::class)->verify($secret, preg_replace('/\D/', '', $code))) {
            $this->addError($field, __('Doğrulama kodu geçersiz.'));

            return false;
        }
        RateLimiter::clear($key);

        return true;
    }
}
