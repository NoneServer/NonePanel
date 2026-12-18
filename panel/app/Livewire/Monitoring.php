<?php

namespace App\Livewire;

use App\Console\Commands\MonitorRun;
use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\Setting;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** İzleme (karar #123): kaynak geçmişi grafikleri, site denetimleri, uyarı eşikleri */
#[Layout('layouts::app')]
class Monitoring extends Component
{
    #[Url(as: 'sekme', history: true)]
    public string $tab = 'sunucu';

    #[Url(as: 'aralik', history: true)]
    public string $range = '24h';

    public array $hist = [];

    public ?string $error = null;

    // site formu
    public ?int $editId = null;

    public bool $editing = false;

    public string $fName = '';

    public string $fUrl = '';

    public string $fKeyword = '';

    public int $fInterval = 1;

    public int $fTimeout = 10;

    public bool $fInsecure = false;

    public ?int $deleting = null;

    public array $th = [];

    public function mount(NoneCore $core): void
    {
        if (! in_array($this->tab, ['sunucu', 'siteler', 'esikler'], true)) {
            $this->tab = 'sunucu';
        }
        if (! in_array($this->range, ['1h', '24h', '7d', '30d'], true)) {
            $this->range = '24h';
        }
        $this->th = MonitorRun::thresholds();
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        if ($this->tab !== 'sunucu') {
            return;
        }
        try {
            $this->hist = $core->call('metrics.history', ['range' => $this->range], timeout: 20);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function setTab(NoneCore $core, string $t): void
    {
        $this->tab = in_array($t, ['sunucu', 'siteler', 'esikler'], true) ? $t : 'sunucu';
        $this->load($core);
    }

    public function setRange(NoneCore $core, string $r): void
    {
        $this->range = in_array($r, ['1h', '24h', '7d', '30d'], true) ? $r : '24h';
        $this->load($core);
    }

    /** grafik verisi: zamana göre x (0–1), değer, kesintide yeni parça */
    public function series(array $fields, ?float $fixedMax = null): array
    {
        $pts = $this->hist['points'] ?? [];
        $step = (int) ($this->hist['step'] ?? 60);
        $span = ['1h' => 3600, '24h' => 86400, '7d' => 604800, '30d' => 2592000][$this->range] ?? 86400;
        $t1 = now()->timestamp;
        $t0 = $t1 - $span;
        $max = $fixedMax ?? 0;
        if ($fixedMax === null) {
            foreach ($pts as $p) {
                foreach ($fields as $f) {
                    $max = max($max, (float) ($p[$f] ?? 0));
                }
            }
            $max = $this->niceMax($max);
        }
        $out = ['max' => $max, 'lines' => [], 'areas' => [], 'stats' => [], 'hover' => []];
        foreach ($fields as $f) {
            $d = '';
            $prev = null;
            foreach ($pts as $p) {
                $x = round(($p['t'] - $t0) / $span * 1000, 1);
                $y = round(140 - min(1, ((float) ($p[$f] ?? 0)) / max($max, 0.0001)) * 136, 1);
                $d .= ($prev === null || $p['t'] - $prev > 2.5 * $step ? 'M' : 'L').$x.' '.$y.' ';
                $prev = $p['t'];
            }
            $out['lines'][$f] = trim($d);
            // alan dolgusu: her parça tabana kapatılır
            $out['areas'][$f] = trim(preg_replace_callback('/M([^M]+)/', function ($m) {
                $seg = trim($m[1]);
                preg_match_all('/(-?[\d.]+) (-?[\d.]+)/', $seg, $xy);
                if (! $xy[1]) {
                    return '';
                }

                return 'M'.$xy[1][0].' 140 L'.$seg.' L'.end($xy[1]).' 140 Z ';
            }, $out['lines'][$f]));
            $vals = array_map(fn ($p) => (float) ($p[$f] ?? 0), $pts);
            $out['stats'][$f] = $vals ? ['now' => end($vals), 'avg' => array_sum($vals) / count($vals), 'max' => max($vals)] : null;
        }
        foreach ($pts as $p) {
            $out['hover'][] = ['x' => round(($p['t'] - $t0) / $span, 4), 't' => Carbon::createFromTimestamp($p['t'])->timezone(config('app.timezone'))->translatedFormat($span > 86400 ? 'j M H:i' : 'H:i'),
                'v' => array_map(fn ($f) => (float) ($p[$f] ?? 0), $fields)];
        }

        return $out;
    }

    protected function niceMax(float $v): float
    {
        if ($v <= 0) {
            return 1;
        }
        $e = 10 ** floor(log10($v));
        foreach ([1, 2, 2.5, 5, 10] as $m) {
            if ($v <= $m * $e) {
                return $m * $e;
            }
        }

        return 10 * $e;
    }

    public static function bytes(float $v): string
    {
        $u = ['B/sn', 'KB/sn', 'MB/sn', 'GB/sn'];
        $i = 0;
        while ($v >= 1024 && $i < 3) {
            $v /= 1024;
            $i++;
        }

        return \App\Support\Locale::num($v, $v < 10 && $i ? 1 : 0).' '.__($u[$i]);
    }

    // ---------------------------------------------------------------- siteler

    public function newMonitor(): void
    {
        $this->resetErrorBag();
        $this->editing = true;
        $this->editId = null;
        $this->fName = $this->fUrl = $this->fKeyword = '';
        $this->fInterval = 1;
        $this->fTimeout = 10;
        $this->fInsecure = false;
    }

    public function edit(int $id): void
    {
        $m = Monitor::findOrFail($id);
        $this->resetErrorBag();
        $this->editing = true;
        $this->editId = $m->id;
        $this->fName = $m->name;
        $this->fUrl = $m->url;
        $this->fKeyword = (string) $m->keyword;
        $this->fInterval = $m->interval_min;
        $this->fTimeout = $m->timeout;
        $this->fInsecure = $m->insecure;
    }

    public function save(NoneCore $core): void
    {
        $this->fUrl = trim($this->fUrl);
        if ($this->fUrl !== '' && ! preg_match('#^https?://#i', $this->fUrl)) {
            $this->fUrl = 'https://'.$this->fUrl;
        }
        $this->validate([
            'fName' => 'nullable|string|max:80',
            'fUrl' => ['required', 'string', 'max:500', 'url:http,https'],
            'fKeyword' => 'nullable|string|max:200',
            'fInterval' => 'required|in:1,5,15',
            'fTimeout' => 'required|integer|min:2|max:30',
        ], [], ['fUrl' => __('Adres'), 'fName' => __('Ad'), 'fKeyword' => __('Anahtar kelime'), 'fTimeout' => __('Zaman aşımı')]);
        if (! $this->editId && Monitor::count() >= 200) {
            $this->addError('fUrl', __('En fazla 200 site izlenebilir.'));

            return;
        }
        $data = ['name' => trim($this->fName) ?: (parse_url($this->fUrl, PHP_URL_HOST) ?: $this->fUrl), 'url' => $this->fUrl,
            'keyword' => trim($this->fKeyword) ?: null, 'interval_min' => (int) $this->fInterval, 'timeout' => $this->fTimeout, 'insecure' => $this->fInsecure];
        $m = $this->editId ? tap(Monitor::findOrFail($this->editId))->update($data) : Monitor::create($data + ['enabled' => true]);
        $this->editing = false;
        try {
            MonitorRun::probe($core, collect([$m->fresh()]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', type: 'ok', message: __(':n kaydedildi ve denendi.', ['n' => $m->name]));
    }

    /** site listesinden hesapları ekle: her hesabın ana alan adı (zaten izlenmeyenler) */
    public function addAccounts(NoneCore $core): void
    {
        $have = Monitor::pluck('url')->map(fn ($u) => strtolower(rtrim($u, '/')))->all();
        $n = 0;
        foreach (\App\Models\Account::orderBy('domain')->get() as $a) {
            $u = 'https://'.$a->domain;
            if (in_array(strtolower($u), $have, true) || in_array('http://'.strtolower($a->domain), $have, true) || Monitor::count() >= 200) {
                continue;
            }
            Monitor::create(['name' => $a->domain, 'url' => $u, 'interval_min' => 5, 'timeout' => 10, 'enabled' => true]);
            $n++;
        }
        $this->dispatch('toast', type: 'ok', message: $n ? __(':n site eklendi; ilk denetim bir dakika içinde.', ['n' => $n]) : __('Tüm hesapların alan adları zaten izleniyor.'));
    }

    public function checkNow(NoneCore $core, int $id): void
    {
        try {
            MonitorRun::probe($core, collect([Monitor::findOrFail($id)]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function toggle(int $id): void
    {
        $m = Monitor::findOrFail($id);
        $m->forceFill(['enabled' => ! $m->enabled, 'status' => $m->enabled ? 'unknown' : $m->status, 'fails' => 0])->save();
    }

    public function removeMonitor(): void
    {
        if ($this->deleting) {
            Monitor::whereKey($this->deleting)->delete();
        }
        $this->deleting = null;
        $this->dispatch('toast', type: 'ok', message: __('Site izlemeden çıkarıldı.'));
    }

    // ---------------------------------------------------------------- eşikler

    public function saveThresholds(): void
    {
        $this->validate([
            'th.cpu.pct' => 'required|integer|min:10|max:100', 'th.cpu.min' => 'required|integer|min:2|max:60',
            'th.mem.pct' => 'required|integer|min:10|max:100', 'th.mem.min' => 'required|integer|min:2|max:60',
            'th.load.per_core' => 'required|numeric|min:0.5|max:20', 'th.load.min' => 'required|integer|min:2|max:60',
            'th.fails' => 'required|integer|min:1|max:10',
        ], [], ['th.cpu.pct' => 'CPU %', 'th.mem.pct' => __('Bellek %'), 'th.load.per_core' => __('Yük'), 'th.fails' => __('Deneme sayısı'),
            'th.cpu.min' => __('Süre'), 'th.mem.min' => __('Süre'), 'th.load.min' => __('Süre')]);
        $t = $this->th;
        Setting::put('monitor.thresholds', [
            'cpu' => ['on' => (bool) $t['cpu']['on'], 'pct' => (int) $t['cpu']['pct'], 'min' => (int) $t['cpu']['min']],
            'mem' => ['on' => (bool) $t['mem']['on'], 'pct' => (int) $t['mem']['pct'], 'min' => (int) $t['mem']['min']],
            'load' => ['on' => (bool) $t['load']['on'], 'per_core' => (float) $t['load']['per_core'], 'min' => (int) $t['load']['min']],
            'fails' => (int) $t['fails'],
        ]);
        $this->dispatch('toast', type: 'ok', message: __('Eşikler kaydedildi.'));
    }

    public function render()
    {
        $monitors = collect();
        if ($this->tab === 'siteler') {
            $monitors = Monitor::orderByRaw("CASE status WHEN 'down' THEN 0 WHEN 'unknown' THEN 1 ELSE 2 END")->orderBy('name')->get();
            $ids = $monitors->pluck('id');
            $since24 = now()->subDay();
            $agg = fn ($from) => MonitorCheck::whereIn('monitor_id', $ids)->where('at', '>=', $from)
                ->selectRaw('monitor_id, COUNT(*) n, SUM(ok) ok, AVG(CASE WHEN ok THEN ms END) ms')->groupBy('monitor_id')->get()->keyBy('monitor_id');
            $d1 = $agg($since24);
            $d7 = $agg(now()->subDays(7));
            $d30 = $agg(now()->subDays(30));
            // son 24 saat: 48 yarım saatlik hücre (yeşil = hepsi başarılı, kırmızı = en az biri başarısız, gri = veri yok)
            $cells = MonitorCheck::whereIn('monitor_id', $ids)->where('at', '>=', $since24)->get(['monitor_id', 'at', 'ok'])
                ->groupBy('monitor_id')->map(function ($rows) use ($since24) {
                    $c = array_fill(0, 48, null);
                    foreach ($rows as $r) {
                        $i = min(47, max(0, intdiv($r->at->timestamp - $since24->timestamp, 1800)));
                        $c[$i] = ($c[$i] ?? true) && $r->ok;
                    }

                    return $c;
                });
            foreach ($monitors as $m) {
                $pct = fn ($a) => $a && $a->n ? round(100 * $a->ok / $a->n, $a->ok == $a->n ? 0 : 2) : null;
                $m->up24 = $pct($d1[$m->id] ?? null);
                $m->up7 = $pct($d7[$m->id] ?? null);
                $m->up30 = $pct($d30[$m->id] ?? null);
                $m->avg24 = isset($d1[$m->id]) && $d1[$m->id]->ms !== null ? (int) round($d1[$m->id]->ms) : null;
                $m->cells = $cells[$m->id] ?? array_fill(0, 48, null);
            }
        }

        return view('livewire.monitoring', ['monitors' => $monitors])->title(__('İzleme'));
    }
}
