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

    public function render()
    {
        return view('livewire.customer.php', ['allowedVersions' => $this->allowed(), 'canChange' => (bool) Features::effective(auth('customer')->user(), 'php_selector')])->title(__('PHP'));
    }
}
