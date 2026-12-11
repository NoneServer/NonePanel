<?php

namespace App\Livewire\Dns;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Tek bir DNS bölgesinin kayıtları (karar #81). */
#[Layout('layouts::app')]
class Zone extends Component
{
    public string $zone = '';
    public array $data = [];
    public ?array $check = null;
    public ?string $error = null;
    public string $filter = '';

    /** record | delete | presets | reset */
    public ?string $modal = null;
    public bool $editing = false;
    public string $mName = '@';
    public string $mType = 'A';
    public int $mTtl = 3600;
    public string $mValues = '';
    public ?array $target = null;
    public string $confirm = '';

    public const TYPES = ['A', 'AAAA', 'CNAME', 'MX', 'TXT', 'SRV', 'CAA', 'NS'];
    public const TTLS = [300 => '5 dakika', 900 => '15 dakika', 3600 => '1 saat', 14400 => '4 saat', 86400 => '1 gün'];

    public function mount(NoneCore $core, string $zone): void
    {
        $this->zone = mb_strtolower($zone);
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->data = $core->call('dns.zone.get', ['zone' => $this->zone], timeout: 30);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->data = [];
            $this->error = $e->getMessage();
        }
    }

    /** Cloudflare turuncu bulut (proxy) aç/kapa (karar #88) */
    public function toggleProxy(NoneCore $core, string $name, string $type): void
    {
        $cfz = $this->data['cloudflare'] ?? null;
        if (! $cfz) {
            return;
        }
        $on = ! in_array($name.'|'.$type, $cfz['proxied'] ?? [], true);
        try {
            $core->call('cf.proxy.set', ['zone' => $this->zone, 'name' => $name, 'type' => $type, 'proxied' => $on], timeout: 120);
            $this->dispatch('toast', type: 'ok', message: $on ? __(':n Cloudflare proxy\'si açıldı.', ['n' => $name]) : __(':n Cloudflare proxy\'si kapatıldı.', ['n' => $name]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    /** alan adının internette nereyi gösterdiği (sayfa açılınca, arka planda) */
    public function runCheck(NoneCore $core): void
    {
        try {
            $this->check = $core->call('dns.check', ['zone' => $this->zone], timeout: 30);
        } catch (NoneCoreException) {
            $this->check = ['error' => true];
        }
    }

    public function open(string $modal, int $i = -1): void
    {
        $this->resetErrorBag();
        $this->reset('target', 'confirm', 'mValues');
        $this->editing = false;
        $this->mName = '@';
        $this->mType = 'A';
        $this->mTtl = 3600;
        if (in_array($modal, ['record', 'delete'], true) && $i >= 0) {
            $r = $this->data['rrsets'][$i] ?? null;
            if (! $r || ! $r['editable']) {
                return;
            }
            $this->target = $r;
            if ($modal === 'record') {
                $this->editing = true;
                $this->mName = $r['name'];
                $this->mType = $r['type'];
                $this->mTtl = (int) $r['ttl'];
                $this->mValues = implode("\n", $r['records']);
            }
        }
        $this->modal = $modal;
    }

    public function close(): void
    {
        $this->reset('modal', 'target', 'confirm', 'editing');
    }

    private function set(NoneCore $core, string $name, string $type, int $ttl, array $records): void
    {
        $core->call('dns.rrset.set', ['zone' => $this->zone, 'name' => $name, 'type' => $type, 'ttl' => $ttl, 'records' => array_values($records)], timeout: 60);
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        $this->validate([
            'mName' => ['required', 'max:200'],
            'mType' => ['required', 'in:'.implode(',', self::TYPES)],
            'mTtl' => ['required', 'integer', 'between:60,604800'],
            'mValues' => ['required', 'max:20000'],
        ], [], ['mName' => __('ad'), 'mType' => __('tür'), 'mTtl' => 'TTL', 'mValues' => __('değer')]);
        $values = array_values(array_filter(array_map('trim', preg_split('/\R/', $this->mValues)), fn ($v) => $v !== ''));
        try {
            // ad ya da tür değiştiyse eski kayıt kümesi kalkar
            if ($this->editing && $this->target && ($this->target['name'] !== trim($this->mName) || $this->target['type'] !== $this->mType)) {
                $this->set($core, trim($this->mName), $this->mType, $this->mTtl, $values);
                $this->set($core, $this->target['name'], $this->target['type'], (int) $this->target['ttl'], []);
            } else {
                $this->set($core, trim($this->mName), $this->mType, $this->mTtl, $values);
            }
            $this->dispatch('toast', type: 'ok', message: __('Kayıt kaydedildi.'));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError('mValues', $e->getMessage());
        }
        $this->load($core);
    }

    public function remove(NoneCore $core): void
    {
        if (! $this->target) {
            return;
        }
        try {
            $this->set($core, $this->target['name'], $this->target['type'], (int) $this->target['ttl'], []);
            $this->dispatch('toast', type: 'ok', message: __('Kayıt silindi.'));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError('confirm', $e->getMessage());
        }
        $this->load($core);
    }

    /** mevcut kayıt kümesinin değerleri (PowerDNS biçiminde değil, gösterim biçiminde) */
    private function current(string $name, string $type): array
    {
        foreach ($this->data['rrsets'] ?? [] as $r) {
            if ($r['name'] === $name && $r['type'] === $type) {
                return $r['records'];
            }
        }

        return [];
    }

    public function applyPreset(NoneCore $core, string $key): void
    {
        $p = config('dns-presets.'.$key);
        if (! $p) {
            return;
        }
        $ip = $this->check['server_ip'] ?? request()->server('SERVER_ADDR');
        $tr = ['{domain}' => $this->zone, '{ip}' => (string) $ip, '{mx365}' => str_replace('.', '-', $this->zone)];
        try {
            foreach ($p['sets'] as $s) {
                $name = $s['name'];
                $type = $s['type'];
                if (isset($s['merge_spf']) || isset($s['replace_spf'])) {
                    $txt = $this->current($name, 'TXT');
                    $other = array_values(array_filter($txt, fn ($t) => ! str_starts_with(strtolower($t), 'v=spf1')));
                    $spf = collect($txt)->first(fn ($t) => str_starts_with(strtolower($t), 'v=spf1'));
                    if (isset($s['replace_spf'])) {
                        $spf = $s['replace_spf'];
                    } else {
                        $inc = $s['merge_spf'];
                        if (! $spf) {
                            $spf = 'v=spf1 a mx '.$inc.' ~all';
                        } elseif (! str_contains($spf, $inc)) {
                            $spf = preg_match('/\s[~\-?+]all\s*$/', $spf) ? preg_replace('/\s([~\-?+]all)\s*$/', ' '.$inc.' $1', $spf) : $spf.' '.$inc;
                        }
                    }
                    $this->set($core, $name, 'TXT', 3600, array_merge($other, [$spf]));

                    continue;
                }
                $this->set($core, $name, $type, 3600, array_map(fn ($r) => strtr($r, $tr), $s['records']));
            }
            $this->dispatch('toast', type: 'ok', message: __(':p kayıtları uygulandı.', ['p' => __($p['label'])]));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function resetZone(NoneCore $core): void
    {
        if (trim($this->confirm) !== $this->zone) {
            $this->addError('confirm', __('Onaylamak için alan adını aynen yaz.'));

            return;
        }
        try {
            $core->call('dns.zone.reset', ['zone' => $this->zone], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __('Bölge şablondan yeniden kuruldu; eski kayıtlar yedeklendi.'));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError('confirm', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $f = mb_strtolower(trim($this->filter));
        $rows = collect($this->data['rrsets'] ?? [])->map(fn ($r, $i) => $r + ['i' => $i])
            ->when($f !== '', fn ($c) => $c->filter(fn ($r) => str_contains(mb_strtolower($r['fqdn'].' '.$r['type'].' '.implode(' ', $r['records'])), $f)))->values();

        return view('livewire.dns.zone', ['rows' => $rows])->title($this->zone.' · DNS');
    }
}
