<?php

namespace App\Livewire\Git;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use App\Support\Panel;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Git ile yayınlama (karar #111): depo → hesabın bir klasörü; elle, ya da webhook ile otomatik.
 * Müşteri paneli alt sınıfı kullanır (Customer\Git); NoneCore orada CustomerCore'dur: hesap zorla oturumdaki hesap.
 */
#[Layout('layouts::app')]
class Index extends Component
{
    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    public array $accounts = [];
    public ?array $data = null;
    public ?string $error = null;

    public ?string $modal = null; // edit | remove | log | fresh
    public bool $fCreate = true;
    public string $fName = '';
    public string $fUrl = '';
    public string $fBranch = 'main';
    public string $fPath = '';
    public string $fApp = '';
    public bool $fComposer = false;

    public string $target = '';
    public array $logLines = [];
    public bool $logRunning = false;

    public function mount(NoneCore $core): void
    {
        try {
            $this->accounts = collect($core->call('domain.list', timeout: 30)['accounts'])->pluck('username')->sort()->values()->all();
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
        if ($this->account === '' || ! in_array($this->account, $this->accounts, true)) {
            $this->account = $this->accounts[0] ?? '';
        }
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        if ($this->account === '') {
            $this->data = null;

            return;
        }
        try {
            $prev = collect($this->data['repos'] ?? [])->filter(fn ($r) => $r['running'])->pluck('name')->all();
            $this->data = $core->call('git.list', ['username' => $this->account], timeout: 30);
            $this->error = null;
            foreach ($this->data['repos'] as $r) {
                if (in_array($r['name'], $prev, true) && ! $r['running']) {
                    $ok = $r['result'] === 'success';
                    $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok
                        ? __(':n yayınlandı: :c', ['n' => $r['name'], 'c' => $r['commit'] ?: '—'])
                        : __(':n yayınlanamadı; günlüğe bak.', ['n' => $r['name']]));
                }
            }
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function updatedAccount(NoneCore $core): void
    {
        $this->modal = null;
        $this->data = null;
        $this->load($core);
    }

    public function running(): bool
    {
        return collect($this->data['repos'] ?? [])->contains(fn ($r) => $r['running']);
    }

    public function hookUrl(array $r): string
    {
        return Panel::userUrl('/api/hook/git/'.$this->account.'/'.$r['name'].'/'.$r['hook_key']);
    }

    private function repo(string $name): ?array
    {
        return collect($this->data['repos'] ?? [])->firstWhere('name', $name);
    }

    public function openCreate(): void
    {
        $this->resetErrorBag();
        $this->fCreate = true;
        $this->fName = $this->fUrl = $this->fApp = '';
        $this->fBranch = 'main';
        $this->fPath = '';
        $this->fComposer = false;
        $this->modal = 'edit';
    }

    public function openEdit(string $name): void
    {
        $r = $this->repo($name);
        if (! $r) {
            return;
        }
        $this->resetErrorBag();
        $this->fCreate = false;
        $this->fName = $r['name'];
        $this->fUrl = $r['url'];
        $this->fBranch = $r['branch'];
        $this->fPath = $r['path'];
        $this->fApp = $r['app'] ?? '';
        $this->fComposer = (bool) $r['composer'];
        $this->modal = 'edit';
    }

    /** Python uygulaması seçilince hedef klasör onun klasörü olur */
    public function updatedFApp(): void
    {
        if ($this->fApp !== '' && $this->fCreate) {
            $a = collect($this->data['apps'] ?? [])->firstWhere('name', $this->fApp);
            if ($a) {
                $this->fPath = $a['root'];
            }
        }
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            $core->call('git.save', ['username' => $this->account, 'create' => $this->fCreate, 'name' => strtolower(trim($this->fName)),
                'url' => trim($this->fUrl), 'branch' => trim($this->fBranch), 'path' => trim($this->fPath, " /"), 'app' => $this->fApp,
                'composer' => $this->fComposer], timeout: 60);
            $this->modal = null;
            $this->dispatch('toast', type: 'ok', message: $this->fCreate
                ? (str_starts_with(trim($this->fUrl), 'https://')
                    ? __('Kaydedildi. "Yayınla" ile ilk klonlamayı yap.')
                    : __('Kaydedildi. Özel depo için "Deploy anahtarı oluştur", anahtarı depoya ekle, sonra "Yayınla".'))
                : __('Kaydedildi.'));
            $this->load($core);
        } catch (NoneCoreException $e) {
            $this->addError('modal', $e->getMessage());
        }
    }

    public function deploy(NoneCore $core, string $name): void
    {
        $this->start($core, $name, false);
    }

    public function askFresh(string $name): void
    {
        $this->target = $name;
        $this->modal = 'fresh';
    }

    public function doFresh(NoneCore $core): void
    {
        $this->start($core, $this->target, true);
    }

    private function start(NoneCore $core, string $name, bool $fresh): void
    {
        try {
            $core->call('git.deploy', ['username' => $this->account, 'name' => $name, 'fresh' => $fresh], timeout: 60);
            $this->load($core);
            $this->openLog($core, $name);
            $this->logRunning = true;
        } catch (NoneCoreException $e) {
            $this->modal = null;
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function makeKey(NoneCore $core, string $name): void
    {
        try {
            $core->call('git.key', ['username' => $this->account, 'name' => $name], timeout: 40);
            $this->load($core);
            $this->dispatch('toast', type: 'ok', message: __('Anahtar hazır. Açık anahtarı deponun "Deploy keys" bölümüne ekle (yalnızca okuma yeterli).'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function rotateHook(NoneCore $core, string $name): void
    {
        try {
            $core->call('git.hook.rotate', ['username' => $this->account, 'name' => $name], timeout: 20);
            $this->load($core);
            $this->dispatch('toast', type: 'ok', message: __('Yeni webhook adresi oluştu; eskisi artık çalışmaz. Depodaki webhook ayarını güncelle.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function openLog(NoneCore $core, string $name): void
    {
        $this->target = $name;
        $this->logRunning = false;
        $this->modal = 'log';
        $this->refreshLog($core);
    }

    public function refreshLog(NoneCore $core): void
    {
        if ($this->modal !== 'log' || $this->target === '') {
            return;
        }
        try {
            $r = $core->call('git.log', ['username' => $this->account, 'name' => $this->target], timeout: 30);
            $this->logLines = $r['lines'] ?? [];
            $was = $this->logRunning;
            $this->logRunning = (bool) ($r['running'] ?? false);
            if ($was && ! $this->logRunning) {
                $this->load($core);
            }
        } catch (NoneCoreException $e) {
            $this->logLines = [$e->getMessage()];
            $this->logRunning = false;
        }
    }

    public function askRemove(string $name): void
    {
        $this->target = $name;
        $this->modal = 'remove';
    }

    public function doRemove(NoneCore $core): void
    {
        try {
            $r = $core->call('git.remove', ['username' => $this->account, 'name' => $this->target], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __(':n kaldırıldı. Dosyalar ~/:p klasöründe duruyor.', ['n' => $this->target, 'p' => $r['path'] ?? '']));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->modal = null;
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.git.index', ['customer' => false])->title(__('Git ile yayınlama'));
    }
}
