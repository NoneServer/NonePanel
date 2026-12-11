<?php

namespace App\Livewire\Terminal;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Models\Account;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Web terminali (karar #94). Root bir hesabın kafesli kabuğunu (hesap kullanıcısı olarak) ya da iki aşamalı
 * doğrulama kodunu yeniden girerek sunucu (root) kabuğunu açar. Müşteri paneli alt sınıfı (Customer\Terminal)
 * yalnızca kendi hesabının kabuğunu açar. Bağlantı tek kullanımlık anahtarla doğrudan NoneCore'a gider.
 */
#[Layout('layouts::app')]
class Console extends Component
{
    use VerifiesTwoFactor;

    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    public bool $connected = false;
    public ?string $error = null;

    // root kabuğu: 2FA
    public bool $rootModal = false;
    public string $otp = '';

    protected function panel(): string
    {
        return 'root';
    }

    protected function accounts(): array
    {
        return Account::orderBy('username')->get(['username', 'domain', 'status'])->all();
    }

    public function connect(NoneCore $core, int $cols = 120, int $rows = 32): void
    {
        $this->error = null;
        if ($this->account === '' || ! Account::where('username', $this->account)->exists()) {
            $this->error = __('Önce bir hesap seç.');

            return;
        }
        $this->open($core, ['username' => $this->account, 'cols' => $cols, 'rows' => $rows]);
    }

    protected function open(NoneCore $core, array $params): void
    {
        try {
            $r = $core->call('term.open', $params + ['panel' => $this->panel()], timeout: 30);
            $this->connected = true;
            $this->dispatch('np-term-open', token: $r['token']);
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function openRoot(): void
    {
        $this->reset('otp');
        $this->resetErrorBag();
        $this->rootModal = true;
    }

    public function connectRoot(NoneCore $core, int $cols = 120, int $rows = 32): void
    {
        if (! $this->verifyOtp($this->otp)) {
            return;
        }
        $this->otp = '';
        $this->rootModal = false;
        $this->account = '';
        $this->open($core, ['root' => true, 'cols' => $cols, 'rows' => $rows]);
    }

    public function closed(): void
    {
        $this->connected = false;
    }

    public function render()
    {
        return view('livewire.terminal.console', ['accounts' => $this->accounts(), 'isUser' => \App\Support\Panel::isUser()])->title(__('Terminal'));
    }
}
