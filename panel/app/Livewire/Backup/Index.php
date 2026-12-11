<?php

namespace App\Livewire\Backup;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Yedekler: çalıştırmalar, elle yedek, geri yükleme, iş günlüğü (karar #86). */
#[Layout('layouts::app')]
class Index extends Component
{
    public array $st = [];
    public array $runs = [];
    public int $total = 0;
    public ?string $error = null;

    #[Url(as: 'hesap')]
    public string $account = '';

    public ?string $open = null; // açık çalıştırma

    // elle yedek
    public bool $runModal = false;
    public string $runScope = 'all';
    public array $runAccounts = [];

    // geri yükleme
    public ?array $restore = null; // [run, account]
    public string $rWhat = 'all';
    public string $rPath = '';
    public string $rDB = '';
    public bool $rAck = false;

    // silme
    public ?string $deleting = null;

    // iş günlüğü
    public ?array $job = null;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        $this->open = $this->runs[0]['id'] ?? null;
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->st = $core->call('backup.status', timeout: 30);
            $r = $core->call('backup.runs', $this->account !== '' ? ['account' => $this->account] : [], timeout: 60);
            $this->runs = $r['runs'] ?? [];
            $this->total = (int) ($r['total'] ?? 0);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function updatedAccount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function poll(NoneCore $core): void
    {
        $was = $this->st['running']['id'] ?? null;
        $this->load($core);
        if ($was && ! ($this->st['running'] ?? null)) {
            $last = collect($this->st['jobs'] ?? [])->firstWhere('id', $was);
            $ok = in_array($last['state'] ?? '', ['ok', 'partial'], true);
            $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok ? __('İş tamamlandı: :t', ['t' => $last['title'] ?? '']) : __('İş başarısız oldu: :t', ['t' => $last['title'] ?? '']));
            if ($this->job && $this->job['id'] === $was) {
                $this->showJob($core, $was);
            }
        } elseif ($this->job && ($this->st['running']['id'] ?? null) === $this->job['id']) {
            $this->job = $this->st['running'];
        }
    }

    public function toggle(string $id): void
    {
        $this->open = $this->open === $id ? null : $id;
    }

    public function openRun(): void
    {
        $this->resetErrorBag();
        $this->runScope = $this->account !== '' ? 'some' : 'all';
        $this->runAccounts = $this->account !== '' ? [$this->account] : [];
        $this->runModal = true;
    }

    public function startRun(NoneCore $core): void
    {
        $this->resetErrorBag();
        if ($this->runScope === 'some' && ! $this->runAccounts) {
            $this->addError('run', __('En az bir hesap seç.'));

            return;
        }
        try {
            $r = $core->call('backup.run', $this->runScope === 'some' ? ['accounts' => array_values($this->runAccounts)] : [], timeout: 30);
            $this->runModal = false;
            $this->dispatch('toast', type: 'ok', message: __('Yedekleme başladı.'));
            $this->load($core);
            $this->job = $this->st['running'] ?? ($this->st['jobs'][0] ?? null);
        } catch (NoneCoreException $e) {
            $this->addError('run', $e->getMessage());
        }
    }

    public function openRestore(string $run, string $account): void
    {
        $this->resetErrorBag();
        $this->restore = ['run' => $run, 'account' => $account];
        $this->rWhat = 'all';
        $this->rPath = '';
        $a = collect($this->runs)->firstWhere('id', $run)['accounts'][$account] ?? [];
        $this->rDB = $a['dbs'][0] ?? '';
        $this->rAck = false;
    }

    public function startRestore(NoneCore $core): void
    {
        $this->resetErrorBag();
        if (! $this->restore) {
            return;
        }
        if (! $this->rAck) {
            $this->addError('restore', __('Üzerine yazılacağını onayla.'));

            return;
        }
        try {
            $core->call('backup.restore', [
                'run' => $this->restore['run'], 'account' => $this->restore['account'], 'what' => $this->rWhat,
                'path' => $this->rWhat === 'files' ? $this->rPath : '', 'db' => $this->rWhat === 'db' ? $this->rDB : '',
            ], timeout: 30);
            $this->restore = null;
            $this->dispatch('toast', type: 'ok', message: __('Geri yükleme başladı.'));
            $this->load($core);
            $this->job = $this->st['running'] ?? ($this->st['jobs'][0] ?? null);
        } catch (NoneCoreException $e) {
            $this->addError('restore', $e->getMessage());
        }
    }

    public function askDelete(string $run): void
    {
        $this->deleting = $run;
    }

    public function delete(NoneCore $core): void
    {
        if (! $this->deleting) {
            return;
        }
        try {
            $core->call('backup.delete', ['run' => $this->deleting], timeout: 120);
            $this->dispatch('toast', type: 'ok', message: __('Yedek silindi.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->deleting = null;
        $this->load($core);
    }

    public function showJob(NoneCore $core, string $id): void
    {
        try {
            $this->job = $core->call('backup.job', ['id' => $id], timeout: 30);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function closeModals(): void
    {
        $this->runModal = false;
        $this->restore = null;
        $this->deleting = null;
        $this->job = null;
    }

    public function render()
    {
        return view('livewire.backup.index')->title(__('Yedekler'));
    }
}
