<?php

namespace App\Livewire\Php;

use App\Models\Setting;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('PHP sürümleri')]
class Versions extends Component
{
    public array $versions = [];
    public string $mode = 'full';
    public bool $busy = false;
    public ?string $error = null;
    public string $default = '';

    /** ['kind' => install|update|remove, 'version' => '8.5'] */
    public ?array $pending = null;
    public string $confirmVersion = '';

    /** Eksik sürümü kullanan hesapları taşıma: ['from' => '8.2'] */
    public ?array $moving = null;
    public string $moveTo = '';

    /** Biten işleri bir kez bildirmek için */
    public array $seenJobs = [];

    public function mount(NoneCore $core): void
    {
        $this->load($core, notify: false);
    }

    public function refreshRepo(NoneCore $core): void
    {
        $this->load($core, refresh: true);
        $this->dispatch('toast', type: 'ok', message: __('Depo bilgisi yenilendi.'));
    }

    public function load(NoneCore $core, bool $notify = true, bool $refresh = false): void
    {
        try {
            $r = $core->call('php.versions', $refresh ? ['refresh' => true] : [], timeout: 150);
            $this->versions = $r['versions'] ?? [];
            $this->mode = $r['mode'] ?? 'full';
            $this->busy = $r['busy'] ?? false;
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
        $installed = collect($this->versions)->where('installed', true)->pluck('version');
        $this->default = Setting::get('php.default', '');
        if (! $installed->contains($this->default)) {
            // varsayılan yoksa ya da kaldırıldıysa: kurulu en yeni desteklenen sürüm
            $this->default = collect($this->versions)->where('installed', true)->where('eol_passed', false)->first()['version'] ?? ($installed->first() ?? '');
            if ($this->default) {
                Setting::put('php.default', $this->default);
            }
        }

        // biten işleri bildir
        foreach ($this->versions as $v) {
            $unit = $v['job']['unit'] ?? null;
            if ($unit && ! $v['job_running'] && ! in_array($unit, $this->seenJobs, true)) {
                $this->seenJobs[] = $unit;
                if (! $notify) {
                    continue; // sayfa açılmadan önce bitmiş işler bildirilmez
                }
                $what = ['install' => 'PHP :v kuruldu.', 'update' => 'PHP :v güncellendi.', 'remove' => 'PHP :v kaldırıldı.', 'ext-install' => 'PHP :v için eklenti kuruldu.', 'ext-remove' => 'PHP :v için eklenti kaldırıldı.'][$v['job']['op']] ?? 'PHP :v işlemi bitti.';
                $ok = $v['job_result'] === 'success';
                $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok ? __($what, ['v' => $v['version']]) : __('PHP :version işlemi başarısız oldu. Ayrıntı: Sunucu işlemleri → Sistem günlükleri.', ['version' => $v['version']]));
            }
        }
    }

    public function askMove(string $from): void
    {
        $this->resetErrorBag();
        $this->moving = ['from' => $from];
        $this->moveTo = Setting::get('php.default', '');
    }

    /** Eksik sürümü kullanan hesapları kurulu bir sürüme taşır (siteler yeniden çalışır) */
    public function move(NoneCore $core): void
    {
        $from = $this->moving['from'] ?? null;
        $to = $this->moveTo;
        if (! $from || ! collect($this->versions)->where('installed', true)->contains('version', $to)) {
            $this->addError('moveTo', __('Kurulu bir sürüm seç.'));

            return;
        }
        $users = collect($this->versions)->firstWhere('version', $from)['accounts'] ?? [];
        $ok = [];
        $failed = [];
        foreach ($users as $u) {
            try {
                $core->call('account.update', ['username' => $u, 'php' => $to], timeout: 120);
                \App\Models\Account::where('username', $u)->update(['php' => $to]);
                $ok[] = $u;
            } catch (NoneCoreException $e) {
                $failed[] = $u.' ('.$e->getMessage().')';
            }
        }
        if ($ok) {
            $this->dispatch('toast', type: 'ok', message: __(':n hesap PHP :to sürümüne taşındı.', ['n' => count($ok), 'to' => $to]));
        }
        if ($failed) {
            $this->dispatch('toast', type: 'error', message: __('Taşınamadı: ').implode(', ', $failed));
        }
        $this->reset('moving', 'moveTo');
        $this->load($core);
    }

    public function setDefault(string $v): void
    {
        if (! collect($this->versions)->where('installed', true)->contains('version', $v)) {
            return;
        }
        Setting::put('php.default', $v);
        $this->default = $v;
        $this->dispatch('toast', type: 'ok', message: __('Yeni hesaplar varsayılan olarak PHP :v ile açılacak.', ['v' => $v]));
    }

    public function ask(string $kind, string $v): void
    {
        if (! in_array($kind, ['install', 'update', 'remove'], true) || ! collect($this->versions)->contains('version', $v)) {
            return;
        }
        $this->resetErrorBag();
        $this->confirmVersion = '';
        $this->pending = ['kind' => $kind, 'version' => $v];
    }

    public function cancel(): void
    {
        $this->reset('pending', 'confirmVersion');
    }

    public function confirm(NoneCore $core): void
    {
        $p = $this->pending;
        if (! $p) {
            return;
        }
        $v = $p['version'];
        if ($p['kind'] === 'remove') {
            if ($this->confirmVersion !== $v) {
                $this->addError('confirmVersion', __('Onay için sürümü aynen yaz.'));

                return;
            }
            if ($v === $this->default) {
                $this->addError('confirmVersion', __('Varsayılan sürüm kaldırılamaz; önce başka bir sürümü varsayılan yap.'));

                return;
            }
        }
        try {
            $params = ['version' => $v] + ($p['kind'] === 'remove' ? ['confirm' => $v] : []);
            $core->call('php.'.$p['kind'], $params, timeout: 30);
            $this->dispatch('toast', type: 'ok', message: [
                'install' => __('PHP :v kuruluyor. Birkaç dakika sürebilir; sayfadan ayrılabilirsin.', ['v' => $v]),
                'update' => __('PHP :v güncelleniyor.', ['v' => $v]),
                'remove' => __('PHP :v kaldırılıyor.', ['v' => $v]),
            ][$p['kind']]);
            $this->reset('pending', 'confirmVersion');
        } catch (NoneCoreException $e) {
            $this->reset('pending', 'confirmVersion');
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.php.versions');
    }
}
