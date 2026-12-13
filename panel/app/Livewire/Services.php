<?php

namespace App\Livewire;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Servisler')]
class Services extends Component
{
    use \App\Livewire\Concerns\WatchesService;

    use VerifiesTwoFactor;

    public const GROUPS = ['web' => 'Web', 'php' => 'PHP', 'db' => 'Veritabanı', 'dns' => 'DNS', 'ftp' => 'FTP', 'mail' => 'E-posta', 'sys' => 'Sistem'];
    public const ACTIONS = ['start' => 'Başlat', 'stop' => 'Durdur', 'restart' => 'Yeniden başlat', 'reload' => 'Yapılandırmayı yeniden yükle', 'enable' => 'Açılışta başlat', 'disable' => 'Açılışta başlatma'];

    public array $services = [];
    public array $fpm = ['active' => 0, 'total' => 0, 'failed' => []];
    public bool $showMissing = false;
    public ?string $error = null;
    public ?array $pending = null;
    public string $otp = '';

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->services = $core->call('service.list');
            $this->error = null;
            $acc = $core->call('account.list', timeout: 30)['accounts'] ?? [];
            $this->fpm = [
                'active' => collect($acc)->where('fpm_state', 'active')->count(),
                'total' => collect($acc)->where('status', 'active')->count(),
                'failed' => collect($acc)->where('status', 'active')->where('fpm_state', '!=', 'active')->pluck('domain')->values()->all(),
            ];
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function ask(string $unit, string $action): void
    {
        $s = collect($this->services)->firstWhere('unit', $unit);
        if (! $s || ! isset(self::ACTIONS[$action]) || (in_array($s['kind'], ['locked', 'account'], true) && $action !== 'restart')) {
            return;
        }
        $this->resetErrorBag();
        $this->otp = '';
        $this->pending = ['unit' => $unit, 'title' => $s['title'], 'action' => $action, 'kind' => $s['kind'],
            'critical' => $s['kind'] === 'critical' && in_array($action, ['stop', 'disable'], true)];
    }

    public function run(NoneCore $core): void
    {
        $p = $this->pending;
        if (! $p) {
            return;
        }
        $params = ['unit' => $p['unit'], 'action' => $p['action']];
        if ($p['critical']) {
            if (! $this->verifyOtp($this->otp)) {
                return;
            }
            $params['ack_remote_access_loss'] = true;
        }
        @set_time_limit(120);
        try {
            $r = $core->call('service.action', $params, timeout: 100);
            if (! empty($r['scheduled'])) {
                $this->startWatch($p['unit'], $p['action'], $p['title']);
            } else {
                $this->dispatch('toast', type: 'ok', message: __(':title: :action tamam.', ['title' => __($p['title']), 'action' => mb_strtolower(__(self::ACTIONS[$p['action']]))]));
            }
            $this->pending = null;
        } catch (NoneCoreException $e) {
            $this->addError('otp', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $list = collect($this->services)->when(! $this->showMissing, fn ($c) => $c->where('installed', true));

        return view('livewire.system.services', [
            'groups' => $list->groupBy('group')->sortBy(fn ($v, $k) => array_search($k, array_keys(self::GROUPS))),
            'missing' => collect($this->services)->where('installed', false)->count(),
        ]);
    }
}
