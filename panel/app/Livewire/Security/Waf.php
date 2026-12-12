<?php

namespace App\Livewire\Security;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Web uygulama güvenlik duvarı (karar #103): ModSecurity v3 + OWASP CRS. Genel mod (kapalı / izle / engelle),
 * hassasiyet ve eşik; site bazında mod ve kural istisnaları; olay listesinden "bu kuralı bu sitede kapat".
 */
#[Layout('layouts::app')]
class Waf extends Component
{
    #[Url(as: 'site', except: '')]
    public string $filter = '';

    public array $status = [];
    public array $sites = [];
    public array $events = [];
    public ?array $comp = null;
    public ?string $error = null;

    public string $mode = 'detect';
    public int $paranoia = 1;
    public int $threshold = 5;
    public bool $wordpress = true;

    public array $addRule = [];
    public ?array $confirm = null; // ['host' => .., 'id' => ..]

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        $s = $this->status['settings'] ?? [];
        $this->mode = $s['mode'] ?? 'detect';
        $this->paranoia = (int) ($s['paranoia'] ?? 1);
        $this->threshold = (int) ($s['threshold'] ?? 5);
        $this->wordpress = (bool) ($s['wordpress'] ?? true);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->status = $core->call('waf.status', timeout: 30);
            $this->comp = collect($core->call('component.list', timeout: 30)['components'] ?? [])->firstWhere('key', 'waf');
            if ($this->status['installed'] ?? false) {
                $this->sites = $core->call('waf.sites', timeout: 30);
                $this->events = $core->call('waf.events', ['host' => $this->filter, 'limit' => 150], timeout: 60);
            }
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function updatedFilter(NoneCore $core): void
    {
        $this->load($core);
    }

    public function build(NoneCore $core): void
    {
        try {
            $core->call('component.install', ['key' => 'waf'], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Derleme başladı (5–10 dakika); bu sayfada ilerlemesini görebilirsin.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function save(NoneCore $core): void
    {
        $this->validate([
            'mode' => 'required|in:off,detect,on',
            'paranoia' => 'required|integer|in:1,2',
            'threshold' => 'required|integer|in:5,7,10,15',
        ]);
        try {
            $core->call('waf.settings', ['mode' => $this->mode, 'paranoia' => $this->paranoia, 'threshold' => $this->threshold, 'wordpress' => $this->wordpress], timeout: 90);
            $this->dispatch('toast', type: 'ok', message: __('WAF ayarları uygulandı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function siteMode(NoneCore $core, string $host, string $mode): void
    {
        $this->siteCall($core, ['host' => $host, 'mode' => $mode], __('Site ayarı uygulandı.'));
    }

    public function addExclusion(NoneCore $core, string $host): void
    {
        $id = trim((string) ($this->addRule[$host] ?? ''));
        if (! preg_match('/^[1-9][0-9]{5}$/', $id)) {
            $this->dispatch('toast', type: 'error', message: __('Kural numarası 6 haneli olmalı (ör. 942100).'));

            return;
        }
        $this->siteCall($core, ['host' => $host, 'add' => $id], __('Kural bu sitede kapatıldı.'));
        $this->addRule[$host] = '';
    }

    public function removeExclusion(NoneCore $core, string $host, int $id): void
    {
        $site = collect($this->sites)->firstWhere('host', $host);
        $list = array_values(array_filter($site['exclude'] ?? [], fn ($x) => (int) $x !== $id));
        $this->siteCall($core, ['host' => $host, 'exclude' => array_map('strval', $list)], __('Kural yeniden açıldı.'));
    }

    public function askExclude(string $host, int $id): void
    {
        $this->confirm = ['host' => $host, 'id' => $id];
    }

    public function doExclude(NoneCore $core): void
    {
        $c = $this->confirm;
        $this->confirm = null;
        if ($c) {
            $this->siteCall($core, ['host' => $c['host'], 'add' => (string) $c['id']], __('Kural bu sitede kapatıldı.'));
        }
    }

    private function siteCall(NoneCore $core, array $params, string $ok): void
    {
        try {
            $core->call('waf.site.set', $params, timeout: 90);
            $this->dispatch('toast', type: 'ok', message: $ok);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.security.waf')->title(__('Web güvenlik duvarı'));
    }
}
