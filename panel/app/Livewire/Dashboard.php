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
    /** Genel bakışın ek verileri (dashboard.info) ve Bekçi durumu */
    public array $extra = [];
    public array $wd = [];

    public string $tab = 'web';

    /** Onay bekleyen işlem: ['kind' => 'service'|'update', ...] */
    public ?array $pending = null;
    public string $otp = '';

    public const GROUPS = [
        'web' => 'Web sunucusu', 'php' => 'PHP', 'db' => 'Veritabanı', 'ftp' => 'FTP',
        'dns' => 'DNS', 'mail' => 'E-posta', 'sys' => 'Sistem',
    ];

    /** Servisler kartının sekmeleri (0.1.5): az sayıda, birleştirilmiş gruplar */
    public const TABS = [
        'sys' => ['Sistem', ['dns', 'ftp', 'sys']],
        'web' => ['Web ve PHP', ['web', 'php']],
        'db' => ['Veritabanı', ['db']],
        'mail' => ['E-posta', ['mail']],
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
                $this->extra = rescue(fn () => $core->call('dashboard.info', timeout: 60), $this->extra, false);
                $this->wd = rescue(fn () => $core->call('watchdog.status', timeout: 30), $this->wd, false);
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

    // ---------------------------------------------------------------- kart düzeni ve erteleme

    /** 0.1.6: quick → health, system ve updates → server birleşti; eski düzen kayıtlarındaki bu kimlikler süzülür */
    public const WIDGETS = ['health', 'jobs', 'rings', 'services', 'orbit', 'server', 'watchdog',
        'security', 'maintenance', 'procs', 'disks', 'mysql', 'audit'];

    /** kullanıcının kart düzeni: sıra, gizlenenler, küçültülenler */
    public static function layoutFor(int $uid, array $ids): array
    {
        return self::layoutForKey("dash.layout.{$uid}", $ids);
    }

    public static function layoutForKey(string $key, array $ids): array
    {
        $l = \App\Models\Setting::get($key) ?: [];
        $clean = fn ($a) => array_values(array_unique(array_filter((array) $a, fn ($x) => is_string($x) && in_array($x, $ids, true))));

        return ['order' => $clean($l['order'] ?? []), 'hidden' => $clean($l['hidden'] ?? []), 'collapsed' => $clean($l['collapsed'] ?? [])];
    }

    public function saveLayout(array $l): void
    {
        $ids = self::WIDGETS;
        $clean = fn ($a) => array_values(array_unique(array_filter((array) $a, fn ($x) => is_string($x) && in_array($x, $ids, true))));
        \App\Models\Setting::put('dash.layout.'.auth()->id(), ['order' => $clean($l['order'] ?? []), 'hidden' => $clean($l['hidden'] ?? []), 'collapsed' => $clean($l['collapsed'] ?? [])]);
    }

    /** dikkat listesindeki bir maddeyi 24 saat ya da 7 gün gizler */
    public function snooze(string $id, int $hours): void
    {
        if (! in_array($hours, [24, 168], true) || ! preg_match('/^[a-z0-9:._\/-]{1,80}$/', $id)) {
            return;
        }
        $key = 'dash.snooze.'.auth()->id();
        $all = array_filter((array) (\App\Models\Setting::get($key) ?: []), fn ($t) => $t > time());
        $all[$id] = time() + $hours * 3600;
        \App\Models\Setting::put($key, $all);
        $this->toast('ok', $hours === 24 ? __('24 saat gizlendi.') : __('7 gün gizlendi.'));
    }

    public function watchdogToggle(NoneCore $core): void
    {
        try {
            $this->wd = $core->call('watchdog.set', ['enabled' => empty($this->wd['enabled'])]);
            $this->toast('ok', ! empty($this->wd['enabled']) ? __('Bekçi açıldı.') : __('Bekçi duraklatıldı; çöken servisler kendiliğinden yeniden başlatılmayacak.'));
        } catch (NoneCoreException $e) {
            $this->toast('error', $e->getMessage());
        }
    }

    /** yerel yedeğin özeti: açık mı, son iş (1 dk önbellek) */
    public static function backupSummary(): array
    {
        return Cache::remember('np.dash.backup', 60, fn () => rescue(function () {
            $b = app(NoneCore::class)->call('backup.status', timeout: 30);
            $last = collect($b['jobs'] ?? [])->filter(fn ($j) => ($j['kind'] ?? '') === 'backup' && ! empty($j['finished']) && empty($j['account']))->sortByDesc('finished')->first();

            return ['local' => (bool) ($b['settings']['local'] ?? false), 'time' => $b['settings']['time'] ?? null,
                'last' => $last ? ['at' => $last['finished'], 'state' => $last['state'] ?? ''] : null, 'running' => ! empty($b['running'])];
        }, [], false));
    }

    /** AutoSSL ve NonePanel sürüm durumu (10 dk önbellek) */
    public static function maintSummary(): array
    {
        return Cache::remember('np.dash.maint', 600, fn () => [
            'auto_ssl' => rescue(fn () => (bool) (app(NoneCore::class)->call('ssl.config', timeout: 20)['auto_ssl'] ?? true), null, false),
            'np' => rescue(function () {
                $np = app(NoneCore::class)->call('panel.update.status', timeout: 30);

                return ['current' => $np['current'] ?? null, 'available' => ! empty($np['available']), 'latest' => $np['latest']['version'] ?? null];
            }, [], false),
        ]);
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
        $gOrder = array_flip(array_keys(self::GROUPS));
        $allServices = $installed->sortBy(fn ($s) => [$problem($s) ? 0 : 1, $gOrder[$s['group']] ?? 99, $s['title']])->values();
        $svcTabs = collect(self::TABS)->map(function ($t, $id) use ($installed, $problem, $gOrder) {
            $list = $installed->whereIn('group', $t[1])->sortBy(fn ($s) => [$gOrder[$s['group']] ?? 99, $s['title']])->values();

            return ['id' => $id, 'name' => __($t[0]), 'list' => $list, 'issue' => $list->contains($problem)];
        })->filter(fn ($t) => $t['list']->isNotEmpty())->values();
        $svcProblems = $installed->filter($problem)->values();

        [$attention, $score] = $this->attention($u, $installed->filter($problem)->values()->all());

        $virt = ['microsoft' => 'Hyper-V', 'kvm' => 'KVM', 'vmware' => 'VMware', 'oracle' => 'VirtualBox', 'xen' => 'Xen', 'none' => __('fiziksel sunucu')];
        $cores = max(1, $i['resources']['cpu_cores'] ?? 1);
        $load = $u['load'] ?? [0, 0, 0];

        return view('livewire.dashboard', [
            'rings' => $rings,
            'groups' => $groups,
            'allServices' => $allServices,
            'svcTabs' => $svcTabs,
            'svcProblems' => $svcProblems,
            'attention' => $attention,
            'score' => $score,
            'layout' => self::layoutFor((int) auth()->id(), self::WIDGETS),
            'backup' => self::backupSummary(),
            'maint' => self::maintSummary(),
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

    /**
     * Dikkat gerektirenler ve sağlık puanı. Her madde: id (erteleme anahtarı), seviye (critical|warning|info),
     * başlık, açıklama ve bir bağlantı ya da eylem. Ertelenenler listede görünmez ve puana sayılmaz.
     */
    private function attention(array $u, array $problemServices): array
    {
        $items = [];
        $add = function (string $id, string $level, string $title, string $body, array $act = []) use (&$items) {
            $items[] = ['id' => $id, 'level' => $level, 'title' => $title, 'body' => $body] + $act;
        };
        foreach ($problemServices as $sv) {
            $add('svc:'.$sv['unit'], 'critical', __(':s çalışmıyor', ['s' => __($sv['title'])]),
                in_array($sv['unit'], $this->wd['gave_up'] ?? [], true) ? __('Bekçi bir saatte 3 kez yeniden başlatmayı denedi, olmadı. Günlüklere bak.') : __('Servis durumu: :st.', ['st' => $sv['state']]),
                ['start' => $sv['unit'], 'link' => route('server.logs', ['birim' => $sv['unit'].'.service']), 'linkText' => __('Günlükler')]);
        }
        foreach ($this->phpMissing as $pv => $cnt) {
            $add('php:'.$pv, 'critical', __('PHP :v sunucuda yok, ama :n hesap kullanıyor', ['v' => $pv, 'n' => $cnt]), __('Bu sitelerde PHP çalışmıyor. Yeniden kur ya da hesapları başka sürüme taşı.'), ['link' => route('php.versions'), 'linkText' => __('PHP sürümleri')]);
        }
        foreach ($this->extra['disks'] ?? [] as $d) {
            if (($d['percent'] ?? 0) >= 85 && $d['mount'] !== '/boot/efi') {
                $add('disk:'.$d['mount'], $d['percent'] >= 95 ? 'critical' : 'warning', __(':m diski %:p dolu', ['m' => $d['mount'], 'p' => round($d['percent'])]), __(':f GB boş yer kaldı. Dolarsa veritabanı ve siteler durabilir.', ['f' => self::n($d['free_gb'])]));
            }
        }
        $rc = \App\Models\Setting::get('reconcile.last');
        if ($rc && ($rc['total'] ?? 0) > 0) {
            $add('reconcile', $rc['critical'] ? 'critical' : 'warning', __('Sunucuda kayıtlarla uyuşmayan :n durum var', ['n' => $rc['total']]), __('Panel dışında değiştirilmiş dosya, izin ya da servis.'), ['link' => route('server.reconcile'), 'linkText' => __('Ayrıntı ve onar')]);
        }
        $hd = self::hostDns();
        if ($hd && empty($hd['ok']) && empty($hd['reserved'])) {
            $add('hostdns', 'warning', __('Sunucu adı :h DNS\'te bu sunucuyu göstermiyor', ['h' => $hd['hostname']]),
                ! empty($hd['fixable']) ? __(':z bölgesi bu sunucuda; kaydı tek tıkla ekleyebilirsin (:h → :ip).', ['z' => $hd['zone'], 'h' => $hd['hostname'], 'ip' => $hd['ip']])
                : (! empty($hd['zone']) ? __('Kayıt bu sunucudaki :z bölgesinde var; alan adının ad sunucuları bu sunucuyu göstermiyor olabilir ya da değişikliğin yayılması bekleniyor.', ['z' => $hd['zone']])
                : __('Alan adının DNS\'i nerede yönetiliyorsa orada A kaydı aç: :h → :ip', ['h' => $hd['hostname'], 'ip' => $hd['ip']])),
                ['hostdns' => true, 'fixable' => ! empty($hd['fixable'])]);
        }
        $bk = self::backupSummary();
        if (in_array($bk['last']['state'] ?? 'ok', ['failed', 'partial'], true)) {
            $failed = $bk['last']['state'] === 'failed';
            $add('backup:'.substr((string) $bk['last']['at'], 0, 16), $failed ? 'critical' : 'warning', $failed ? __('Son yedek başarısız oldu') : __('Son yedek uyarılarla bitti'), __('Yedekleme sayfasında işin günlüğüne bak.'), ['link' => route('backup.index'), 'linkText' => __('Yedekleme')]);
        } elseif (! empty($bk['local']) && ! empty($bk['last']) && \Illuminate\Support\Carbon::parse($bk['last']['at'])->lt(now()->subHours(48))) {
            $add('backup:old', 'warning', __('Son yedek 2 günden eski'), __('Zamanlanmış yedek çalışmıyor olabilir.'), ['link' => route('backup.index'), 'linkText' => __('Yedekleme')]);
        }
        if (($this->updates['security'] ?? 0) > 0) {
            $add('secupd', 'warning', __(':n güvenlik güncellemesi bekliyor', ['n' => $this->updates['security']]), __('Kurulumu birkaç dakika sürer; siteler çalışmaya devam eder.'), ['update' => true]);
        }
        if (! empty($this->updates['reboot_needed'])) {
            $add('reboot', 'info', __('Güncellemeler için yeniden başlatma gerekiyor'), __('Uygun bir saatte sunucuyu yeniden başlat.'), ['link' => route('server.power'), 'linkText' => __('Güç')]);
        }
        $mt = self::maintSummary();
        if (! empty($mt['np']['available'])) {
            $add('npupd:'.($mt['np']['latest'] ?? ''), 'info', __('NonePanel :v çıktı', ['v' => $mt['np']['latest']]), __('Tek tıkla kurulur; sorun çıkarsa kendiliğinden geri döner.'), ['link' => route('updates.index'), 'linkText' => __('Güncellemeler')]);
        }
        if (! \App\Services\Alerts::mailConfigured()) { // 0.1.8: bildirim, hesap açılışı ve sipariş e-postaları gidemez
            $add('smtp', \App\Services\Billing::enabled() ? 'warning' : 'info', __('E-posta gönderimi ayarlı değil'),
                __('Panel bildirimleri, hesap açılış ve sipariş e-postaları gönderilemiyor. SMTP sunucusunu gir.'), ['link' => route('notifications.settings'), 'linkText' => __('E-posta ayarları')]);
        }
        if (($this->extra['mail_queue'] ?? 0) >= 20) {
            $add('mailq', 'warning', __('Posta kuyruğunda :n ileti bekliyor', ['n' => $this->extra['mail_queue']]), __('Giden postalar teslim edilemiyor olabilir.'), ['link' => route('mail.index'), 'linkText' => __('E-posta')]);
        }
        if (($u['cpu_percent'] ?? 0) >= 90) {
            $add('cpu', 'warning', __('İşlemci %:p yüklü', ['p' => round($u['cpu_percent'])]), __('En çok kaynak kullanan süreçler kartına bak.'));
        }
        if (($u['mem_total_mb'] ?? 0) && 100 * $u['mem_used_mb'] / $u['mem_total_mb'] >= 90) {
            $add('ram', 'warning', __('Bellek %:p dolu', ['p' => round(100 * $u['mem_used_mb'] / $u['mem_total_mb'])]), __('Sunucu yavaşlayabilir ya da süreçler kapatılabilir.'));
        }

        $sn = array_filter((array) (\App\Models\Setting::get('dash.snooze.'.auth()->id()) ?: []), fn ($t) => $t > time());
        $items = array_values(array_filter($items, fn ($i) => ! isset($sn[$i['id']])));
        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($items, fn ($a, $b) => $rank[$a['level']] <=> $rank[$b['level']]);
        $score = 100 - array_sum(array_map(fn ($i) => ['critical' => 20, 'warning' => 8, 'info' => 2][$i['level']], $items));

        return [$items, max(0, min(100, $score))];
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
            $st = (\App\Support\Panel::isCustomerPool() ? app(NoneCore::class) : new NoneCore)->call('dns.status', timeout: 10); // ön kapıda da tam istemci (salt okunur)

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
