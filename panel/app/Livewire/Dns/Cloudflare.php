<?php

namespace App\Livewire\Dns;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Cloudflare entegrasyonu: API anahtarları, bölge bağlama, eşitleme, bölge ayarları, gerçek IP (karar #88). */
#[Layout('layouts::app')]
class Cloudflare extends Component
{
    public array $st = [];
    public ?string $error = null;

    public bool $addingToken = false;
    public string $tLabel = 'Cloudflare';
    public string $tToken = '';

    public bool $linking = false;
    public string $linkToken = '';
    public array $cfZones = [];

    public ?string $settingsZone = null;
    public array $zs = [];

    public ?string $unlinking = null;
    public ?string $removingToken = null;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->st = $core->call('cf.status', timeout: 30);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function addToken(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            $r = $core->call('cf.token.add', ['label' => trim($this->tLabel), 'token' => trim($this->tToken)], timeout: 90);
            $this->addingToken = false;
            $this->tToken = '';
            $this->dispatch('toast', type: 'ok', message: __('Anahtar doğrulandı: :n bölge görünüyor.', ['n' => $r['zones'] ?? 0]));
            $this->load($core);
        } catch (NoneCoreException $e) {
            $this->addError('token', $e->getMessage());
        }
    }

    public function removeToken(NoneCore $core): void
    {
        try {
            $core->call('cf.token.remove', ['id' => $this->removingToken], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Anahtar kaldırıldı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->removingToken = null;
        $this->load($core);
    }

    public function openLink(NoneCore $core): void
    {
        $this->resetErrorBag();
        $this->linkToken = $this->st['tokens'][0]['id'] ?? '';
        $this->linking = true;
        $this->loadZones($core);
    }

    public function updatedLinkToken(NoneCore $core): void
    {
        $this->loadZones($core);
    }

    public function loadZones(NoneCore $core): void
    {
        $this->cfZones = [];
        if ($this->linkToken === '') {
            return;
        }
        try {
            $this->cfZones = $core->call('cf.zones', ['token_id' => $this->linkToken], timeout: 90)['zones'] ?? [];
        } catch (NoneCoreException $e) {
            $this->addError('link', $e->getMessage());
        }
    }

    public function link(NoneCore $core, string $zone, bool $create = false): void
    {
        $this->resetErrorBag();
        try {
            $r = $core->call('cf.link', ['zone' => $zone, 'token_id' => $this->linkToken, 'create' => $create], timeout: 300);
            $this->linking = false;
            $msg = __(':z Cloudflare\'e bağlandı (:n değişiklik gönderildi).', ['z' => $zone, 'n' => $r['changes'] ?? 0]);
            $this->dispatch('toast', type: empty($r['sync_error']) ? 'ok' : 'error', message: empty($r['sync_error']) ? $msg : $msg.' '.$r['sync_error']);
            $this->load($core);
        } catch (NoneCoreException $e) {
            $this->addError('link', $e->getMessage());
        }
    }

    public function sync(NoneCore $core, string $zone): void
    {
        try {
            $r = $core->call('cf.sync', ['zone' => $zone], timeout: 300);
            $this->dispatch('toast', type: 'ok', message: ($r['changes'] ?? 0) ? __(':n değişiklik Cloudflare\'e gönderildi.', ['n' => $r['changes']]) : __('Cloudflare zaten güncel.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function unlink(NoneCore $core): void
    {
        try {
            $core->call('cf.unlink', ['zone' => $this->unlinking], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Bağlantı kesildi.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->unlinking = null;
        $this->load($core);
    }

    public function openSettings(NoneCore $core, string $zone): void
    {
        $this->resetErrorBag();
        $this->settingsZone = $zone;
        $this->zs = [];
        try {
            $this->zs = $core->call('cf.settings.get', ['zone' => $zone], timeout: 90)['settings'] ?? [];
        } catch (NoneCoreException $e) {
            $this->addError('settings', $e->getMessage());
        }
    }

    public function setSetting(NoneCore $core, string $key, string $value): void
    {
        $this->resetErrorBag();
        try {
            $core->call('cf.settings.set', ['zone' => $this->settingsZone, 'key' => $key, 'value' => $value], timeout: 60);
            $this->zs[$key] = $value;
            $this->dispatch('toast', type: 'ok', message: __('Cloudflare ayarı değiştirildi.'));
        } catch (NoneCoreException $e) {
            $this->addError('settings', $e->getMessage());
        }
    }

    public function purge(NoneCore $core): void
    {
        try {
            $core->call('cf.purge', ['zone' => $this->settingsZone], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __('Cloudflare önbelleği temizlendi.'));
        } catch (NoneCoreException $e) {
            $this->addError('settings', $e->getMessage());
        }
    }

    public function setRealIP(NoneCore $core, bool $on): void
    {
        try {
            $core->call('cf.realip.set', ['enabled' => $on], timeout: 120);
            $this->dispatch('toast', type: 'ok', message: $on ? __('Gerçek ziyaretçi IP\'si açıldı.') : __('Gerçek ziyaretçi IP\'si kapatıldı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function closeModals(): void
    {
        $this->addingToken = false;
        $this->linking = false;
        $this->settingsZone = null;
        $this->unlinking = null;
        $this->removingToken = null;
    }

    public function render()
    {
        return view('livewire.dns.cloudflare')->title(__('Cloudflare'));
    }
}
