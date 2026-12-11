<?php

namespace App\Livewire\Security;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Kara liste ve beyaz liste (karar #76). $kind: block | allow */
#[Layout('layouts::app')]
class Lists extends Component
{
    use VerifiesTwoFactor;

    public string $kind = 'block';
    public array $items = [];
    public ?string $error = null;
    public string $q = '';

    public bool $adding = false;
    public string $entries = '';
    public string $note = '';
    public int $hours = 0;
    public string $otp = '';

    public const DURATIONS = [1 => '1 saat', 24 => '1 gün', 168 => '7 gün', 720 => '30 gün', 0 => 'Kalıcı'];

    /** @var array<string,string> ağ → ülke kodu */
    public array $countries = [];

    public function mount(NoneCore $core, string $kind = 'block'): void
    {
        $this->kind = $kind === 'allow' ? 'allow' : 'block';
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $st = $core->call('fw.status', timeout: 60);
            $this->items = $st[$this->kind] ?? [];
            $this->countries = [];
            if ($this->items) {
                try {
                    $this->countries = $core->call('geo.lookup', ['ips' => array_slice(array_column($this->items, 'net'), 0, 1000)], timeout: 30);
                } catch (NoneCoreException) {
                }
            }
            $this->error = ($st['active'] ?? false) ? null : __('Güvenlik duvarı (firewalld) çalışmıyor.');
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function openAdd(): void
    {
        $this->resetErrorBag();
        $this->reset('entries', 'note', 'otp');
        $this->hours = 0;
        $this->adding = true;
    }

    public function close(): void
    {
        $this->adding = false;
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        $this->validate([
            'entries' => ['required', 'max:20000'],
            'note' => ['nullable', 'max:120'],
            'hours' => ['integer', 'in:'.implode(',', array_keys(self::DURATIONS))],
        ], [], ['entries' => __('adresler'), 'note' => __('not')]);
        $list = array_values(array_filter(array_map('trim', preg_split('/[\s,;]+/', $this->entries))));
        if (count($list) > 500) {
            $this->addError('entries', __('Tek seferde en fazla 500 adres eklenebilir.'));

            return;
        }
        // beyaz liste bütün portları açar: 2FA kodu iste
        if ($this->kind === 'allow') {
            $this->validate(['otp' => ['required']], [], ['otp' => __('doğrulama kodu')]);
            if (! $this->verifyOtp($this->otp)) {
                return;
            }
        }
        $params = ['entries' => $list, 'note' => trim($this->note), 'client_ip' => request()->ip()];
        if ($this->kind === 'block') {
            $params['hours'] = $this->hours;
        }
        try {
            $r = $core->call('fw.'.$this->kind.'.add', $params, timeout: 120);
            $n = count($r['added'] ?? []);
            $this->dispatch('toast', type: 'ok', message: $this->kind === 'block'
                ? __(':n adres kara listeye eklendi.', ['n' => $n])
                : __(':n adres beyaz listeye eklendi.', ['n' => $n]));
            $this->adding = false;
        } catch (NoneCoreException $e) {
            $this->addError('entries', $e->getMessage());
        }
        $this->load($core);
    }

    public function remove(NoneCore $core, string $net): void
    {
        try {
            $core->call('fw.'.$this->kind.'.remove', ['net' => $net], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __(':n listeden çıkarıldı.', ['n' => $net]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $rows = collect($this->items)->sortByDesc('added')
            ->when($q !== '', fn ($c) => $c->filter(fn ($x) => str_contains(mb_strtolower($x['net'].' '.($x['note'] ?? '')), $q)))->values();

        return view('livewire.security.lists', ['rows' => $rows, 'myIp' => request()->ip()])
            ->title($this->kind === 'block' ? __('Kara liste') : __('Beyaz liste'));
    }
}
