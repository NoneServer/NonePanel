<?php

namespace App\Livewire\Customer;

use App\Livewire\Domains\Access as RootAccess;
use Livewire\Attributes\Layout;

/** Müşteri paneli erişim koruması (karar #106): yalnızca kendi siteleri (CustomerCore hesabı zorlar) */
#[Layout('layouts::user')]
class Access extends RootAccess
{
    public function render()
    {
        return view('livewire.domains.access', ['customer' => true])->title(__('Erişim koruması'));
    }
}
