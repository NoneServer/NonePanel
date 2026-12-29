<?php

namespace App\Livewire\Customer;

use App\Services\Broker;
use App\Services\BrokerException;
use App\Services\CustomerCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Müşteri parolası: panel girişi ve SFTP birlikte değişir (karar #89). */
#[Layout('layouts::user')]
class Password extends Component
{
    public string $current = '';
    public string $password = '';
    public string $password_confirmation = '';

    // iki aşamalı doğrulama (karar #95)
    public string $code = '';
    public array $codes = [];      // kurtarma kodları: yalnızca bir kez gösterilir
    public bool $askOff = false;   // kapatma onayı
    public bool $askSessions = false; // diğer oturumları kapatma onayı (#104)

    /** Diğer oturumları kapat (#104): yöneticinin "müşteri paneline gir" oturumları hariç (aracıda, karar #158) */
    public function closeOthers(): void
    {
        $this->askSessions = false;
        $n = (int) (Broker::call('sessions.close_others', [], 15)['closed'] ?? 0);
        $this->dispatch('toast', type: 'ok', message: trans_choice(':n oturum kapatıldı.|:n oturum kapatıldı.', $n, ['n' => $n]));
    }

    // SFTP anahtarları (karar #130)
    public array $keys = [];
    public string $newKey = '';
    public string $keyName = '';
    public ?string $askKey = null;

    public function loadKeys(CustomerCore $core): void
    {
        try {
            $this->keys = $core->call('sftp.keys.list', timeout: 20)['keys'] ?? [];
        } catch (NoneCoreException) {
            $this->keys = [];
        }
    }

    public function addKey(CustomerCore $core): void
    {
        $this->resetErrorBag('newKey');
        if (trim($this->newKey) === '') {
            $this->addError('newKey', __('Açık anahtarı yapıştır.'));

            return;
        }
        try {
            $core->call('sftp.keys.add', ['key' => trim($this->newKey), 'name' => trim($this->keyName)], timeout: 30);
            $this->reset('newKey', 'keyName');
            $this->dispatch('toast', type: 'ok', message: __('Anahtar eklendi; SFTP\'ye artık bu anahtarla da girebilirsin.'));
        } catch (NoneCoreException $e) {
            $this->addError('newKey', $e->getMessage());
        }
        $this->loadKeys($core);
    }

    public function removeKey(CustomerCore $core): void
    {
        if ($this->askKey === null) {
            return;
        }
        try {
            $core->call('sftp.keys.remove', ['fingerprint' => $this->askKey], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Anahtar kaldırıldı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->askKey = null;
        $this->loadKeys($core);
    }

    /**
     * Parola, 2FA ve oturumlar aracıda (karar #158): müşteri süreci parola özetini ve 2FA sırrını hiç görmez;
     * mevcut parola ve kodlar yönetici tarafında doğrulanır.
     */
    private function broker(string $action, array $data = []): ?array
    {
        try {
            return Broker::call($action, $data, 60);
        } catch (BrokerException $e) {
            if (! $e->toComponent($this)) {
                $this->dispatch('toast', type: 'error', message: $e->getMessage());
            }
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }

        return null;
    }

    public function save(): void
    {
        $this->resetErrorBag();
        if ($this->broker('security.password', ['current' => $this->current, 'password' => $this->password, 'password_confirmation' => $this->password_confirmation]) === null) {
            return;
        }
        $this->reset('current', 'password', 'password_confirmation');
        $this->dispatch('toast', type: 'ok', message: __('Parola değişti. SFTP için de yeni parolayı kullan.'));
    }

    public function start2fa(): void
    {
        $this->broker('tfa.start');
        $this->reset('code', 'codes');
    }

    public function cancel2fa(): void
    {
        $this->broker('tfa.cancel');
        $this->reset('code');
    }

    public function confirm2fa(): void
    {
        $this->resetErrorBag();
        $r = $this->broker('tfa.confirm', ['code' => $this->code]);
        if ($r !== null && ! empty($r['codes'])) {
            $this->codes = $r['codes'];
            $this->code = '';
            $this->dispatch('toast', type: 'ok', message: __('İki aşamalı doğrulama açıldı.'));
        }
    }

    public function disable2fa(): void
    {
        $this->resetErrorBag();
        if ($this->broker('tfa.disable', ['code' => $this->code]) !== null) {
            $this->reset('code', 'codes', 'askOff');
            $this->dispatch('toast', type: 'ok', message: __('İki aşamalı doğrulama kapatıldı.'));
        }
    }

    public function regenCodes(): void
    {
        $this->resetErrorBag();
        $r = $this->broker('tfa.regen', ['code' => $this->code]);
        if ($r !== null && ! empty($r['codes'])) {
            $this->codes = $r['codes'];
            $this->code = '';
        }
    }

    public function render()
    {
        $st = Broker::call('security.state', [], 15);

        return view('livewire.customer.password', $st)->title(__('Parola ve güvenlik'));
    }
}
