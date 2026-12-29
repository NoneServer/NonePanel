<?php

namespace App\Livewire\Backup;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Dış yedekleme hedefleri: Google Drive / OneDrive bağlama sihirbazı, yedekler, geri yükleme (karar #87). */
#[Layout('layouts::app')]
class Remote extends Component
{
    use \App\Livewire\Concerns\VerifiesTwoFactor;

    // şifre anahtarını yeniden gösterme (karar #97): root 2FA kodu, müşteri panel parolası ister
    public ?string $keyDest = null;
    public string $keyProof = '';
    public ?array $keyShown = null;

    public array $dests = [];
    public array $oauth = [];
    public array $st = [];
    public ?string $error = null;

    // sihirbaz: provider → login → settings → key
    public ?string $step = null;
    public string $provider = '';
    public array $auth = [];
    public string $authState = '';
    public string $login = '';
    public array $f = [];
    public bool $existing = false;
    public string $password = '';
    public string $newKey = '';
    public bool $keySaved = false;
    // şifreli (enc) ya da şifresiz (plain) hedef (0.1.5); şifresizde riski onaylamak gerekir
    public string $mode = 'enc';
    public bool $plainAck = false;

    // düzenleme
    public ?string $editing = null;

    // yedekler / geri yükleme
    public ?string $browsing = null;
    public array $snaps = [];
    public string $snapAccount = '';
    public ?array $restore = null;
    public string $rWhat = 'all';
    public string $rPath = '';
    public string $rDB = '';
    public bool $rAck = false;

    public ?string $deleting = null;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $r = $core->call('backup.dest.list', timeout: 30);
            $this->dests = $r['destinations'] ?? [];
            $this->oauth = $r['oauth'] ?? [];
            $this->st = $core->call('backup.status', timeout: 30);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    protected function defaults(): array
    {
        return ['name' => '', 'folder' => '', 'time' => '04:00', 'keep_daily' => 7, 'keep_weekly' => 4, 'keep_monthly' => 3,
            'all_accounts' => true, 'accounts' => [], 'server' => true, 'enabled' => true];
    }

    public function openWizard(): void
    {
        $this->resetErrorBag();
        $this->reset('provider', 'auth', 'authState', 'login', 'existing', 'password', 'newKey', 'keySaved', 'mode', 'plainAck');
        $this->f = $this->defaults();
        $this->step = 'provider';
    }

    public function choose(NoneCore $core, string $provider): void
    {
        $this->resetErrorBag();
        if (! in_array($provider, ['gdrive', 'onedrive'], true) || ! ($this->oauth['configured'][$provider] ?? false)) {
            return;
        }
        $this->provider = $provider;
        $this->startAuth($core);
    }

    public function startAuth(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            $this->auth = $core->call('backup.dest.auth.start', ['provider' => $this->provider], timeout: 40);
            $this->authState = 'pending';
            $this->step = 'login';
        } catch (NoneCoreException $e) {
            $this->addError('wizard', $e->getMessage());
        }
    }

    public function pollAuth(NoneCore $core): void
    {
        if ($this->step !== 'login' || ! ($this->auth['auth_id'] ?? null) || $this->authState !== 'pending') {
            return;
        }
        try {
            $r = $core->call('backup.dest.auth.poll', ['auth_id' => $this->auth['auth_id']], timeout: 40);
            $this->authState = $r['state'];
            if ($r['state'] === 'ok') {
                $this->login = $r['login'] ?? '';
                $this->f['name'] = ($this->provider === 'gdrive' ? 'Google Drive' : 'OneDrive').($this->login ? ' ('.$this->login.')' : '');
                $this->step = 'settings';
            }
        } catch (NoneCoreException $e) {
            $this->authState = 'error';
            $this->addError('wizard', $e->getMessage());
        }
    }

    protected function params(): array
    {
        return [
            'name' => trim((string) $this->f['name']), 'time' => trim((string) $this->f['time']), 'enabled' => (bool) $this->f['enabled'],
            'keep_daily' => (int) $this->f['keep_daily'], 'keep_weekly' => (int) $this->f['keep_weekly'], 'keep_monthly' => (int) $this->f['keep_monthly'],
            'all_accounts' => (bool) $this->f['all_accounts'], 'accounts' => array_values($this->f['accounts'] ?? []), 'server' => (bool) $this->f['server'],
        ];
    }

    public function create(NoneCore $core): void
    {
        $this->resetErrorBag();
        $plain = $this->mode === 'plain';
        if ($plain && ! $this->plainAck) {
            $this->addError('wizard', __('Şifresiz yedek için riski anladığını onayla.'));

            return;
        }
        try {
            $r = $core->call('backup.dest.create', $this->params() + [
                'auth_id' => $this->auth['auth_id'] ?? '', 'folder' => trim((string) $this->f['folder']),
                'password' => ! $plain && $this->existing ? trim($this->password) : '',
                'encrypt' => ! $plain,
            ], timeout: 300);
            $this->password = '';
            $this->load($core);
            if ($plain) {
                $this->step = null;
                $this->dispatch('toast', type: 'ok', message: __('Hedef eklendi. Yedekler şifresiz arşiv olarak gönderilecek.'));
            } elseif (! empty($r['password'])) {
                $this->newKey = $r['password'];
                $this->step = 'key';
            } else {
                $this->step = null;
                $this->dispatch('toast', type: 'ok', message: __('Var olan yedeğe bağlanıldı.'));
            }
        } catch (NoneCoreException $e) {
            $this->addError('wizard', $e->getMessage());
        }
    }

    public function finishKey(): void
    {
        if (! $this->keySaved) {
            $this->addError('wizard', __('Anahtarı kaydettiğini onayla.'));

            return;
        }
        $this->newKey = '';
        $this->step = null;
        $this->dispatch('toast', type: 'ok', message: __('Hedef eklendi.'));
    }

    public function openEdit(string $id): void
    {
        $d = collect($this->dests)->firstWhere('id', $id);
        if (! $d) {
            return;
        }
        $this->resetErrorBag();
        $this->f = collect($d)->only(['name', 'time', 'keep_daily', 'keep_weekly', 'keep_monthly', 'all_accounts', 'server', 'enabled'])->all() + ['accounts' => $d['accounts'] ?? [], 'folder' => $d['folder']];
        $this->editing = $id;
    }

    public function saveEdit(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            $core->call('backup.dest.update', $this->params() + ['id' => $this->editing], timeout: 30);
            $this->editing = null;
            $this->dispatch('toast', type: 'ok', message: __('Hedef ayarları kaydedildi.'));
            $this->load($core);
        } catch (NoneCoreException $e) {
            $this->addError('edit', $e->getMessage());
        }
    }

    public function runNow(NoneCore $core, string $id): void
    {
        try {
            $core->call('backup.dest.run', ['id' => $id], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Dış yedek başladı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function poll(NoneCore $core): void
    {
        $was = $this->st['running']['id'] ?? null;
        $this->load($core);
        if ($was && ! ($this->st['running'] ?? null)) {
            $last = collect($this->st['jobs'] ?? [])->firstWhere('id', $was);
            $ok = in_array($last['state'] ?? '', ['ok', 'partial'], true);
            $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok ? __('İş tamamlandı: :t', ['t' => $last['title'] ?? '']) : __('İş başarısız oldu: :t', ['t' => $last['title'] ?? '']));
            if ($this->browsing) {
                $this->loadSnaps($core);
            }
        }
    }

    public function browse(NoneCore $core, string $id): void
    {
        $this->browsing = $id;
        $this->snapAccount = '';
        $this->restore = null;
        $this->loadSnaps($core);
    }

    public function updatedSnapAccount(NoneCore $core): void
    {
        $this->loadSnaps($core);
    }

    public function loadSnaps(NoneCore $core): void
    {
        $this->resetErrorBag('snaps');
        try {
            $this->snaps = $core->call('backup.dest.snapshots', ['id' => $this->browsing, 'account' => $this->snapAccount], timeout: 300)['snapshots'] ?? [];
        } catch (NoneCoreException $e) {
            $this->snaps = [];
            $this->addError('snaps', $e->getMessage());
        }
    }

    public function openRestore(string $snap): void
    {
        $s = collect($this->snaps)->firstWhere('id', $snap);
        if (! $s || ($s['kind'] ?? '') !== 'account') {
            return;
        }
        $this->resetErrorBag();
        $this->restore = $s;
        $this->rWhat = 'all';
        $this->rPath = '';
        $this->rDB = '';
        $this->rAck = false;
    }

    public function startRestore(NoneCore $core): void
    {
        $this->resetErrorBag();
        if (! $this->rAck) {
            $this->addError('restore', __('Üzerine yazılacağını onayla.'));

            return;
        }
        try {
            $core->call('backup.dest.restore', ['id' => $this->browsing, 'snapshot' => $this->restore['id'], 'what' => $this->rWhat,
                'path' => $this->rWhat === 'files' ? trim($this->rPath) : '', 'db' => $this->rWhat === 'db' ? trim($this->rDB) : ''], timeout: 300);
            $this->restore = null;
            $this->dispatch('toast', type: 'ok', message: __('Geri yükleme başladı.'));
            $this->load($core);
        } catch (NoneCoreException $e) {
            $this->addError('restore', $e->getMessage());
        }
    }

    public function askDelete(string $id): void
    {
        $this->deleting = $id;
    }

    public function doDelete(NoneCore $core): void // "delete" CSP ayrıştırıcısında anahtar sözcük (#108)
    {
        try {
            $core->call('backup.dest.delete', ['id' => $this->deleting], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Hedef kaldırıldı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->deleting = null;
        $this->load($core);
    }

    public function askKey(string $id): void
    {
        $this->resetErrorBag();
        $this->reset('keyProof', 'keyShown');
        $this->keyDest = $id;
    }

    protected function proveKey(): bool
    {
        return $this->verifyOtp($this->keyProof, 'keyProof');
    }

    public function revealKey(NoneCore $core): void
    {
        $this->resetErrorBag('keyProof');
        if (! $this->keyDest || ! $this->proveKey()) {
            return;
        }
        try {
            $this->keyShown = $core->call('backup.dest.key', ['id' => $this->keyDest], timeout: 30);
            $this->keyProof = '';
        } catch (NoneCoreException $e) {
            $this->addError('keyProof', $e->getMessage());
        }
    }

    public function closeModals(): void
    {
        $this->keyDest = null;
        $this->keyShown = null;
        $this->step = null;
        $this->editing = null;
        $this->browsing = null;
        $this->restore = null;
        $this->deleting = null;
        $this->newKey = '';
    }

    public function render()
    {
        return view('livewire.backup.remote')->title(__('Dış yedekleme'));
    }
}
