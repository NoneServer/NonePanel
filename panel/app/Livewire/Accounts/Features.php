<?php

namespace App\Livewire\Accounts;

use App\Models\Account;
use App\Models\Package;
use App\Services\Features as F;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Hesap özellikleri')]
class Features extends Component
{
    #[Url(as: 'sekme', except: 'packages')]
    public string $tab = 'packages'; // packages | account

    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    /** paket id → özellik → değer */
    public array $matrix = [];
    /** hesap ezmeleri: özellik → ['mode' => 'package'|'set', 'value' => …] */
    public array $over = [];
    public array $phpInstalled = [];

    public const STATUS = [
        'now' => ['şu an uygulanıyor', 'np-badge-ok'],
        'later' => ['henüz uygulanmıyor', 'np-badge-off'], // yeni bir özellik eklenip sunucu tarafı yazılana kadar
    ];

    public function mount(NoneCore $core): void
    {
        try {
            $this->phpInstalled = collect($core->call('php.list')['versions'] ?? [])->where('usable', true)->pluck('version')
                ->sort(fn ($a, $b) => version_compare($b, $a))->values()->all();
        } catch (NoneCoreException) {
        }
        foreach (Package::orderBy('disk_mb')->get() as $p) {
            foreach (F::all() as $k => $d) {
                if ($d[2] !== 'php') {
                    $this->matrix[$p->id][$k] = F::packageValue($p, $k);
                }
            }
        }
        if ($this->account) {
            $this->loadAccount();
        }
    }

    public function updatedAccount(): void
    {
        $this->loadAccount();
    }

    private function loadAccount(): void
    {
        $a = Account::with('package')->where('username', $this->account)->first();
        if (! $a) {
            $this->account = '';

            return;
        }
        $ov = $a->features ?? [];
        $this->over = [];
        foreach (F::all() as $k => $d) {
            $has = array_key_exists($k, $ov);
            $this->over[$k] = ['mode' => $has ? 'set' : 'package', 'value' => $has ? $ov[$k] : F::packageValue($a->package, $k)];
            if ($d[2] === 'php' && $this->over[$k]['value'] === null) {
                $this->over[$k]['value'] = $this->phpInstalled;
            }
        }
    }

    /** Pakette bütün özellikleri açar ve sınırları sınırsız yapar (kaydetmeden önce gözden geçirilir).
     *  Saatlik e-posta gönderim sınırları bilerek korunur: parolası çalınan kutu sunucunun IP'sini kara listeye sokabilir. */
    public const KEEP_ON_BULK = ['mail_send_hour', 'php_mail_hour'];

    public function packageAllOpen(int $id): void
    {
        if (! isset($this->matrix[$id])) {
            return;
        }
        foreach (F::all() as $k => $d) {
            if ($d[2] === 'bool') {
                $this->matrix[$id][$k] = true;
            } elseif ($d[2] === 'int' && ! in_array($k, self::KEEP_ON_BULK, true)) {
                $this->matrix[$id][$k] = -1;
            }
        }
        $this->dispatch('toast', type: 'ok', message: __('Bütün özellikler açıldı ve sınırsız yapıldı; e-posta gönderim sınırları korundu. Kaydetmeyi unutma.'));
    }

    public function savePackages(NoneCore $core): void
    {
        $changedPkgs = [];
        foreach ($this->matrix as $pid => $vals) {
            $p = Package::find($pid);
            if (! $p) {
                continue;
            }
            $new = [];
            foreach ($vals as $k => $v) {
                if (isset(F::all()[$k])) {
                    $new[$k] = F::normalize($k, $v);
                }
            }
            $enforcedBefore = collect(F::ENFORCED)->keys()->merge(F::MAIL)->mapWithKeys(fn ($k) => [$k => F::packageValue($p, $k)])->all();
            $p->update(['features' => $new]);
            $enforcedAfter = collect(F::ENFORCED)->keys()->merge(F::MAIL)->mapWithKeys(fn ($k) => [$k => F::packageValue($p->fresh(), $k)])->all();
            if ($enforcedBefore != $enforcedAfter) {
                $changedPkgs[] = $p->id;
            }
        }
        // uygulanan özellik değiştiyse o paketteki hesaplara aktar
        $applied = 0;
        $failed = [];
        foreach (Account::with('package')->whereIn('package_id', $changedPkgs)->get() as $a) {
            try {
                F::apply($core, $a);
                $applied++;
            } catch (NoneCoreException $e) {
                $failed[] = $a->username;
            }
        }
        $this->dispatch('toast', type: 'ok', message: __('Paket özellikleri kaydedildi.').($applied ? ' '.__(':applied hesaba uygulandı.', ['applied' => $applied]) : ''));
        if ($failed) {
            $this->dispatch('toast', type: 'error', message: __('Uygulanamadı: ').implode(', ', $failed));
        }
    }

    public function saveAccount(NoneCore $core): void
    {
        $a = Account::with('package')->where('username', $this->account)->first();
        if (! $a) {
            return;
        }
        $ov = [];
        foreach ($this->over as $k => $o) {
            if (! isset(F::all()[$k]) || ($o['mode'] ?? 'package') !== 'set') {
                continue;
            }
            $v = F::normalize($k, $o['value']);
            if (F::all()[$k][2] === 'php' && ! $v) {
                $this->addError("over.{$k}", __('En az bir PHP sürümü seç ya da "Paketten"i seç.'));

                return;
            }
            $ov[$k] = $v;
        }
        $a->update(['features' => $ov ?: null]);
        try {
            F::apply($core, $a->fresh('package'));
            $this->dispatch('toast', type: 'ok', message: __(':username özellikleri kaydedildi ve uygulandı.', ['username' => $a->username]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: __('Kaydedildi ama sunucuya uygulanamadı: ').$e->getMessage());
        }
        $this->loadAccount();
    }

    public function render()
    {
        $acc = $this->account ? Account::with('package')->where('username', $this->account)->first() : null;

        return view('livewire.accounts.features', [
            'packages' => Package::orderBy('disk_mb')->get(),
            'accounts' => Account::orderBy('domain')->get(['username', 'domain']),
            'acc' => $acc,
            'defs' => F::all(),
        ]);
    }
}
