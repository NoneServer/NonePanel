<?php

namespace App\Livewire\WebApps;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Hazır uygulama kurulumu (karar #149): WordPress, WooCommerce, OpenCart, PrestaShop, Joomla, Drupal, Laravel,
 * Nextcloud, phpBB. Paket resmi kaynaktan, özeti doğrulanarak indirilir; kurulum hesabın kafesinde çalışır.
 * Müşteri paneli alt sınıfı kullanır (Customer\WebApps); NoneCore orada CustomerCore'dur: hesap zorla oturumdaki hesap.
 */
#[Layout('layouts::app')]
class Index extends Component
{
    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    public array $accounts = [];
    public ?array $catalog = null;
    public ?array $data = null;
    public ?string $error = null;

    public ?string $modal = null; // install | log | remove | update
    public string $fApp = '';
    public string $fHost = '';
    public string $fPath = '';
    public string $fTitle = '';
    public string $fUser = '';
    public string $fPass = '';
    public string $fMail = '';
    public string $fLocale = 'tr';
    public bool $dropDb = true;

    public string $target = '';
    public array $logLines = [];
    public bool $logRunning = false;

    /** Az önce başlatılan kurulumun yönetici bilgileri; günlük penceresinde bir kez gösterilir, kapanınca silinir */
    public ?array $fresh = null;

    /** Uygulama tanıtımları (çevrilir); sıra NoneCore kataloğundan gelir */
    public static function about(string $key): string
    {
        return match ($key) {
            'wordpress' => __('Blog ve kurumsal siteler için en yaygın içerik yönetim sistemi.'),
            'woocommerce' => __('WordPress ve WooCommerce birlikte: WordPress üzerinde e-ticaret mağazası.'),
            'opencart' => __('Hafif ve hızlı e-ticaret yazılımı.'),
            'prestashop' => __('Kapsamlı e-ticaret platformu. Özeti doğrulanabilen son dal (8.x) kurulur.'),
            'joomla' => __('Esnek içerik yönetim sistemi; çok dilli siteler için güçlü.'),
            'drupal' => __('Büyük ve karmaşık siteler için içerik yönetim çatısı.'),
            'laravel' => __('PHP uygulama çatısı: veritabanı bağlı, boş bir proje iskeleti kurulur.'),
            'nextcloud' => __('Kendi bulut depolaman: dosyalar, takvim, kişiler ve paylaşım.'),
            'phpbb' => __('Köklü ve güvenilir forum yazılımı.'),
            default => '',
        };
    }

    public static function tint(string $key): string
    {
        return match ($key) {
            'wordpress' => '#2271b1', 'woocommerce' => '#7f54b3', 'opencart' => '#23a1d1', 'prestashop' => '#df0067',
            'joomla' => '#f44321', 'drupal' => '#0678be', 'laravel' => '#f53003', 'nextcloud' => '#0082c9', 'phpbb' => '#105289',
            default => '#666',
        };
    }

    public function mount(NoneCore $core): void
    {
        try {
            $this->accounts = collect($core->call('domain.list', timeout: 30)['accounts'])->pluck('username')->sort()->values()->all();
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
        if ($this->account === '' || ! in_array($this->account, $this->accounts, true)) {
            $this->account = $this->accounts[0] ?? '';
        }
        $this->load($core);
    }

    protected function allowed(): bool
    {
        return true;
    }

    public function load(NoneCore $core): void
    {
        if ($this->account === '') {
            $this->data = $this->catalog = null;

            return;
        }
        try {
            $prev = collect($this->data['apps'] ?? [])->filter(fn ($a) => $a['running'])->keyBy('id')->all();
            $this->data = $core->call('webapp.list', ['username' => $this->account], timeout: 60);
            $this->catalog ??= $core->call('webapp.catalog', ['username' => $this->account], timeout: 60);
            $this->error = null;
            foreach ($this->data['apps'] as $a) {
                if (isset($prev[$a['id']]) && ! $a['running']) {
                    $was = $prev[$a['id']]['action'];
                    $ok = $a['error'] === '' && $a['status'] === 'ready';
                    $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: match (true) {
                        $ok && $was === 'install' => __(':t kuruldu.', ['t' => $a['title']]),
                        $ok => __(':t güncellendi: :v', ['t' => $a['title'], 'v' => $a['version']]),
                        default => $a['error'] ?: __('İşlem başarısız; günlüğe bak.'),
                    });
                }
            }
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function refreshCatalog(NoneCore $core): void
    {
        $this->catalog = null;
        $this->load($core);
    }

    public function updatedAccount(NoneCore $core): void
    {
        $this->modal = null;
        $this->data = $this->catalog = null;
        $this->load($core);
    }

    public function running(): bool
    {
        return collect($this->data['apps'] ?? [])->contains(fn ($a) => $a['running']);
    }

    public function def(string $key): ?array
    {
        return collect($this->catalog['apps'] ?? [])->firstWhere('key', $key);
    }

    /** Uygulama için seçilebilecek alan adları: kendi kökü olanlar (Laravel, Drupal) yalnızca ek/alt alan adlarında */
    public function hostsFor(string $key): array
    {
        $d = $this->def($key);
        $taken = collect($this->data['apps'] ?? []);

        return collect($this->catalog['sites'] ?? [])->map(function ($s) use ($d, $taken) {
            $why = '';
            if ($s['busy'] === 'python') {
                $why = __('Python uygulamasına bağlı');
            } elseif (($d['own_domain'] ?? false) && $s['kind'] === 'primary') {
                $why = __('ana alan adı olamaz');
            } elseif ($taken->contains(fn ($a) => $a['host'] === $s['host'] && in_array($a['app'], ['laravel', 'drupal'], true))) {
                $why = __('kökü başka bir uygulamada');
            } elseif (($d['own_domain'] ?? false) && $taken->contains(fn ($a) => $a['host'] === $s['host'])) {
                $why = __('üzerinde başka uygulama var');
            }

            return $s + ['why' => $why];
        })->all();
    }

    public static function newPassword(): string
    {
        $abc = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789';
        do {
            $p = '';
            for ($i = 0; $i < 18; $i++) {
                $p .= $abc[random_int(0, strlen($abc) - 1)];
            }
        } while (! preg_match('/[a-z]/', $p) || ! preg_match('/[A-Z]/', $p) || ! preg_match('/\d/', $p));

        return $p;
    }

    protected function defaultMail(): string
    {
        return (string) (auth()->user()->email ?? '');
    }

    public function openInstall(string $key): void
    {
        $d = $this->def($key);
        if (! $d || ! $this->allowed()) {
            return;
        }
        $this->resetErrorBag();
        $this->fApp = $key;
        $hosts = collect($this->hostsFor($key))->where('why', '');
        $this->fHost = (string) ($hosts->first()['host'] ?? '');
        $this->fPath = '';
        $this->fTitle = '';
        $this->fUser = 'yonetici';
        if (app()->getLocale() === 'en') {
            $this->fUser = 'siteadmin';
        }
        $this->fPass = self::newPassword();
        $this->fMail = $this->defaultMail();
        $this->fLocale = app()->getLocale() === 'en' ? 'en' : 'tr';
        $this->modal = 'install';
    }

    public function regenerate(): void
    {
        $this->fPass = self::newPassword();
    }

    /** Müşteri panelinde veritabanı sınırı (alt sınıf) */
    protected function checkLimits(NoneCore $core): ?string
    {
        return null;
    }

    public function install(NoneCore $core): void
    {
        $this->resetErrorBag();
        if ($this->fHost === '') {
            $this->addError('modal', __('Bir alan adı seç.'));

            return;
        }
        if ($msg = $this->checkLimits($core)) {
            $this->addError('modal', $msg);

            return;
        }
        try {
            $r = $core->call('webapp.install', ['username' => $this->account, 'app' => $this->fApp, 'host' => $this->fHost,
                'path' => trim(strtolower($this->fPath), ' /'), 'title' => trim($this->fTitle), 'admin_user' => trim($this->fUser),
                'admin_pass' => $this->fPass, 'admin_mail' => trim($this->fMail), 'locale' => $this->fLocale], timeout: 120);
            $this->fresh = ['id' => $r['id'], 'user' => trim($this->fUser), 'pass' => $this->fPass, 'mail' => trim($this->fMail)];
            $this->fPass = '';
            $this->catalog = null;
            $this->load($core);
            $this->openLog($core, $r['id']);
            $this->logRunning = true;
        } catch (NoneCoreException $e) {
            $this->addError('modal', $e->getMessage());
        }
    }

    public function askUpdate(string $id): void
    {
        $this->target = $id;
        $this->modal = 'update';
    }

    public function doUpdate(NoneCore $core): void
    {
        try {
            $core->call('webapp.update', ['username' => $this->account, 'id' => $this->target], timeout: 120);
            $this->load($core);
            $this->openLog($core, $this->target);
            $this->logRunning = true;
        } catch (NoneCoreException $e) {
            $this->modal = null;
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function closeLog(): void
    {
        $this->modal = null;
        $this->fresh = null;
    }

    public function openLog(NoneCore $core, string $id): void
    {
        $this->target = $id;
        $this->logRunning = false;
        $this->modal = 'log';
        $this->refreshLog($core);
    }

    public function refreshLog(NoneCore $core): void
    {
        if ($this->modal !== 'log' || $this->target === '') {
            return;
        }
        try {
            $r = $core->call('webapp.log', ['username' => $this->account, 'id' => $this->target], timeout: 30);
            $this->logLines = $r['lines'] ?? [];
            $was = $this->logRunning;
            $this->logRunning = (bool) ($r['running'] ?? false);
            if ($was && ! $this->logRunning) {
                $this->load($core);
            }
        } catch (NoneCoreException $e) {
            $this->logLines = [$e->getMessage()];
            $this->logRunning = false;
        }
    }

    public function askRemove(string $id): void
    {
        $this->target = $id;
        $this->dropDb = true;
        $this->modal = 'remove';
    }

    public function doRemove(NoneCore $core): void
    {
        try {
            $r = $core->call('webapp.remove', ['username' => $this->account, 'id' => $this->target, 'keep_db' => ! $this->dropDb], timeout: 300);
            $this->dispatch('toast', type: 'ok', message: __('Uygulama kaldırıldı.').' '.implode(' · ', $r['notes'] ?? []));
            $this->catalog = null;
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->modal = null;
        $this->load($core);
    }

    public function app(string $id): ?array
    {
        return collect($this->data['apps'] ?? [])->firstWhere('id', $id);
    }

    public function render()
    {
        return view('livewire.webapps.index', ['customer' => false, 'canInstall' => true])->title(__('Uygulama kurulumu'));
    }
}
