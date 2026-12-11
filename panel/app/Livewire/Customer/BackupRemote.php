<?php

namespace App\Livewire\Customer;

use App\Livewire\Backup\Remote as RootRemote;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;

/**
 * Müşterinin kendi Google Drive / OneDrive yedeği (karar #92). Root sihirbazının aynısı; müşteri portunda
 * NoneCore = CustomerCore olduğundan her işlem "owner" = oturumdaki hesapla gider: hedef yalnızca bu hesabı
 * yedekler, başkasının hedefi/bağlantı isteği/işi "bulunamadı" döner. Sunucunun genel iş durumunu
 * (backup.status) göremez; yalnızca kendi başlattığı işi izler.
 */
#[Layout('layouts::user')]
class BackupRemote extends RootRemote
{
    public ?string $jobId = null;
    public ?array $job = null;

    public function mount(NoneCore $core): void
    {
        if (! \App\Services\Features::effective(auth('customer')->user(), 'backup_remote')) {
            $this->redirectRoute('u.backups', navigate: true);

            return;
        }
        parent::mount($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $r = $core->call('backup.dest.list', timeout: 30);
            $this->dests = $r['destinations'] ?? [];
            $this->oauth = $r['oauth'] ?? [];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
        $this->st = ['accounts' => [auth('customer')->user()->username], 'running' => ($this->job['state'] ?? '') === 'running' ? $this->job : null];
    }

    protected function defaults(): array
    {
        return ['all_accounts' => false, 'accounts' => [], 'server' => false] + parent::defaults();
    }

    public function runNow(NoneCore $core, string $id): void
    {
        try {
            $this->jobId = $core->call('backup.dest.run', ['id' => $id], timeout: 30)['job'] ?? null;
            $this->dispatch('toast', type: 'ok', message: __('Yedekleme başladı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->poll($core);
    }

    public function startRestore(NoneCore $core): void
    {
        $this->resetErrorBag();
        if (! $this->rAck) {
            $this->addError('restore', __('Üzerine yazılacağını onayla.'));

            return;
        }
        try {
            $this->jobId = $core->call('backup.dest.restore', ['id' => $this->browsing, 'snapshot' => $this->restore['id'], 'what' => $this->rWhat,
                'path' => $this->rWhat === 'files' ? trim($this->rPath) : '', 'db' => $this->rWhat === 'db' ? trim($this->rDB) : ''], timeout: 300)['job'] ?? null;
            $this->restore = null;
            $this->dispatch('toast', type: 'ok', message: __('Geri yükleme başladı.'));
            $this->poll($core);
        } catch (NoneCoreException $e) {
            $this->addError('restore', $e->getMessage());
        }
    }

    public function poll(NoneCore $core): void
    {
        $was = ($this->job['state'] ?? '') === 'running';
        if ($this->jobId) {
            try {
                $this->job = $core->call('backup.job', ['id' => $this->jobId], timeout: 30);
            } catch (NoneCoreException) {
                $this->jobId = null;
                $this->job = null;
            }
        }
        $this->load($core);
        if ($was && $this->job && $this->job['state'] !== 'running') {
            $ok = in_array($this->job['state'], ['ok', 'partial'], true);
            $this->dispatch('toast', type: $ok ? 'ok' : 'error', message: $ok ? __('İş tamamlandı: :t', ['t' => $this->job['title']]) : __('İş başarısız oldu: :t', ['t' => $this->job['title']]));
            if ($this->browsing) {
                $this->loadSnaps($core);
            }
        }
    }

    /** müşteri: panel parolası (yönetici girişinde gerekmez) */
    protected function proveKey(): bool
    {
        if (session()->has('np_impersonator')) {
            return true;
        }
        $key = 'u-key:'.auth('customer')->id();
        if (\Illuminate\Support\Facades\RateLimiter::tooManyAttempts($key, 5)) {
            $this->addError('keyProof', __('Çok fazla deneme. Bir dakika sonra yeniden dene.'));

            return false;
        }
        \Illuminate\Support\Facades\RateLimiter::hit($key, 60);
        $me = auth('customer')->user();
        if (! $me->panel_password || ! \Illuminate\Support\Facades\Hash::check($this->keyProof, $me->panel_password)) {
            $this->addError('keyProof', __('Parola hatalı.'));

            return false;
        }

        return true;
    }

    public function render()
    {
        return view('livewire.backup.remote')->title(__('Drive / OneDrive yedeğim'));
    }
}
