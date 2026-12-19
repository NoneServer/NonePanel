<?php

namespace App\Livewire\Customer;

use Livewire\Attributes\Layout;
use Livewire\Component;

/** Müşterinin kendi menü sırası (karar #134) */
#[Layout('layouts::user')]
class MenuSettings extends Component
{
    public function render()
    {
        return view('livewire.customer.menu-settings')->title(__('Menü sırası'));
    }
}
