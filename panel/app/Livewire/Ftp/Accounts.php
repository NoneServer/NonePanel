<?php

namespace App\Livewire\Ftp;

use App\Models\Account;
use App\Services\Features;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * FTP (karar #99). Root: FTP modu (yalnızca FTPS / FTP + FTPS) ve seçilen hesabın FTP hesapları.
 * Müşteri paneli alt sınıfı (Customer\Ftp) yalnızca kendi hesabının FTP hesaplarını yönetir.
 * Parolalar panelde saklanmaz; oluştururken ya da değiştirirken bir kez gösterilir.
 */
#[Layout('layouts::app')]
class Accounts extends Component
{
    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    public array $status = [];
    public array $users = [];
    public string $host = '';

    public string $server = '';
    public ?string $error = null;

    public ?string $modal = null; // add | password | dir | delete | mode
    public ?string $target = null;
    public string $mName = '';
    public string $mDir = 'public_html';
    public string $mPassword = '';
    public string $mMode = 'ftps';
    public ?array $shown = null; // [login, password]

    public function mount(NoneCore $core): void
    {
        if ($this->account !== '' && ! Account::where('username', $this->account)->exists()) {
            $this->account = '';
        }
        $this->load($core);
    }

    protected function isUser(): bool
    {
        return false;
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->status = $this->isUser() ? ['installed' => true] : $core->call('ftp.status', timeout: 30);
            $this->mMode = $this->status['mode'] ?? 'ftps';
            $this->users = [];
            if ($this->account !== '' && ($this->status['installed'] ?? false)) {
                $r = $core->call('ftp.user.list', ['username' => $this->account], timeout: 30);
                $this->users = $r['users'] ?? [];
                $this->host = $r['host'] ?? '';
                $this->server = $r['server'] ?? '';
                $this->status['mode'] = $r['mode'] ?? ($this->status['mode'] ?? 'ftps');
                $this->status['passive'] = $r['passive'] ?? '';
            }
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->errorCode === 'not_installed' ? null : $e->getMessage();
            if ($e->errorCode === 'not_installed') {
                $this->status['installed'] = false;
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

    protected function limit(): int
    {
        $a = Account::where('username', $this->account)->first();

        return $a ? (int) Features::effective($a, 'ftp_accounts') : 0;
    }

    public static function password(): string
    {
        return \App\Livewire\Accounts\Index::newPassword();
    }

    public function open(string $modal, string $target = ''): void
    {
        $this->resetErrorBag();
        $this->target = $target ?: null;
        $this->mName = '';
        $this->mPassword = self::password();
        if ($modal === 'dir') {
            $this->mDir = collect($this->users)->firstWhere('login', $target)['dir'] ?? '';
        } elseif ($modal === 'add') {
            $this->mDir = 'public_html';
        }
        $this->modal = $modal;
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        // elle yazılan FTP parolası da parola politikasına uymalı (#105)
        if (in_array($this->modal, ['add', 'password'], true)) {
            $v = \Illuminate\Support\Facades\Validator::make(['p' => $this->mPassword], ['p' => \App\Support\PasswordPolicy::rules('customer', [$this->account, $this->mName, (string) $this->target])], [], ['p' => __('parola')]);
            if ($v->fails()) {
                $this->addError('modal', $v->errors()->first('p'));

                return;
            }
        }
        try {
            switch ($this->modal) {
                case 'mode':
                    $core->call('ftp.settings.set', ['mode' => $this->mMode === 'both' ? 'both' : 'ftps'], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __('FTP ayarı kaydedildi.'));
                    break;
                case 'add':
                    $lim = $this->limit();
                    if ($lim !== -1 && count($this->users) >= $lim) {
                        $this->addError('modal', __('FTP hesabı sınırı dolu (:n). Daha fazlası için paket gerekiyor.', ['n' => $lim]));

                        return;
                    }
                    $r = $core->call('ftp.user.add', ['username' => $this->account, 'name' => trim($this->mName), 'dir' => trim($this->mDir),
                        'password' => $this->mPassword], timeout: 60);
                    $this->shown = ['login' => $r['login'], 'password' => $this->mPassword];
                    break;
                case 'password':
                    $core->call('ftp.user.update', ['username' => $this->account, 'login' => $this->target, 'password' => $this->mPassword], timeout: 60);
                    $this->shown = ['login' => $this->target, 'password' => $this->mPassword];
                    break;
                case 'dir':
                    $core->call('ftp.user.update', ['username' => $this->account, 'login' => $this->target, 'dir' => trim($this->mDir)], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __('Klasör değişti.'));
                    break;
                case 'delete':
                    $core->call('ftp.user.remove', ['username' => $this->account, 'login' => $this->target], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __('FTP hesabı silindi.'));
                    break;
            }
        } catch (NoneCoreException $e) {
            $this->addError('modal', $e->getMessage());

            return;
        }
        $this->modal = null;
        $this->mPassword = '';
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.ftp.accounts', [
            'accounts' => $this->isUser() ? [] : Account::orderBy('username')->pluck('username')->all(),
            'isUser' => $this->isUser(),
            'limit' => $this->account !== '' ? $this->limit() : 0,
        ])->title(__('FTP'));
    }
}
