<?php

namespace App\Livewire;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Profil')]
class Profile extends Component
{
    public string $name = '';
    public string $email = '';

    public string $locale = '';        // '' = panelin varsayılanı
    public string $panelLocale = 'tr';

    public string $currentPassword = '';
    public string $newPassword = '';
    public string $newPassword_confirmation = '';

    /** Parola onayı isteyen işlem: recovery | reset2fa | logoutOthers */
    public ?string $confirming = null;
    public string $confirmPassword = '';
    public array $codes = [];

    public function mount(): void
    {
        $this->locale = (string) auth()->user()->locale;
        $this->panelLocale = \App\Support\Locale::default();
        $u = auth()->user();
        $this->name = $u->name;
        $this->email = $u->email;
    }

    public function saveLanguage(): void
    {
        $ok = array_keys(\App\Support\Locale::SUPPORTED);
        $this->validate(['locale' => ['nullable', 'in:'.implode(',', $ok)], 'panelLocale' => ['required', 'in:'.implode(',', $ok)]]);
        auth()->user()->forceFill(['locale' => $this->locale ?: null])->save();
        \App\Models\Setting::put('panel.locale', $this->panelLocale);
        // yeni dil sayfanın tamamında geçerli olsun
        $this->redirectRoute('profile', navigate: false);
        session()->flash('np-toast', __('Dil ayarları kaydedildi.'));
    }

    public function saveProfile(): void
    {
        $u = auth()->user();
        $data = $this->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:190', Rule::unique('users', 'email')->ignore($u->id)],
        ], [], ['name' => __('ad'), 'email' => __('e-posta')]);
        $u->forceFill($data)->save();
        $this->dispatch('toast', type: 'ok', message: __('Bilgilerin kaydedildi.'));
    }

    public function savePassword(): void
    {
        $this->validate([
            'currentPassword' => ['required', 'current_password'],
            'newPassword' => array_merge(\App\Support\PasswordPolicy::rules('admin', [auth()->user()->email, auth()->user()->name]), ['confirmed', 'different:currentPassword']),
        ], [
            'currentPassword.current_password' => __('Mevcut parola yanlış.'),
            'newPassword.different' => __('Yeni parola eskisiyle aynı olamaz.'),
            'newPassword.confirmed' => __('Yeni parolalar eşleşmiyor.'),
        ], ['currentPassword' => 'mevcut parola', 'newPassword' => 'yeni parola']);

        $u = auth()->user();
        $u->forceFill(['password' => Hash::make($this->newPassword)])->save();
        // diğer cihazlardaki oturumlar parola değişince kapanır
        Auth::logoutOtherDevices($this->newPassword);
        DB::table('sessions')->where('user_id', $u->id)->where('id', '!=', session()->getId())->delete();
        $this->reset('currentPassword', 'newPassword', 'newPassword_confirmation');
        $this->dispatch('toast', type: 'ok', message: __('Parolan değişti. Diğer cihazlardaki oturumlar kapatıldı.'));
    }

    public function ask(string $what): void
    {
        if (! in_array($what, ['recovery', 'reset2fa', 'logoutOthers'], true)) {
            return;
        }
        $this->resetErrorBag();
        $this->reset('confirmPassword', 'codes');
        $this->confirming = $what;
    }

    public function cancel(): void
    {
        $this->reset('confirming', 'confirmPassword', 'codes');
    }

    public function confirm(): void
    {
        $key = 'profile-confirm:'.auth()->id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('confirmPassword', __('Çok fazla deneme. Bir dakika sonra tekrar dene.'));

            return;
        }
        RateLimiter::hit($key, 60);
        if (! Hash::check($this->confirmPassword, auth()->user()->password)) {
            $this->addError('confirmPassword', __('Parola yanlış.'));

            return;
        }
        RateLimiter::clear($key);
        $u = auth()->user();

        switch ($this->confirming) {
            case 'recovery':
                app(GenerateNewRecoveryCodes::class)($u);
                $this->codes = $u->fresh()->recoveryCodes();
                $this->confirmPassword = '';

                return; // kodlar pencerede bir kez gösterilir

            case 'reset2fa':
                app(DisableTwoFactorAuthentication::class)($u);
                $this->redirectRoute('security.two-factor');

                return;

            case 'logoutOthers':
                Auth::logoutOtherDevices($this->confirmPassword);
                $n = DB::table('sessions')->where('user_id', $u->id)->where('id', '!=', session()->getId())->delete();
                $this->dispatch('toast', type: 'ok', message: $n ? __(':n oturum kapatıldı.', ['n' => $n]) : __('Başka açık oturum yoktu.'));
                break;
        }
        $this->cancel();
    }

    /** Tarayıcı ve işletim sistemini kısaca adlandırır */
    public static function agent(?string $ua): string
    {
        $ua = (string) $ua;
        $b = match (true) {
            str_contains($ua, 'Edg/') => 'Edge', str_contains($ua, 'OPR/') => 'Opera', str_contains($ua, 'Firefox/') => 'Firefox',
            str_contains($ua, 'Chrome/') => 'Chrome', str_contains($ua, 'Safari/') => 'Safari', default => __('Tarayıcı'),
        };
        $o = match (true) {
            str_contains($ua, 'Windows') => 'Windows', str_contains($ua, 'Android') => 'Android', str_contains($ua, 'iPhone') || str_contains($ua, 'iPad') => 'iOS',
            str_contains($ua, 'Mac OS') => 'macOS', str_contains($ua, 'Linux') => 'Linux', default => '',
        };

        return trim("{$b} · {$o}", ' ·');
    }

    public function render()
    {
        $u = auth()->user();

        return view('livewire.profile', [
            'user' => $u,
            'sessions' => DB::table('sessions')->where('user_id', $u->id)->orderByDesc('last_activity')->get(['id', 'ip_address', 'user_agent', 'last_activity']),
            'currentId' => session()->getId(),
            'recoveryLeft' => count($u->recoveryCodes()),
        ]);
    }
}
