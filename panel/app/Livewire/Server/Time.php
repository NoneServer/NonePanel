<?php

namespace App\Livewire\Server;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Saat ve saat dilimi')]
class Time extends Component
{
    public array $info = [];
    public array $zones = [];
    public ?string $error = null;

    public string $timezone = '';
    public string $ntpMode = 'default'; // default | custom
    public string $servers = '';

    public function mount(NoneCore $core): void
    {
        $this->load($core, zones: true);
        $this->timezone = $this->info['timezone'] ?? 'UTC';
        $this->ntpMode = empty($this->info['custom_servers']) ? 'default' : 'custom';
        $this->servers = implode("\n", $this->info['custom_servers'] ?? []);
    }

    public function load(NoneCore $core, bool $zones = false): void
    {
        try {
            $info = $core->call('system.time', ['zones' => $zones]);
            if ($zones) {
                $this->zones = $info['zones'] ?? [];
            }
            unset($info['zones']);
            $this->info = $info;
            $this->error = null;
            Cache::forever('np.server_tz', $info['timezone']);
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function saveTimezone(NoneCore $core): void
    {
        $this->validate(['timezone' => ['required', 'in:'.implode(',', $this->zones)]], [], ['timezone' => __('saat dilimi')]);
        $this->run($core, ['timezone' => $this->timezone], __('Saat dilimi :tz oldu.', ['tz' => $this->timezone]));
    }

    public function saveServers(NoneCore $core): void
    {
        $list = $this->ntpMode === 'default' ? [] : array_values(array_unique(array_filter(array_map(
            fn ($l) => mb_strtolower(trim($l)), preg_split('/[\s,]+/', $this->servers)
        ))));
        if ($this->ntpMode === 'custom' && ! $list) {
            $this->addError('servers', __('En az bir NTP sunucusu yaz ya da varsayılan havuzu seç.'));

            return;
        }
        if (count($list) > 8) {
            $this->addError('servers', __('En fazla 8 sunucu.'));

            return;
        }
        $this->run($core, ['ntp_servers' => $list], $list ? __(':n NTP sunucusu kaydedildi; eşitleme birkaç saniye sürer.', ['n' => count($list)]) : __('Dağıtımın varsayılan NTP havuzuna dönüldü.'));
        $this->servers = implode("\n", $list);
    }

    public function syncNow(NoneCore $core): void
    {
        $this->run($core, ['sync_now' => true], __('Saat eşitlendi.'));
    }

    private function run(NoneCore $core, array $params, string $ok): void
    {
        $this->resetErrorBag();
        try {
            $core->call('system.time.set', $params, timeout: 60);
            $this->dispatch('toast', type: 'ok', message: $ok);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.server.time', [
            'grouped' => collect($this->zones)->groupBy(fn ($z) => str_contains($z, '/') ? strstr($z, '/', true) : \App\Support\Locale::c('Diğer', 'grup')),
        ]);
    }
}
