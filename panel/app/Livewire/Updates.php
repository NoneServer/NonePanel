<?php

namespace App\Livewire;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Güncellemeler')]
class Updates extends Component
{
    public array $info = [];
    public array $history = [];
    public string $filter = 'all'; // all | security
    public ?string $error = null;
    public ?bool $ask = null; // null: kapalı, true: yalnızca güvenlik, false: tümü
    public bool $wasRunning = false;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        $this->wasRunning = $this->info['running'] ?? false;
    }

    public function load(NoneCore $core, bool $refresh = false): void
    {
        try {
            $this->info = $core->call('system.updates.check', $refresh ? ['refresh' => true] : [], timeout: 180);
            Cache::put('np.updates.total', $this->info['total'] ?? 0, now()->addHour());
            $this->history = $core->call('system.updates.history', timeout: 40)['items'] ?? [];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function refresh(NoneCore $core): void
    {
        @set_time_limit(200);
        $this->load($core, true);
        $this->dispatch('toast', type: 'ok', message: ($this->info['total'] ?? 0) ? __(':total güncelleme bekliyor.', ['total' => $this->info['total']]) : __('Sistem güncel.'));
    }

    /** iş sürerken 5 sn'de bir */
    public function poll(NoneCore $core): void
    {
        if (! ($this->info['running'] ?? false)) {
            return;
        }
        $this->load($core);
        if ($this->wasRunning && ! ($this->info['running'] ?? false)) {
            $ok = ($this->info['last_job_result'] ?? '') === 'success';
            $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok ? __('Güncelleme tamamlandı.') : __('Güncelleme başarısız oldu; Sistem günlüklerine bak.'));
        }
        $this->wasRunning = $this->info['running'] ?? false;
    }

    public function apply(NoneCore $core): void
    {
        if ($this->ask === null) {
            return;
        }
        try {
            $core->call('system.updates.apply', ['security_only' => $this->ask]);
            $this->info['running'] = true;
            $this->wasRunning = true;
            $this->dispatch('toast', type: 'ok', message: __('Güncelleme arka planda başladı. Sayfadan ayrılabilirsin; bitince bildirim gelir.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->ask = null;
    }

    public function render()
    {
        $pk = collect($this->info['packages'] ?? [])->when($this->filter === 'security', fn ($c) => $c->where('security', true))->sortBy([['security', 'desc'], ['name', 'asc']])->values();

        return view('livewire.system.updates', ['packages' => $pk]);
    }
}
