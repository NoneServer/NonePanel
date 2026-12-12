<?php

namespace App\Livewire\Customer;

use App\Livewire\Apps\Index as RootApps;
use App\Services\NoneCore;
use Livewire\Attributes\Layout;

/** Müşteri paneli Python uygulamaları (karar #110): yalnızca kendi hesabı (CustomerCore zorlar), paket özelliği python */
#[Layout('layouts::user')]
class Apps extends RootApps
{
    public function mount(NoneCore $core): void
    {
        $this->account = (string) auth('customer')->user()->username;
        $this->accounts = [$this->account];
        $this->loadApps($core);
    }

    public function render()
    {
        return view('livewire.apps.index', ['customer' => true])->title(__('Python uygulamaları'));
    }
}
