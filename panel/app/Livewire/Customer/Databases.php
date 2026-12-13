<?php

namespace App\Livewire\Customer;

use App\Livewire\Accounts\Index as AccountsIndex;
use App\Services\CustomerCore;
use App\Services\Features;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Müşterinin kendi veritabanları ve kullanıcıları (karar #89). Hesap adı her zaman oturumdan gelir. */
#[Layout('layouts::user')]
class Databases extends Component
{
    public array $dbs = [];
    public array $users = [];
    public ?string $error = null;

    public ?string $modal = null; // create | user | grant | password | deleteDb | deleteUser | credentials
    public string $mName = '';
    public bool $withUser = true;
    public string $mUser = '';
    public string $mDb = '';
    public string $mLevel = 'all';
    public string $confirm = '';
    public ?array $credentials = null;

    public function mount(CustomerCore $core): void
    {
        $this->load($core);
    }

    public function load(CustomerCore $core): void
    {
        try {
            $r = $core->call('db.list', timeout: 30);
            $this->dbs = $r['databases'] ?? [];
            $this->users = $r['users'] ?? [];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function prefix(): string
    {
        return auth('customer')->user()->username.'_';
    }

    private function suffix(string $v): string
    {
        return preg_replace('/^'.preg_quote($this->prefix(), '/').'/', '', mb_strtolower(trim($v)));
    }

    private function own(string $name): bool
    {
        return str_starts_with($name, $this->prefix());
    }

    public function open(string $modal, string $db = '', string $user = ''): void
    {
        $this->resetErrorBag();
        $this->reset('mName', 'mUser', 'mDb', 'confirm', 'credentials');
        $this->withUser = true;
        $this->mLevel = 'all';
        if (($db !== '' && ! $this->own($db)) || ($user !== '' && ! $this->own($user))) {
            return;
        }
        $this->mDb = $db;
        $this->mUser = $user;
        $this->modal = $modal;
    }

    public function close(): void
    {
        $this->reset('modal', 'credentials', 'confirm');
    }

    public function save(CustomerCore $core): void
    {
        $this->resetErrorBag();
        $me = auth('customer')->user();
        try {
            switch ($this->modal) {
                case 'create':
                    $this->validate(['mName' => ['required', 'regex:/^[a-z0-9][a-z0-9_]{0,31}$/']], ['mName.regex' => __('Küçük harf, rakam ve _ (en fazla 32 karakter).')], ['mName' => __('ad')]);
                    $limit = (int) Features::effective($me, 'databases');
                    $count = count($this->dbs);
                    try { // sınır MySQL + PostgreSQL toplamı (karar #113)
                        $count += count($core->call('pg.list')['databases'] ?? []);
                    } catch (NoneCoreException) {
                    }
                    if ($limit !== -1 && $count >= $limit) {
                        $this->addError('mName', __('Veritabanı sınırın dolu (:count/:limit). Daha fazlası için hizmet sağlayıcınla görüş.', ['count' => $count, 'limit' => $limit]));

                        return;
                    }
                    $db = $core->call('db.create', ['name' => $this->suffix($this->mName)])['name'];
                    if ($this->withUser) {
                        $pass = AccountsIndex::newPassword();
                        $user = $core->call('db.user.create', ['user' => $this->suffix($this->mName), 'password' => $pass])['user'];
                        $core->call('db.grant', ['db' => $db, 'user' => $user, 'level' => 'all']);
                        $this->credentials = ['db' => $db, 'user' => $user, 'password' => $pass];
                        $this->modal = 'credentials';
                    } else {
                        $this->dispatch('toast', type: 'ok', message: __(':db oluşturuldu.', ['db' => $db]));
                        $this->close();
                    }
                    break;
                case 'user':
                    $this->validate(['mUser' => ['required', 'regex:/^[a-z0-9][a-z0-9_]{0,31}$/']], ['mUser.regex' => __('Küçük harf, rakam ve _ (en fazla 32 karakter).')], ['mUser' => __('kullanıcı adı')]);
                    $pass = AccountsIndex::newPassword();
                    $user = $core->call('db.user.create', ['user' => $this->suffix($this->mUser), 'password' => $pass])['user'];
                    $this->credentials = ['user' => $user, 'password' => $pass];
                    $this->modal = 'credentials';
                    break;
                case 'grant':
                    $this->validate(['mDb' => ['required'], 'mUser' => ['required'], 'mLevel' => ['in:all,readonly,none']], [], ['mDb' => __('veritabanı'), 'mUser' => __('kullanıcı')]);
                    $core->call('db.grant', ['db' => $this->suffix($this->mDb), 'user' => $this->suffix($this->mUser), 'level' => $this->mLevel]);
                    $this->dispatch('toast', type: 'ok', message: ['all' => __('Tam yetki verildi.'), 'readonly' => __('Salt okunur yetki verildi.'), 'none' => __('Yetki kaldırıldı.')][$this->mLevel]);
                    $this->close();
                    break;
                case 'password':
                    $pass = AccountsIndex::newPassword();
                    $core->call('db.user.password', ['user' => $this->suffix($this->mUser), 'password' => $pass]);
                    $this->credentials = ['user' => $this->mUser, 'password' => $pass];
                    $this->modal = 'credentials';
                    break;
                case 'deleteDb':
                    if ($this->confirm !== $this->mDb) {
                        $this->addError('confirm', __('Onay için veritabanı adını aynen yaz.'));

                        return;
                    }
                    $core->call('db.delete', ['name' => $this->suffix($this->mDb), 'confirm' => $this->mDb], timeout: 1800);
                    $this->dispatch('toast', type: 'ok', message: __(':mdb silindi. Silmeden önce alınan yedek sunucuda saklanıyor.', ['mdb' => $this->mDb]));
                    $this->close();
                    break;
                case 'deleteUser':
                    $core->call('db.user.delete', ['user' => $this->suffix($this->mUser)]);
                    $this->dispatch('toast', type: 'ok', message: __(':s silindi.', ['s' => $this->mUser]));
                    $this->close();
                    break;
            }
        } catch (NoneCoreException $e) {
            $field = ['create' => 'mName', 'user' => 'mUser', 'grant' => 'mLevel', 'deleteDb' => 'confirm'][$this->modal] ?? 'form';
            $this->addError($field, $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $me = auth('customer')->user();

        return view('livewire.customer.databases', ['limit' => (int) Features::effective($me, 'databases'), 'prefix' => $this->prefix(), 'pma' => (bool) Features::effective($me, 'phpmyadmin')])->title(__('Veritabanları'));
    }
}
