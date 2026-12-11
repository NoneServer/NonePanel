<?php

namespace App\Livewire\Mysql;

use App\Livewire\Accounts\Index as AccountsIndex;
use App\Models\Account;
use App\Services\Features;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::app')]
class Databases extends Component
{
    public string $tab = 'databases'; // databases | users (rota belirler)

    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    #[Url(as: 'ara', except: '')]
    public string $q = '';

    public array $dbs = [];
    public array $users = [];
    public ?string $error = null;

    /** Açık pencere: create | user | grant | password | deleteDb | deleteUser */
    public ?string $modal = null;
    public string $mAccount = '';
    public string $mName = '';
    public bool $withUser = true;
    public string $mDb = '';
    public string $mUser = '';
    public string $mLevel = 'all';
    public array $mPrivs = [];
    public string $confirm = '';
    /** Bir kez gösterilen bağlantı bilgileri */
    public ?array $credentials = null;

    public function mount(NoneCore $core, string $tab = 'databases'): void
    {
        $this->tab = $tab;
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $r = $core->call('db.list', $this->account ? ['username' => $this->account] : [], timeout: 60);
            $this->dbs = $r['databases'];
            $this->users = $r['users'];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function updatedAccount(): void
    {
        $this->load(app(NoneCore::class));
    }

    public function open(string $modal, string $a = '', string $b = ''): void
    {
        $this->resetErrorBag();
        $this->reset('mName', 'mDb', 'mUser', 'confirm', 'credentials');
        $this->mLevel = 'all';
        $this->mPrivs = $this->preset('all');
        $this->withUser = true;
        $this->mAccount = $this->account ?: (Account::orderBy('domain')->value('username') ?? '');
        $this->modal = $modal;
        // a/b: tam adlar (alpha_wp). Hesap ön ekten çıkarılır.
        if ($modal === 'grant') {
            $this->mDb = $a;
            $this->mUser = $b;
            $this->mAccount = explode('_', $a ?: $b, 2)[0];
            $this->loadCurrent();
        } elseif (in_array($modal, ['password', 'deleteUser'], true)) {
            $this->mUser = $a;
            $this->mAccount = explode('_', $a, 2)[0];
        } elseif ($modal === 'deleteDb') {
            $this->mDb = $a;
            $this->mAccount = explode('_', $a, 2)[0];
        }
    }

    /** Ön ayar → yetki listesi */
    private function preset(string $level): array
    {
        return match ($level) {
            'all' => array_keys(config('db-privileges')),
            'readonly' => ['SELECT', 'SHOW VIEW', 'LOCK TABLES'],
            default => [],
        };
    }

    /** Seçili kullanıcının bu veritabanındaki mevcut yetkileri */
    private function loadCurrent(): void
    {
        $cur = collect(collect($this->dbs)->firstWhere('name', $this->mDb)['users'] ?? [])->firstWhere('user', $this->mUser);
        if ($cur) {
            $this->mPrivs = $cur['privileges'];
            $this->mLevel = $cur['level'];
        }
    }

    public function updatedMDb(): void
    {
        $this->loadCurrent();
    }

    public function updatedMUser(): void
    {
        $this->loadCurrent();
    }

    public function updatedMLevel(): void
    {
        if ($this->mLevel !== 'custom') {
            $this->mPrivs = $this->preset($this->mLevel);
        }
    }

    public function updatedMPrivs(): void
    {
        $all = array_keys(config('db-privileges'));
        $this->mPrivs = array_values(array_intersect($all, $this->mPrivs)); // sırayı koru, bilinmeyeni at
        $ro = $this->preset('readonly');
        $this->mLevel = match (true) {
            count($this->mPrivs) === count($all) => 'all',
            ! $this->mPrivs => 'none',
            count($this->mPrivs) === count($ro) && ! array_diff($ro, $this->mPrivs) => 'readonly',
            default => 'custom',
        };
    }

    public function close(): void
    {
        $this->reset('modal', 'credentials', 'confirm');
    }

    /** Hesabın veritabanı sınırı (Hesap özellikleri → Veritabanı). -1 sınırsız. */
    private function dbLimitReached(string $account): ?string
    {
        $a = Account::with('package')->where('username', $account)->first();
        if (! $a) {
            return __('Hesap bulunamadı.');
        }
        $limit = (int) Features::effective($a, 'databases');
        $count = collect($this->dbs)->where('account', $account)->count();
        if ($this->account !== $account) {
            $count = count(app(NoneCore::class)->call('db.list', ['username' => $account])['databases'] ?? []);
        }

        return $limit !== -1 && $count >= $limit
            ? __(':domain için veritabanı sınırı dolu (:count/:limit). Sınırı Hesap özellikleri\'nden artırabilirsin.', ['domain' => $a->domain, 'count' => $count, 'limit' => $limit])
            : null;
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        $suffix = fn ($v) => preg_replace('/^'.preg_quote($this->mAccount, '/').'_/', '', mb_strtolower(trim($v)));
        try {
            switch ($this->modal) {
                case 'create':
                    $this->validate(['mAccount' => ['required', 'exists:accounts,username'], 'mName' => ['required', 'regex:/^[a-z0-9][a-z0-9_]{0,31}$/']],
                        ['mName.regex' => __('Küçük harf, rakam ve _ (en fazla 32 karakter).')], ['mName' => __('ad'), 'mAccount' => __('hesap')]);
                    if ($msg = $this->dbLimitReached($this->mAccount)) {
                        $this->addError('mName', $msg);

                        return;
                    }
                    $db = $core->call('db.create', ['username' => $this->mAccount, 'name' => $suffix($this->mName)])['name'];
                    if ($this->withUser) {
                        $pass = AccountsIndex::newPassword();
                        $user = $core->call('db.user.create', ['username' => $this->mAccount, 'user' => $suffix($this->mName), 'password' => $pass])['user'];
                        $core->call('db.grant', ['username' => $this->mAccount, 'db' => $db, 'user' => $user, 'level' => 'all']);
                        $this->credentials = ['db' => $db, 'user' => $user, 'password' => $pass];
                        $this->modal = 'credentials';
                    } else {
                        $this->dispatch('toast', type: 'ok', message: __(':db oluşturuldu.', ['db' => $db]));
                        $this->close();
                    }
                    break;

                case 'user':
                    $this->validate(['mAccount' => ['required', 'exists:accounts,username'], 'mUser' => ['required', 'regex:/^[a-z0-9][a-z0-9_]{0,31}$/']],
                        ['mUser.regex' => __('Küçük harf, rakam ve _ (en fazla 32 karakter).')], ['mUser' => __('kullanıcı adı')]);
                    $pass = AccountsIndex::newPassword();
                    $user = $core->call('db.user.create', ['username' => $this->mAccount, 'user' => $suffix($this->mUser), 'password' => $pass])['user'];
                    $this->credentials = ['user' => $user, 'password' => $pass];
                    $this->modal = 'credentials';
                    break;

                case 'grant':
                    $this->validate(['mDb' => ['required'], 'mUser' => ['required'], 'mLevel' => ['in:all,readonly,custom,none']], [], ['mDb' => __('veritabanı'), 'mUser' => __('kullanıcı')]);
                    if ($this->mLevel === 'custom' && ! $this->mPrivs) {
                        $this->addError('mLevel', __('En az bir yetki seç ya da "Yetkiyi kaldır"ı seç.'));

                        return;
                    }
                    $r = $core->call('db.grant', ['username' => $this->mAccount, 'db' => $this->mDb, 'user' => $this->mUser, 'level' => $this->mLevel, 'privileges' => $this->mPrivs]);
                    $n = count($r['privileges'] ?? []);
                    $this->dispatch('toast', type: 'ok', message: ['all' => "Tam yetki verildi ({$n} yetki).", 'readonly' => 'Salt okunur yetki verildi.', 'custom' => "{$n} yetki verildi.", 'none' => __('Yetki kaldırıldı.')][$this->mLevel] ?? __('Yetkiler güncellendi.'));
                    $this->close();
                    break;

                case 'password':
                    $pass = AccountsIndex::newPassword();
                    $core->call('db.user.password', ['username' => $this->mAccount, 'user' => $this->mUser, 'password' => $pass]);
                    $this->credentials = ['user' => $this->mUser, 'password' => $pass];
                    $this->modal = 'credentials';
                    break;

                case 'deleteDb':
                    if ($this->confirm !== $this->mDb) {
                        $this->addError('confirm', __('Onay için veritabanı adını aynen yaz.'));

                        return;
                    }
                    $core->call('db.delete', ['username' => $this->mAccount, 'name' => $this->mDb, 'confirm' => $this->mDb], timeout: 1800);
                    $this->dispatch('toast', type: 'ok', message: __(':mdb silindi. Silmeden önce alınan yedek karantinada.', ['mdb' => $this->mDb]));
                    $this->close();
                    break;

                case 'deleteUser':
                    $core->call('db.user.delete', ['username' => $this->mAccount, 'user' => $this->mUser]);
                    $this->dispatch('toast', type: 'ok', message: __(':s silindi.', ['s' => $this->mUser]));
                    $this->close();
                    break;
            }
        } catch (NoneCoreException $e) {
            $field = ['create' => 'mName', 'user' => 'mUser', 'grant' => 'mLevel', 'deleteDb' => 'confirm'][$this->modal] ?? null;
            $field ? $this->addError($field, $e->getMessage()) : $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $acc = Account::orderBy('domain')->get(['username', 'domain'])->keyBy('username');

        return view('livewire.mysql.databases', [
            'listDbs' => collect($this->dbs)->when($q !== '', fn ($c) => $c->filter(fn ($d) => str_contains($d['name'], $q)))->values(),
            'listUsers' => collect($this->users)->when($q !== '', fn ($c) => $c->filter(fn ($u) => str_contains($u['user'], $q)))->values(),
            'accounts' => $acc,
            'modalDbs' => collect($this->dbs)->where('account', $this->mAccount)->pluck('name'),
            'modalUsers' => collect($this->users)->where('account', $this->mAccount)->pluck('user'),
        ])->title($this->tab === 'users' ? __('Veritabanı kullanıcıları') : __('Veritabanları'));
    }
}
