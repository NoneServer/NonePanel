<?php

namespace App\Livewire\Server;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Karantina')]
class Quarantine extends Component
{
    use VerifiesTwoFactor;

    public array $items = [];
    public int $retention = 14;
    public int $totalBytes = 0;
    public ?string $error = null;
    public ?string $deleting = null; // öğe kimliği
    public ?string $restoring = null; // öğe kimliği (#119)
    public string $otp = '';

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $r = $core->call('quarantine.list', timeout: 60);
            $this->items = $r['items'];
            $this->retention = $r['retention_days'];
            $this->totalBytes = $r['total_bytes'];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function saveRetention(NoneCore $core): void
    {
        $this->validate(['retention' => ['required', 'integer', 'between:0,365']], [], ['retention' => __('saklama süresi')]);
        try {
            $core->call('quarantine.config.set', ['retention_days' => $this->retention]);
            $this->dispatch('toast', type: 'ok', message: $this->retention ? __('Karantinadaki öğeler :retention gün sonra silinecek.', ['retention' => $this->retention]) : __('Otomatik silme kapatıldı.'));
        } catch (NoneCoreException $e) {
            $this->addError('retention', $e->getMessage());
        }
        $this->load($core);
    }

    public function askDelete(string $id): void
    {
        $this->resetErrorBag();
        $this->otp = '';
        $this->deleting = collect($this->items)->contains('id', $id) ? $id : null;
    }

    public function askRestore(string $id): void
    {
        $this->resetErrorBag();
        $this->restoring = collect($this->items)->contains(fn ($i) => $i['id'] === $id && $i['kind'] !== 'file') ? $id : null;
    }

    /** Klasörler hesabın ~/geri-yuklenen/ klasörüne taşınır; veritabanı aynı adla yeniden oluşturulur (#119) */
    public function restore(NoneCore $core): void
    {
        if (! $this->restoring) {
            return;
        }
        @set_time_limit(0);
        try {
            $r = $core->call('quarantine.restore', ['id' => $this->restoring], timeout: 7200);
            $msg = ($r['kind'] ?? '') === 'database'
                ? __(':db veritabanı geri yüklendi (:u hesabı). Kullanıcı yetkileri geri gelmez; Veritabanları sayfasından ver.', ['db' => $r['database'], 'u' => $r['username']])
                : __(':u hesabına geri yüklendi: ~/:p — dosyaları dosya yöneticisiyle yerine taşı.', ['u' => $r['username'], 'p' => $r['path']]);
            $this->dispatch('toast', type: 'ok', message: $msg);
            $this->restoring = null;
        } catch (NoneCoreException $e) {
            $this->addError('restore', $e->getMessage());
        }
        $this->load($core);
    }

    public function destroy(NoneCore $core): void
    {
        if (! $this->deleting || ! $this->verifyOtp($this->otp)) {
            return;
        }
        try {
            $r = $core->call('quarantine.purge', ['ids' => [$this->deleting]], timeout: 120);
            $r['failed'] ? $this->addError('otp', implode(' · ', $r['failed'])) : $this->dispatch('toast', type: 'ok', message: __('Kalıcı olarak silindi.'));
            if (! $r['failed']) {
                $this->reset('deleting', 'otp');
            }
        } catch (NoneCoreException $e) {
            $this->addError('otp', $e->getMessage());
        }
        $this->load($core);
    }

    public static function size(int $b): string
    {
        return match (true) {
            $b >= 1 << 30 => number_format($b / (1 << 30), 1, ',', '.').' GB',
            $b >= 1 << 20 => number_format($b / (1 << 20), 1, ',', '.').' MB',
            $b >= 1 << 10 => number_format($b / (1 << 10), 0, ',', '.').' KB',
            default => $b.' B',
        };
    }

    public function render()
    {
        return view('livewire.server.quarantine');
    }
}
