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

    // silinmiş hesabı yedekten yeniden oluşturma (karar #97)
    public ?array $recreate = null; // [run, account, meta]
    public ?int $rcPackage = null;
    public string $rcPhp = '';
    public array $rcPhps = [];
    public ?array $rcDone = null;   // [username, domain, password]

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

    public function doDelete(NoneCore $core): void // "delete" CSP ayrıştırıcısında anahtar sözcük (#108)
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

    /** hesabın yedek arşivini indir (tek kullanımlık bağlantı, karar #97) */
    public function download(NoneCore $core, string $run, string $account): void
    {
        try {
            $r = $core->call('backup.download', ['run' => $run, 'account' => $account], timeout: 600);
            $downs = array_slice(session('np-down', []), -19, null, true);
            $downs[$r['token']] = ['name' => $r['name']];
            session(['np-down' => $downs]);
            $this->dispatch('np-go', url: route($this->downloadRoute(), ['token' => $r['token']])); // CSP: $this->js() eval ister (#108)
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    protected function downloadRoute(): string
    {
        return 'files.download';
    }

    public function openRecreate(NoneCore $core, string $run, string $account): void
    {
        $this->resetErrorBag();
        try {
            $meta = $core->call('backup.meta', ['run' => $run, 'account' => $account], timeout: 120);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        if ($meta['exists'] ?? false) {
            $this->dispatch('toast', type: 'error', message: __(':u hesabı zaten var; geri yüklemeyi kullan.', ['u' => $account]));

            return;
        }
        try {
            $this->rcPhps = collect($core->call('php.list')['versions'] ?? [])->where('usable', true)->pluck('version')->sortDesc()->values()->all();
        } catch (NoneCoreException) {
            $this->rcPhps = [];
        }
        $this->rcPhp = in_array($meta['php'] ?? '', $this->rcPhps, true) ? $meta['php'] : ($this->rcPhps[0] ?? '');
        $this->rcPackage = \App\Models\Package::shared()->orderBy('id')->value('id');
        $this->recreate = ['run' => $run, 'account' => $account, 'meta' => $meta];
    }

    public function doRecreate(NoneCore $core): void
    {
        $this->resetErrorBag();
        $rc = $this->recreate;
        if (! $rc) {
            return;
        }
        $pkg = \App\Models\Package::find($this->rcPackage);
        if (! $pkg || ! in_array($this->rcPhp, $this->rcPhps, true)) {
            $this->addError('recreate', __('Paket ve PHP sürümünü seç.'));

            return;
        }
        $m = $rc['meta'];
        $password = \App\Livewire\Accounts\Index::newPassword();
        try {
            $res = $core->call('account.create', ['username' => $m['username'], 'domain' => $m['domain'], 'php' => $this->rcPhp,
                'password' => $password, 'limits' => $pkg->limits()], timeout: 180);
        } catch (NoneCoreException $e) {
            $this->addError('recreate', $e->getMessage());

            return;
        }
        $acc = \App\Models\Account::create(['username' => $res['username'], 'domain' => $res['domain'], 'package_id' => $pkg->id,
            'php' => $res['php'], 'uid' => $res['uid'], 'status' => $res['status'], 'created_by' => auth()->id(),
            'billing_cycle' => 'none', 'starts_at' => now()->toDateString()]);
        $acc->forceFill(['panel_password' => \Illuminate\Support\Facades\Hash::make($password)])->save();
        $warn = [];
        try {
            \App\Services\Features::apply($core, $acc->fresh('package'));
        } catch (NoneCoreException $e) {
            $warn[] = $e->getMessage();
        }
        // ek ve alt alan adları (ek alan adları önce: alt alan adı bunlara bağlı olabilir)
        foreach (collect($m['domains'] ?? [])->sortBy(fn ($d) => $d['kind'] === 'addon' ? 0 : 1) as $d) {
            try {
                $core->call('domain.add', ['username' => $res['username'], 'name' => $d['name'], 'kind' => $d['kind'], 'www' => (bool) $d['www'],
                    'docroot' => (string) ($d['docroot'] ?? '')], timeout: 120);
            } catch (NoneCoreException $e) {
                $warn[] = $d['name'].': '.$e->getMessage();
            }
        }
        try {
            $r = $core->call('backup.restore', ['run' => $rc['run'], 'account' => $res['username'], 'what' => 'all'], timeout: 30);
        } catch (NoneCoreException $e) {
            $warn[] = $e->getMessage();
        }
        $this->recreate = null;
        $this->rcDone = ['username' => $res['username'], 'domain' => $res['domain'], 'password' => $password, 'warnings' => $warn];
        $this->load($core);
        $this->job = $this->st['running'] ?? ($this->st['jobs'][0] ?? null);
    }

    public function closeModals(): void
    {
        $this->recreate = null;
        $this->rcDone = null;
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
