<?php

namespace App\Livewire\Customer;

use App\Livewire\Ftp\Accounts;
use App\Services\Features;
use App\Services\NoneCore;
use Livewire\Attributes\Layout;

/** Müşterinin FTP hesapları (karar #99): yalnızca kendi hesabı; paket özelliği "ftp". */
#[Layout('layouts::user')]
class Ftp extends Accounts
{
    /** hesap adresle taşınmaz: her zaman oturumdaki hesap */
    public string $account = '';

    public function mount(NoneCore $core): void
    {
        $me = auth('customer')->user();
        if (! Features::effective($me, 'ftp')) {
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

    public function load(NoneCore $core): void
    {
        $this->account = auth('customer')->user()->username;
        parent::load($core);
    }

    public function updatedAccount(NoneCore $core): void
    {
        $this->account = auth('customer')->user()->username;
    }

    protected function limit(): int
    {
        return (int) Features::effective(auth('customer')->user(), 'ftp_accounts');
    }
}
