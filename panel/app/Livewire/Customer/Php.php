<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\Features;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Müşterinin PHP sürüm seçicisi (karar #90): "PHP sürüm seçici" özelliği açıksa, paketin izin verdiği kurulu sürümlerden. */
#[Layout('layouts::user')]
class Php extends Component
{
    public array $versions = [];
    public string $current = '';
    public string $selected = '';
    public ?string $error = null;
    // eklentiler ve ayarlar (karar #138)
    public array $exts = [];
    public array $extOn = [];
    public array $iniMeta = [];
    public array $ini = [];
    public string $q = '';
    public bool $showAll = false;
    public ?array $mail = null; // PHP mail() durumu (karar #144)

    public function mount(CustomerCore $core): void
    {
        $this->load($core);
    }

    public function load(CustomerCore $core): void
    {
        try {
            $this->current = $core->account()['php'] ?? auth('customer')->user()->php;
            $this->selected = $this->current;
            $this->versions = collect($core->call('php.list', timeout: 30)['versions'] ?? [])->where('usable', true)->pluck('version')->sort()->values()->all();
            $a = $core->call('php.account.get', timeout: 30);
            $this->exts = $a['extensions'] ?? [];
            $this->extOn = collect($this->exts)->where('enabled', true)->pluck('name')->values()->all();
            // Livewire özellik yollarında nokta ayırıcıdır: anahtarlarda nokta yerine "__" (date.timezone → date__timezone)
            $this->iniMeta = collect($a['ini'] ?? [])->keyBy(fn ($x) => str_replace('.', '__', $x['key']))->all();
            $this->ini = collect($this->iniMeta)->map(fn ($x) => (string) ($x['value'] ?? ''))->all();
            $this->mail = rescue(fn () => $core->call('php.mail.status', timeout: 20), null, false);
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function allowed(): array
    {
        $me = auth('customer')->user();
        $list = Features::effective($me, 'php_versions');

        return collect($this->versions)->filter(fn ($v) => $list === null || in_array($v, (array) $list, true) || $v === $this->current)->values()->all();
    }

    public function save(CustomerCore $core): void
    {
        $this->resetErrorBag();
        $me = auth('customer')->user();
        if (! Features::effective($me, 'php_selector')) {
            $this->addError('selected', __('PHP sürümünü değiştirme izni yok; hizmet sağlayıcınla görüş.'));

            return;
        }
        if (! in_array($this->selected, $this->allowed(), true)) {
            $this->addError('selected', __('Bu sürüm paketinde yok.'));

            return;
        }
        if ($this->selected === $this->current) {
            return;
        }
        try {
            $core->call('account.update', ['php' => $this->selected], timeout: 120);
            $me->forceFill(['php' => $this->selected])->save();
            $this->dispatch('toast', type: 'ok', message: __('PHP :v etkin. Site birkaç saniye içinde yeni sürümle çalışır.', ['v' => $this->selected]));
        } catch (NoneCoreException $e) {
            $this->addError('selected', $e->getMessage());
        }
        $this->load($core);
    }

    private function guard(): bool
    {
        if (! Features::effective(auth('customer')->user(), 'php_selector')) {
            $this->dispatch('toast', type: 'error', message: __('PHP ayarlarını değiştirme izni yok; hizmet sağlayıcınla görüş.'));

            return false;
        }

        return true;
    }

    /** Eklentiler: işaretli olmayanlar bu hesapta kapatılır */
    public function saveExt(CustomerCore $core): void
    {
        if (! $this->guard()) {
            return;
        }
        $all = collect($this->exts)->pluck('name')->all();
        $off = array_values(array_diff($all, $this->extOn));
        try {
            $core->call('php.account.set', ['off' => $off], timeout: 120);
            $this->dispatch('toast', type: 'ok', message: $off ? __('Eklentiler güncellendi; :n eklenti bu hesapta kapalı.', ['n' => count($off)]) : __('Tüm eklentiler açık.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function resetExt(CustomerCore $core): void
    {
        $this->extOn = collect($this->exts)->pluck('name')->all();
        $this->saveExt($core);
    }

    public function saveIni(CustomerCore $core): void
    {
        if (! $this->guard()) {
            return;
        }
        $this->resetErrorBag();
        $vals = [];
        foreach (array_intersect_key($this->ini, $this->iniMeta) as $k => $v) {
            $vals[str_replace('__', '.', $k)] = trim((string) $v);
        }
        try {
            $r = $core->call('php.account.set', ['ini' => $vals], timeout: 120);
            $this->dispatch('toast', type: isset($r['warning']) ? 'error' : 'ok', message: $r['warning'] ?? __('PHP ayarları kaydedildi; site birkaç saniye içinde yeni ayarlarla çalışır.'));
        } catch (NoneCoreException $e) {
            $this->addError('ini', $e->getMessage());

            return;
        }
        $this->load($core);
    }

    public function resetIni(CustomerCore $core): void
    {
        $this->ini = array_map(fn () => '', $this->ini);
        $this->saveIni($core);
    }

    public function render()
    {
        $descs = config('php-extensions');
        $q = mb_strtolower(trim($this->q));
        $list = collect($this->exts)->map(fn ($x) => $x + ['desc' => $descs[$x['name']][0] ?? ($descs[str_replace('_', '-', $x['name'])][0] ?? ''), 'pop' => (bool) ($descs[$x['name']]['p'] ?? false)])
            ->filter(fn ($x) => $q === '' || str_contains(mb_strtolower($x['name'].' '.$x['desc']), $q))->values()->all();

        return view('livewire.customer.php', ['allowedVersions' => $this->allowed(), 'canChange' => (bool) Features::effective(auth('customer')->user(), 'php_selector'), 'extList' => $list])->title(__('PHP'));
    }

    /** NoneCore'un PHP mail() günlüğüne yazdığı (Türkçe) ret nedeni → geçerli dil */
    public static function mailError(string $e): string
    {
        $map = [
            'bu hesapta PHP mail() kapalı; hizmet sağlayıcınla görüş' => __('bu hesapta PHP mail() kapalı; hizmet sağlayıcınla görüş'),
            'hesap askıda; e-posta gönderilemez' => __('hesap askıda; e-posta gönderilemez'),
            'sunucuda e-posta bileşeni kurulu değil' => __('sunucuda e-posta bileşeni kurulu değil'),
            'alıcı yok' => __('alıcı yok'),
            'ileti başlığı okunamadı' => __('ileti başlığı okunamadı'),
        ];
        if (isset($map[$e])) {
            return $map[$e];
        }
        if (preg_match('/^saatlik gönderim sınırı doldu \((\d+) alıcı\/saat\)$/u', $e, $m)) {
            return __('saatlik gönderim sınırı doldu (:n alıcı/saat)', ['n' => $m[1]]);
        }
        if (preg_match('/^bir iletide en fazla (\d+) alıcı olabilir$/u', $e, $m)) {
            return __('bir iletide en fazla :n alıcı olabilir', ['n' => $m[1]]);
        }

        return $e;
    }
}
