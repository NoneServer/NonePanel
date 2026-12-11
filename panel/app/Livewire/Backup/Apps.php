<?php

namespace App\Livewire\Backup;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** Google / Microsoft uygulama kayıtları: rehber ve istemci kimlikleri (karar #87). */
#[Layout('layouts::app')]
class Apps extends Component
{
    public array $cfg = [];
    public ?string $error = null;
    public string $googleId = '';
    public string $googleSecret = '';
    public string $msId = '';
    public array $tested = [];

    public function mount(NoneCore $core): void
    {
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->cfg = $core->call('backup.oauth.get', timeout: 30);
            $this->googleId = $this->cfg['google_id'] ?? '';
            $this->msId = $this->cfg['ms_id'] ?? '';
            $this->googleSecret = '';
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    public function save(NoneCore $core, string $which): void
    {
        $this->resetErrorBag();
        try {
            $p = ['google_id' => $this->cfg['google_id'] ?? '', 'ms_id' => $this->cfg['ms_id'] ?? ''];
            if ($which === 'google') {
                $p['google_id'] = trim($this->googleId);
                $p['google_secret'] = trim($this->googleSecret);
                $p['clear_google'] = trim($this->googleId) === '';
            } else {
                $p['ms_id'] = trim($this->msId);
            }
            $core->call('backup.oauth.set', $p, timeout: 30);
            $this->dispatch('toast', type: 'ok', message: __('Uygulama kaydı kaydedildi.'));
            $this->load($core);
            $this->test($core, $which === 'google' ? 'gdrive' : 'onedrive');
        } catch (NoneCoreException $e) {
            $this->addError($which, $e->getMessage());
        }
    }

    /** Kimliği doğrular: cihaz kodu isteği başarılıysa kayıt doğru yapılmıştır (kod kullanılmaz). */
    public function test(NoneCore $core, string $provider): void
    {
        try {
            $core->call('backup.dest.auth.start', ['provider' => $provider], timeout: 40);
            $this->tested[$provider] = 'ok';
        } catch (NoneCoreException $e) {
            $this->tested[$provider] = $e->getMessage();
        }
    }

    public function render()
    {
        return view('livewire.backup.apps')->title(__('Uygulama kayıtları'));
    }
}
