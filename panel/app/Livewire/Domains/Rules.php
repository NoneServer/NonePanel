<?php

namespace App\Livewire\Domains;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Web sunucusu kuralları (karar #71): alan adı başına hazır seçenekler + özel nginx yönergeleri. */
#[Layout('layouts::app')]
class Rules extends Component
{
    #[Url(as: 'alan', except: '')]
    public string $host = '';

    public array $rows = [];
    public ?string $error = null;

    public bool $staticCache = false;
    public bool $securityHeaders = false;
    public bool $blockXmlrpc = false;
    public ?int $uploadMb = null;
    public string $denyIps = '';
    public string $custom = '';
    public bool $dirty = false;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        if ($this->host === '' || ! $this->owner($this->host)) {
            $this->host = collect($this->rows)->flatMap(fn ($a) => collect($a['domains'])->pluck('name'))->first() ?? '';
        }
        $this->fillForm();
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->rows = $core->call('domain.list')['accounts'];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function owner(string $host): ?array
    {
        foreach ($this->rows as $a) {
            if (collect($a['domains'])->contains('name', $host)) {
                return $a;
            }
        }

        return null;
    }

    private function fillForm(): void
    {
        $r = $this->owner($this->host)['rules'][$this->host] ?? [];
        $this->staticCache = (bool) ($r['static_cache'] ?? false);
        $this->securityHeaders = (bool) ($r['security_headers'] ?? false);
        $this->blockXmlrpc = (bool) ($r['block_xmlrpc'] ?? false);
        $this->uploadMb = ($r['upload_mb'] ?? 0) ?: null;
        $this->denyIps = implode("\n", $r['deny_ips'] ?? []);
        $this->custom = $r['custom'] ?? '';
        $this->dirty = false;
        $this->resetErrorBag();
    }

    public function updatedHost(): void
    {
        $this->fillForm();
    }

    public function updated($name): void
    {
        if ($name !== 'host') {
            $this->dirty = true;
        }
    }

    public function save(NoneCore $core): void
    {
        $a = $this->owner($this->host);
        if (! $a) {
            return;
        }
        $this->validate([
            'uploadMb' => ['nullable', 'integer', 'min:1', 'max:2048'],
            'denyIps' => ['nullable', 'string', 'max:10000'],
            'custom' => ['nullable', 'string', 'max:8192'],
        ], [], ['uploadMb' => __('yükleme sınırı'), 'denyIps' => __('engellenen IP\'ler'), 'custom' => __('özel kurallar')]);
        $ips = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $this->denyIps))));
        try {
            $r = $core->call('domain.rules.set', ['username' => $a['username'], 'host' => $this->host, 'rules' => [
                'static_cache' => $this->staticCache, 'security_headers' => $this->securityHeaders, 'block_xmlrpc' => $this->blockXmlrpc,
                'upload_mb' => (int) $this->uploadMb, 'deny_ips' => $ips, 'custom' => $this->custom,
            ]], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __(':d için web sunucusu kuralları uygulandı.', ['d' => $this->host]));
            $this->load($core);
            $this->fillForm();
        } catch (NoneCoreException $e) {
            $field = str_contains($e->getMessage(), 'IP') ? 'denyIps' : (preg_match('/yükleme|upload/i', $e->getMessage()) ? 'uploadMb' : 'custom');
            $this->addError($field, $e->getMessage());
        }
    }

    public function revert(): void
    {
        $this->fillForm();
    }

    public function render()
    {
        $hosts = collect($this->rows)->flatMap(fn ($a) => collect($a['domains'])->map(fn ($d) => ['name' => $d['name'], 'username' => $a['username'],
            'set' => ! empty($a['rules'][$d['name']])]));

        return view('livewire.domains.rules', ['hosts' => $hosts, 'acc' => $this->owner($this->host)])->title(__('Web sunucusu kuralları'));
    }
}
