<?php

namespace App\Livewire\Mail;

use App\Models\Account;
use App\Services\Features;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * E-posta (karar #124). Root: sunucu durumu, kuyruk ve seçilen hesabın kutuları. Müşteri paneli alt sınıfı
 * (Customer\Mail) yalnızca kendi hesabını yönetir; sınırları paket/hesap özellikleri belirler, NoneCore da denetler.
 * Parolalar panelde saklanmaz; açarken ya da değiştirirken bir kez gösterilir.
 */
#[Layout('layouts::app')]
class Index extends Component
{
    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    public array $status = [];

    public array $mail = [];      // mail.list sonucu

    public array $domains = [];   // hesabın tüm alan adları

    public array $queue = [];

    public bool $showQueue = false;

    public ?string $error = null;

    public ?string $modal = null; // box | password | quota | delete | alias | aliasdel | info | disable

    public string $mDomain = '';

    public string $mLocal = '';

    public string $mPassword = '';

    public int $mQuota = 1024;

    public string $mTo = '';

    public bool $mKeep = true;

    // karar #129: otomatik yanıt, filtreler, catch-all
    public bool $mAutoOn = false;

    public string $mSubject = '';

    public string $mBody = '';

    public string $mFrom = '';

    public string $mUntil = '';

    public int $mDays = 1;

    public string $mAllow = '';

    public string $mBlock = '';

    public string $mSpam = 'junk';

    public string $mCatch = '';

    public ?string $target = null;

    public ?array $shown = null;

    public ?array $ptr = null;

    // e-postası dışarıda (karar #157)
    public string $mProvider = 'google';

    public string $mMx = '';

    public string $mSpf = '';

    public ?array $extResult = null; // DNS başka yerdeyse eklenecek kayıtlar // e-postanın çıktığı IP'lerin ters DNS durumu (yalnızca root)

    public function mount(NoneCore $core): void
    {
        if ($this->account !== '' && ! Account::where('username', $this->account)->exists()) {
            $this->account = '';
        }
        $this->load($core);
    }

    /**
     * E-postanın çıktığı IP'nin (varsayılan rota) ters DNS kaydı yoksa ya da başka bir IP'ye çözülüyorsa
     * Gmail/Outlook iletileri reddeder (450 4.7.25) ya da istenmeyenlere atar. Sayfa açılınca ayrıca
     * yüklenir (DNS sorgusu sürebilir), sonuç 6 saat önbellekte durur.
     */
    public function checkPtr(NoneCore $core, bool $fresh = false): void
    {
        if ($this->isUser() || ! ($this->status['installed'] ?? false)) {
            return;
        }
        if ($fresh) {
            cache()->forget('np.mail.ptr');
        }
        if (($this->status['relay']['scope'] ?? '') === 'all') { // tüm e-posta dış SMTP'den çıkıyor: PTR önemsiz
            $this->ptr = [];

            return;
        }
        try {
            $rows = cache()->remember('np.mail.ptr', now()->addHours(6), function () use ($core) {
                $d = $core->call('dns.ptr.status', timeout: 90);

                return collect($d['ips'] ?? [])->filter(fn ($r) => ($r['main'] ?? false) && ($r['public'] ?? false))
                    ->map(fn ($r) => ['ip' => $r['ip'], 'ptr' => $r['ptr'][0] ?? '', 'forward' => (bool) ($r['forward_ok'] ?? false),
                        'match' => (bool) ($r['match_host'] ?? false), 'hostname' => $d['hostname'] ?? ''])->values()->all();
            });
            $this->ptr = collect($rows)->filter(fn ($r) => $r['ptr'] === '' || ! $r['forward'] || ! $r['match'])->values()->all();
            if ($fresh) {
                $this->dispatch('toast', type: $this->ptr ? 'error' : 'ok', message: $this->ptr ? __('Ters DNS kaydı hâlâ eksik.') : __('Ters DNS kaydı doğru görünüyor.'));
            }
        } catch (NoneCoreException) {
            $this->ptr = [];
        }
    }

    #[\Livewire\Attributes\On('mail-relay-changed')]
    public function relayChanged(NoneCore $core): void
    {
        $this->load($core);
        $this->checkPtr($core);
    }

    /** alan adının "e-postası dışarıda" kaydı (mail.list → external) */
    public function external(string $dom): ?array
    {
        return collect($this->mail['external'] ?? [])->firstWhere('domain', $dom);
    }

    public function updatedMProvider(): void
    {
        $dom = $this->target ?? $this->mDomain;
        if ($this->mProvider === 'microsoft' && ! str_contains($this->mMx, 'outlook') && ! str_contains($this->mMx, 'microsoft')) {
            $this->mMx = '0 '.str_replace('.', '-', (string) $dom).'.mail.protection.outlook.com';
        }
        if ($this->mProvider === 'other' && (str_contains($this->mMx, 'outlook.com') || str_contains($this->mMx, 'microsoft'))) {
            $this->mMx = '';
        }
    }

    protected function isUser(): bool
    {
        return false;
    }

    protected function acc(): ?Account
    {
        return $this->account !== '' ? Account::with('package')->where('username', $this->account)->first() : null;
    }

    public function load(NoneCore $core): void
    {
        $this->error = null;
        try {
            $this->status = $this->isUser() ? ['installed' => true] : $core->call('mail.status', timeout: 30);
            $this->mail = $this->domains = [];
            if ($this->account !== '' && ($this->status['installed'] ?? false)) {
                if ($a = $this->acc()) {
                    Features::applyMail($core, $a); // sınırlar her açılışta güncel (paket değişmiş olabilir)
                }
                $this->mail = $core->call('mail.list', ['username' => $this->account, 'usage' => true], timeout: 40);
                $this->domains = collect($core->call('domain.list', ['username' => $this->account], timeout: 30)['accounts'][0]['domains'] ?? [])
                    ->pluck('name')->all();
            }
        } catch (NoneCoreException $e) {
            if ($e->errorCode === 'not_installed') {
                $this->status['installed'] = false;
            } else {
                $this->error = $e->getMessage();
            }
        }
    }

    public function updatedAccount(NoneCore $core): void
    {
        if (! Account::where('username', $this->account)->exists()) {
            $this->account = '';
        }
        $this->load($core);
    }

    public function toggleQueue(NoneCore $core): void
    {
        $this->showQueue = ! $this->showQueue;
        $this->loadQueue($core);
    }

    public function loadQueue(NoneCore $core): void
    {
        if ($this->isUser() || ! $this->showQueue) {
            return;
        }
        try {
            $this->queue = $core->call('mail.queue', timeout: 30)['items'] ?? [];
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function queueAction(NoneCore $core, string $action, string $id = ''): void
    {
        if ($this->isUser() || ! in_array($action, ['flush', 'delete', 'delete_all'], true)) {
            return;
        }
        try {
            $core->call('mail.queue.action', ['action' => $action, 'ids' => $id !== '' ? [$id] : []], timeout: 120);
            $this->dispatch('toast', type: 'ok', message: $action === 'flush' ? __('Kuyruktaki iletiler yeniden deneniyor.') : __('İleti kuyruktan silindi.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->loadQueue($core);
        $this->load($core);
    }

    public function open(string $modal, string $target = '', string $domain = ''): void
    {
        $this->resetErrorBag();
        $this->modal = $modal;
        $this->target = $target ?: null;
        $this->mDomain = $domain ?: ($this->domains[0] ?? '');
        $this->mLocal = '';
        $this->mTo = '';
        $this->mPassword = \App\Livewire\Accounts\Index::newPassword();
        $lim = (int) ($this->mail['limits']['box_mb'] ?? 1024);
        $this->mQuota = $lim > 0 ? min(1024, $lim) : 1024;
        if ($modal === 'external') {
            $x = $this->external($domain ?: $target);
            $this->mProvider = $x['provider'] ?? 'google';
            $dom = $domain ?: $target;
            $this->mMx = $x && $x['provider'] !== 'google' ? implode("\n", array_map(fn ($m) => rtrim($m, '.'), $x['mx'] ?? []))
                : '0 '.str_replace('.', '-', $dom).'.mail.protection.outlook.com';
            $this->mSpf = ($x['provider'] ?? '') === 'other' ? (string) ($x['spf'] ?? '') : '';
            $this->extResult = null;
        }
        if ($modal === 'quota') {
            $this->mQuota = (int) ($this->box($target)['quota_mb'] ?? $this->mQuota);
        }
        if ($modal === 'forward') {
            $b = $this->box($target);
            $this->mTo = implode("\n", $b['forward'] ?? []);
            $this->mKeep = (bool) ($b['keep_copy'] ?? true) || empty($b['forward']);
        }
        if ($modal === 'auto') {
            $a = $this->box($target)['auto_reply'] ?? [];
            $this->mAutoOn = (bool) ($a['enabled'] ?? true);
            $this->mSubject = (string) ($a['subject'] ?? __('Otomatik yanıt'));
            $this->mBody = (string) ($a['body'] ?? '');
            $this->mFrom = (string) ($a['from'] ?? '');
            $this->mUntil = (string) ($a['until'] ?? '');
            $this->mDays = (int) ($a['days'] ?? 1) ?: 1;
        }
        if ($modal === 'filters') {
            $b = $this->box($target);
            $this->mAllow = implode("\n", $b['allow'] ?? []);
            $this->mBlock = implode("\n", $b['block'] ?? []);
            $this->mSpam = ($b['spam_action'] ?? '') ?: 'junk';
        }
        if ($modal === 'catchall') {
            $this->mCatch = (string) (collect($this->mail['domains'] ?? [])->firstWhere('name', $target)['catch_all'] ?? '');
        }
        if ($modal === 'alias' && $target) {
            $al = $this->alias($target);
            $this->mLocal = $al['local'] ?? '';
            $this->mDomain = substr(strrchr($target, '@'), 1);
            $this->mTo = implode("\n", $al['to'] ?? []);
        }
    }

    protected function box(?string $addr): array
    {
        foreach ($this->mail['domains'] ?? [] as $d) {
            foreach ($d['boxes'] as $b) {
                if ($b['address'] === $addr) {
                    return $b;
                }
            }
        }

        return [];
    }

    protected function alias(?string $addr): array
    {
        foreach ($this->mail['domains'] ?? [] as $d) {
            foreach ($d['aliases'] as $a) {
                if ($a['address'] === $addr) {
                    return $a;
                }
            }
        }

        return [];
    }

    public function newPassword(): void
    {
        $this->mPassword = \App\Livewire\Accounts\Index::newPassword();
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        if ($this->account === '' || ! $this->modal) {
            return;
        }
        if (in_array($this->modal, ['box', 'password'], true)) {
            $v = \Illuminate\Support\Facades\Validator::make(['p' => $this->mPassword], ['p' => \App\Support\PasswordPolicy::rules('customer', [$this->account, $this->mLocal])], [], ['p' => __('parola')]);
            if ($v->fails()) {
                $this->addError('modal', $v->errors()->first('p'));

                return;
            }
        }
        $u = ['username' => $this->account];
        try {
            switch ($this->modal) {
                case 'box':
                    if (! in_array($this->mDomain, $this->domains, true)) {
                        $this->addError('modal', __('Alan adını seç.'));

                        return;
                    }
                    $r = $core->call('mail.box.create', $u + ['domain' => $this->mDomain, 'local' => strtolower(trim($this->mLocal)),
                        'password' => $this->mPassword, 'quota_mb' => max(0, $this->mQuota)], timeout: 60);
                    $this->shown = ['address' => $r['address'], 'password' => $this->mPassword, 'host' => 'mail.'.$this->mDomain];
                    break;
                case 'password':
                    $core->call('mail.box.update', $u + ['address' => $this->target, 'password' => $this->mPassword], timeout: 60);
                    $this->shown = ['address' => $this->target, 'password' => $this->mPassword, 'host' => 'mail.'.substr(strrchr($this->target, '@'), 1)];
                    break;
                case 'quota':
                    $core->call('mail.box.update', $u + ['address' => $this->target, 'quota_mb' => max(0, $this->mQuota)], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __('Kota değişti.'));
                    break;
                case 'delete':
                    $core->call('mail.box.delete', $u + ['address' => $this->target, 'confirm' => $this->target], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __(':a silindi; iletiler 30 gün karantinada.', ['a' => $this->target]));
                    break;
                case 'alias':
                    $to = collect(preg_split('/[\s,;]+/', $this->mTo))->map(fn ($x) => strtolower(trim($x)))->filter()->values()->all();
                    if (! $to) {
                        $this->addError('modal', __('En az bir hedef adres yaz.'));

                        return;
                    }
                    $core->call('mail.alias.set', $u + ['domain' => $this->mDomain, 'local' => strtolower(trim($this->mLocal)), 'to' => $to], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __('Yönlendirme kaydedildi.'));
                    break;
                case 'forward':
                    $to = collect(preg_split('/[\s,;]+/', $this->mTo))->map(fn ($x) => strtolower(trim($x)))->filter()->values()->all();
                    $core->call('mail.box.update', $u + ['address' => $this->target, 'forward' => $to, 'keep_copy' => $this->mKeep], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: $to ? __('Yönlendirme kaydedildi.') : __('Yönlendirme kaldırıldı.'));
                    break;
                case 'auto':
                    $core->call('mail.box.update', $u + ['address' => $this->target, 'auto_reply' => [
                        'enabled' => $this->mAutoOn, 'subject' => trim($this->mSubject), 'body' => trim($this->mBody),
                        'from' => $this->mFrom, 'until' => $this->mUntil, 'days' => max(1, min(30, $this->mDays)),
                    ]], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: $this->mAutoOn ? __('Otomatik yanıt açıldı.') : __('Otomatik yanıt kapatıldı.'));
                    break;
                case 'filters':
                    $split = fn ($t) => collect(preg_split('/[\s,;]+/', $t))->map(fn ($x) => strtolower(trim($x)))->filter()->values()->all();
                    $core->call('mail.box.update', $u + ['address' => $this->target, 'allow' => $split($this->mAllow), 'block' => $split($this->mBlock),
                        'spam_action' => in_array($this->mSpam, ['junk', 'inbox', 'delete'], true) ? $this->mSpam : 'junk'], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __('Filtreler kaydedildi.'));
                    break;
                case 'catchall':
                    $core->call('mail.domain.set', $u + ['domain' => $this->target, 'catch_all' => strtolower(trim($this->mCatch))], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: $this->mCatch !== '' ? __('Catch-all açıldı.') : __('Catch-all kapatıldı.'));
                    break;
                case 'aliasdel':
                    $al = $this->alias($this->target);
                    $core->call('mail.alias.set', $u + ['domain' => substr(strrchr($this->target, '@'), 1), 'local' => $al['local'] ?? '', 'to' => []], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __('Yönlendirme silindi.'));
                    break;
                case 'external':
                    $r = $core->call('mail.external.set', $u + ['domain' => $this->target, 'provider' => $this->mProvider,
                        'mx' => $this->mProvider === 'google' ? [] : array_values(array_filter(array_map('trim', preg_split('/\R/', $this->mMx)))),
                        'spf' => $this->mProvider === 'other' ? trim($this->mSpf) : ''], timeout: 90);
                    $this->dispatch('toast', type: 'ok', message: ($r['dns_local'] ?? false)
                        ? __(':d için e-posta sağlayıcısı :p olarak ayarlandı; DNS kayıtları güncellendi.', ['d' => $this->target, 'p' => self::providerName($this->mProvider)])
                        : __(':d için e-posta sağlayıcısı :p olarak ayarlandı; alan adı firmanda yapılacak kayıtlar kartta.', ['d' => $this->target, 'p' => self::providerName($this->mProvider)]));
                    break;
                case 'internal':
                    $r = $core->call('mail.external.set', $u + ['domain' => $this->target, 'provider' => 'none'], timeout: 90);
                    $this->dispatch('toast', type: 'ok', message: __(':d yeniden bu sunucunun e-postasını kullanıyor.', ['d' => $this->target]));
                    if (! ($r['dns_local'] ?? true)) {
                        $this->extResult = ['domain' => $this->target, 'records' => $r['records'] ?? []];
                    }
                    break;
                case 'disable':
                    $core->call('mail.domain.disable', $u + ['domain' => $this->target], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __(':d için e-posta kapatıldı.', ['d' => $this->target]));
                    break;
            }
        } catch (NoneCoreException $e) {
            $this->addError('modal', $e->getMessage());

            return;
        }
        $this->modal = null;
        $this->load($core);
    }

    public function toggleBox(NoneCore $core, string $addr): void
    {
        $b = $this->box($addr);
        try {
            $core->call('mail.box.update', ['username' => $this->account, 'address' => $addr, 'disabled' => ! ($b['disabled'] ?? false)], timeout: 60);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function issueCert(NoneCore $core, string $domain): void
    {
        @set_time_limit(400);
        try {
            $core->call('mail.cert.issue', ['username' => $this->account, 'domain' => $domain], timeout: 380);
            $this->dispatch('toast', type: 'ok', message: __('mail.:d için sertifika alındı.', ['d' => $domain]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function closeShown(): void
    {
        $this->shown = null;
        $this->modal = null;
    }

    public static function providerName(string $p): string
    {
        return match ($p) { 'google' => 'Google Workspace', 'microsoft' => 'Microsoft 365', default => __('dış sağlayıcı') };
    }

    public function render()
    {
        $by = collect($this->mail['domains'] ?? [])->keyBy('name');

        return view('livewire.mail.index', [
            'accounts' => $this->isUser() ? [] : Account::orderBy('username')->pluck('username')->all(),
            'isUser' => $this->isUser(),
            'webmailRoute' => fn (string $addr) => $this->isUser() ? route('u.mail.webmail', ['adres' => $addr]) : route('mail.webmail', ['hesap' => $this->account, 'adres' => $addr]),
            'profileRoute' => fn (string $addr) => $this->isUser() ? route('u.mail.profile', ['adres' => $addr]) : route('mail.profile', ['hesap' => $this->account, 'adres' => $addr]),
            'byDomain' => $by,
            'lim' => $this->mail['limits'] ?? null,
            'used' => $this->mail['used'] ?? ['boxes' => 0, 'aliases' => 0],
        ])->title(__('E-posta'));
    }
}
