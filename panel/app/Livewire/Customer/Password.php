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

    public function save(CustomerCore $core): void
    {
        $me = auth('customer')->user();
        $impersonating = session()->has('np_impersonator');
        $this->validate([
            'current' => $impersonating ? ['nullable'] : ['required', 'string'],
            'password' => ['required', 'string', 'min:12', 'max:128', 'confirmed', 'not_regex:/[:\r\n]/', 'regex:/[A-Za-z]/', 'regex:/[0-9]/'],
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

    public function render()
    {
        return view('livewire.customer.password')->title(__('Parola'));
    }
}
