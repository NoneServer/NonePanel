<?php

namespace App\Livewire;

use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('components.layouts.guest')]
#[Title('İki adımlı doğrulama kurulumu')]
class TwoFactorSetup extends Component
{
    public string $code = '';

    public bool $showRecovery = false;

    /** Kurulum tamamlanmışsa bu sayfa yalnızca boş bir kurulum formu gösterirdi (QR yok): profile yönlendir */
    public function mount()
    {
        if (auth()->user()->two_factor_confirmed_at) {
            return $this->redirectRoute('profile', navigate: false);
        }
    }

    public function enable(EnableTwoFactorAuthentication $enable): void
    {
        $enable(auth()->user());
    }

    public function confirm(ConfirmTwoFactorAuthentication $confirm): void
    {
        // Uygulamalar kodu "123 456" diye gösterir: boşluk ve tireleri at
        $this->code = preg_replace('/\D/', '', $this->code);
        $this->validate(['code' => ['required', 'digits:6']], ['code.digits' => __('Kod 6 haneli olmalı.'), 'code.required' => __('Kodu gir.')]);

        try {
            $confirm(auth()->user(), $this->code);
        } catch (ValidationException) {
            $this->addError('code', __('Kod doğrulanamadı. Telefonunun saatinin doğru olduğundan emin ol.'));

            return;
        }

        $this->showRecovery = true;
    }

    public function render()
    {
        $user = auth()->user()->fresh();

        return view('livewire.two-factor-setup', [
            'enabled' => ! is_null($user->two_factor_secret),
            'confirmed' => ! is_null($user->two_factor_confirmed_at),
            'qr' => $user->two_factor_secret && ! $user->two_factor_confirmed_at ? $user->twoFactorQrCodeSvg() : null,
            'secret' => $user->two_factor_secret && ! $user->two_factor_confirmed_at ? decrypt($user->two_factor_secret) : null,
            'codes' => $this->showRecovery ? $user->recoveryCodes() : [],
        ]);
    }
}
