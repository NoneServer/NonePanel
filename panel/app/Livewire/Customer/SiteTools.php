<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Site başına IP engelleme ve özel hata sayfaları (karar #130). Diğer web sunucusu kurallarına dokunmaz. */
#[Layout('layouts::user')]
class SiteTools extends Component
{
    #[Url(as: 'site')]
    public string $host = '';

    public array $hosts = [];
    public string $ips = '';
    public array $pages = ['403' => '', '404' => '', '500' => '', '502' => '', '503' => ''];
    public ?string $error = null;

    public function mount(CustomerCore $core): void
    {
        $this->load($core);
    }

    public function updatedHost(): void
    {
        $this->load(app(CustomerCore::class));
    }

    public function load(CustomerCore $core): void
    {
        try {
            $acc = $core->account();
            $this->hosts = collect($acc['domains'] ?? [])->pluck('name')->prepend($acc['domain'] ?? '')->filter()->unique()->values()->all();
            if (! in_array($this->host, $this->hosts, true)) {
                $this->host = $this->hosts[0] ?? '';
            }
            $r = $acc['rules'][$this->host] ?? [];
            $this->ips = implode("\n", $r['deny_ips'] ?? []);
            foreach (array_keys($this->pages) as $c) {
                $this->pages[$c] = (string) ($r['error_pages'][$c] ?? '');
            }
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function saveIps(CustomerCore $core): void
    {
        $this->resetErrorBag();
        $list = collect(preg_split('/[\s,;]+/', $this->ips))->map(fn ($x) => trim($x))->filter()->values()->all();
        try {
            $core->call('domain.rules.patch', ['host' => $this->host, 'deny_ips' => $list], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: $list ? __(':n adres engellendi.', ['n' => count($list)]) : __('IP engelleri kaldırıldı.'));
            $this->load($core);
        } catch (NoneCoreException $e) {
            $this->addError('ips', $e->getMessage());
        }
    }

    public function savePages(CustomerCore $core): void
    {
        $this->resetErrorBag();
        $pages = collect($this->pages)->map(fn ($p) => trim((string) $p))->filter()->all();
        try {
            $core->call('domain.rules.patch', ['host' => $this->host, 'error_pages' => (object) $pages], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __('Hata sayfaları kaydedildi.'));
            $this->load($core);
        } catch (NoneCoreException $e) {
            $this->addError('pages', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.customer.site-tools')->title(__('IP engelleme ve hata sayfaları'));
    }
}
