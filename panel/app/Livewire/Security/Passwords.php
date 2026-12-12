<?php

namespace App\Livewire\Security;

use App\Models\Setting;
use App\Support\PasswordPolicy;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Parola politikası ayarları ve deneme alanı (karar #105) */
#[Layout('layouts::app')]
class Passwords extends Component
{
    public int $adminMin = 12;
    public int $customerMin = 12;
    public bool $mixedCase = false;
    public bool $symbols = false;
    public bool $blockWeak = true;
    public bool $pwned = true;

    public string $try = '';
    public string $tryFor = 'customer';
    public ?array $tryResult = null;

    public function mount(): void
    {
        $p = PasswordPolicy::get();
        $this->adminMin = (int) $p['admin_min'];
        $this->customerMin = (int) $p['customer_min'];
        $this->mixedCase = (bool) $p['mixed_case'];
        $this->symbols = (bool) $p['symbols'];
        $this->blockWeak = (bool) $p['block_weak'];
        $this->pwned = (bool) $p['pwned'];
    }

    public function save(): void
    {
        $this->validate(['adminMin' => 'required|integer|between:12,64', 'customerMin' => 'required|integer|between:12,64'], [],
            ['adminMin' => __('yönetici en az uzunluğu'), 'customerMin' => __('müşteri en az uzunluğu')]);
        Setting::put('password_policy', ['admin_min' => $this->adminMin, 'customer_min' => $this->customerMin, 'mixed_case' => $this->mixedCase,
            'symbols' => $this->symbols, 'block_weak' => $this->blockWeak, 'pwned' => $this->pwned]);
        $this->tryResult = null;
        $this->dispatch('toast', type: 'ok', message: __('Parola politikası kaydedildi. Yeni belirlenen parolalara uygulanır.'));
    }

    public function check(): void
    {
        if ($this->try === '') {
            $this->tryResult = null;

            return;
        }
        $v = Validator::make(['p' => $this->try], ['p' => PasswordPolicy::rules($this->tryFor === 'admin' ? 'admin' : 'customer', ['ornekhesap', 'ornek-site.com'])], [], ['p' => __('parola')]);
        $this->tryResult = ['ok' => ! $v->fails(), 'errors' => $v->errors()->get('p')];
    }

    public function render()
    {
        return view('livewire.security.passwords', ['adminDesc' => PasswordPolicy::describe('admin'), 'customerDesc' => PasswordPolicy::describe('customer')])
            ->title(__('Parola politikası'));
    }
}
