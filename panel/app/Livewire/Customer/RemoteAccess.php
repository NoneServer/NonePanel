<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\Features;
use App\Services\NoneCoreException;
use Livewire\Component;

/** Müşteri: veritabanı uzaktan erişimi (karar #132). Yalnızca belirli IP/ağ (en geniş /16), sayı paketten; "her yerden" yok. */
class RemoteAccess extends Component
{
    public const DURATIONS = [1 => '1 saat', 24 => '1 gün', 168 => '7 gün', 720 => '30 gün', 0 => 'Süresiz'];

    public array $rules = [];
    public array $users = [];
    public string $host = '';
    public ?string $error = null;
    public ?string $modal = null;  // add | remove
    public string $mUser = '';
    public string $mSource = '';
    public string $mNote = '';
    public int $mHours = 0;
    public ?array $target = null;

    public function mount(CustomerCore $core): void
    {
        $this->load($core);
    }

    public function load(CustomerCore $core): void
    {
        try {
            $this->rules = $core->call('mysql.remote.list', timeout: 30)['rules'] ?? [];
            $this->users = collect($core->call('db.list', timeout: 30)['users'] ?? [])->pluck('user')->sort()->values()->all();
            if ($this->host === '') {
                $a = $core->account();
                $this->host = $a['main_ip'] ?? '';
            }
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function open(string $modal, int $i = -1, bool $mine = false): void
    {
        $this->resetErrorBag();
        $this->reset('mSource', 'mNote', 'target');
        $this->mHours = 0;
        if ($modal === 'add') {
            $this->mUser = $this->users[0] ?? '';
            if ($mine) {
                $this->mSource = (string) request()->ip();
            }
        } elseif ($modal === 'remove') {
            $this->target = $this->rules[$i] ?? null;
            if (! $this->target) {
                return;
            }
        }
        $this->modal = $modal;
    }

    public function close(): void
    {
        $this->modal = null;
    }

    public function add(CustomerCore $core): void
    {
        $this->validate([
            'mUser' => ['required', 'string', 'in:'.implode(',', $this->users)],
            'mSource' => ['required', 'string', 'max:43'],
            'mNote' => ['nullable', 'string', 'max:80'],
            'mHours' => ['required', 'integer', 'in:'.implode(',', array_keys(self::DURATIONS))],
        ], [], ['mUser' => __('kullanıcı'), 'mSource' => __('IP ya da ağ'), 'mNote' => __('not')]);
        try {
            $r = $core->call('mysql.remote.add', ['user' => $this->mUser, 'source' => trim($this->mSource), 'note' => trim($this->mNote), 'hours' => $this->mHours], timeout: 200);
            $this->dispatch('toast', type: 'ok', message: __(':u artık :s adresinden bağlanabilir.', ['u' => $this->mUser, 's' => $r['source'] ?? $this->mSource]));
            $this->modal = null;
        } catch (NoneCoreException $e) {
            $this->addError('mSource', $e->getMessage());
        }
        $this->load($core);
    }

    public function remove(CustomerCore $core): void
    {
        if (! $this->target) {
            return;
        }
        try {
            $core->call('mysql.remote.remove', ['user' => $this->target['user'], 'source' => $this->target['source']], timeout: 200);
            $this->dispatch('toast', type: 'ok', message: __('Uzaktan erişim izni kaldırıldı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->modal = null;
        $this->load($core);
    }

    public function render()
    {
        $limit = (int) Features::effective(auth('customer')->user(), 'remote_db_ips');
        $used = count(array_filter($this->rules, fn ($r) => empty($r['anywhere'])));

        return view('livewire.customer.remote-access', ['limit' => $limit, 'used' => $used, 'myIp' => request()->ip()]);
    }
}
