<?php

namespace App\Livewire\Dns;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** DNS ayarları (karar #81): $tab = ns (nameserver ayarları) | template (kayıt şablonu). */
#[Layout('layouts::app')]
class Settings extends Component
{
    public string $tab = 'ns';
    public ?string $error = null;
    public array $status = [];

    public array $nameservers = [];
    public string $hostmaster = '';
    public int $defaultTtl = 3600;
    public bool $autoZone = true;
    public array $template = [];

    public const TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA'];

    public function mount(NoneCore $core, string $tab = 'ns'): void
    {
        $this->tab = $tab === 'template' ? 'template' : 'ns';
        try {
            $this->status = $core->call('dns.status', timeout: 30);
            $s = $this->status['settings'];
            $this->nameservers = array_map(fn ($n) => ['name' => $n['name'], 'ip' => $n['ip'] ?? ''], $s['nameservers']);
            $this->hostmaster = (string) $s['hostmaster'];
            $this->defaultTtl = (int) $s['default_ttl'];
            $this->autoZone = (bool) $s['auto_zone'];
            $this->template = array_map(fn ($t) => ['name' => $t['name'], 'type' => $t['type'], 'content' => $t['content'], 'ttl' => (int) ($t['ttl'] ?? 0)], $s['template']);
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function addNs(): void
    {
        if (count($this->nameservers) < 6) {
            $this->nameservers[] = ['name' => '', 'ip' => ''];
        }
    }

    public function removeNs(int $i): void
    {
        if (count($this->nameservers) > 1) {
            array_splice($this->nameservers, $i, 1);
        }
    }

    public function addRow(): void
    {
        if (count($this->template) < 50) {
            $this->template[] = ['name' => '@', 'type' => 'A', 'content' => '{ip}', 'ttl' => 0];
        }
    }

    public function removeRow(int $i): void
    {
        array_splice($this->template, $i, 1);
    }

    public function defaults(): void
    {
        $this->template = [
            ['name' => '@', 'type' => 'A', 'content' => '{ip}', 'ttl' => 0],
            ['name' => 'www', 'type' => 'CNAME', 'content' => '{domain}.', 'ttl' => 0],
            ['name' => 'mail', 'type' => 'A', 'content' => '{ip}', 'ttl' => 0],
            ['name' => '@', 'type' => 'MX', 'content' => '10 mail.{domain}.', 'ttl' => 0],
            ['name' => '@', 'type' => 'TXT', 'content' => 'v=spf1 a mx ~all', 'ttl' => 0],
            ['name' => '_dmarc', 'type' => 'TXT', 'content' => 'v=DMARC1; p=none', 'ttl' => 0],
        ];
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            $core->call('dns.settings.set', [
                'nameservers' => array_values(array_map(fn ($n) => ['name' => trim($n['name']), 'ip' => trim($n['ip'])], $this->nameservers)),
                'hostmaster' => trim($this->hostmaster),
                'default_ttl' => $this->defaultTtl,
                'auto_zone' => $this->autoZone,
                'template' => array_values(array_map(fn ($t) => ['name' => trim($t['name']), 'type' => $t['type'], 'content' => trim($t['content']), 'ttl' => (int) $t['ttl']], $this->template)),
                'saved' => true,
            ], timeout: 30);
            \Illuminate\Support\Facades\Cache::forget('np.dash.ns');
            $this->dispatch('toast', type: 'ok', message: __('DNS ayarları kaydedildi. Yeni bölgeler bu ayarlarla oluşturulur.'));
        } catch (NoneCoreException $e) {
            $this->addError('save', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.dns.settings')->title($this->tab === 'template' ? __('Kayıt şablonu') : __('Nameserver ayarları'));
    }
}
