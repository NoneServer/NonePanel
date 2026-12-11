<?php

namespace App\Livewire\Customer;

use App\Livewire\Terminal\Console;
use App\Services\Features;
use App\Services\NoneCore;
use Livewire\Attributes\Layout;

/** Müşterinin web terminali (karar #94): yalnızca kendi hesabının kafesli kabuğu; paket özelliği "terminal". */
#[Layout('layouts::user')]
class Terminal extends Console
{
    /** hesap adresle taşınmaz: her zaman oturumdaki hesap */
    public string $account = '';

    public function mount(): void
    {
        $me = auth('customer')->user();
        if (! Features::effective($me, 'terminal')) {
            $this->redirectRoute('u.dashboard', navigate: true);

            return;
        }
        $this->account = $me->username;
    }

    protected function panel(): string
    {
        return 'user';
    }

    protected function accounts(): array
    {
        return [];
    }

    public function connect(NoneCore $core, int $cols = 120, int $rows = 32): void
    {
        $this->error = null;
        $this->account = auth('customer')->user()->username;
        $this->open($core, ['cols' => $cols, 'rows' => $rows]);
    }

    public function openRoot(): void {}

    public function connectRoot(NoneCore $core, int $cols = 120, int $rows = 32): void {}
}
