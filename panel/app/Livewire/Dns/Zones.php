<?php

namespace App\Livewire\Dns;

use App\Models\Account;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** DNS bölgeleri listesi (karar #81). */
#[Layout('layouts::app')]
class Zones extends Component
{
    public array $zones = [];
    public array $status = [];
    public ?string $error = null;
    public string $q = '';

    /** add | delete */
    public ?string $modal = null;
    public string $mZone = '';
    public string $mIp = '';
    public string $confirm = '';
    public ?string $target = null;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->status = $core->call('dns.status', timeout: 30);
            $this->zones = ($this->status['running'] ?? false) ? $core->call('dns.zone.list', timeout: 30)['zones'] : [];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** hesaplardaki alan adlarından bölgesi olmayanlar */
    public function missing(): array
    {
        $have = collect($this->zones)->pluck('name')->flip();
        $out = [];
        foreach (Account::orderBy('domain')->get(['username', 'domain']) as $a) {
            if (! isset($have[$a->domain])) {
                $out[] = ['zone' => $a->domain, 'account' => $a->username];
            }
        }

        return $out;
    }

    public function open(string $modal, string $zone = ''): void
    {
        $this->resetErrorBag();
        $this->reset('mZone', 'mIp', 'confirm');
        $this->target = $zone ?: null;
        $this->mZone = $zone;
        $this->modal = $modal;
    }

    public function close(): void
    {
        $this->reset('modal', 'target', 'confirm');
    }

    public function create(NoneCore $core, string $zone = ''): void
    {
        $this->resetErrorBag();
        $z = mb_strtolower(trim($zone !== '' ? $zone : $this->mZone));
        try {
            $core->call('dns.zone.create', ['zone' => $z, 'ip' => trim($this->mIp)], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __(':z için DNS bölgesi oluşturuldu.', ['z' => $z]));
            $this->close();
        } catch (NoneCoreException $e) {
            if ($zone !== '') {
                $this->dispatch('toast', type: 'error', message: $e->getMessage());
            } else {
                $this->addError('mZone', $e->getMessage());
            }
        }
        $this->load($core);
    }

    public function delete(NoneCore $core): void
    {
        if (! $this->target) {
            return;
        }
        if (trim($this->confirm) !== $this->target) {
            $this->addError('confirm', __('Onaylamak için alan adını aynen yaz.'));

            return;
        }
        try {
            $core->call('dns.zone.delete', ['zone' => $this->target], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __(':z bölgesi silindi; kayıtları yedeklendi.', ['z' => $this->target]));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError('confirm', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $rows = collect($this->zones)->when($q !== '', fn ($c) => $c->filter(fn ($z) => str_contains($z['name'], $q) || str_contains($z['account'] ?? '', $q)))->values();

        return view('livewire.dns.zones', [
            'rows' => $rows,
            'missing' => ($this->status['running'] ?? false) ? $this->missing() : [],
            'accounts' => Account::get(['username', 'domain'])->keyBy('username'),
        ])->title(__('DNS bölgeleri'));
    }
}
