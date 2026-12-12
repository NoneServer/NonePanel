<?php

namespace App\Livewire\Customer;

use App\Livewire\Domains\Apache as RootApache;
use Livewire\Attributes\Layout;

/** Müşteri paneli Apache modu (karar #109): yalnızca kendi siteleri (CustomerCore hesabı zorlar), paket özelliği apache_compat */
#[Layout('layouts::user')]
class Apache extends RootApache
{
    public function render()
    {
        return view('livewire.domains.apache', ['customer' => true])->title(__('Apache modu'));
    }
}
