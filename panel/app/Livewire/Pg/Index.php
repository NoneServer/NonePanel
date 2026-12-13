<?php

namespace App\Livewire\Pg;

use App\Livewire\Accounts\Index as AccountsIndex;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Hesap başına PostgreSQL (karar #113): veritabanları, kullanıcılar, yetki seviyeleri (tam / salt okuma).
 * Müşteri paneli alt sınıfı kullanır (Customer\Postgres); NoneCore orada CustomerCore'dur: hesap zorla oturumdaki hesap.
 */
#[Layout('layouts::app')]
class Index extends Component
{
    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    public array $accounts = [];
    public ?array $data = null;
    public ?string $error = null;

    public ?string $modal = null; // create | user | grant | password | deleteDb | deleteUser | credentials
    public string $mName = '';
    public bool $withUser = true;
    public string $mPass = '';
    public string $mDb = '';
    public string $target = '';
    public string $confirm = '';
    public array $levels = [];       // grant modalı: kullanıcı → all | readonly | none
    public ?array $credentials = null;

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

    public function load(NoneCore $core): void
    {
        if ($this->account === '') {
            $this->data = null;

            return;
        }
        try {
            $this->data = $core->call('pg.list', ['username' => $this->account], timeout: 60);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function updatedAccount(NoneCore $core): void
    {
        $this->modal = null;
        $this->data = null;
        $this->load($core);
    }

    /** Pencere kapanınca parola durumda kalmasın */
    public function updatedModal(): void
    {
        if ($this->modal === null) {
            $this->credentials = null;
            $this->mPass = '';
        }
    }

    public function prefix(): string
    {
        return $this->account.'_';
    }

    /** Kullanıcı ön ekli ya da ön eksiz yazabilir */
    protected function suffix(string $v): string
    {
        $v = strtolower(trim($v));

        return str_starts_with($v, $this->prefix()) ? substr($v, strlen($this->prefix())) : $v;
    }

    /** Açılabilecek veritabanı kalmadıysa hata metni (yönetici panelinde sınır yok) */
    protected function limitError(): ?string
    {
        return null;
    }

    public function openCreate(): void
    {
        $this->resetErrorBag();
        $this->mName = '';
        $this->withUser = true;
        $this->modal = 'create';
    }

    public function openUser(): void
    {
        $this->resetErrorBag();
        $this->mName = '';
        $this->mDb = '';
        $this->mPass = AccountsIndex::newPassword();
        $this->modal = 'user';
    }

    public function generate(): void
    {
        $this->mPass = AccountsIndex::newPassword();
    }

    public function openGrant(string $db): void
    {
        $d = collect($this->data['databases'] ?? [])->firstWhere('name', $db);
        if (! $d) {
            return;
        }
        $this->resetErrorBag();
        $this->target = $db;
        $this->levels = [];
        foreach ($this->data['users'] ?? [] as $u) {
            $this->levels[$u['name']] = $d['users'][$u['name']] ?? 'none';
        }
        $this->modal = 'grant';
    }

    public function askPassword(string $user): void
    {
        $this->target = $user;
        $this->mPass = AccountsIndex::newPassword();
        $this->resetErrorBag();
        $this->modal = 'password';
    }

    public function askDeleteDb(string $db): void
    {
        $this->target = $db;
        $this->confirm = '';
        $this->resetErrorBag();
        $this->modal = 'deleteDb';
    }

    public function askDeleteUser(string $user): void
    {
        $this->target = $user;
        $this->resetErrorBag();
        $this->modal = 'deleteUser';
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        $nameRule = ['mName' => ['required', 'regex:/^[a-z0-9][a-z0-9_]{0,31}$/']];
        $nameMsg = ['mName.regex' => __('Küçük harf, rakam ve _ (en fazla 32 karakter).')];
        try {
            switch ($this->modal) {
                case 'create':
                    $this->mName = $this->suffix($this->mName);
                    $this->validate($nameRule, $nameMsg, ['mName' => __('ad')]);
                    if ($msg = $this->limitError()) {
                        $this->addError('mName', $msg);

                        return;
                    }
                    $db = $core->call('pg.db.create', ['username' => $this->account, 'name' => $this->mName], timeout: 60)['name'];
                    if ($this->withUser) {
                        $pass = AccountsIndex::newPassword();
                        $user = $core->call('pg.user.create', ['username' => $this->account, 'user' => $this->mName, 'password' => $pass], timeout: 30)['user'];
                        $core->call('pg.grant', ['username' => $this->account, 'db' => $db, 'user' => $user, 'level' => 'all'], timeout: 30);
                        $this->credentials = ['db' => $db, 'user' => $user, 'password' => $pass];
                        $this->modal = 'credentials';
                    } else {
                        $this->modal = null;
                        $this->dispatch('toast', type: 'ok', message: __(':n oluşturuldu.', ['n' => $db]));
                    }
                    break;
                case 'user':
                    $this->mName = $this->suffix($this->mName);
                    $this->validate($nameRule + ['mPass' => ['required', 'min:12']], $nameMsg, ['mName' => __('ad'), 'mPass' => __('parola')]);
                    $user = $core->call('pg.user.create', ['username' => $this->account, 'user' => $this->mName, 'password' => $this->mPass], timeout: 30)['user'];
                    if ($this->mDb !== '') {
                        $core->call('pg.grant', ['username' => $this->account, 'db' => $this->mDb, 'user' => $user, 'level' => 'all'], timeout: 30);
                    }
                    $this->credentials = ['db' => $this->mDb, 'user' => $user, 'password' => $this->mPass];
                    $this->modal = 'credentials';
                    break;
                case 'password':
                    $this->validate(['mPass' => ['required', 'min:12']], [], ['mPass' => __('parola')]);
                    $core->call('pg.user.password', ['username' => $this->account, 'user' => $this->target, 'password' => $this->mPass], timeout: 30);
                    $this->credentials = ['db' => '', 'user' => $this->target, 'password' => $this->mPass];
                    $this->modal = 'credentials';
                    break;
                case 'grant':
                    $d = collect($this->data['databases'] ?? [])->firstWhere('name', $this->target);
                    foreach ($this->levels as $user => $level) {
                        if (! in_array($level, ['all', 'readonly', 'none'], true) || ($d['users'][$user] ?? 'none') === $level) {
                            continue;
                        }
                        $core->call('pg.grant', ['username' => $this->account, 'db' => $this->target, 'user' => $user, 'level' => $level], timeout: 30);
                    }
                    $this->modal = null;
                    $this->dispatch('toast', type: 'ok', message: __('Yetkiler kaydedildi.'));
                    break;
                case 'deleteDb':
                    if ($this->confirm !== $this->target) {
                        $this->addError('confirm', __('Onay için veritabanının tam adını yaz.'));

                        return;
                    }
                    $core->call('pg.db.delete', ['username' => $this->account, 'name' => $this->target, 'confirm' => $this->confirm], timeout: 600);
                    $this->modal = null;
                    $this->dispatch('toast', type: 'ok', message: __(':n silindi. Silmeden önce alınan döküm karantinada duruyor.', ['n' => $this->target]));
                    break;
                case 'deleteUser':
                    $core->call('pg.user.delete', ['username' => $this->account, 'user' => $this->target], timeout: 60);
                    $this->modal = null;
                    $this->dispatch('toast', type: 'ok', message: __(':n silindi.', ['n' => $this->target]));
                    break;
            }
        } catch (NoneCoreException $e) {
            $this->addError('modal', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.pg.index', ['customer' => false])->title(__('PostgreSQL'));
    }
}
