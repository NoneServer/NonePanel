<?php

namespace App\Livewire\Mysql;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** MariaDB süreç listesi: kim, hangi veritabanında, ne kadar süredir ne çalıştırıyor; uzun sorguyu durdurma. */
#[Layout('layouts::app')]
class Processes extends Component
{
    #[Url(as: 'ara', except: '')]
    public string $q = '';

    #[Url(as: 'uyku', except: false)]
    public bool $showSleep = false;

    #[Url(as: 'sistem', except: false)]
    public bool $showSystem = false;

    public bool $live = true;
    public array $procs = [];
    public ?string $error = null;
    public ?array $pending = null; // ['id' => , 'user' => , 'query_only' => ]

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->procs = $core->call('mysql.processlist')['processes'];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function ask(int $id, bool $queryOnly): void
    {
        $p = collect($this->procs)->firstWhere('id', $id);
        if (! $p || $p['system']) {
            return;
        }
        $this->pending = ['id' => $id, 'user' => $p['user'], 'db' => $p['db'], 'info' => mb_strimwidth($p['info'], 0, 300, '…'), 'query_only' => $queryOnly];
    }

    public function cancel(): void
    {
        $this->pending = null;
    }

    public function kill(NoneCore $core): void
    {
        if (! $this->pending) {
            return;
        }
        try {
            $core->call('mysql.kill', ['id' => $this->pending['id'], 'query_only' => $this->pending['query_only']]);
            $this->dispatch('toast', type: 'ok', message: $this->pending['query_only']
                ? __('Sorgu durduruldu (:id).', ['id' => $this->pending['id']])
                : __('Bağlantı kapatıldı (:id).', ['id' => $this->pending['id']]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->pending = null;
        $this->load($core);
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $all = collect($this->procs);
        $list = $all
            ->when(! $this->showSystem, fn ($c) => $c->where('system', false))
            ->when(! $this->showSleep, fn ($c) => $c->where('command', '!=', 'Sleep'))
            ->when($q !== '', fn ($c) => $c->filter(fn ($p) => str_contains(mb_strtolower($p['user'].' '.$p['db'].' '.$p['info'].' '.$p['host']), $q)))
            ->values();

        return view('livewire.mysql.processes', [
            'list' => $list,
            'stats' => ['total' => $all->count(), 'active' => $all->where('system', false)->where('command', '!=', 'Sleep')->count(),
                'sleep' => $all->where('command', 'Sleep')->count(), 'long' => $all->where('system', false)->where('command', 'Query')->where('time', '>=', 10)->count()],
        ])->title(__('Süreç listesi'));
    }
}
