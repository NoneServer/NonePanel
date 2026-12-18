<?php

namespace App\Console\Commands;

use App\Models\Monitor;
use App\Models\MonitorCheck;
use App\Models\Setting;
use App\Services\Alerts;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Console\Command;

/**
 * İzleme (karar #123), her dakika: zamanı gelen site denetimleri (NoneCore dener) ve kaynak eşikleri.
 * Site iki denemede üst üste yanıt vermezse "erişilemiyor", sonra ilk başarılı denemede "yeniden erişilebilir" bildirimi.
 */
class MonitorRun extends Command
{
    protected $signature = 'monitor:run {--all : zamanı gelmemişleri de dene}';

    protected $description = 'Site denetimleri ve kaynak eşikleri';

    public const DEFAULTS = ['cpu' => ['on' => true, 'pct' => 90, 'min' => 10], 'mem' => ['on' => true, 'pct' => 90, 'min' => 10],
        'load' => ['on' => true, 'per_core' => 2.0, 'min' => 10], 'fails' => 2];

    public static function thresholds(): array
    {
        return array_replace_recursive(self::DEFAULTS, (array) Setting::get('monitor.thresholds', []));
    }

    public function handle(NoneCore $core): int
    {
        try {
            $this->sites($core, Monitor::where('enabled', true)->get()->filter(fn ($m) => $this->option('all') || $m->isDue()));
        } catch (NoneCoreException) {
        }
        $this->resources($core);
        // 31 günden eski denemeler silinir
        if (now()->minute === 7) {
            MonitorCheck::where('at', '<', now()->subDays(31))->delete();
        }

        return self::SUCCESS;
    }

    public static function probe(NoneCore $core, $monitors): void
    {
        (new self)->sites($core, $monitors);
    }

    protected function sites(NoneCore $core, $monitors): void
    {
        if ($monitors->isEmpty()) {
            return;
        }
        try {
            $res = $core->call('monitor.probe', ['targets' => $monitors->map(fn ($m) => ['id' => $m->id, 'url' => $m->url, 'timeout' => $m->timeout,
                'keyword' => (string) $m->keyword, 'insecure' => $m->insecure])->values()->all()], timeout: 60)['results'] ?? [];
        } catch (NoneCoreException $e) {
            if (isset($this->output)) {
                $this->error($e->getMessage());
            }

            throw $e;
        }
        $need = (int) (self::thresholds()['fails'] ?? 2);
        $byId = $monitors->keyBy('id');
        foreach ($res as $r) {
            $m = $byId[$r['id']] ?? null;
            if (! $m) {
                continue;
            }
            MonitorCheck::create(['monitor_id' => $m->id, 'at' => now(), 'ok' => $r['ok'], 'ms' => $r['ms'] ?? null, 'code' => $r['code'] ?: null]);
            $m->forceFill(['last_checked_at' => now(), 'last_ms' => $r['ms'] ?? null, 'last_code' => $r['code'] ?: null,
                'last_error' => $r['ok'] ? null : ($r['error'] ?? 'other'), 'last_detail' => $r['ok'] ? null : mb_substr((string) ($r['detail'] ?? ''), 0, 300),
                'cert_days' => $r['cert_days'] ?? $m->cert_days]);
            if ($r['ok']) {
                if ($m->status === 'down') {
                    $mins = $m->since ? max(1, (int) $m->since->diffInMinutes(now())) : null;
                    Alerts::raise('site_up', "siteup:{$m->id}:".now()->timestamp, Alerts::tr(':n yeniden erişilebilir', ['n' => $m->name]),
                        $mins ? Alerts::tr(':u yaklaşık :m dakika erişilemedi.', ['u' => $m->url, 'm' => $mins]) : $m->url, route('monitoring.index', ['sekme' => 'siteler']));
                }
                if ($m->status !== 'up') {
                    $m->since = now();
                }
                $m->status = 'up';
                $m->fails = 0;
            } else {
                $m->fails = min(65535, $m->fails + 1);
                if ($m->fails >= $need && $m->status !== 'down') {
                    $m->status = 'down';
                    $m->since = now();
                    Alerts::raise('site_down', "sitedown:{$m->id}:".now()->timestamp, Alerts::tr(':n erişilemiyor', ['n' => $m->name]),
                        Alerts::tr(':u: :e (bu sunucudan :n deneme)', ['u' => $m->url, 'e' => $m->errorText(), 'n' => $m->fails]), route('monitoring.index', ['sekme' => 'siteler']));
                }
            }
            $m->save();
        }
    }

    protected function resources(NoneCore $core): void
    {
        $t = self::thresholds();
        try {
            $h = $core->call('metrics.history', ['range' => '1h'], timeout: 20);
        } catch (NoneCoreException) {
            return;
        }
        $pts = collect($h['points'] ?? []);
        $cores = max(1, (int) ($h['cores'] ?? 1));
        $hour = now()->format('Y-m-d-H');
        $checks = [
            'cpu' => ['c', fn ($v) => $v >= $t['cpu']['pct'], fn ($v) => Alerts::tr('CPU son :m dakikada ortalama %:v', ['m' => $t['cpu']['min'], 'v' => round($v)])],
            'mem' => ['m', fn ($v) => $v >= $t['mem']['pct'], fn ($v) => Alerts::tr('Bellek son :m dakikada ortalama %:v dolu', ['m' => $t['mem']['min'], 'v' => round($v)])],
            'load' => ['l', fn ($v) => $v >= $t['load']['per_core'] * $cores, fn ($v) => Alerts::tr('Sistem yükü son :m dakikada ortalama :v (:c çekirdek)', ['m' => $t['load']['min'], 'v' => round($v, 2), 'c' => $cores])],
        ];
        foreach ($checks as $k => [$field, $over, $text]) {
            if (! ($t[$k]['on'] ?? false)) {
                continue;
            }
            $n = max(2, min(60, (int) $t[$k]['min']));
            $win = $pts->filter(fn ($p) => $p['t'] >= now()->subMinutes($n)->timestamp);
            if ($win->count() < $n - 1) {
                continue; // yeterli örnek yok (yeni başladı)
            }
            $avg = $win->avg($field);
            if ($over($avg)) {
                Alerts::raise('resource_high', "res:{$k}:{$hour}", $text($avg), Alerts::tr('Eşikleri ve geçmişi İzleme sayfasında görebilirsin.'), route('monitoring.index'));
            }
        }
    }
}
