<?php

namespace App\Livewire\Ips;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Models\Account;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('IP adresleri')]
class Index extends Component
{
    use VerifiesTwoFactor;

    public array $ips = [];
    public array $interfaces = [];
    public ?string $error = null;

    /** add | remove | type | assign */
    public ?string $modal = null;
    public string $target = '';

    public string $address = '';
    public string $prefix = '';
    public string $iface = '';
    public string $type = 'shared';
    public string $note = '';
    public bool $keepOnSystem = false;
    public array $assignTo = [];
    public string $otp = '';

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $r = $core->call('ip.list');
            $this->ips = $r['ips'];
            $this->interfaces = $r['interfaces'] ?? [];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function find(string $addr): ?array
    {
        return collect($this->ips)->firstWhere('address', $addr);
    }

    public function open(string $modal, string $target = ''): void
    {
        $this->resetErrorBag();
        $this->reset('address', 'note', 'keepOnSystem', 'assignTo', 'otp');
        $this->modal = $modal;
        $this->target = $target;
        $ip = $this->find($target);
        if ($modal === 'add') {
            $main = collect($this->ips)->firstWhere('main', true);
            $this->iface = $main['iface'] ?? ($this->interfaces[0] ?? '');
            $this->prefix = (string) ($main['prefix'] ?? 24);
            $this->type = 'shared';
        } elseif ($ip) {
            $this->type = $ip['type'];
            $this->note = $ip['note'] ?? '';
            $this->assignTo = $ip['accounts'] ?? [];
        }
    }

    public function updatedAddress(): void
    {
        // IPv6 yazılınca önek önerisi değişsin
        if (str_contains($this->address, ':') && (int) $this->prefix <= 32) {
            $this->prefix = '64';
        } elseif (! str_contains($this->address, ':') && (int) $this->prefix > 32) {
            $this->prefix = '24';
        }
    }

    public function close(): void
    {
        $this->reset('modal', 'target', 'otp');
    }

    public function adopt(NoneCore $core, string $addr): void
    {
        try {
            $core->call('ip.add', ['address' => $addr, 'type' => 'shared']);
            $this->dispatch('toast', type: 'ok', message: __(':addr havuza alındı.', ['addr' => $addr]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            switch ($this->modal) {
                case 'add':
                    $this->validate([
                        'address' => ['required', 'ip'],
                        'prefix' => ['required', 'integer', 'between:8,128'],
                        'iface' => ['required', 'in:'.implode(',', $this->interfaces)],
                        'type' => ['in:shared,dedicated'],
                        'note' => ['nullable', 'string', 'max:80'],
                        'otp' => ['required'],
                    ], [], ['address' => __('IP adresi'), 'prefix' => __('önek'), 'iface' => __('arayüz'), 'otp' => __('doğrulama kodu')]);
                    if (! $this->verifyOtp($this->otp)) {
                        return;
                    }
                    $r = $core->call('ip.add', ['address' => trim($this->address), 'prefix' => (int) $this->prefix, 'iface' => $this->iface, 'type' => $this->type, 'note' => $this->note], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: ! empty($r['adopted']) ? __(':address sunucuda zaten vardı; havuza alındı.', ['address' => $r['address']]) : "{$r['address']} sunucuya eklendi.");
                    break;

                case 'remove':
                    $this->validate(['otp' => ['required']], [], ['otp' => __('doğrulama kodu')]);
                    if (! $this->verifyOtp($this->otp)) {
                        return;
                    }
                    $r = $core->call('ip.remove', ['address' => $this->target, 'keep_on_system' => $this->keepOnSystem], timeout: 60);
                    $this->dispatch('toast', type: $r['warnings'] ? 'error' : 'ok', message: $r['warnings'] ? __('Havuzdan çıkarıldı, uyarı: ').implode(' · ', $r['warnings']) : __(':target kaldırıldı.', ['target' => $this->target]));
                    break;

                case 'type':
                    $this->validate(['type' => ['in:shared,dedicated'], 'note' => ['nullable', 'string', 'max:80']]);
                    $core->call('ip.set', ['address' => $this->target, 'type' => $this->type, 'note' => $this->note], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __('IP ayarları kaydedildi.'));
                    break;

                case 'assign':
                    $ip = $this->find($this->target);
                    $valid = Account::pluck('username')->all();
                    $want = array_values(array_intersect($this->assignTo, $valid));
                    if (($ip['type'] ?? '') === 'dedicated' && count($want) > 1) {
                        $this->addError('assignTo', __('Özel IP yalnızca bir hesaba atanabilir.'));

                        return;
                    }
                    $current = $ip['accounts'] ?? [];
                    $target = ($ip['main'] ?? false) ? '' : $this->target;
                    foreach (array_diff($current, $want) as $u) {
                        $core->call('ip.assign', ['username' => $u, 'address' => ''], timeout: 60);
                    }
                    foreach (array_diff($want, $current) as $u) {
                        $core->call('ip.assign', ['username' => $u, 'address' => $target], timeout: 60);
                    }
                    $this->dispatch('toast', type: 'ok', message: __('Hesap atamaları güncellendi.'));
                    break;
            }
            $this->close();
        } catch (NoneCoreException $e) {
            $field = ['add' => 'address', 'remove' => 'otp', 'type' => 'type', 'assign' => 'assignTo'][$this->modal] ?? 'address';
            $this->addError($field, $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.ips.index', [
            'domains' => Account::pluck('domain', 'username'),
        ]);
    }
}
