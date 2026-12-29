<?php

namespace App\Livewire\Server;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Sunucu araçları (0.1.4): süreçler (onaylı sonlandırma), dinlenen portlar, donanım, trafik geçmişi */
#[Layout('layouts::app')]
#[Title('Sunucu araçları')]
class Tools extends Component
{
    use VerifiesTwoFactor;

    #[Url(as: 'sekme')]
    public string $tab = 'procs';
    public string $sort = 'cpu';
    public string $q = '';
    public bool $live = true;

    public array $procs = [];
    public int $total = 0;
    public int $kthreads = 0;
    public array $ports = [];
    public array $firewall = [];
    public array $hw = [];
    public array $traffic = [];
    public ?string $error = null;

    /** sonlandırma onayı: ['pid','comm','user','cmd'] */
    public ?array $pending = null;
    public string $signal = 'TERM';
    public string $otp = '';

    public const TABS = ['procs' => 'Süreçler', 'ports' => 'Portlar', 'hardware' => 'Donanım', 'traffic' => 'Trafik'];

    public function mount(NoneCore $core): void
    {
        if (! isset(self::TABS[$this->tab])) {
            $this->tab = 'procs';
        }
        $this->load($core);
    }

    public function setTab(string $t, NoneCore $core): void
    {
        if (isset(self::TABS[$t])) {
            $this->tab = $t;
            $this->load($core);
        }
    }

    public function setSort(string $s, NoneCore $core): void
    {
        $this->sort = $s === 'mem' ? 'mem' : 'cpu';
        $this->load($core);
    }

    /** wire:poll: yalnızca süreç sekmesi ve canlı açıkken; onay penceresi açıkken durur */
    public function tick(NoneCore $core): void
    {
        if ($this->tab === 'procs' && $this->live && ! $this->pending) {
            $this->load($core);
        }
    }

    public function load(NoneCore $core): void
    {
        try {
            match ($this->tab) {
                'procs' => $this->loadProcs($core),
                'ports' => $this->loadPorts($core),
                'hardware' => $this->hw = $core->call('system.hardware', timeout: 30),
                'traffic' => $this->loadTraffic($core),
            };
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function loadProcs(NoneCore $core): void
    {
        $r = $core->call('proc.list', ['sort' => $this->sort], timeout: 30);
        $this->procs = $r['processes'] ?? [];
        $this->total = (int) ($r['total'] ?? 0);
        $this->kthreads = (int) ($r['kernel_threads'] ?? 0);
    }

    private function loadPorts(NoneCore $core): void
    {
        $r = $core->call('net.ports', timeout: 30);
        $this->ports = $r['ports'] ?? [];
        $this->firewall = $r['firewall'] ?? [];
    }

    /** son 30 günün günlük gelen/giden toplamı (izleme geçmişinden, 2 saatlik ortalamalar × süre) */
    private function loadTraffic(NoneCore $core): void
    {
        $h = $core->call('metrics.history', ['range' => '30d'], timeout: 30);
        $step = (int) ($h['step'] ?? 7200);
        $tz = config('app.timezone');
        $days = [];
        foreach ($h['points'] ?? [] as $p) {
            if (! isset($p['rx'])) {
                continue;
            }
            $d = Carbon::createFromTimestamp($p['t'], $tz)->format('Y-m-d');
            $days[$d] ??= ['rx' => 0.0, 'tx' => 0.0];
            $days[$d]['rx'] += $p['rx'] * $step;
            $days[$d]['tx'] += $p['tx'] * $step;
        }
        $out = [];
        for ($i = 29; $i >= 0; $i--) {
            $d = now($tz)->subDays($i)->format('Y-m-d');
            $out[] = ['day' => $d, 'rx' => round(($days[$d]['rx'] ?? 0) / 1e9, 3), 'tx' => round(($days[$d]['tx'] ?? 0) / 1e9, 3), 'has' => isset($days[$d])];
        }
        $this->traffic = ['days' => $out, 'since' => $h['since'] ?? 0];
    }

    public function ask(int $pid): void
    {
        $p = collect($this->procs)->firstWhere('pid', $pid);
        if (! $p || ! empty($p['protected'])) {
            return;
        }
        $this->resetErrorBag();
        $this->otp = '';
        $this->signal = 'TERM';
        $this->pending = ['pid' => $p['pid'], 'comm' => $p['comm'], 'user' => $p['user'], 'cmd' => $p['cmd'], 'root' => $p['user'] === 'root'];
    }

    public function cancel(): void
    {
        $this->pending = null;
        $this->otp = '';
    }

    public function confirmKill(NoneCore $core): void
    {
        $p = $this->pending;
        if (! $p) {
            return;
        }
        // root'un süreçleri ve zorla sonlandırma iki adımlı doğrulama ister
        if (($p['root'] || $this->signal === 'KILL') && ! $this->verifyOtp($this->otp)) {
            return;
        }
        try {
            $r = $core->call('proc.kill', ['pid' => $p['pid'], 'comm' => $p['comm'], 'signal' => $this->signal === 'KILL' ? 'KILL' : 'TERM'], timeout: 20);
            $this->dispatch('toast', type: 'ok', message: ! empty($r['gone']) ? __(':c (:p) sonlandırıldı.', ['c' => $p['comm'], 'p' => $p['pid']]) : __(':c (:p) için kapanma sinyali gönderildi; hâlâ çalışıyorsa zorla sonlandırmayı dene.', ['c' => $p['comm'], 'p' => $p['pid']]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->pending = null;
        $this->otp = '';
        $this->loadProcs($core);
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $procs = $q === '' ? $this->procs : array_values(array_filter($this->procs, fn ($p) => str_contains(mb_strtolower($p['cmd'].' '.$p['user'].' '.$p['pid']), $q)));
        $ports = $q === '' ? $this->ports : array_values(array_filter($this->ports, fn ($p) => str_contains(mb_strtolower($p['port'].' '.($p['process'] ?? '').' '.($p['user'] ?? '').' '.$p['addr']), $q)));

        return view('livewire.server.tools', ['shownProcs' => array_slice($procs, 0, 150), 'shownPorts' => $ports]);
    }

    public static function age(int $s): string
    {
        return $s >= 86400 ? __(':n gün', ['n' => intdiv($s, 86400)]) : ($s >= 3600 ? __(':n sa', ['n' => intdiv($s, 3600)]) : __(':n dk', ['n' => max(1, intdiv($s, 60))]));
    }
}
