<?php

namespace App\Livewire\Apps;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Python uygulamaları (karar #110): hesabın ~/apps/ klasöründeki Django, Flask, FastAPI vb. uygulamalar;
 * her biri hesabın kullanıcısıyla ayrı serviste, bağlı alan adında nginx'in arkasında.
 * Müşteri paneli alt sınıfı kullanır (Customer\Apps); NoneCore orada CustomerCore'dur: hesap zorla oturumdaki hesap.
 */
#[Layout('layouts::app')]
class Index extends Component
{
    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    public array $accounts = [];
    public ?array $data = null;
    public ?string $error = null;

    public ?string $modal = null; // edit | remove | log
    public bool $fCreate = true;
    public string $fName = '';
    public string $fHost = '';
    public string $fRoot = '';
    public string $fPython = '';
    public string $fKind = 'wsgi';
    public string $fEntry = '';
    public int $fWorkers = 2;
    public string $fStaticUrl = '';
    public string $fStaticDir = '';
    public string $fEnv = '';

    public string $target = '';
    public string $logKind = 'run';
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
        $this->loadApps($core);
    }

    public function loadApps(NoneCore $core): void
    {
        $this->data = null;
        if ($this->account === '') {
            return;
        }
        try {
            $this->data = $core->call('app.list', ['username' => $this->account], timeout: 30);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function updatedAccount(NoneCore $core): void
    {
        $this->modal = null;
        $this->loadApps($core);
    }

    private function app(string $name): ?array
    {
        return collect($this->data['apps'] ?? [])->firstWhere('name', $name);
    }

    public function openCreate(): void
    {
        $this->resetErrorBag();
        $this->fCreate = true;
        $this->fName = $this->fHost = $this->fRoot = $this->fStaticUrl = $this->fStaticDir = $this->fEnv = '';
        $this->fPython = collect($this->data['pythons'] ?? [])->last() ?? '';
        $this->fKind = 'wsgi';
        $this->fEntry = '';
        $this->fWorkers = 2;
        $this->modal = 'edit';
    }

    public function openEdit(string $name): void
    {
        $a = $this->app($name);
        if (! $a) {
            return;
        }
        $this->resetErrorBag();
        $this->fCreate = false;
        $this->fName = $a['name'];
        $this->fHost = $a['host'] ?? '';
        $this->fRoot = $a['root'];
        $this->fPython = $a['python'];
        $this->fKind = $a['kind'];
        $this->fEntry = $a['entry'];
        $this->fWorkers = (int) $a['workers'];
        $this->fStaticUrl = $a['static_url'] ?? '';
        $this->fStaticDir = $a['static_dir'] ?? '';
        $this->fEnv = collect($a['env'] ?? [])->map(fn ($v, $k) => $k.'='.$v)->implode("\n");
        $this->modal = 'edit';
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        $env = [];
        foreach (preg_split('/\R/', $this->fEnv) as $i => $line) {
            $line = trim($line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            if (! str_contains($line, '=')) {
                $this->addError('modal', __(':n. satır ANAHTAR=değer biçiminde değil.', ['n' => $i + 1]));

                return;
            }
            [$k, $v] = explode('=', $line, 2);
            $env[trim($k)] = $v;
        }
        $name = strtolower(trim($this->fName));
        $p = ['username' => $this->account, 'create' => $this->fCreate, 'name' => $name, 'host' => $this->fHost,
            'root' => trim($this->fRoot), 'python' => $this->fPython, 'kind' => $this->fKind, 'entry' => trim($this->fEntry),
            'workers' => (int) $this->fWorkers, 'static_url' => trim($this->fStaticUrl), 'static_dir' => trim($this->fStaticDir), 'env' => (object) $env];
        try {
            $r = $core->call('app.save', $p, timeout: 120);
            $this->modal = null;
            $this->dispatch('toast', type: 'ok', message: $this->fCreate
                ? __(':n oluşturuldu. Dosyalarını ~/:r klasörüne yükle, sonra "Kur" ile bağımlılıkları kur.', ['n' => $name, 'r' => $r['root'] ?? ''])
                : __(':n kaydedildi.', ['n' => $name]));
            $this->loadApps($core);
        } catch (NoneCoreException $e) {
            $this->addError('modal', $e->getMessage());
        }
    }

    public function control(NoneCore $core, string $name, string $action): void
    {
        if (! in_array($action, ['start', 'stop', 'restart'], true)) {
            return;
        }
        try {
            $core->call('app.control', ['username' => $this->account, 'name' => $name, 'action' => $action], timeout: 90);
            $this->dispatch('toast', type: 'ok', message: match ($action) {
                'start' => __(':n başlatıldı.', ['n' => $name]),
                'stop' => __(':n durduruldu.', ['n' => $name]),
                default => __(':n yeniden başlatıldı.', ['n' => $name]),
            });
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->loadApps($core);
    }

    public function install(NoneCore $core, string $name): void
    {
        $this->runInstall($core, $name, false);
    }

    public function reinstall(NoneCore $core, string $name): void
    {
        $this->runInstall($core, $name, true);
    }

    private function runInstall(NoneCore $core, string $name, bool $recreate): void
    {
        try {
            $core->call('app.install', ['username' => $this->account, 'name' => $name, 'recreate' => $recreate], timeout: 60);
            $this->loadApps($core);
            $this->openLog($core, $name, 'install');
            $this->logRunning = true;
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function openLog(NoneCore $core, string $name, string $kind = 'run'): void
    {
        $this->target = $name;
        $this->logKind = $kind === 'install' ? 'install' : 'run';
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
            $r = $core->call('app.log', ['username' => $this->account, 'name' => $this->target, 'kind' => $this->logKind], timeout: 30);
            $this->logLines = $r['lines'] ?? [];
            $was = $this->logRunning;
            $this->logRunning = (bool) ($r['running'] ?? false);
            if ($this->logKind === 'install' && $was && ! $this->logRunning) {
                $this->loadApps($core);
                $ok = ($r['result'] ?? '') === 'success';
                $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok
                    ? __('Kurulum tamamlandı. Uygulamayı başlatabilirsin.') : __('Kurulum başarısız oldu; günlükteki son satırlara bak.'));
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
            $r = $core->call('app.remove', ['username' => $this->account, 'name' => $this->target], timeout: 90);
            $this->dispatch('toast', type: 'ok', message: __(':n kaldırıldı. Dosyaları ~/:r klasöründe duruyor.', ['n' => $this->target, 'r' => $r['root'] ?? '']));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->modal = null;
        $this->loadApps($core);
    }

    public function render()
    {
        return view('livewire.apps.index', ['customer' => false])->title(__('Python uygulamaları'));
    }
}
