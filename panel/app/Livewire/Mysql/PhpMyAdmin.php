<?php

namespace App\Livewire\Mysql;

use App\Models\Account;
use Livewire\Attributes\Layout;
use App\Livewire\Concerns\VerifiesTwoFactor;
use Livewire\Component;

#[Layout('layouts::app')]
class PhpMyAdmin extends Component
{
    use VerifiesTwoFactor;

    public string $q = '';

    /** Tüm veritabanları (yönetici) girişi: 2FA penceresi */
    public bool $rootModal = false;

    public string $otp = '';

    public bool $rootReady = false;

    /** tek kullanımlık onay anahtarı (önbellekte, 2 dakika) */
    public string $rootNonce = '';

    public function openRoot(): void
    {
        $this->reset('otp', 'rootReady', 'rootNonce');
        $this->resetErrorBag();
        $this->rootModal = true;
    }

    public function verifyRoot(): void
    {
        if (! $this->verifyOtp($this->otp)) {
            return;
        }
        // Onay oturuma değil önbelleğe yazılır: sayfadaki eşzamanlı Livewire istekleri
        // (bildirim sorgusu vb.) oturumu eski haliyle geri yazıp onayı silebiliyordu.
        $this->rootNonce = bin2hex(random_bytes(24));
        \Illuminate\Support\Facades\Cache::put('pma-root:'.auth()->id().':'.$this->rootNonce, true, 120);
        $this->otp = '';
        $this->rootReady = true;
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        try {
            $st = app(\App\Services\NoneCore::class)->call('mysql.pma.status');
        } catch (\App\Services\NoneCoreException) {
            $st = [];
        }

        return view('livewire.mysql.phpmyadmin', [
            'installed' => $st['installed'] ?? false,
            'active' => $st['active'] ?? [],
            'accounts' => Account::orderBy('domain')->get(['username', 'domain', 'status'])
                ->when($q !== '', fn ($c) => $c->filter(fn ($a) => str_contains($a->domain, $q) || str_contains($a->username, $q)))->values(),
        ])->title('phpMyAdmin');
    }
}
