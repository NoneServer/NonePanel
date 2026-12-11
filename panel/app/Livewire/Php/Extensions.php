<?php

namespace App\Livewire\Php;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('PHP eklentileri')]
class Extensions extends Component
{
    #[Url(as: 'surum')]
    public string $version = '';

    #[Url(as: 'ara', except: '')]
    public string $q = '';

    #[Url(as: 'goster', except: 'installed')]
    public string $show = 'installed'; // installed | popular | all

    public array $installed = [];
    public array $packages = [];
    public bool $busy = false;
    public bool $jobRunning = false;
    public ?string $lastJob = null;
    public ?string $error = null;
    public ?string $removing = null;

    public function mount(NoneCore $core): void
    {
        try {
            $this->installed = collect($core->call('php.versions', timeout: 90)['versions'] ?? [])->where('installed', true)->pluck('version')->values()->all();
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
        if (! in_array($this->version, $this->installed, true)) {
            $this->version = $this->installed[0] ?? '';
        }
        $this->load($core);
    }

    public function updatedVersion(): void
    {
        $this->load(app(NoneCore::class));
    }

    public function load(NoneCore $core): void
    {
        if (! $this->version) {
            return;
        }
        try {
            $r = $core->call('php.extensions', ['version' => $this->version], timeout: 90);
            $this->packages = $r['packages'] ?? [];
            $this->busy = $r['busy'] ?? false;
            $wasRunning = $this->jobRunning;
            $this->jobRunning = $r['job_running'] ?? false;
            if ($wasRunning && ! $this->jobRunning) {
                $ok = ($r['job_result'] ?? '') === 'success';
                $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok ? __('Paket işlemi tamamlandı.') : __('Paket işlemi başarısız oldu. Ayrıntı: Sistem günlükleri.'));
            }
            $this->lastJob = $r['job']['target'] ?? null;
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function toggle(NoneCore $core, string $package, string $name, bool $enable): void
    {
        try {
            $core->call('php.extension.set', ['version' => $this->version, 'package' => $package, 'action' => $enable ? 'enable' : 'disable', 'name' => $name]);
            $this->dispatch('toast', type: 'ok', message: ($enable ? __(':s açıldı.', ['s' => $name]) : __(':s kapatıldı.', ['s' => $name])).' '.__('PHP :version kullanan siteler yeniden yüklendi.', ['version' => $this->version]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function install(NoneCore $core, string $package): void
    {
        $this->job($core, $package, 'install');
    }

    public function askRemove(string $package): void
    {
        $this->removing = $package;
    }

    public function remove(NoneCore $core): void
    {
        $p = $this->removing;
        $this->removing = null;
        if ($p) {
            $this->job($core, $p, 'remove');
        }
    }

    private function job(NoneCore $core, string $package, string $action): void
    {
        try {
            $core->call('php.extension.set', ['version' => $this->version, 'package' => $package, 'action' => $action]);
            $this->jobRunning = true;
            $this->lastJob = $package;
            $this->dispatch('toast', type: 'ok', message: ($action === 'install' ? __('Kuruluyor: ') : __('Kaldırılıyor: ')).$this->short($package));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function short(string $pkg): string
    {
        return preg_replace('/^php\d+-php-(pecl-)?/', '', $pkg);
    }

    /** Türkçe açıklama (config/php-extensions.php); yoksa null */
    public static function info(string $short): ?array
    {
        $key = preg_replace('/^pecl-/', '', $short);

        return config('php-extensions.'.$key);
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $list = collect($this->packages)
            ->map(fn ($p) => $p + ['tr' => self::info($p['short'])[0] ?? null, 'popular' => (bool) (self::info($p['short'])['p'] ?? false)])
            ->when($this->show === 'installed', fn ($c) => $c->where('installed', true))
            ->when($this->show === 'popular', fn ($c) => $c->filter(fn ($p) => $p['popular'] || $p['installed'])->sortByDesc('popular'))
            ->when($q !== '', fn ($c) => $c->filter(fn ($p) => str_contains($p['short'], $q) || str_contains(mb_strtolower((string) $p['summary']), $q)
                || str_contains(mb_strtolower((string) $p['tr'], 'UTF-8'), $q)
                || collect($p['extensions'])->contains(fn ($e) => str_contains($e['name'], $q))))
            ->values();

        return view('livewire.php.extensions', [
            'list' => $list,
            'counts' => [
                'installed' => collect($this->packages)->where('installed', true)->count(),
                'popular' => collect($this->packages)->filter(fn ($p) => $p['installed'] || (self::info($p['short'])['p'] ?? false))->count(),
                'all' => count($this->packages),
            ],
        ]);
    }
}
