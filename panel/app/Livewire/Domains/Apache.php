<?php

namespace App\Livewire\Domains;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Apache uyumluluk modu (karar #109): .htaccess gereken siteler alan adı bazında hesabın kendi Apache'sine alınır.
 * .htaccess denetimi/düzeltmesi ve hazır kurallar. Müşteri paneli alt sınıfı kullanır (Customer\Apache);
 * NoneCore orada CustomerCore'dur: hesap zorla oturumdaki hesap.
 */
#[Layout('layouts::app')]
class Apache extends Component
{
    #[Url(as: 'alan', except: '')]
    public string $host = '';

    public array $rows = [];
    public ?array $info = null;
    public ?array $scan = null;
    public ?string $error = null;

    public ?string $modal = null; // on | off | fix | template
    public string $tpl = '';

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        if ($this->host === '' || ! $this->owner($this->host)) {
            $this->host = collect($this->rows)->flatMap(fn ($a) => collect($a['domains'])->pluck('name'))->first() ?? '';
        }
        $this->loadInfo($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->rows = $core->call('domain.list', timeout: 30)['accounts'];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    protected function owner(string $host): ?array
    {
        foreach ($this->rows as $a) {
            if (collect($a['domains'])->contains('name', $host)) {
                return $a;
            }
        }

        return null;
    }

    private function params(array $p = []): array
    {
        return ['username' => $this->owner($this->host)['username'] ?? '', 'host' => $this->host] + $p;
    }

    public function loadInfo(NoneCore $core): void
    {
        $this->info = null;
        if ($this->host === '' || ! $this->owner($this->host)) {
            return;
        }
        try {
            $this->info = $core->call('domain.apache.get', ['username' => $this->owner($this->host)['username']], timeout: 30);
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function site(): ?array
    {
        return collect($this->info['sites'] ?? [])->firstWhere('host', $this->host);
    }

    public function updatedHost(NoneCore $core): void
    {
        $this->modal = null;
        $this->scan = null;
        $this->loadInfo($core);
    }

    public function ask(string $modal): void
    {
        if (in_array($modal, ['on', 'off', 'fix'], true)) {
            $this->modal = $modal;
        }
    }

    public function apply(NoneCore $core): void
    {
        $on = $this->modal === 'on';
        try {
            $core->call('domain.apache.set', $this->params(['on' => $on]), timeout: 120);
            $this->dispatch('toast', type: 'ok', message: $on
                ? __(':h artık Apache arkasında; .htaccess kuralları geçerli.', ['h' => $this->host])
                : __(':h yeniden doğrudan nginx ile sunuluyor.', ['h' => $this->host]));
            $this->loadInfo($core);
            if ($on && $this->scan === null) {
                $this->runScan($core);
            }
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->modal = null;
    }

    public function runScan(NoneCore $core): void
    {
        try {
            $this->scan = $core->call('domain.apache.scan', $this->params(), timeout: 90);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function fix(NoneCore $core): void
    {
        try {
            $r = $core->call('domain.apache.fix', $this->params(), timeout: 120);
            $n = count($r['changed'] ?? []);
            $this->dispatch('toast', type: 'ok', message: $n
                ? trans_choice(':n .htaccess dosyası düzeltildi; özgünleri :s uzantısıyla yanında.|:n .htaccess dosyası düzeltildi; özgünleri :s uzantısıyla yanında.', $n, ['n' => $n, 's' => $r['backup_suffix'] ?? ''])
                : __('Düzeltilecek satır yok.'));
            $this->runScan($core);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->modal = null;
    }

    public function useTemplate(NoneCore $core, string $name): void
    {
        $this->tpl = $name;
        $this->writeTemplate($core, false);
    }

    public function overwriteTemplate(NoneCore $core): void
    {
        $this->writeTemplate($core, true);
    }

    private function writeTemplate(NoneCore $core, bool $overwrite): void
    {
        if (! collect($this->info['templates'] ?? [])->contains('key', $this->tpl)) {
            return;
        }
        try {
            $r = $core->call('domain.apache.template', $this->params(['name' => $this->tpl, 'overwrite' => $overwrite]), timeout: 60);
            $this->modal = null;
            $this->dispatch('toast', type: 'ok', message: ($r['backup'] ?? '') !== ''
                ? __('Kurallar yazıldı; eski dosya :b olarak saklandı.', ['b' => basename($r['backup'])])
                : __('Kurallar :p dosyasına yazıldı.', ['p' => $r['path'] ?? '.htaccess']));
            if ($this->scan !== null) {
                $this->runScan($core);
            }
        } catch (NoneCoreException $e) {
            if ($e->errorCode === 'exists' && ! $overwrite) {
                $this->modal = 'template'; // üzerine yazma onayı

                return;
            }
            $this->modal = null;
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.domains.apache', ['customer' => false])->title(__('Apache modu'));
    }
}
