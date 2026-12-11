<?php

namespace App\Livewire\Security;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use App\Support\Country;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Ülke engelleme ve GeoIP veritabanı (karar #85). */
#[Layout('layouts::app')]
class Geo extends Component
{
    public array $st = [];
    public ?string $error = null;

    public string $mode = 'off';
    public string $scope = 'admin';
    public array $countries = [];
    public bool $autoUpdate = true;
    public string $q = '';

    public function mount(NoneCore $core): void
    {
        $this->load($core, true);
    }

    public function load(NoneCore $core, bool $fill = false): void
    {
        try {
            $this->st = $core->call('geo.status', ['ip' => request()->ip()], timeout: 30);
            $this->error = null;
            if ($fill) {
                $s = $this->st['settings'];
                $this->mode = $s['mode'];
                $this->scope = $s['scope'];
                $this->countries = $s['countries'] ?? [];
                $this->autoUpdate = (bool) $s['auto_update'];
            }
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function toggle(string $cc): void
    {
        if (! preg_match('/^[A-Z]{2}$/', $cc)) {
            return;
        }
        $this->countries = in_array($cc, $this->countries, true)
            ? array_values(array_diff($this->countries, [$cc]))
            : [...$this->countries, $cc];
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            $core->call('geo.settings.set', [
                'mode' => $this->mode,
                'scope' => $this->scope,
                'countries' => array_values($this->countries),
                'auto_update' => $this->autoUpdate,
                'client_ip' => request()->ip(),
            ], timeout: 300);
            $this->dispatch('toast', type: 'ok', message: __('Ülke engelleme ayarları kaydedildi.'));
        } catch (NoneCoreException $e) {
            $this->addError('save', $e->getMessage());
        }
        $this->load($core);
    }

    public function update(NoneCore $core): void
    {
        try {
            $m = $core->call('geo.update', timeout: 300);
            $this->dispatch('toast', type: 'ok', message: __('Ülke veritabanı güncel (:m).', ['m' => $m['month'] ?? '']));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $all = Country::names(array_keys($this->st['meta']['countries'] ?? []));
        $q = mb_strtolower(trim($this->q));
        $list = $q === '' ? $all : array_filter($all, fn ($n, $c) => str_contains(mb_strtolower($n.' '.$c), $q), ARRAY_FILTER_USE_BOTH);

        return view('livewire.security.geo', [
            'list' => $list,
            'selected' => Country::names($this->countries),
            'myIp' => request()->ip(),
            'myCountry' => Country::name($this->st['client_country'] ?? ''),
        ])->title(__('Ülke engelleme'));
    }
}
