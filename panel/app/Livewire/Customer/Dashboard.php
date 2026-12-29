<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\Features;
use App\Services\MenuOrder;
use App\Services\NoneCoreException;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Müşteri paneli genel bakış (karar #89, yeniden tasarım #133): kullanım, siteler ve SSL, ziyaret özeti, hızlı erişim. */
#[Layout('layouts::user')]
class Dashboard extends Component
{
    public array $acc = [];
    public array $dbs = [];
    public array $domains = [];
    public array $mail = ['boxes' => 0, 'used_kb' => 0];
    public ?array $stats = null;
    public ?string $error = null;
    /** gönderilemeyen kendi postaları (null: posta özelliği yok) */
    public ?array $mailq = null;
    /** son yedek (sunucu yedeklemesi bu hesabı kapsıyorsa) */
    public ?array $backup = null;
    /** hazır uygulamalar: kurulu olanlar ve güncellemesi olanlar */
    public array $apps = [];
    /** silme onayı bekleyen kuyruk iletileri (biçimli pencere) */
    public ?array $pendingMail = null;

    public const WIDGETS = ['attention', 'usage', 'visits', 'resources', 'mailq', 'backup', 'apps', 'sites', 'shortcuts', 'sftp', 'dbconn'];

    public function mount(CustomerCore $core): void
    {
        try {
            $this->acc = $core->account();
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();

            return;
        }
        $me = auth('customer')->user();
        $this->dbs = rescue(fn () => $core->call('db.list', timeout: 30)['databases'] ?? [], [], false);
        $this->domains = rescue(fn () => $core->call('domain.list', timeout: 30)['accounts'][0]['domains'] ?? [], [], false);
        if (Features::effective($me, 'mail')) {
            $m = rescue(fn () => $core->call('mail.list', ['usage' => true], timeout: 30), [], false);
            foreach ($m['domains'] ?? [] as $d) {
                foreach ((array) ($d['boxes'] ?? []) as $b) {
                    $this->mail['boxes']++;
                    $this->mail['used_kb'] += (int) ($b['used_kb'] ?? 0);
                }
            }
        }
        $this->loadMailQueue($core);
        if (! $core->backupExcluded()) {
            $runs = rescue(fn () => $core->call('backup.runs', timeout: 30)['runs'] ?? [], [], false);
            $last = collect($runs)->filter(fn ($r) => ! empty($r['finished']))->sortByDesc('finished')->first();
            $this->backup = ['last' => $last['finished'] ?? null, 'error' => (bool) ($last['accounts'][$me->username]['error'] ?? false), 'count' => count($runs)];
        }
        $this->apps = collect(rescue(fn () => $core->call('webapp.list', timeout: 30)['apps'] ?? [], [], false))
            ->map(fn ($a) => ['title' => $a['title'] ?? ($a['app'] ?? ''), 'url' => $a['url'] ?? '', 'version' => $a['version'] ?? '', 'update_to' => ! empty($a['can_update']) ? ($a['update_to'] ?? '') : ''])->values()->all();
        $s = rescue(fn () => $core->call('stats.site', ['days' => 30], timeout: 30), null, false);
        if ($s) {
            $this->stats = ['totals' => $s['totals'] ?? [], 'days' => array_slice($s['days'] ?? [], -30)];
        }
    }

    private function loadMailQueue(CustomerCore $core): void
    {
        if (! Features::effective(auth('customer')->user(), 'mail')) {
            $this->mailq = null;

            return;
        }
        $this->mailq = rescue(fn () => $core->call('mail.queue.account', timeout: 40), null, false);
    }

    public function retryMail(CustomerCore $core, array $ids = []): void
    {
        $ids = $ids ?: collect($this->mailq['items'] ?? [])->pluck('id')->all();
        try {
            $r = $core->call('mail.queue.account.action', ['action' => 'retry', 'ids' => array_slice(array_values(array_map('strval', $ids)), 0, 100)], timeout: 120);
            $this->dispatch('toast', type: 'ok', message: __(':n ileti yeniden gönderilmeye çalışılıyor.', ['n' => $r['done'] ?? 0]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->loadMailQueue($core);
    }

    public function retryOne(CustomerCore $core, string $id): void
    {
        $this->retryMail($core, [$id]);
    }

    public function askDeleteOne(string $id): void
    {
        $this->askDeleteMail([$id]);
    }

    public function askDeleteMail(array $ids = []): void
    {
        $ids = $ids ?: collect($this->mailq['items'] ?? [])->pluck('id')->all();
        $this->pendingMail = $ids ? array_slice(array_values(array_map('strval', $ids)), 0, 100) : null;
    }

    public function confirmDeleteMail(CustomerCore $core): void
    {
        $ids = $this->pendingMail ?? [];
        $this->pendingMail = null;
        if (! $ids) {
            return;
        }
        try {
            $r = $core->call('mail.queue.account.action', ['action' => 'delete', 'ids' => $ids], timeout: 120);
            $this->dispatch('toast', type: 'ok', message: __(':n ileti kuyruktan silindi.', ['n' => $r['done'] ?? 0]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->loadMailQueue($core);
    }

    public function saveLayout(array $l): void
    {
        $ids = self::WIDGETS;
        $clean = fn ($a) => array_values(array_unique(array_filter((array) $a, fn ($x) => is_string($x) && in_array($x, $ids, true))));
        // aracı üzerinden, yalnızca kendi hesabının düzeni (karar #158)
        \App\Services\Broker::call('prefs.set', ['key' => 'dash.layout', 'value' => ['order' => $clean($l['order'] ?? []), 'hidden' => $clean($l['hidden'] ?? []), 'collapsed' => $clean($l['collapsed'] ?? [])]], 15);
    }

    public function snooze(string $id, int $hours): void
    {
        if (! in_array($hours, [24, 168], true) || ! preg_match('/^[a-z0-9:._\/-]{1,120}$/', $id)) {
            return;
        }
        $key = 'dash.snooze.c'.auth('customer')->id();
        $all = array_filter((array) (\App\Models\Setting::get($key) ?: []), fn ($t) => $t > time());
        $all[$id] = time() + $hours * 3600;
        \App\Services\Broker::call('prefs.set', ['key' => 'dash.snooze', 'value' => $all], 15);
        $this->dispatch('toast', type: 'ok', message: $hours === 24 ? __('24 saat gizlendi.') : __('7 gün gizlendi.'));
    }

    /** Dikkat gerektirenler: yalnızca hesabın kendi durumu (SSL, kotalar, gönderilemeyen postalar, yedek, uygulama güncellemeleri) */
    private function attention($me): array
    {
        $items = [];
        $add = function (string $id, string $level, string $title, string $body, ?string $route = null, ?string $linkText = null) use (&$items) {
            $items[] = compact('id', 'level', 'title', 'body', 'route', 'linkText');
        };
        foreach ($this->warnings() as $w) {
            $add('ssl:'.$w['kind'].':'.$w['name'], $w['kind'] === 'expiring' ? 'warning' : 'critical', $w['name'],
                $w['kind'] === 'nossl' ? __('SSL sertifikası yok; ziyaretçiler "güvenli değil" uyarısı görür.') : ($w['kind'] === 'expired' ? __('SSL sertifikasının süresi doldu.') : __('SSL sertifikasının süresi :n gün içinde doluyor.', ['n' => max(0, $w['days'])])),
                'u.domains', __('Alan adları ve SSL'));
        }
        $L = $this->acc['limits'] ?? [];
        $p = fn ($u, $m) => $m > 0 ? (int) round($u * 100 / $m) : 0;
        foreach ([['disk', __('Disk alanı'), $p((int) ($this->acc['disk_used_mb'] ?? 0), (int) ($L['disk_mb'] ?? 0)), 'u.files'], ['inodes', __('Dosya sayısı'), $p((int) ($this->acc['inodes_used'] ?? 0), (int) ($L['inodes'] ?? 0)), null]] as [$k, $lb, $pc, $rt]) {
            if ($pc >= 85) {
                $add('quota:'.$k, $pc >= 95 ? 'critical' : 'warning', __(':l %:p dolu', ['l' => $lb, 'p' => $pc]), __('Sınıra ulaşınca yeni dosya yazılamaz; site ve e-posta etkilenebilir. Gereksiz dosyaları sil ya da hizmet sağlayıcından paket yükseltmesi iste.'), $rt, $rt ? __('Dosya yöneticisi') : null);
            }
        }
        if (($this->mailq['total'] ?? 0) > 0) {
            $add('mailq', 'warning', __(':n e-postan gönderilemedi', ['n' => $this->mailq['total']]), __('Alıcı sunucu iletileri şimdilik kabul etmiyor; sunucu bir süre yeniden deneyecek. Ayrıntı Giden posta kartında.'));
        }
        if ($this->backup !== null && $this->backup['count'] > 0) {
            if ($this->backup['error']) {
                $add('backup:err', 'critical', __('Son yedekte hesabın alınamadı'), __('Hizmet sağlayıcınla görüş.'), 'u.backups', __('Yedekler'));
            } elseif ($this->backup['last'] && Carbon::parse($this->backup['last'])->lt(now()->subDays(3))) {
                $add('backup:old', 'warning', __('Son yedek 3 günden eski'), __('Önemli bir değişiklik öncesi kendin de yedek indirebilirsin.'), 'u.backups', __('Yedekler'));
            }
        }
        foreach ($this->apps as $a) {
            if ($a['update_to']) {
                $add('app:'.md5($a['url']).':'.$a['update_to'], 'info', __(':a için güncelleme var', ['a' => $a['title']]), __(':v → :n. Güncel tutmak güvenlik açıklarına karşı korur.', ['v' => $a['version'], 'n' => $a['update_to']]), 'u.webapps', __('Uygulamalar'));
            }
        }
        $sn = array_filter((array) (\App\Models\Setting::get('dash.snooze.c'.$me->id) ?: []), fn ($t) => $t > time());
        $items = array_values(array_filter($items, fn ($i) => ! isset($sn[$i['id']])));
        $rank = ['critical' => 0, 'warning' => 1, 'info' => 2];
        usort($items, fn ($a, $b) => $rank[$a['level']] <=> $rank[$b['level']]);

        return $items;
    }

    /** SSL uyarıları: sertifikası olmayan ya da 14 günden kısa süresi kalan siteler */
    private function warnings(): array
    {
        $w = [];
        foreach ($this->domains as $d) {
            $ssl = $d['ssl'] ?? null;
            if (! $ssl) {
                if (empty($d['ssl_active'])) {
                    $w[] = ['kind' => 'nossl', 'name' => $d['name']];
                }
            } elseif (! empty($ssl['not_after'])) {
                $left = (int) floor(now()->diffInDays(Carbon::parse($ssl['not_after']), false));
                if ($left < 14) {
                    $w[] = ['kind' => $left < 0 ? 'expired' : 'expiring', 'name' => $d['name'], 'days' => $left];
                }
            }
        }

        return $w;
    }

    /** Hızlı erişim: müşterinin menü sırasıyla, paketinde olan sayfalar */
    private function shortcuts($me): array
    {
        $on = fn ($i) => ! isset($i['feature']) || Features::effective($me, $i['feature']);
        $out = [];
        foreach (MenuOrder::customer($me->id) as $i) {
            if (! $on($i) || ($i['key'] ?? '') === 'dashboard') {
                continue;
            }
            if (! empty($i['children'])) {
                foreach ($i['children'] as $c) {
                    if (is_array($c) && isset($c['route']) && $on($c)) {
                        $out[] = ['label' => __($c['label']), 'route' => $c['route'], 'icon' => $i['icon']];
                    }
                }
            } elseif (isset($i['route'])) {
                $out[] = ['label' => __($i['label']), 'route' => $i['route'], 'icon' => $i['icon']];
            }
        }

        return $out;
    }

    public function render()
    {
        $me = auth('customer')->user()->load('package');

        return view('livewire.customer.dashboard', [
            'me' => $me,
            'dbLimit' => (int) Features::effective($me, 'databases'),
            'domainLimit' => (int) Features::effective($me, 'domains'),
            'subLimit' => (int) Features::effective($me, 'subdomains'),
            'mailLimit' => Features::effective($me, 'mail') ? (int) Features::effective($me, 'mail_accounts') : null,
            'warnings' => $this->warnings(),
            'shortcuts' => $this->shortcuts($me),
            'attention' => $this->attention($me),
            'layout' => \App\Livewire\Dashboard::layoutForKey('dash.layout.c'.$me->id, self::WIDGETS),
        ])->title(__('Genel bakış'));
    }
}
