<?php

namespace App\Livewire\Customer;

use App\Livewire\Files\Manager;
use App\Services\Features;
use App\Services\NoneCore;
use Livewire\Attributes\Layout;

/** Müşterinin dosya yöneticisi (karar #93): root bileşeninin aynısı, hesap her zaman oturumdaki hesap. */
#[Layout('layouts::user')]
class Files extends Manager
{
    /** hesap adresle taşınmaz (Url özniteliği olmadan yeniden tanımlanır): her zaman oturumdaki hesap */
    public string $account = '';

    public function mount(NoneCore $core): void
    {
        $me = auth('customer')->user();
        if (! Features::effective($me, 'file_manager')) {
            $this->redirectRoute('u.dashboard', navigate: true);

            return;
        }
        $this->account = $me->username;
        parent::mount($core);
    }

    protected function accountExists(string $a): bool
    {
        return $a === auth('customer')->user()->username;
    }

    public function updatedAccount(NoneCore $core): void
    {
        $this->account = auth('customer')->user()->username;
    }

    public function load(NoneCore $core): void
    {
        $this->account = auth('customer')->user()->username;
        parent::load($core);
    }

    protected function accounts(): array
    {
        return [];
    }

    protected function downloadUrl(string $token): string
    {
        return route('u.files.download', ['token' => $token]);
    }

    protected function uploadUrl(): string
    {
        return route('u.files.upload');
    }
}
