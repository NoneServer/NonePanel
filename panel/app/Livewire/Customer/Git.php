<?php

namespace App\Livewire\Customer;

use App\Livewire\Git\Index as RootGit;
use App\Services\NoneCore;
use Livewire\Attributes\Layout;

/** Müşteri paneli Git ile yayınlama (karar #111): yalnızca kendi hesabı (CustomerCore zorlar), paket özelliği git */
#[Layout('layouts::user')]
class Git extends RootGit
{
    public function mount(NoneCore $core): void
    {
        $this->account = (string) auth('customer')->user()->username;
        $this->accounts = [$this->account];
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.git.index', ['customer' => true])->title(__('Git ile yayınlama'));
    }
}
