<?php

namespace App\Livewire\Security;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Otomatik IP engelleme: ayarlar ve son olaylar (karar #83). */
#[Layout('layouts::app')]
class Autoban extends Component
{
    public array $st = [];
    public ?string $error = null;

    public bool $enabled = true;
    public bool $escalate = true;
    public int $maxBanHours = 168;
    public array $rules = [];

    public function mount(NoneCore $core): void
    {
        $this->load($core, true);
    }

    public function load(NoneCore $core, bool $fill = false): void
    {
        try {
            $this->st = $core->call('autoban.status', timeout: 30);
            $this->error = null;
            if ($fill) {
                $s = $this->st['settings'];
                $this->enabled = (bool) $s['enabled'];
                $this->escalate = (bool) $s['escalate'];
                $this->maxBanHours = (int) round($s['max_ban_min'] / 60);
                $this->rules = collect($s['rules'])->sortBy(fn ($r, $k) => array_search($k, ['ssh', 'panel', 'mail', 'webmail', 'ftp']))->map(fn ($r) => ['max' => (int) $r['max'], 'window' => (int) $r['window_min'], 'ban' => (int) $r['ban_min']])->all();
            }
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            $core->call('autoban.settings.set', [
                'enabled' => $this->enabled,
                'escalate' => $this->escalate,
                'max_ban_min' => max(1, $this->maxBanHours) * 60,
                'rules' => collect($this->rules)->map(fn ($r) => ['max' => (int) $r['max'], 'window_min' => (int) $r['window'], 'ban_min' => (int) $r['ban']])->all(),
                'saved' => true,
            ], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Otomatik engelleme ayarları kaydedildi.'));
        } catch (NoneCoreException $e) {
            $this->addError('save', $e->getMessage());
        }
        $this->load($core);
    }

    public function unban(NoneCore $core, string $ip): void
    {
        try {
            $core->call('fw.block.remove', ['net' => $ip], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __(':ip engeli kaldırıldı.', ['ip' => $ip]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function render(NoneCore $core)
    {
        $blocked = [];
        try {
            foreach ($core->call('fw.status', timeout: 30)['block'] ?? [] as $b) {
                $blocked[$b['net']] = $b;
            }
        } catch (NoneCoreException) {
        }

        return view('livewire.security.autoban', ['blocked' => $blocked, 'myIp' => request()->ip()])->title(__('Otomatik engelleme'));
    }
}
