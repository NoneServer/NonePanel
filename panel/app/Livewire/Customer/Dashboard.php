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
        $s = rescue(fn () => $core->call('stats.site', ['days' => 30], timeout: 30), null, false);
        if ($s) {
            $this->stats = ['totals' => $s['totals'] ?? [], 'days' => array_slice($s['days'] ?? [], -30)];
        }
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
        ])->title(__('Genel bakış'));
    }
}
