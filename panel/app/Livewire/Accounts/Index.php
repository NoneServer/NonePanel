<?php

namespace App\Livewire\Accounts;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Models\Account;
use App\Models\Package;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Hesaplar')]
class Index extends Component
{
    use VerifiesTwoFactor;

    public array $rows = [];
    public ?string $error = null;

    #[Url(as: 'ara', except: '')]
    public string $q = '';

    #[Url(as: 'durum', except: 'all')]
    public string $status = 'all';

    /** Onay bekleyen işlem: ['kind' => suspend|unsuspend|delete|password, 'username' => ...] */
    public ?array $pending = null;
    public string $reason = '';
    public string $confirmName = '';
    public string $otp = '';

    /** Süre uzatma penceresi */
    public string $extendDate = '';

    /** Düzenleme penceresi */
    public string $editCycle = 'none';
    public string $editExpires = '';
    public string $editOnExpire = 'suspend';
    public int $editGrace = 3;
    public ?int $editPackage = null;
    public string $editPhp = '';
    public string $editEmail = '';
    public bool $editHas2fa = false;
    public bool $editReset2fa = false; // müşterinin 2FA'sını kapat (telefonunu kaybettiyse, karar #95)
    public array $phpVersions = [];

    /** Parola değişince bir kez gösterilir, saklanmaz */
    public ?array $revealed = null;

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    /**
     * NoneCore listesi esas alınır; panel kaydı onunla eşitlenir
     * (komut satırından açılan hesaplar da panelde görünür).
     */
    public function load(NoneCore $core): void
    {
        try {
            $live = $core->call('account.list')['accounts'] ?? [];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();

            return;
        }

        $db = Account::with('package')->get()->keyBy('username');
        $this->rows = [];
        foreach ($live as $a) {
            $rec = $db[$a['username']] ?? null;
            if (! $rec) {
                $rec = Account::create([
                    'username' => $a['username'], 'domain' => $a['domain'], 'php' => $a['php'],
                    'uid' => $a['uid'], 'status' => $a['status'], 'suspend_reason' => $a['reason'] ?? null,
                ]);
            } elseif ($rec->status !== $a['status'] || $rec->domain !== $a['domain'] || $rec->php !== $a['php']) {
                $rec->update(['status' => $a['status'], 'domain' => $a['domain'], 'php' => $a['php'], 'suspend_reason' => $a['reason'] ?? null]);
            }
            $this->rows[] = [
                'username' => $a['username'],
                'domain' => $a['domain'],
                'php' => $a['php'],
                'status' => $a['status'],
                'reason' => $a['reason'] ?? null,
                'package' => $rec->package?->label(),
                'email' => $rec->email,
                'created' => $a['created_at'],
                'disk_used' => $a['disk_used_mb'],
                'disk_max' => $a['limits']['disk_mb'],
                'mem_used' => $a['memory_mb_used'],
                'mem_max' => $a['limits']['memory_mb'],
                'cpu' => $a['limits']['cpu_percent'],
                'fpm' => $a['fpm_state'],
                'php_missing' => $a['php_missing'] ?? false,
                'expires' => $rec->expires_at?->toDateString(),
                'days_left' => $rec->daysLeft(),
                'expired_suspended' => $rec->expired_suspended,
                'delete_at' => $rec->delete_at?->toIso8601String(),
                'delete_by' => $rec->delete_by,
            ];
        }
    }

    public function ask(string $kind, string $username): void
    {
        if (! in_array($kind, ['suspend', 'unsuspend', 'delete', 'password', 'edit', 'extend'], true)
            || ! collect($this->rows)->contains('username', $username)) {
            return;
        }
        $this->resetErrorBag();
        $this->reset('reason', 'confirmName', 'otp', 'revealed');
        $this->pending = ['kind' => $kind, 'username' => $username];

        if ($kind === 'extend') {
            $rec = Account::where('username', $username)->first();
            $this->extendDate = ($rec?->expires_at ?? now()->addMonth())->toDateString();
        }
        if ($kind === 'edit') {
            $rec = Account::where('username', $username)->first();
            $this->editCycle = $rec?->billing_cycle ?? 'none';
            $this->editExpires = $rec?->expires_at?->toDateString() ?? '';
            $this->editOnExpire = $rec?->on_expire ?? 'suspend';
            $this->editGrace = $rec?->grace_days ?? 3;
            $row = collect($this->rows)->firstWhere('username', $username);
            $this->editPackage = $rec?->package_id;
            $this->editPhp = $row['php'];
            $this->editEmail = (string) $rec?->email;
            $this->editHas2fa = (bool) $rec?->hasTwoFactor();
            $this->editReset2fa = false;
            try {
                $this->phpVersions = collect(app(NoneCore::class)->call('php.list')['versions'] ?? [])
                    ->where('usable', true)->pluck('version')->sortDesc()->values()->all();
            } catch (NoneCoreException $e) {
                $this->phpVersions = [$row['php']];
            }
        }
    }

    public function cancel(): void
    {
        $this->reset('pending', 'reason', 'confirmName', 'otp', 'revealed');
    }

    public function confirm(NoneCore $core): void
    {
        $p = $this->pending;
        if (! $p) {
            return;
        }
        $u = $p['username'];
        $this->resetErrorBag();

        try {
            switch ($p['kind']) {
                case 'suspend':
                    $this->validate(['reason' => ['nullable', 'string', 'max:200']]);
                    $core->call('account.suspend', ['username' => $u, 'reason' => trim($this->reason)], timeout: 120);
                    $this->toast('ok', __(':u askıya alındı. Site kapalı, SFTP ve dış bağlantılar kesildi.', ['u' => $u]));
                    break;

                case 'unsuspend':
                    $core->call('account.unsuspend', ['username' => $u], timeout: 120);
                    // silinmek üzere işaretliyse silme iptal olur (0.1.7)
                    Account::where('username', $u)->update(['status' => 'active', 'suspend_reason' => null, 'delete_at' => null, 'delete_by' => null]);
                    $this->toast('ok', __(':u yeniden etkin.', ['u' => $u]));
                    break;

                case 'password':
                    $password = self::newPassword();
                    $core->call('account.password', ['username' => $u, 'password' => $password], timeout: 60);
                    // müşteri paneli girişi de aynı parola (karar #89)
                    Account::where('username', $u)->first()?->forceFill(['panel_password' => \Illuminate\Support\Facades\Hash::make($password)])->save();
                    // Parola panelde saklanmaz; bir kez gösterilir
                    $this->revealed = ['username' => $u, 'password' => $password];
                    $this->pending = null;
                    $this->load($core);

                    return;

                case 'edit':
                    $this->validate([
                        'editPackage' => ['nullable', 'exists:packages,id'],
                        'editPhp' => ['required', 'in:'.implode(',', $this->phpVersions)],
                        'editEmail' => ['nullable', 'email:rfc', 'max:190'],
                        'editCycle' => ['required', 'in:none,monthly,yearly,custom'],
                        'editExpires' => ['exclude_if:editCycle,none', 'required', 'date_format:Y-m-d'],
                        'editOnExpire' => ['required', 'in:warn,suspend'],
                        'editGrace' => ['integer', 'between:0,60'],
                    ], [], ['editPackage' => __('paket'), 'editPhp' => __('PHP sürümü'), 'editEmail' => __('e-posta'), 'editExpires' => __('bitiş tarihi'), 'editGrace' => __('tolerans')]);
                    $rec = Account::where('username', $u)->firstOrFail();
                    $oldPkg = $rec->package_id;
                    $row = collect($this->rows)->firstWhere('username', $u);
                    $params = ['username' => $u];
                    $pkg = $this->editPackage ? Package::find($this->editPackage) : null;
                    if ($pkg && $pkg->id !== $rec->package_id) {
                        $params['limits'] = $pkg->limits();
                    }
                    if ($this->editPhp !== $row['php']) {
                        $params['php'] = $this->editPhp;
                    }
                    if (count($params) > 1) {
                        $core->call('account.update', $params, timeout: 120);
                    }
                    $rec->update(['package_id' => $pkg?->id ?? $rec->package_id, 'php' => $this->editPhp, 'email' => $this->editEmail ?: null,
                        'billing_cycle' => $this->editCycle, 'expires_at' => $this->editCycle === 'none' ? null : $this->editExpires,
                        'starts_at' => $rec->starts_at ?? now()->toDateString(), 'on_expire' => $this->editOnExpire, 'grace_days' => $this->editGrace]);
                    if ($pkg && $pkg->id !== $oldPkg) {
                        // paket değişti: uygulanan özellikler (SFTP, dış bağlantı, zamanlanmış görevler) de değişebilir
                        try {
                            \App\Services\Features::apply($core, $rec->fresh('package'));
                        } catch (NoneCoreException $e) {
                            $this->toast('error', $e->getMessage());
                        }
                    }
                    if ($this->editReset2fa && $rec->hasTwoFactor()) {
                        $rec->forceFill(['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null])->save();
                        $this->toast('ok', __(':u için iki aşamalı doğrulama kapatıldı; müşteri yeniden açabilir.', ['u' => $u]));
                    }
                    $this->reopenIfRenewed($core, $rec->fresh());
                    $what = collect(['limits' => __('paket sınırları'), 'php' => 'PHP '.$this->editPhp])->only(array_keys($params))->values()->join(' ve ');
                    $this->toast('ok', $what ? __(':u: :what uygulandı.', ['u' => $u, 'what' => $what]) : __(':u kaydedildi.', ['u' => $u]));
                    break;

                case 'extend':
                    $this->validate(['extendDate' => ['required', 'date_format:Y-m-d', 'after:today']], ['extendDate.after' => __('Yeni bitiş tarihi bugünden sonra olmalı.')], ['extendDate' => __('bitiş tarihi')]);
                    $rec = Account::where('username', $u)->firstOrFail();
                    $rec->update(['expires_at' => $this->extendDate, 'billing_cycle' => $rec->billing_cycle === 'none' ? 'custom' : $rec->billing_cycle]);
                    $this->toast('ok', __(':u: yeni bitiş ', ['u' => $u]).\Illuminate\Support\Carbon::parse($this->extendDate)->translatedFormat('j F Y').'.');
                    $this->reopenIfRenewed($core, $rec->fresh());
                    break;

                case 'delete':
                    if ($this->confirmName !== $u) {
                        $this->addError('confirmName', __('Onay için kullanıcı adını aynen yaz.'));

                        return;
                    }
                    if (! $this->verifyOtp($this->otp)) {
                        return;
                    }
                    $res = $core->call('account.delete', ['username' => $u, 'confirm' => $u], timeout: 180);
                    Account::where('username', $u)->delete();
                    Package::where('custom_for', $u)->whereDoesntHave('accounts')->delete(); // hesaba özel sınırlar
                    $this->toast('ok', __(':u silindi. Dosyaları karantinada tutulur.', ['u' => $u]));
                    if (! empty($res['warnings'])) {
                        $this->toast('error', __('Silme uyarı ile tamamlandı: ').Str::limit(implode(' · ', $res['warnings']), 160));
                    }
                    break;
            }
        } catch (NoneCoreException $e) {
            $this->toast('error', $e->getMessage());
        }

        $this->reset('pending', 'reason', 'confirmName', 'otp');
        $this->load($core);
    }

    /** Uzatma penceresindeki hızlı düğmeler: dönem kadar ileri al */
    public function bump(string $by): void
    {
        $rec = Account::where('username', $this->pending['username'] ?? '')->first();
        if (! $rec || ! in_array($by, ['month', 'year'], true)) {
            return;
        }
        $rec->expires_at = $this->extendDate ?: $rec->expires_at;
        $rec->extend($by);
        $this->extendDate = $rec->expires_at->toDateString();
    }

    /** Süre yüzünden askıya alınmış hesap uzatılınca kendiliğinden açılır */
    private function reopenIfRenewed(NoneCore $core, Account $rec): void
    {
        if ($rec->expired_suspended && $rec->status === 'suspended' && ($rec->expires_at === null || $rec->expires_at->isFuture())) {
            $core->call('account.unsuspend', ['username' => $rec->username], timeout: 120);
            $rec->update(['status' => 'active', 'suspend_reason' => null, 'expired_suspended' => false]);
            $this->toast('ok', __(':username süre yüzünden askıdaydı; yeniden açıldı.', ['username' => $rec->username]));
        }
    }

    public function closeReveal(): void
    {
        $this->revealed = null;
    }

    /** ':' içermez (chpasswd biçimi), karışan karakterler yok; parola politikasına her zaman uyar (#105) */
    public static function newPassword(): string
    {
        return \App\Support\PasswordPolicy::generate();
    }

    private function toast(string $type, string $message): void
    {
        $this->dispatch('toast', type: $type, message: $message);
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $rows = collect($this->rows)
            ->when(in_array($this->status, ['active', 'suspended'], true), fn ($c) => $c->where('status', $this->status))
            ->when($this->status === 'expiring', fn ($c) => $c->filter(fn ($r) => $r['days_left'] !== null && $r['days_left'] <= 15)->sortBy('days_left'))
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains($r['username'], $q) || str_contains($r['domain'], $q) || str_contains(mb_strtolower((string) $r['email']), $q)))
            ->values();

        return view('livewire.accounts.index', [
            'list' => $rows,
            'counts' => [
                'all' => count($this->rows),
                'active' => collect($this->rows)->where('status', 'active')->count(),
                'suspended' => collect($this->rows)->where('status', 'suspended')->count(),
                'expiring' => collect($this->rows)->filter(fn ($r) => $r['days_left'] !== null && $r['days_left'] <= 15)->count(),
            ],
            'packages' => Package::count(),
        ]);
    }
}
