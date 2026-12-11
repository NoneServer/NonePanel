<?php

namespace App\Livewire\Backup;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Sunucu içi yedek ayarları (karar #86). */
#[Layout('layouts::app')]
class Settings extends Component
{
    public array $st = [];
    public ?string $error = null;

    public bool $local = false;
    public string $dir = '/backup';
    public string $time = '03:30';
    public int $keepDaily = 7;
    public int $keepWeekly = 4;
    public int $keepMonthly = 3;
    public bool $files = true;
    public bool $databases = true;
    public bool $server = true;
    public array $included = [];

    public function mount(NoneCore $core): void
    {
        $this->load($core, true);
    }

    public function load(NoneCore $core, bool $fill = false): void
    {
        try {
            $this->st = $core->call('backup.status', timeout: 30);
            $this->error = null;
            if ($fill) {
                $s = $this->st['settings'];
                $this->local = (bool) $s['local'];
                $this->dir = $s['dir'];
                $this->time = $s['time'];
                $this->keepDaily = (int) $s['keep_daily'];
                $this->keepWeekly = (int) $s['keep_weekly'];
                $this->keepMonthly = (int) $s['keep_monthly'];
                $this->files = (bool) $s['files'];
                $this->databases = (bool) $s['databases'];
                $this->server = (bool) $s['server'];
                $this->included = array_values(array_diff($this->st['accounts'] ?? [], $s['exclude'] ?? []));
            }
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        try {
            $core->call('backup.settings.set', [
                'local' => $this->local, 'dir' => trim($this->dir), 'time' => trim($this->time),
                'keep_daily' => $this->keepDaily, 'keep_weekly' => $this->keepWeekly, 'keep_monthly' => $this->keepMonthly,
                'files' => $this->files, 'databases' => $this->databases, 'server' => $this->server,
                'exclude' => array_values(array_diff($this->st['accounts'] ?? [], $this->included)),
            ], timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Yedekleme ayarları kaydedildi.'));
        } catch (NoneCoreException $e) {
            $this->addError('save', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.backup.settings')->title(__('Yedekleme ayarları'));
    }
}
