<?php

namespace App\Livewire\Customer;

use App\Livewire\Mail\Index;
use App\Services\Features;
use App\Services\NoneCore;
use Livewire\Attributes\Layout;

/** Müşterinin e-postası (karar #124): yalnızca kendi alan adları; paket özelliği "mail". */
#[Layout('layouts::user')]
class Mail extends Index
{
    public string $account = '';

    public function mount(NoneCore $core): void
    {
        $me = auth('customer')->user();
        if (! Features::effective($me, 'mail')) {
            $this->redirectRoute('u.dashboard', navigate: true);

            return;
        }
        $this->account = $me->username;
        $this->load($core);
    }

    protected function isUser(): bool
    {
        return true;
    }

    protected function acc(): ?\App\Models\Account
    {
        return null; // sınırları müşteri itemez: root/paket değişince ve root sayfası açılınca aktarılır
    }

    public function load(NoneCore $core): void
    {
        $this->account = auth('customer')->user()->username;
        parent::load($core);
    }

    public function updatedAccount(NoneCore $core): void
    {
        $this->account = auth('customer')->user()->username;
    }
}
