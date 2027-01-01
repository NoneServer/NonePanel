<?php

namespace App\Livewire\Accounts;

use App\Models\Package;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Paketler')]
class Packages extends Component
{
    /** null: kapalı, 0: yeni, >0: düzenlenen paket */
    public ?int $editing = null;
    public ?int $deleting = null;

    public array $form = [];

    /** Kurulu PHP sürümleri (paket formunda seçim için) */
    public array $phpInstalled = [];
    public bool $phpAll = true;
    public array $phpPick = [];

    /** Düzenlemede: paketi kullanan mevcut hesaplara da uygula */
    public bool $applyExisting = true;

    private const BLANK = ['name' => '', 'name_en' => '', 'description' => '', 'description_en' => '', 'disk_mb' => 2048, 'inodes' => 150000, 'cpu_percent' => 100,
        'memory_mb' => 512, 'tasks' => 128, 'io_weight' => 100, 'fpm_children' => 10, 'is_default' => false, 'for_sale' => false];

    /** satış fiyatları (0.1.7): formda metin ("249,90"), veritabanında kuruş */
    public string $priceMonthly = '';

    public string $priceYearly = '';

    public function mount(NoneCore $core): void
    {
        try {
            $this->phpInstalled = collect($core->call('php.list')['versions'] ?? [])->where('usable', true)->pluck('version')
                ->sort(fn ($a, $b) => version_compare($b, $a))->values()->all();
        } catch (NoneCoreException $e) {
            $this->phpInstalled = [];
        }
    }

    public function create(): void
    {
        $this->phpAll = true;
        $this->phpPick = [];
        $this->resetErrorBag();
        $this->form = self::BLANK;
        $this->priceMonthly = $this->priceYearly = '';
        $this->editing = 0;
    }

    public function edit(int $id): void
    {
        $this->resetErrorBag();
        $p = Package::findOrFail($id);
        $this->form = $p->only(array_keys(self::BLANK));
        $fmt = fn ($v) => $v === null ? '' : number_format($v / 100, 2, ',', '');
        $this->priceMonthly = $fmt($p->price_monthly);
        $this->priceYearly = $fmt($p->price_yearly);
        $this->phpAll = empty($p->php_versions);
        $this->phpPick = $p->php_versions ?? [];
        $this->applyExisting = true;
        $this->editing = $p->id;
    }

    public function cancel(): void
    {
        $this->reset('editing', 'deleting', 'form');
    }

    /** NoneCore Limits.check() ile aynı aralıklar */
    protected function rules(): array
    {
        return [
            'form.name' => ['required', 'string', 'max:64', Rule::unique('packages', 'name')->ignore($this->editing ?: null)],
            'form.description' => ['nullable', 'string', 'max:200'],
            'form.name_en' => ['nullable', 'string', 'max:64'],
            'form.description_en' => ['nullable', 'string', 'max:200'],
            'form.disk_mb' => \App\Support\LimitHelp::rule('disk_mb'),
            'form.inodes' => \App\Support\LimitHelp::rule('inodes'),
            'form.cpu_percent' => \App\Support\LimitHelp::rule('cpu_percent'),
            'form.memory_mb' => \App\Support\LimitHelp::rule('memory_mb'),
            'form.tasks' => \App\Support\LimitHelp::rule('tasks'),
            'form.io_weight' => \App\Support\LimitHelp::rule('io_weight'),
            'form.fpm_children' => \App\Support\LimitHelp::rule('fpm_children'),
            'form.is_default' => ['boolean'],
            'form.for_sale' => ['boolean'],
        ];
    }

    /** Alanı sınırsız yapar ya da sınırı geri getirir (paketin önceki değeri, yoksa varsayılan) */
    public function toggleUnlimited(string $f): void
    {
        if (! in_array($f, \App\Support\LimitHelp::UNLIMITABLE, true)) {
            return;
        }
        if (\App\Support\LimitHelp::unlimited($this->form[$f] ?? 0)) {
            $prev = $this->editing ? (int) (Package::find($this->editing)?->{$f} ?? 0) : 0;
            $this->form[$f] = $prev > 0 ? $prev : self::BLANK[$f];
        } else {
            $this->form[$f] = -1;
        }
        $this->resetErrorBag('form.'.$f);
    }

    /** Sınırsız olabilen bütün alanları sınırsız yapar */
    public function allUnlimited(): void
    {
        foreach (\App\Support\LimitHelp::UNLIMITABLE as $f) {
            $this->form[$f] = -1;
            $this->resetErrorBag('form.'.$f);
        }
    }

    protected function validationAttributes(): array
    {
        return ['form.name' => __('paket adı'), 'form.name_en' => __('İngilizce ad'), 'form.description_en' => __('İngilizce açıklama'), 'form.disk_mb' => __('disk'), 'form.inodes' => __('dosya sayısı'), 'form.cpu_percent' => 'CPU',
            'form.memory_mb' => 'RAM', 'form.tasks' => __('işlem sınırı'), 'form.io_weight' => __('disk G/Ç önceliği'), 'form.fpm_children' => __('PHP işçisi')];
    }

    public function save(NoneCore $core): void
    {
        $data = $this->validate()['form'];
        if ($this->editing && Package::whereKey($this->editing)->whereNotNull('custom_for')->exists()) {
            $data['is_default'] = false; // hesaba özel sınırlar varsayılan paket olamaz
        }
        foreach (['name_en', 'description_en'] as $k) {
            $data[$k] = trim((string) ($data[$k] ?? '')) ?: null;
        }
        foreach (['priceMonthly' => 'price_monthly', 'priceYearly' => 'price_yearly'] as $prop => $col) {
            $v = \App\Services\Billing::parseMoney($this->{$prop});
            if (trim($this->{$prop}) !== '' && $v === null) {
                $this->addError($prop, __('Fiyatı 249,90 biçiminde yaz.'));

                return;
            }
            $data[$col] = $v;
        }
        if (! empty($data['for_sale']) && $data['price_monthly'] === null && $data['price_yearly'] === null) {
            $this->addError('priceMonthly', __('Satıştaki paket için en az bir fiyat gir.'));

            return;
        }
        $pick = array_values(array_intersect($this->phpPick, $this->phpInstalled));
        if (! $this->phpAll && ! $pick) {
            $this->addError('phpPick', __('En az bir PHP sürümü seç ya da "Tüm kurulu sürümler"i işaretle.'));

            return;
        }
        // seçilen ama artık kurulu olmayan sürümleri de koru (yeniden kurulunca geçerli olsun)
        $data['php_versions'] = $this->phpAll ? null : array_values(array_unique([...$pick, ...array_diff($this->phpPick, $this->phpInstalled)]));
        $pkg = DB::transaction(function () use ($data) {
            if ($data['is_default']) {
                Package::query()->update(['is_default' => false]);
            }
            if ($this->editing) {
                $p = Package::findOrFail($this->editing);
                $p->update($data);

                return $p;
            }

            return Package::create($data);
        });

        $msg = $this->editing ? __('Paket güncellendi.') : __('Paket oluşturuldu.');
        if ($this->editing && $this->applyExisting) {
            $ok = 0;
            $failed = [];
            foreach ($pkg->accounts()->pluck('username') as $u) {
                try {
                    $core->call('account.update', ['username' => $u, 'limits' => $pkg->limits()], timeout: 120);
                    $ok++;
                } catch (NoneCoreException $e) {
                    $failed[] = $u;
                }
            }
            if ($ok) {
                $msg .= ' '.__(':ok hesaba uygulandı.', ['ok' => $ok]);
            }
            if ($failed) {
                $this->dispatch('toast', type: 'error', message: __('Şu hesaplara uygulanamadı: ').implode(', ', $failed));
            }
        }
        $this->dispatch('toast', type: 'ok', message: $msg);
        $this->cancel();
    }

    public function askDelete(int $id): void
    {
        $this->deleting = Package::findOrFail($id)->id;
    }

    public function destroy(): void
    {
        $p = Package::withCount('accounts')->findOrFail($this->deleting);
        if ($p->accounts_count > 0) {
            $this->dispatch('toast', type: 'error', message: __(':name paketini :accounts_count hesap kullanıyor; önce hesapları başka pakete taşı.', ['name' => $p->label(), 'accounts_count' => $p->accounts_count]));
        } else {
            $p->delete();
            $this->dispatch('toast', type: 'ok', message: __(':s silindi.', ['s' => $p->label()]));
        }
        $this->cancel();
    }

    public function render()
    {
        return view('livewire.accounts.packages', [
            'packages' => Package::shared()->withCount('accounts')->orderBy('disk_mb')->get(),
            'customs' => Package::whereNotNull('custom_for')->withCount('accounts')->orderBy('custom_for')->get(),
            'editingCustom' => $this->editing ? (bool) Package::whereKey($this->editing)->value('custom_for') : false,
            'deletingPkg' => $this->deleting ? Package::withCount('accounts')->find($this->deleting) : null,
        ]);
    }
}
