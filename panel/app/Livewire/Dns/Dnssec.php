<?php

namespace App\Livewire\Dns;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** DNSSEC: bölge başına imzalama ve kayıt firmasına girilecek DS kaydı (karar #82). */
#[Layout('layouts::app')]
class Dnssec extends Component
{
    public array $zones = [];
    public ?string $error = null;
    public string $q = '';

    /** enable | disable | ds */
    public ?string $modal = null;
    public ?string $target = null;
    public ?array $info = null;
    public bool $ack = false;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->zones = collect($core->call('dns.zone.list', timeout: 30)['zones'])
                ->reject(fn ($z) => str_ends_with($z['name'], '.arpa'))->values()->all();
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function open(NoneCore $core, string $modal, string $zone): void
    {
        $this->resetErrorBag();
        $this->reset('info', 'ack');
        $this->target = $zone;
        if ($modal === 'ds') {
            try {
                $this->info = $core->call('dns.dnssec.get', ['zone' => $zone], timeout: 30);
            } catch (NoneCoreException $e) {
                $this->dispatch('toast', type: 'error', message: $e->getMessage());

                return;
            }
        }
        $this->modal = $modal;
    }

    public function close(): void
    {
        $this->reset('modal', 'target', 'info', 'ack');
    }

    public function apply(NoneCore $core): void
    {
        if (! $this->target || ! in_array($this->modal, ['enable', 'disable'], true)) {
            return;
        }
        if ($this->modal === 'disable' && ! $this->ack) {
            $this->addError('ack', __('Devam etmek için DS kaydını kaldırdığını onayla.'));

            return;
        }
        try {
            $r = $core->call('dns.dnssec.set', ['zone' => $this->target, 'enabled' => $this->modal === 'enable'], timeout: 60);
            if ($this->modal === 'enable') {
                $this->info = $r;
                $this->modal = 'ds';
                $this->dispatch('toast', type: 'ok', message: __(':z imzalanıyor. DS kaydını alan adı firmasına gir.', ['z' => $this->target]));
            } else {
                $this->dispatch('toast', type: 'ok', message: __(':z için DNSSEC kapatıldı.', ['z' => $this->target]));
                $this->close();
            }
        } catch (NoneCoreException $e) {
            $this->addError('ack', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));

        return view('livewire.dns.dnssec', [
            'rows' => collect($this->zones)->when($q !== '', fn ($c) => $c->filter(fn ($z) => str_contains($z['name'], $q)))->values(),
        ])->title('DNSSEC');
    }
}
