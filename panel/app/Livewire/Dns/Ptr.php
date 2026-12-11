<?php

namespace App\Livewire\Dns;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Ters DNS (PTR): sunucu IP'lerinin ters kayıtlarının denetimi ve (devredilmişse) yönetimi (karar #82). */
#[Layout('layouts::app')]
class Ptr extends Component
{
    public ?array $data = null;
    public ?string $error = null;
    public ?string $editIp = null;
    public string $editHost = '';

    public function check(NoneCore $core): void
    {
        try {
            $this->data = $core->call('dns.ptr.status', timeout: 90);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function edit(string $ip): void
    {
        $this->resetErrorBag();
        $row = collect($this->data['ips'] ?? [])->firstWhere('ip', $ip);
        $this->editIp = $ip;
        $this->editHost = ($row['local_ptr'] ?? '') ?: ($this->data['hostname'] ?? '');
    }

    public function save(NoneCore $core): void
    {
        if (! $this->editIp) {
            return;
        }
        try {
            $core->call('dns.ptr.set', ['ip' => $this->editIp, 'host' => trim($this->editHost)], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __(':ip için ters kayıt kaydedildi.', ['ip' => $this->editIp]));
            $this->editIp = null;
            $this->check($core);
        } catch (NoneCoreException $e) {
            $this->addError('editHost', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.dns.ptr')->title(__('Ters DNS (PTR)'));
    }
}
