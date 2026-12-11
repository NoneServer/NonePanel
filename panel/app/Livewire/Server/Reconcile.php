<?php

namespace App\Livewire\Server;

use App\Models\Setting;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Tutarlılık denetimi')]
class Reconcile extends Component
{
    public array $issues = [];
    public ?string $checkedAt = null;
    public ?string $error = null;
    public bool $askAll = false;

    public function mount(NoneCore $core): void
    {
        $this->check($core);
    }

    public function check(NoneCore $core): void
    {
        try {
            $r = $core->call('system.reconcile', timeout: 90);
            $this->store($r['issues']);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function store(array $issues): void
    {
        $this->issues = $issues;
        $this->checkedAt = now()->toIso8601String();
        Setting::put('reconcile.last', ['at' => $this->checkedAt, 'critical' => collect($issues)->where('severity', 'critical')->count(), 'total' => count($issues)]);
    }

    public function fix(NoneCore $core, ?string $id = null): void
    {
        @set_time_limit(200);
        $this->askAll = false;
        try {
            $r = $core->call('system.reconcile.fix', $id ? ['ids' => [$id]] : ['all' => true], timeout: 190);
            $this->store($r['issues'] ?? []);
            $n = count($r['fixed']);
            if ($r['failed']) {
                $this->dispatch('toast', type: 'error', message: ($n ? __(':n sorun düzeltildi. ', ['n' => $n]) : '').__('Düzeltilemeyen: ').collect($r['failed'])->map(fn ($m, $k) => "{$k}: {$m}")->implode(' · '));
            } else {
                $this->dispatch('toast', type: 'ok', message: $n ? __(':n sorun düzeltildi.', ['n' => $n]) : __('Düzeltilecek sorun kalmamış.'));
            }
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.server.reconcile', [
            'groups' => collect($this->issues)->groupBy(fn ($i) => $i['account'] ?? '')->sortKeys(),
            'fixable' => collect($this->issues)->where('fixable', true)->count(),
            'domains' => \App\Models\Account::pluck('domain', 'username'),
        ]);
    }
}
