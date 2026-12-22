<?php

namespace App\Livewire\Accounts;

use App\Services\NoneCoreException;
use App\Models\Account;
use App\Models\Package;
use App\Services\NoneCore;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Eski sunucudan (CWP) taşıma (karar #122). İki yol: geçici SSH anahtarıyla çekme ya da sunucuya yüklenmiş yedek
 * dosyası/klasörü. Hesap ve alan adlarını panel açar (müşteri kaydı burada tutulur); dosya, veritabanı, DNS kaydı ve
 * zamanlanmış görevleri NoneCore arka planda taşır.
 */
#[Layout('layouts::app')]
class Migrate extends Component
{
    #[Url(as: 'tasima', history: true)]
    public string $sid = '';

    public array $s = [];

    public array $sessions = [];

    public string $mode = 'ssh';

    public bool $restrict = true;

    public string $fromIp = '';

    public string $path = '';

    public string $host = '';

    public int $port = 22;

    /** kaynak kullanıcı adı → ['on', 'target', 'domain'] */
    public array $plan = [];

    public ?int $packageId = null;

    public string $php = '';

    public array $phps = [];

    public array $what = ['files' => true, 'dbs' => true, 'dns' => true, 'cron' => true, 'mail' => true];

    /** hedef → panel parolası (yalnızca bu oturumda gösterilir) */
    public array $passwords = [];

    public array $rowErrors = [];

    public bool $confirmClose = false;

    public ?string $error = null;

    public function mount(NoneCore $core): void
    {
        $this->packageId = Package::shared()->orderBy('id')->value('id');
        try {
            $this->phps = collect($core->call('php.list')['versions'] ?? [])->where('usable', true)->pluck('version')->sortDesc()->values()->all();
        } catch (NoneCoreException) {
            $this->phps = [];
        }
        $this->php = in_array(\App\Models\Setting::get('php.default'), $this->phps, true) ? \App\Models\Setting::get('php.default') : ($this->phps[0] ?? '');
        try {
            $this->fromIp = (string) ($core->call('dns.status')['server_ip'] ?? '');
        } catch (NoneCoreException) {
        }
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        $this->error = null;
        try {
            $this->sessions = $core->call('migrate.list')['sessions'] ?? [];
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
        if ($this->sid !== '') {
            try {
                $this->s = $core->call('migrate.status', ['id' => $this->sid]);
                $this->host = $this->host ?: (string) ($this->s['host'] ?? '');
                $this->port = (int) ($this->s['port'] ?? 0) ?: 22;
                $this->initPlan(false);
            } catch (NoneCoreException $e) {
                $this->sid = '';
                $this->s = [];
                $this->error = $e->getMessage();
            }
        }
    }

    public function start(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            $r = $core->call('migrate.create', $this->mode === 'ssh'
                ? ['mode' => 'ssh', 'restrict' => $this->restrict, 'from_ip' => trim($this->fromIp)]
                : ['mode' => 'archive', 'path' => trim($this->path)], timeout: 60);
        } catch (NoneCoreException $e) {
            $this->addError($this->mode === 'ssh' ? 'fromIp' : 'path', $e->getMessage());

            return;
        }
        $this->sid = $r['id'];
        $this->s = $r;
        $this->plan = $this->passwords = $this->rowErrors = [];
        if ($this->mode === 'archive') {
            $this->scan($core);
        }
    }

    public function open(NoneCore $core, string $id): void
    {
        $this->sid = $id;
        $this->plan = $this->passwords = $this->rowErrors = [];
        $this->load($core);
    }

    public function back(NoneCore $core): void
    {
        $this->sid = '';
        $this->s = [];
        $this->plan = $this->passwords = $this->rowErrors = [];
        $this->host = '';
        $this->load($core);
    }

    public function scan(NoneCore $core): void
    {
        $this->resetErrorBag();
        @set_time_limit(700);
        $p = ['id' => $this->sid];
        if (($this->s['mode'] ?? '') === 'ssh') {
            $this->validate(['host' => 'required|string|max:253', 'port' => 'required|integer|min:1|max:65535'], [], ['host' => __('Sunucu adresi')]);
            $p += ['host' => trim($this->host), 'port' => $this->port];
        }
        try {
            $this->s = $core->call('migrate.scan', $p, timeout: 660);
        } catch (NoneCoreException $e) {
            $this->addError('scan', $e->getMessage());

            return;
        }
        $this->initPlan(true);
    }

    /** taranan hesaplar için satırlar: hedef ad, kaynak ad sunucuda boşsa aynısı */
    protected function initPlan(bool $reset): void
    {
        foreach ($this->s['accounts'] ?? [] as $a) {
            $u = $a['username'];
            if (! $reset && isset($this->plan[$u])) {
                continue;
            }
            $target = $u;
            if (! preg_match('/^[a-z][a-z0-9]{2,15}$/', $target) || $this->taken($target)) {
                $base = substr(preg_replace('/[^a-z0-9]/', '', strtolower($u)) ?: 'site', 0, 13);
                $base = preg_match('/^[a-z]/', $base) ? $base : 's'.$base;
                for ($i = 2; $i < 100 && $this->taken($base.$i); $i++);
                $target = $base.$i;
            }
            $this->plan[$u] = ['on' => ! $this->migrated($u) && ($a['domain'] ?? '') !== '', 'target' => $target, 'domain' => (string) ($a['domain'] ?? '')];
        }
    }

    protected function taken(string $u): bool
    {
        return (bool) posix_getpwnam($u) || Account::where('username', $u)->exists();
    }

    protected function migrated(string $source): bool
    {
        foreach ($this->s['items'] ?? [] as $it) {
            if ($it['source'] === $source && in_array($it['state'], ['queued', 'running', 'done'], true)) {
                return true;
            }
        }

        return false;
    }

    public function migrate(NoneCore $core): void
    {
        $this->resetErrorBag();
        $this->rowErrors = [];
        @set_time_limit(900);
        $pkg = Package::find($this->packageId);
        if (! $pkg || ! in_array($this->php, $this->phps, true)) {
            $this->addError('migrate', __('Paket ve PHP sürümünü seç.'));

            return;
        }
        $accounts = collect($this->s['accounts'] ?? [])->keyBy('username');
        $rows = collect($this->plan)->filter(fn ($r) => $r['on'] ?? false);
        if ($rows->isEmpty()) {
            $this->addError('migrate', __('Taşınacak en az bir hesap seç.'));

            return;
        }
        $targets = $rows->pluck('target')->map(fn ($t) => trim(strtolower($t)));
        if ($targets->duplicates()->isNotEmpty()) {
            $this->addError('migrate', __('Aynı kullanıcı adı iki hesaba verilemez: :u', ['u' => $targets->duplicates()->first()]));

            return;
        }
        $what = array_map(fn ($v) => (bool) $v, $this->what);
        foreach ($rows as $src => $row) {
            $a = $accounts[$src] ?? null;
            $target = trim(strtolower($row['target']));
            $domain = strtolower(trim($row['domain'] ?? ''));
            if (! $a) {
                continue;
            }
            if (! preg_match('/^[a-z][a-z0-9]{2,15}$/', $target)) {
                $this->rowErrors[$src] = __('Kullanıcı adı 3–16 karakter, küçük harfle başlar, yalnızca a-z 0-9.');

                continue;
            }
            if ($this->taken($target)) {
                $this->rowErrors[$src] = __('Bu ad sunucuda zaten var: :u', ['u' => $target]);

                continue;
            }
            if (! preg_match('/^(?=.{3,253}$)([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/', $domain)) {
                $this->rowErrors[$src] = __('Ana alan adını yaz (ör. ornek.com).');

                continue;
            }
            $password = Index::newPassword();
            try {
                $res = $core->call('account.create', ['username' => $target, 'domain' => $domain, 'php' => $this->php,
                    'password' => $password, 'limits' => $pkg->limits()], timeout: 180);
            } catch (NoneCoreException $e) {
                $this->rowErrors[$src] = $e->getMessage();

                continue;
            }
            $acc = Account::create(['username' => $res['username'], 'domain' => $res['domain'], 'package_id' => $pkg->id,
                'email' => filter_var($a['email'] ?? '', FILTER_VALIDATE_EMAIL) ?: null, 'php' => $res['php'], 'uid' => $res['uid'],
                'status' => $res['status'], 'created_by' => auth()->id(), 'billing_cycle' => 'none', 'starts_at' => now()->toDateString()]);
            $acc->forceFill(['panel_password' => \Illuminate\Support\Facades\Hash::make($password)])->save();
            $warn = [];
            try {
                \App\Services\Features::apply($core, $acc->fresh('package'));
            } catch (NoneCoreException $e) {
                $warn[] = $e->getMessage();
            }
            // ek alan adları önce (alt alan adları onlara bağlı olabilir)
            foreach (collect($a['domains'] ?? [])->sortBy(fn ($d) => $d['kind'] === 'addon' ? 0 : 1) as $d) {
                if ($d['name'] === $domain) {
                    continue;
                }
                try {
                    $core->call('domain.add', ['username' => $target, 'name' => $d['name'], 'kind' => $d['kind'] === 'sub' ? 'sub' : 'addon',
                        'docroot' => (string) ($d['docroot'] ?? '')], timeout: 120);
                } catch (NoneCoreException $e) {
                    try { // klasör uygun değilse varsayılan klasörle
                        $core->call('domain.add', ['username' => $target, 'name' => $d['name'], 'kind' => $d['kind'] === 'sub' ? 'sub' : 'addon'], timeout: 120);
                        $warn[] = $d['name'].': '.__('eski klasör (:d) kullanılamadı, varsayılan klasör açıldı', ['d' => $d['docroot'] ?? '']);
                    } catch (NoneCoreException $e2) {
                        $warn[] = $d['name'].': '.$e2->getMessage();
                    }
                }
            }
            try {
                $core->call('migrate.run', ['id' => $this->sid, 'source' => $src, 'target' => $target, 'what' => $what], timeout: 30);
            } catch (NoneCoreException $e) {
                $warn[] = $e->getMessage();
            }
            $this->passwords[$target] = ['password' => $password, 'warnings' => $warn];
            $this->plan[$src]['on'] = false;
        }
        $this->load($core);
        if ($this->passwords) {
            $this->dispatch('toast', type: 'ok', message: __('Taşıma başladı; aşağıdan izleyebilirsin.'));
        }
    }

    public function poll(NoneCore $core): void
    {
        if (! ($this->s['running'] ?? false)) {
            return;
        }
        try {
            $this->s = $core->call('migrate.status', ['id' => $this->sid]);
        } catch (NoneCoreException) {
        }
        if (! ($this->s['running'] ?? false)) {
            $this->dispatch('toast', type: 'ok', message: __('Taşıma bitti. Sonuçları aşağıda gözden geçir.'));
        }
    }

    public function closeSession(NoneCore $core): void
    {
        $this->confirmClose = false;
        try {
            $r = $core->call('migrate.close', ['id' => $this->sid], timeout: 60);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());

            return;
        }
        $this->dispatch('toast', type: 'ok', message: ($this->s['mode'] ?? '') === 'ssh'
            ? (($r['remote_key_removed'] ?? false) ? __('Taşıma kapatıldı; geçici anahtar eski sunucudan ve buradan silindi.') : __('Taşıma kapatıldı; anahtar buradan silindi. Eski sunucudaki satırı elle sil.'))
            : __('Taşıma kapatıldı.'));
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.accounts.migrate', ['packages' => Package::shared()->orderBy('id')->get()])->title(__('Taşıma'));
    }
}
