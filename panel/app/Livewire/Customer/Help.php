<?php

namespace App\Livewire\Customer;

use App\Livewire\Help as RootHelp;
use Livewire\Attributes\Layout;

/** Müşteri paneli kılavuzu (karar #118) */
#[Layout('layouts::user')]
class Help extends RootHelp
{
    protected function panel(): string
    {
        return 'user';
    }
}
