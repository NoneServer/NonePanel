<?php

namespace App\Livewire\Security;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Güvenlik duvarı: açık portlar ve kaynağa özel port kuralları (karar #76). */
#[Layout('layouts::app')]
class Firewall extends Component
{
    public array $st = [];
    public ?string $error = null;

    /** add | remove */
    public ?string $modal = null;
    public string $port = '';
    public string $proto = 'tcp';
    public string $source = '';
    public string $note = '';
    public ?array $target = null;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->st = $core->call('fw.status', timeout: 60);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function open(string $modal, int $i = -1): void
    {
        $this->resetErrorBag();
        $this->reset('port', 'source', 'note', 'target');
        $this->proto = 'tcp';
        if ($modal === 'remove') {
            $row = $this->st['ports'][$i] ?? null;
            if (! $row || $row['protected']) {
                return;
            }
            $this->target = $row;
        }
        $this->modal = $modal;
    }

    public function close(): void
    {
        $this->reset('modal', 'target');
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        if ($this->modal === 'remove' && $this->target) {
            try {
                $core->call('fw.port.remove', ['port' => $this->target['port'], 'proto' => $this->target['proto'], 'source' => $this->target['source']], timeout: 60);
                $this->dispatch('toast', type: 'ok', message: __(':p portu kapatıldı.', ['p' => $this->target['port'].'/'.$this->target['proto']]));
                $this->close();
            } catch (NoneCoreException $e) {
                $this->addError('port', $e->getMessage());
            }
            $this->load($core);

            return;
        }
        $this->validate([
            'port' => ['required', 'regex:/^\d{1,5}(-\d{1,5})?$/'],
            'proto' => ['required', 'in:tcp,udp'],
            'source' => ['nullable', 'max:43'],
            'note' => ['nullable', 'max:80'],
        ], [], ['port' => __('port'), 'source' => __('kaynak'), 'note' => __('not')]);
        try {
            $core->call('fw.port.add', ['port' => $this->port, 'proto' => $this->proto, 'source' => trim($this->source), 'note' => trim($this->note)], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __(':p portu açıldı.', ['p' => $this->port.'/'.$this->proto]));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError('port', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.security.firewall')->title(__('Güvenlik duvarı'));
    }
}
