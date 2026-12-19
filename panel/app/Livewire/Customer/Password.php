<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Facades\Hash;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Müşteri parolası: panel girişi ve SFTP birlikte değişir (karar #89). */
#[Layout('layouts::user')]
class Password extends Component
{
    public string $current = '';
    public string $password = '';
    public string $password_confirmation = '';

    // iki aşamalı doğrulama (karar #95)
    public string $code = '';
    public array $codes = [];      // kurtarma kodları: yalnızca bir kez gösterilir
    public bool $askOff = false;   // kapatma onayı
    public bool $askSessions = false; // diğer oturumları kapatma onayı (#104)

    /** Diğer oturumları kapat (#104): yöneticinin "müşteri paneline gir" oturumları hariç */
    public function closeOthers(): void
    {
        $this->askSessions = false;
        $me = auth('customer')->user();
        $n = 0;
        foreach (\Illuminate\Support\Facades\DB::table('customer_sessions')->where('user_id', $me->id)->where('id', '!=', session()->getId())->get(['id', 'payload']) as $s) {
            if (! \App\Support\UserAgent::impersonated($s->payload)) {
                $n += \Illuminate\Support\Facades\DB::table('customer_sessions')->where('id', $s->id)->delete();
            }
        }
        $this->dispatch('toast', type: 'ok', message: trans_choice(':n oturum kapatıldı.|:n oturum kapatıldı.', $n, ['n' => $n]));
    }

    // SFTP anahtarları (karar #130)
    public array $keys = [];
    public string $newKey = '';
    public string $keyName = '';
    public ?string $askKey = null;

    public function loadKeys(CustomerCore $core): void
    {
        try {
            $this->keys = $core->call('sftp.keys.list', timeout: 20)['keys'] ?? [];
        } catch (NoneCoreException) {
            $this->keys = [];
        }
    }

    public function addKey(CustomerCore $core): void
    {
        $this->resetErrorBag('newKey');
        if (trim($this->newKey) === '') {
            $this->addError('newKey', __('Açık anahtarı yapıştır.'));

            return;
        }
        try {
            $core->call('sftp.keys.add', ['key' => trim($this->newKey), 'name' => trim($this->keyName)], timeout: 30);
            $this->reset('newKey', 'keyName');
            $this->dispatch('toast', type: 'ok', message: __('Anahtar eklendi; SFTP\'ye artık bu anahtarla da girebilirsin.'));
        } catch (NoneCoreException $e) {
            $this->addError('newKey', $e->getMessage());
        }
        $this->loadKeys($core);
    }

    public function removeKey(CustomerCore $core): void
    {
        if ($this->askKey === null) {
            return;
        }
        try {
            $core->call('sftp.keys.remove', ['fingerprint' => $this->askKey], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Anahtar kaldırıldı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->askKey = null;
        $this->loadKeys($core);
    }

    public function save(CustomerCore $core): void
    {
        $me = auth('customer')->user();
        $impersonating = session()->has('np_impersonator');
        $this->validate([
            'current' => $impersonating ? ['nullable'] : ['required', 'string'],
            'password' => array_merge(\App\Support\PasswordPolicy::rules('customer', [$me->username, $me->domain, (string) $me->email]), ['confirmed']), // #105
        ], [
            'password.not_regex' => __('Parola iki nokta (:) ve satır sonu içeremez.'),
            'password.regex' => __('Parola en az bir harf ve bir rakam içermeli.'),
        ], ['current' => __('mevcut parola'), 'password' => __('yeni parola')]);
        if (! $impersonating && (! $me->panel_password || ! Hash::check($this->current, $me->panel_password))) {
            $this->addError('current', __('Mevcut parola hatalı.'));

            return;
        }
        try {
            $core->call('account.password', ['password' => $this->password], timeout: 60);
        } catch (NoneCoreException $e) {
            $this->addError('password', $e->getMessage());

            return;
        }
        $me->forceFill(['panel_password' => Hash::make($this->password)])->save();
        $this->reset('current', 'password', 'password_confirmation');
        $this->dispatch('toast', type: 'ok', message: __('Parola değişti. SFTP için de yeni parolayı kullan.'));
    }

    private function guardImpersonation(): bool
    {
        if (session()->has('np_impersonator')) {
            $this->dispatch('toast', type: 'error', message: __('Yönetici olarak girildiğinde iki aşamalı doğrulama değiştirilemez; müşteri kendisi yapmalı.'));

            return false;
        }

        return true;
    }

    public function start2fa(): void
    {
        $me = auth('customer')->user();
        if (! $this->guardImpersonation() || $me->hasTwoFactor()) {
            return;
        }
        $secret = app(\Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider::class)->generateSecretKey();
        $me->forceFill(['two_factor_secret' => encrypt($secret), 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        $this->reset('code', 'codes');
    }

    public function cancel2fa(): void
    {
        $me = auth('customer')->user();
        if (! $me->hasTwoFactor()) {
            $me->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null])->save();
        }
        $this->reset('code');
    }

    public function confirm2fa(): void
    {
        $me = auth('customer')->user();
        if (! $this->guardImpersonation() || ! $me->two_factor_secret || $me->hasTwoFactor()) {
            return;
        }
        $key = 'u-2fa-setup:'.$me->id;
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 6)) {
            $this->addError('code', __('Çok fazla deneme. Bir dakika sonra yeniden dene.'));

            return;
        }
        \Illuminate\Support\Facades\RateLimiter::hit($key, 60);
        $digits = preg_replace('/\D/', '', $this->code);
        if (strlen($digits) !== 6 || ! $me->verifyTwoFactor($digits)) {
            $this->addError('code', __('Kod doğrulanamadı. Telefonunun saatinin doğru olduğundan emin ol.'));

            return;
        }
        $this->codes = \App\Models\Account::newRecoveryCodes();
        $me->forceFill(['two_factor_recovery_codes' => encrypt(json_encode($this->codes)), 'two_factor_confirmed_at' => now()])->save();
        $this->code = '';
        $this->dispatch('toast', type: 'ok', message: __('İki aşamalı doğrulama açıldı.'));
    }

    public function disable2fa(): void
    {
        $me = auth('customer')->user();
        if (! $this->guardImpersonation() || ! $me->hasTwoFactor()) {
            return;
        }
        if (! $me->verifyTwoFactor($this->code)) {
            $this->addError('code', __('Kod geçersiz.'));

            return;
        }
        $me->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
        $this->reset('code', 'codes', 'askOff');
        $this->dispatch('toast', type: 'ok', message: __('İki aşamalı doğrulama kapatıldı.'));
    }

    public function regenCodes(): void
    {
        $me = auth('customer')->user();
        if (! $this->guardImpersonation() || ! $me->hasTwoFactor()) {
            return;
        }
        if (! $me->verifyTwoFactor($this->code)) {
            $this->addError('code', __('Kod geçersiz.'));

            return;
        }
        $this->codes = \App\Models\Account::newRecoveryCodes();
        $me->forceFill(['two_factor_recovery_codes' => encrypt(json_encode($this->codes))])->save();
        $this->code = '';
    }

    public function render()
    {
        $me = auth('customer')->user()->fresh();

        return view('livewire.customer.password', [
            'tfaOn' => $me->hasTwoFactor(),
            'tfaSetup' => $me->two_factor_secret && ! $me->two_factor_confirmed_at,
            'qr' => $me->two_factor_secret && ! $me->two_factor_confirmed_at ? $me->twoFactorQrSvg() : null,
            'secret' => $me->two_factor_secret && ! $me->two_factor_confirmed_at ? decrypt($me->two_factor_secret) : null,
            'left' => $me->hasTwoFactor() ? count($me->recoveryCodes()) : 0,
            'impersonating' => session()->has('np_impersonator'),
            'sessions' => \Illuminate\Support\Facades\DB::table('customer_sessions')->where('user_id', $me->id)
                ->where('last_activity', '>=', now()->subMinutes((int) config('session.lifetime', 120))->getTimestamp())->orderByDesc('last_activity')->limit(20)->get()
                ->map(fn ($s) => ['current' => $s->id === session()->getId(), 'ip' => $s->ip_address, 'device' => \App\Support\UserAgent::describe($s->user_agent),
                    'last' => $s->last_activity, 'admin' => \App\Support\UserAgent::impersonated($s->payload)])->all(),
            'logins' => \Illuminate\Support\Facades\DB::table('login_events')->where(['panel' => 'user', 'user_id' => $me->id])->orderByDesc('id')->limit(10)->get()
                ->map(fn ($e) => ['at' => $e->created_at, 'ip' => $e->ip, 'device' => \App\Support\UserAgent::describe($e->user_agent), 'result' => $e->result, 'new' => (bool) $e->new_device])->all(),
        ])->title(__('Parola ve güvenlik'));
    }
}
