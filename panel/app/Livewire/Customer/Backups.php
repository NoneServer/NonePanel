<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\Features;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Müşterinin sunucu yedekleri (karar #92): yöneticinin aldığı günlük/haftalık/aylık yedeklerden yalnızca
 * kendi hesabının arşivleri; tamamını, bir klasörü ya da tek veritabanını geri yükleme. Hesap adı her
 * işlemde oturumdan zorla yazılır (CustomerCore); iş günlüğünü de yalnızca kendi işi için görür.
 */
#[Layout('layouts::user')]
class Backups extends Component
{
    public array $settings = [];
    public bool $excluded = false;
    public array $runs = [];
    public ?string $error = null;

    public ?string $restoreRun = null;
    public string $rWhat = 'all';
    public string $rPath = '';
    public string $rDB = '';
    public bool $rAck = false;

    public ?string $jobId = null;
    public ?array $job = null;
    public bool $showLog = false;

    public function mount(CustomerCore $core): void
    {
        $this->load($core);
    }

    public function load(CustomerCore $core): void
    {
        try {
            $st = $core->call('backup.status', timeout: 30);
            $this->settings = $st['settings'] ?? [];
            $this->excluded = (bool) ($st['excluded'] ?? false);
            $this->runs = $this->excluded ? [] : ($core->call('backup.runs', timeout: 60)['runs'] ?? []);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function me(): string
    {
        return auth('customer')->user()->username;
    }

    /** bu hesabın arşivi */
    public function arc(string $run): array
    {
        return collect($this->runs)->firstWhere('id', $run)['accounts'][$this->me()] ?? [];
    }

    public function openRestore(string $run): void
    {
        $a = $this->arc($run);
        if (! $a || ($a['error'] ?? '') !== '' || $this->running()) {
            return;
        }
        $this->resetErrorBag();
        $this->restoreRun = $run;
        $this->rWhat = 'all';
        $this->rPath = '';
        $this->rDB = $a['dbs'][0] ?? '';
        $this->rAck = false;
    }

    public function startRestore(CustomerCore $core): void
    {
        $this->resetErrorBag();
        if (! $this->restoreRun) {
            return;
        }
        if (! $this->rAck) {
            $this->addError('restore', __('Üzerine yazılacağını onayla.'));

            return;
        }
        try {
            $r = $core->call('backup.restore', [
                'run' => $this->restoreRun, 'what' => $this->rWhat,
                'path' => $this->rWhat === 'files' ? $this->rPath : '', 'db' => $this->rWhat === 'db' ? $this->rDB : '',
            ], timeout: 30);
            $this->restoreRun = null;
            $this->jobId = $r['job'] ?? null;
            $this->dispatch('toast', type: 'ok', message: __('Geri yükleme başladı.'));
            $this->poll($core);
        } catch (NoneCoreException $e) {
            $this->addError('restore', $e->getMessage());
        }
    }

    public function running(): bool
    {
        return ($this->job['state'] ?? '') === 'running';
    }

    public function poll(CustomerCore $core): void
    {
        if (! $this->jobId) {
            return;
        }
        try {
            $was = $this->running();
            $this->job = $core->call('backup.job', ['id' => $this->jobId], timeout: 30);
            if ($was && ! $this->running()) {
                $ok = in_array($this->job['state'], ['ok', 'partial'], true);
                $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok ? __('Geri yükleme tamamlandı.') : __('Geri yükleme başarısız oldu; ayrıntı için günlüğe bak.'));
            }
        } catch (NoneCoreException $e) {
            $this->jobId = null;
            $this->job = null;
        }
    }

    /** kendi yedek arşivini indir (karar #97) */
    public function download(CustomerCore $core, string $run): void
    {
        try {
            $r = $core->call('backup.download', ['run' => $run], timeout: 600);
            $downs = array_slice(session('np-down', []), -19, null, true);
            $downs[$r['token']] = ['name' => $r['name']];
            session(['np-down' => $downs]);
            $this->dispatch('np-go', url: route('u.files.download', ['token' => $r['token']])); // CSP: $this->js() eval ister (#108)
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function closeModals(): void
    {
        $this->restoreRun = null;
        $this->showLog = false;
    }

    public function render()
    {
        $me = auth('customer')->user();

        return view('livewire.customer.backups', [
            'canRestore' => (bool) Features::effective($me, 'backup_restore'),
            'canRemote' => (bool) Features::effective($me, 'backup_remote'),
            'me' => $me->username,
        ])->title(__('Yedekler'));
    }
}
