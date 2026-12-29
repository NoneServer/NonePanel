<?php

namespace App\Livewire;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Genel bakış')]
class Dashboard extends Component
{
    use \App\Livewire\Concerns\WatchesService;

    use Concerns\VerifiesTwoFactor;

    public array $info = [];
    public array $services = [];
    public array $net = [];
    public array $mysql = [];
    public array $updates = [];
    public array $audit = [];
    public array $loadHistory = [];
    public array $rxHistory = [];
    public array $txHistory = [];
    public ?string $error = null;
    /** Hesapların kullandığı ama sunucuda olmayan PHP sürümleri: sürüm → hesap sayısı */
    public array $phpMissing = [];
    public int $tick = 0;
    /** Süren arka plan işleri (karar #112): güncelleme, tarama, kurulum, yedekleme… */
    public array $jobs = [];

    public string $tab = 'web';

    /** Onay bekleyen işlem: ['kind' => 'service'|'update', ...] */
    public ?array $pending = null;
    public string $otp = '';

    public const GROUPS = [
        'web' => 'Web sunucusu', 'php' => 'PHP', 'db' => 'Veritabanı', 'ftp' => 'FTP',
        'dns' => 'DNS', 'mail' => 'E-posta', 'sys' => 'Sistem',
    ];

    /** Kurulu olmayan isteğe bağlı bileşenler (bir kerelik ipucu; kapatılınca bir daha gösterilmez) */
    public array $missingComponents = [];

    public function mount(NoneCore $core): void
    {
        $this->poll($core, full: true);
        if (! \App\Models\Setting::get('notice.components.dismissed')) {
            $this->missingComponents = rescue(fn () => collect($core->call('component.list', timeout: 20)['components'] ?? [])
                ->filter(fn ($c) => ! $c['installed'] && ! $c['builtin'] && in_array($c['key'], ['mail', 'ftp', 'clamav', 'waf', 'postgresql'], true))
                ->map(fn ($c) => $c['title'])->values()->all(), [], false);
        }
    }

    public function dismissComponents(): void
    {
        \App\Models\Setting::put('notice.components.dismissed', true);
        $this->missingComponents = [];
    }

    /** wire:poll ile 5 saniyede bir. Ağır okumalar (ağ, MySQL, audit) 10 saniyede bir. */
    public function poll(NoneCore $core, bool $full = false): void
    {
        $this->tick++;
        $this->loadJobs($core);
        try {
            $this->info = $core->call('system.info');
            $this->services = self::mainServices($core->call('service.list'));
            $this->loadHistory = array_slice([...$this->loadHistory, $this->info['usage']['load'][0] ?? 0], -24);
            if ($full || $this->tick % 2 === 0) {
                $this->net = $core->call('net.info');
                $this->rxHistory = array_slice([...$this->rxHistory, $this->net['rx_mbps'] ?? 0], -20);
                $this->txHistory = array_slice([...$this->txHistory, $this->net['tx_mbps'] ?? 0], -20);
                $this->mysql = $core->call('mysql.info');
                $this->audit = $core->call('audit.recent', ['limit' => 6]);
                Cache::put('np.power', $core->call('system.power.status'), now()->addMinutes(10));
                $installed = collect($core->call('php.list')['versions'] ?? [])->pluck('version')->all();
                $this->phpMissing = \App\Models\Account::query()->whereNotIn('php', $installed)->get()->countBy('php')->all();
                if (! empty($this->info['timezone'])) {
                    Cache::forever('np.server_tz', $this->info['timezone']);
                }
            }
            if (($this->updates['running'] ?? false) && $this->tick % 2 === 0) {
                $this->loadUpdates($core);
            }
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** wire:init: sayfa açıldıktan sonra (önbellekli; ilk tarama birkaç saniye sürebilir). */
    /** biten işler için bildirim: önceki listede olup artık olmayanlar */
    public function loadJobs(NoneCore $core): void
    {
        $prev = collect($this->jobs)->pluck('title')->all();
        $this->jobs = rescue(fn () => $core->call('jobs.active', timeout: 20)['jobs'] ?? [], $this->jobs, false);
        $now = collect($this->jobs)->pluck('title')->all();
        foreach (array_diff($prev, $now) as $t) {
            $this->dispatch('toast', type: 'ok', message: __('Bitti: :t', ['t' => $t]));
        }
    }

    public function loadUpdates(NoneCore $core, bool $refresh = false): void
    {
        $wasRunning = $this->updates['running'] ?? false;
        try {
            $this->updates = $core->call('system.updates.check', $refresh ? ['refresh' => true] : []);
            Cache::put('np.updates.total', $this->updates['total'] ?? 0, now()->addHour());
            if ($wasRunning && ! $this->updates['running']) {
                $ok = ($this->updates['last_job_result'] ?? '') === 'success';
                $this->toast($ok ? 'ok' : 'error', $ok ? __('Güncelleme tamamlandı') : __('Güncelleme hatayla bitti. Sunucuda journalctl ile kontrol et.'));
            }
            if ($refresh) {
                $this->toast('ok', __('Güncellemeler kontrol edildi'));
            }
        } catch (NoneCoreException $e) {
            $this->toast('error', __('Güncellemeler kontrol edilemedi: ').$e->getMessage());
        }
    }

    public function setTab(string $tab): void
    {
        if (isset(self::GROUPS[$tab])) {
            $this->tab = $tab;
        }
    }

    // ---------------------------------------------------------------- servis eylemleri

    public function ask(string $unit, string $action): void
    {
        $svc = collect($this->services)->firstWhere('unit', $unit);
        if (! $svc || ! in_array($action, ['stop', 'restart'], true)) {
            return;
        }
        $this->otp = '';
        $this->resetErrorBag();
        $this->pending = ['kind' => 'service', 'unit' => $unit, 'action' => $action, 'title' => $svc['title'], 'critical' => $svc['kind'] === 'critical' && $action === 'stop'];
    }

    public function startService(string $unit, NoneCore $core): void
    {
        $this->runService($core, $unit, 'start');
    }

    public function askUpdate(bool $securityOnly): void
    {
        if ($securityOnly && ($this->updates['security'] ?? 0) === 0) {
            $this->toast('ok', __('Bekleyen güvenlik güncellemesi yok'));

            return;
        }
        $this->pending = ['kind' => 'update', 'security' => $securityOnly];
    }

    public function cancelPending(): void
    {
        $this->pending = null;
        $this->otp = '';
    }

    public function confirmPending(NoneCore $core): void
    {
        $p = $this->pending;
        if (! $p) {
            return;
        }

        if ($p['kind'] === 'update') {
            try {
                $core->call('system.updates.apply', ['security_only' => (bool) $p['security']]);
                $this->updates['running'] = true;
                $this->toast('ok', __('Güncelleme başladı. Bitince haber vereceğim.'));
            } catch (NoneCoreException $e) {
                $this->toast('error', $e->getMessage());
            }
            $this->pending = null;

            return;
        }

        $params = [];
        if ($p['critical']) {
            // SSH'yi durdurmak 2FA ister (karar #29)
            if (! $this->verifyOtp($this->otp)) {
                return;
            }
            $params['ack_remote_access_loss'] = true;
        }

        $this->pending = null;
        $this->runService($core, $p['unit'], $p['action'], $params);
    }

    private function runService(NoneCore $core, string $unit, string $action, array $extra = []): void
    {
        $title = collect($this->services)->firstWhere('unit', $unit)['title'] ?? $unit;
        try {
            $r = $core->call('service.action', ['unit' => $unit, 'action' => $action] + $extra);
            if (! empty($r['scheduled'])) {
                $this->startWatch($unit, $action, $title);
            } else {
                $this->toast('ok', __(['start' => ':s başlatıldı', 'stop' => ':s durduruldu', 'restart' => ':s yeniden başlatıldı'][$action], ['s' => __($title)]));
            }
        } catch (NoneCoreException $e) {
            $this->toast('error', $e->getMessage());
        }
        $this->services = self::mainServices(rescue(fn () => $core->call('service.list'), $this->services, false));
    }

    private function toast(string $type, string $message): void
    {
        $this->dispatch('toast', type: $type, message: $message);
    }

    // ---------------------------------------------------------------- görünüm

    private static function ring(string $label, float $pct, string $value, string $sub, string $colorVar): array
    {
        $c = 213.6;
        $pct = max(0, min(100, $pct));
        $color = $pct >= 95 ? 'var(--accent)' : ($pct >= 80 ? 'var(--warning)' : "var(--{$colorVar})");

        return [
            'label' => $label, 'pct' => round($pct).'%', 'value' => $value, 'sub' => $sub, 'color' => $color,
            'show' => $pct >= 0.5, 'dash' => round($c * $pct / 100).' '.round($c), 'aria' => __(':label yüzde :pct', ['label' => $label, 'pct' => round($pct)]),
        ];
    }

    public static function n(float $v, int $d = 1): string
    {
        return \App\Support\Locale::num($v, $d);
    }

    public static function duration(int $s): string
    {
        $d = intdiv($s, 86400);
        $h = intdiv($s % 86400, 3600);
        $m = intdiv($s % 3600, 60);

        return $d > 0 ? __(':d gün :h saat', ['d' => $d, 'h' => $h]) : ($h > 0 ? __(':h saat :m dk', ['h' => $h, 'm' => $m]) : __(':m dk', ['m' => $m]));
    }

    private static function spark(array $values, int $w, int $h, float $min = 0): string
    {
        if (count($values) < 2) {
            return '';
        }
        $max = max(max($values), $min ?: 0.01);
        $step = $w / (count($values) - 1);

        return collect($values)->map(fn ($v, $i) => round($i * $step, 1).','.round($h - 2 - ($v / $max) * ($h - 4), 1))->join(' ');
    }

    public function render()
    {
        $i = $this->info;
        $u = $i['usage'] ?? [];
        $rings = [];
        if ($u) {
            $memPct = $u['mem_total_mb'] ? 100 * $u['mem_used_mb'] / $u['mem_total_mb'] : 0;
            $rings = [
                self::ring('CPU', $u['cpu_percent'], __(':n çekirdek', ['n' => $i['resources']['cpu_cores'] ?? '?']), 'x86-64-'.($i['cpu_level'] ?? '?'), 'chart-cpu'),
                self::ring('RAM', $memPct, self::n($u['mem_used_mb'] / 1024).' / '.self::n($u['mem_total_mb'] / 1024).' GB', __('önbellek').': '.self::n($u['mem_cache_mb'] / 1024).' GB', 'chart-ram'),
                self::ring('Disk · /home', $u['disk_home']['percent'], self::n($u['disk_home']['used_gb']).' / '.self::n($u['disk_home']['total_gb']).' GB', __('kota açık · / %:pct', ['pct' => round($u['disk_root']['percent'])]), 'chart-disk'),
            ];
        }

        $installed = collect($this->services)->where('installed', true);
        // Sorun: açılışta başlaması gereken (enabled) ama çalışmayan servis. Devre dışı ve kapalı
        // bir servis bilinçli tercihtir (ör. hesapların kendi FPM'i varken sürümün ortak FPM'i).
        $problem = fn ($s) => $s['state'] !== 'active' && ($s['state'] === 'failed' || $s['enabled'] === 'enabled');
        $groups = collect(self::GROUPS)->map(fn ($name, $id) => [
            'id' => $id, 'name' => __($name),
            'count' => $installed->where('group', $id)->count(),
            'issue' => $installed->where('group', $id)->contains($problem),
        ])->values();
        $tabServices = $installed->where('group', $this->tab)->values();

        $virt = ['microsoft' => 'Hyper-V', 'kvm' => 'KVM', 'vmware' => 'VMware', 'oracle' => 'VirtualBox', 'xen' => 'Xen', 'none' => __('fiziksel sunucu')];
        $cores = max(1, $i['resources']['cpu_cores'] ?? 1);
        $load = $u['load'] ?? [0, 0, 0];

        return view('livewire.dashboard', [
            'rings' => $rings,
            'groups' => $groups,
            'tabServices' => $tabServices,
            'running' => $installed->where('state', 'active')->count(),
            'stopped' => $installed->where('state', '!=', 'active')->count(),
            'problems' => $installed->filter($problem)->count(),
            'load' => $load,
            'pulseOk' => $load[0] < $cores * 0.8,
            'pulse' => self::spark($this->loadHistory, 240, 56, $cores * 0.25),
            'rxSpark' => self::spark($this->rxHistory, 120, 26, 1),
            'txSpark' => self::spark($this->txHistory, 120, 26, 1),
            'uptime' => self::duration($i['uptime_seconds'] ?? 0),
            'platform' => ($i['arch'] ?? '').' · '.($virt[$i['virtualization'] ?? ''] ?? ($i['virtualization'] ?? '')),
            'clientIp' => request()->ip(),
            'user' => auth()->user(),
            'nameservers' => self::nameservers(),
            'hostDns' => self::hostDns(),
            'orbit' => [
                'ok' => $this->error === null,
                't' => $this->tick,
                'cpu' => round((float) ($u['cpu_percent'] ?? 0)),
                'rx' => round((float) ($this->net['rx_mbps'] ?? 0), 2),
                'tx' => round((float) ($this->net['tx_mbps'] ?? 0), 2),
                'svc' => $installed->map(fn ($s) => [
                    'u' => $s['unit'], 'n' => __($s['title']), 'g' => $s['group'],
                    's' => $s['state'] === 'active' ? 'on' : ($problem($s) ? 'off' : 'idle'),
                    'm' => (int) ($s['memory_mb'] ?? 0),
                    'd' => $s['state'] === 'active' ? self::duration((int) ($s['since_sec'] ?? 0)) : '',
                ])->values()->all(),
            ],
        ]);
    }

    /** DNS ayarlarındaki ad sunucuları (kaydedilmemişse NoneCore'un varsayılanı: ns1/ns2.<sunucunun alan adı>); 10 dk önbellek */
    /** Sunucu adının DNS durumu (herkese açık çözücüyle; 10 dk önbellek) */
    public static function hostDns(bool $fresh = false): array
    {
        if ($fresh) {
            \Illuminate\Support\Facades\Cache::forget('np.dash.hostdns');
        }

        return \Illuminate\Support\Facades\Cache::remember('np.dash.hostdns', 600, fn () => rescue(fn () => app(NoneCore::class)->call('system.hostname.dns', timeout: 30), [], false));
    }

    public function fixHostDns(NoneCore $core): void
    {
        try {
            $core->call('system.hostname.dns.fix', timeout: 60);
            self::hostDns(true);
            $this->toast('ok', __('Sunucu adının DNS kaydı eklendi. İnternette görünmesi birkaç dakika sürebilir.'));
        } catch (\App\Services\NoneCoreException $e) {
            $this->toast('error', $e->getMessage());
        }
    }

    public function recheckHostDns(): void
    {
        $d = self::hostDns(true);
        $this->toast(! empty($d['ok']) ? 'ok' : 'error', ! empty($d['ok']) ? __('Sunucu adı artık bu sunucuyu gösteriyor.') : __('Sunucu adı hâlâ bu sunucuyu göstermiyor.'));
    }

    public static function nameservers(): array
    {
        return \Illuminate\Support\Facades\Cache::remember('np.dash.ns', 600, fn () => rescue(function () {
            $st = app(NoneCore::class)->call('dns.status', timeout: 10);

            return empty($st['installed']) ? [] : array_values(array_filter(array_map(fn ($n) => (string) ($n['name'] ?? ''), $st['settings']['nameservers'] ?? [])));
        }, [], false));
    }

    /** Genel bakış kartında hesap başına Apache süreçleri yer almaz (Servisler sayfasında listelenir) */
    protected function afterWatchList(array $list): void
    {
        $this->services = self::mainServices($list);
    }

    private static function mainServices(array $list): array
    {
        return array_values(array_filter($list, fn ($s) => ($s['kind'] ?? '') !== 'account'));
    }
}
