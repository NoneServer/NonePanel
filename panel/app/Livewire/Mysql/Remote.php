<?php

namespace App\Livewire\Mysql;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Models\Account;
use App\Services\Features;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Uzaktan erişim: bir veritabanı kullanıcısına belirli IP/ağlardan bağlanma izni (karar #72). */
#[Layout('layouts::app')]
class Remote extends Component
{
    use VerifiesTwoFactor;

    public array $rules = [];
    public string $listening = '';
    public ?string $error = null;

    /** add | remove */
    public ?string $modal = null;
    public string $mAccount = '';
    public string $mUser = '';
    public string $mSource = '';
    public string $mNote = '';
    public string $otp = '';
    /** ip | anywhere (her yerden yalnızca root panelde, karar #78) */
    public string $mMode = 'ip';
    public int $mHours = 0;
    public bool $mAck = false;
    public bool $mNewPassword = true;
    /** her yerden izniyle üretilen yeni parola: bir kez gösterilir */
    public ?array $revealed = null;

    public const DURATIONS = [1 => '1 saat', 24 => '1 gün', 168 => '7 gün', 720 => '30 gün', 0 => 'Süresiz'];
    public array $users = [];
    public ?array $target = null;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $r = $core->call('mysql.remote.list');
            $this->rules = $r['rules'];
            $this->listening = $r['listening'];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function loadUsers(NoneCore $core): void
    {
        $this->users = [];
        if ($this->mAccount === '') {
            return;
        }
        try {
            $this->users = collect($core->call('db.list', ['username' => $this->mAccount], timeout: 60)['users'])->pluck('user')->sort()->values()->all();
        } catch (NoneCoreException) {
        }
        $this->mUser = $this->users[0] ?? '';
    }

    public function open(NoneCore $core, string $modal, int $i = -1): void
    {
        $this->resetErrorBag();
        $this->reset('mSource', 'mNote', 'otp', 'mAck', 'revealed');
        $this->mMode = 'ip';
        $this->mHours = 0;
        $this->mNewPassword = true;
        if ($modal === 'add') {
            $this->mAccount = Account::orderBy('domain')->value('username') ?? '';
            $this->loadUsers($core);
        } elseif (! isset($this->rules[$i])) {
            return;
        } else {
            $this->target = $this->rules[$i];
        }
        $this->modal = $modal;
    }

    public function updatedMMode(): void
    {
        // her yerden izni varsayılan olarak süreli; IP izni varsayılan süresiz
        $this->mHours = $this->mMode === 'anywhere' ? 24 : 0;
        $this->resetErrorBag();
    }

    /** hesabın IP izni sınırı: [kullanılan, sınır] (-1 sınırsız) */
    public function ipQuota(string $account): array
    {
        $a = Account::where('username', $account)->first();
        $used = collect($this->rules)->where('account', $account)->where('anywhere', '!=', true)->count();

        return [$used, $a ? (int) Features::effective($a, 'remote_db_ips') : 0];
    }

    public function updatedMAccount(NoneCore $core): void
    {
        $this->loadUsers($core);
    }

    public function close(): void
    {
        $this->reset('modal', 'target', 'otp');
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        if ($this->modal === 'remove' && $this->target) {
            try {
                $core->call('mysql.remote.remove', ['username' => $this->target['account'], 'user' => $this->target['user'], 'source' => $this->target['source']], timeout: 180);
                $this->dispatch('toast', type: 'ok', message: __(':u için :s izni kaldırıldı.', ['u' => $this->target['user'], 's' => $this->target['source']]));
                $this->close();
            } catch (NoneCoreException $e) {
                $this->addError('otp', $e->getMessage());
            }
            $this->load($core);

            return;
        }
        $any = $this->mMode === 'anywhere';
        $this->validate([
            'mAccount' => ['required', 'exists:accounts,username'],
            'mUser' => ['required', 'in:'.implode(',', $this->users)],
            'mSource' => $any ? ['nullable'] : ['required', 'max:43'],
            'mNote' => ['nullable', 'max:80'],
            'mHours' => ['integer', 'in:'.implode(',', array_keys(self::DURATIONS))],
            'mAck' => $any ? ['accepted'] : ['nullable'],
            'otp' => ['required'],
        ], ['mAck.accepted' => __('Devam etmek için riski onayla.')],
            ['mAccount' => __('hesap'), 'mUser' => __('kullanıcı'), 'mSource' => __('IP ya da ağ'), 'mNote' => __('not'), 'otp' => __('doğrulama kodu')]);
        if (! $any) {
            [$used, $limit] = $this->ipQuota($this->mAccount);
            if ($limit !== -1 && $used >= $limit) {
                $this->addError('mSource', $limit === 0
                    ? __('Bu hesabın paketinde uzaktan veritabanı erişimi kapalı. Hesap özellikleri\'nden açabilirsin.')
                    : __('Bu hesabın uzaktan erişim IP sınırı dolu (:used/:limit). Sınırı paketten ya da Hesap özellikleri\'nden artırabilirsin.', ['used' => $used, 'limit' => $limit]));

                return;
            }
        }
        if (! $this->verifyOtp($this->otp)) {
            return;
        }
        $short = preg_replace('/^'.preg_quote($this->mAccount, '/').'_/', '', $this->mUser);
        try {
            $pass = null;
            if ($any && $this->mNewPassword) {
                // tüm internete açılan kullanıcıya önce uzun, rastgele bir parola
                $pass = \Illuminate\Support\Str::password(24, symbols: false);
                $core->call('db.user.password', ['username' => $this->mAccount, 'user' => $short, 'password' => $pass], timeout: 120);
            }
            $core->call('mysql.remote.add', ['username' => $this->mAccount, 'user' => $short, 'source' => $any ? '' : trim($this->mSource),
                'note' => trim($this->mNote), 'anywhere' => $any, 'hours' => $this->mHours], timeout: 180);
            $this->dispatch('toast', type: 'ok', message: $any
                ? __(':u artık her yerden bağlanabilir.', ['u' => $this->mUser])
                : __(':u artık :s adresinden bağlanabilir.', ['u' => $this->mUser, 's' => trim($this->mSource)]));
            $this->close();
            if ($pass) {
                $this->revealed = ['user' => $this->mUser, 'password' => $pass];
            }
        } catch (NoneCoreException $e) {
            $this->addError($any ? 'mAck' : 'mSource', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.mysql.remote', [
            'accounts' => Account::orderBy('domain')->get(['username', 'domain'])->keyBy('username'),
            'serverIp' => request()->server('SERVER_ADDR') ?: request()->getHost(),
        ])->title(__('Uzaktan erişim'));
    }
}
