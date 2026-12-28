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

    /** NonePanel'in kendi sürümü (karar #126) */
    public array $np = [];
    public ?string $npError = null;
    public ?string $npAsk = null; // null | 'update' | geri dönüş noktası kimliği

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        $this->wasRunning = $this->info['running'] ?? false;
        $this->loadNp($core);
    }

    public function loadNp(NoneCore $core): void
    {
        try {
            $this->np = $core->call('panel.update.status', timeout: 60);
            $this->npError = null;
        } catch (NoneCoreException $e) {
            $this->npError = $e->getMessage();
        }
    }

    public function npCheck(NoneCore $core): void
    {
        try {
            $this->np = $core->call('panel.update.check', timeout: 120);
            $this->npError = null;
            $msg = ! empty($this->np['available']) ? __('NonePanel :v kurulabilir.', ['v' => $this->np['latest']['version'] ?? '']) : (($this->np['error'] ?? '') !== '' ? __('Sürüm bilgisi alınamadı.') : __('NonePanel güncel.'));
            $this->dispatch('toast', type: ($this->np['error'] ?? '') !== '' && empty($this->np['latest']) ? 'error' : 'ok', message: $msg);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function npAskRollback(string $id): void
    {
        if (collect($this->np['snapshots'] ?? [])->contains('id', $id)) {
            $this->npAsk = $id;
        }
    }

    public function npRun(NoneCore $core): void
    {
        $ask = $this->npAsk;
        $this->npAsk = null;
        try {
            if ($ask === 'update') {
                $core->call('panel.update.apply', ['version' => (string) ($this->np['latest']['version'] ?? '')], timeout: 60);
            } elseif ($ask !== null) {
                $core->call('panel.update.rollback', ['snapshot' => $ask], timeout: 60);
            } else {
                return;
            }
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->loadNp($core);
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
        @set_time_limit(330);
        $this->load($core, true);
        // NonePanel sürümü de birlikte denetlenir (ayrı düğmeyi bulmak gerekmesin)
        try {
            $this->np = $core->call('panel.update.check', timeout: 120);
            $this->npError = null;
        } catch (NoneCoreException $e) {
            $this->npError = $e->getMessage();
        }
        $msg = ($this->info['total'] ?? 0) ? __(':total güncelleme bekliyor.', ['total' => $this->info['total']]) : __('Sistem güncel.');
        if (! empty($this->np['available'])) {
            $msg .= ' '.__('NonePanel :v kurulabilir.', ['v' => $this->np['latest']['version'] ?? '']);
        }
        $this->dispatch('toast', type: 'ok', message: $msg);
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
