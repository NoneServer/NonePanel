<?php

namespace App\Livewire\Services;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** İsteğe bağlı bileşenler (karar #98): kurulum/kaldırma arka planda; aynı anda tek paket işi. */
#[Layout('layouts::app')]
class Components extends Component
{
    public array $items = [];
    public bool $busy = false;
    public ?string $error = null;
    public ?array $confirm = null; // [key, op]

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        $prev = collect($this->items)->filter(fn ($c) => $c['job'])->pluck('key')->all();
        try {
            $r = $core->call('component.list', timeout: 30);
            $this->items = $r['components'] ?? [];
            $this->busy = (bool) ($r['busy'] ?? false);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
        foreach ($prev as $k) {
            $c = collect($this->items)->firstWhere('key', $k);
            if ($c && ! $c['job']) {
                $ok = str_ends_with((string) $c['last'], ':success');
                $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok ? __(':t: işlem tamamlandı.', ['t' => $c['title']]) : __(':t: işlem başarısız; Sistem günlüklerine bak.', ['t' => $c['title']]));
            }
        }
    }

    public function ask(string $key, string $op): void
    {
        if (in_array($op, ['install', 'remove'], true) && collect($this->items)->firstWhere('key', $key)) {
            $this->confirm = ['key' => $key, 'op' => $op];
        }
    }

    public function run(NoneCore $core): void
    {
        if (! $this->confirm) {
            return;
        }
        try {
            $core->call('component.'.$this->confirm['op'], ['key' => $this->confirm['key']], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('İşlem başladı; birkaç dakika sürebilir.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->confirm = null;
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.services.components', [
            'groups' => ['server' => __('Sunucu yazılımları'), 'security' => __('Güvenlik'), 'tool' => __('Araçlar')],
        ])->title(__('Bileşenler'));
    }
}
