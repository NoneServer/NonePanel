<?php

namespace App\Livewire\Domains;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use App\Support\PasswordPolicy;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Erişim koruması (karar #106): klasör parola koruması ve hotlink koruması, site bazında.
 * Müşteri paneli alt sınıfı kullanır (Customer\Access); NoneCore orada CustomerCore'dur: hesap zorla oturumdaki hesap.
 */
#[Layout('layouts::app')]
class Access extends Component
{
    #[Url(as: 'alan', except: '')]
    public string $host = '';

    public array $rows = [];
    public ?array $access = null;
    public ?string $error = null;

    public bool $hlEnabled = false;
    public bool $hlSearch = true;
    public string $hlAllow = '';

    public ?string $modal = null; // protect | remove
    public string $pPath = '';
    public string $pRealm = '';
    public bool $pEdit = false;
    public array $pUsers = []; // [['name' => .., 'password' => .., 'existing' => bool]]

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        if ($this->host === '' || ! $this->owner($this->host)) {
            $this->host = collect($this->rows)->flatMap(fn ($a) => collect($a['domains'])->pluck('name'))->first() ?? '';
        }
        $this->loadAccess($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->rows = $core->call('domain.list', timeout: 30)['accounts'];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    protected function owner(string $host): ?array
    {
        foreach ($this->rows as $a) {
            if (collect($a['domains'])->contains('name', $host)) {
                return $a;
            }
        }

        return null;
    }

    private function params(array $p = []): array
    {
        return ['username' => $this->owner($this->host)['username'] ?? '', 'host' => $this->host] + $p;
    }

    public function loadAccess(NoneCore $core): void
    {
        $this->access = null;
        if ($this->host === '' || ! $this->owner($this->host)) {
            return;
        }
        try {
            $this->access = $core->call('domain.access.get', $this->params(), timeout: 30);
            $h = $this->access['hotlink'] ?? [];
            $this->hlEnabled = (bool) ($h['enabled'] ?? false);
            $this->hlSearch = $this->hlEnabled ? (bool) ($h['search'] ?? false) : true;
            $this->hlAllow = implode("\n", $h['allow'] ?? []);
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function updatedHost(NoneCore $core): void
    {
        $this->modal = null;
        $this->loadAccess($core);
    }

    public function saveHotlink(NoneCore $core): void
    {
        $allow = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $this->hlAllow))));
        try {
            $this->access = $core->call('domain.hotlink.set', $this->params(['enabled' => $this->hlEnabled, 'search' => $this->hlSearch, 'allow' => $allow]), timeout: 90);
            $this->dispatch('toast', type: 'ok', message: $this->hlEnabled ? __('Hotlink koruması açık.') : __('Hotlink koruması kapalı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
    }

    public function openProtect(string $path = ''): void
    {
        $this->resetErrorBag();
        $d = $path !== '' ? collect($this->access['protect'] ?? [])->firstWhere('path', $path) : null;
        $this->pEdit = (bool) $d;
        $this->pPath = $d['path'] ?? '';
        $this->pRealm = $d['realm'] ?? __('Korumalı alan');
        $this->pUsers = $d ? array_map(fn ($n) => ['name' => $n, 'password' => '', 'existing' => true], $d['users'])
            : [['name' => '', 'password' => PasswordPolicy::generate(), 'existing' => false]];
        $this->modal = 'protect';
    }

    public function addUser(): void
    {
        if (count($this->pUsers) < 20) {
            $this->pUsers[] = ['name' => '', 'password' => PasswordPolicy::generate(), 'existing' => false];
        }
    }

    public function removeUser(int $i): void
    {
        unset($this->pUsers[$i]);
        $this->pUsers = array_values($this->pUsers);
    }

    public function genPassword(int $i): void
    {
        if (isset($this->pUsers[$i])) {
            $this->pUsers[$i]['password'] = PasswordPolicy::generate();
        }
    }

    public function saveProtect(NoneCore $core): void
    {
        $this->resetErrorBag();
        foreach ($this->pUsers as $i => $u) {
            $pw = (string) ($u['password'] ?? '');
            if ($pw === '' && ($u['existing'] ?? false)) {
                continue; // mevcut parola korunur
            }
            $v = Validator::make(['p' => $pw], ['p' => PasswordPolicy::rules('customer', [$u['name'] ?? '', $this->host])], [], ['p' => __('parola')]);
            if ($v->fails()) {
                $this->addError('modal', ($u['name'] ?: __('kullanıcı')).': '.$v->errors()->first('p'));

                return;
            }
        }
        $users = array_map(fn ($u) => ['name' => trim((string) $u['name']), 'password' => (string) $u['password']], $this->pUsers);
        try {
            $this->access = $core->call('domain.protect.set', $this->params(['path' => $this->pPath, 'realm' => $this->pRealm, 'users' => $users]), timeout: 90);
            $this->modal = null;
            $this->dispatch('toast', type: 'ok', message: __('Klasör korumaya alındı. Parolaları kaydetmeyi unutma; panel yalnızca özetini saklar.'));
        } catch (NoneCoreException $e) {
            $this->addError('modal', $e->getMessage());
        }
    }

    public function askRemove(string $path): void
    {
        $this->pPath = $path;
        $this->modal = 'remove';
    }

    public function doRemove(NoneCore $core): void
    {
        try {
            $this->access = $core->call('domain.protect.set', $this->params(['path' => $this->pPath, 'remove' => true]), timeout: 90);
            $this->dispatch('toast', type: 'ok', message: __('Klasör koruması kaldırıldı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->modal = null;
    }

    public function render()
    {
        return view('livewire.domains.access', ['customer' => false])->title(__('Erişim koruması'));
    }
}
