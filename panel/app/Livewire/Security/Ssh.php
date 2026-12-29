<?php

namespace App\Livewire\Security;

use App\Livewire\Concerns\VerifiesTwoFactor;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Component;

/** SSH ayarları: port, root girişi, parola girişi, kaba kuvvet sınırı (karar #76). */
#[Layout('layouts::app')]
class Ssh extends Component
{
    use VerifiesTwoFactor;

    public array $st = [];
    public ?string $error = null;

    public int $port = 22;
    public string $rootLogin = 'yes';
    public bool $passwordAuth = true;
    public int $rate = 10;
    public string $otp = '';
    public bool $confirmModal = false;

    /** SSH anahtarları (karar #77) */
    public array $keys = [];
    /** add | generate | remove | reveal */
    public ?string $keyModal = null;
    public string $keyText = '';
    public string $keyComment = '';
    public string $keyOtp = '';
    public ?array $keyTarget = null;
    /** üretilen anahtar: yalnızca bu pencerede bir kez */
    public ?array $revealed = null;

    public const RATES = [0 => 'Kapalı', 5 => '5', 10 => '10', 20 => '20', 30 => '30', 60 => '60'];

    public function mount(NoneCore $core): void
    {
        $this->load($core, true);
    }

    public function load(NoneCore $core, bool $fill = false): void
    {
        try {
            $this->st = $core->call('ssh.status', timeout: 60);
            $this->error = null;
            if ($fill) {
                $s = $this->st['settings'];
                $this->port = (int) $s['port'];
                $this->rootLogin = $s['root_login'];
                $this->passwordAuth = (bool) $s['password_auth'];
                $this->rate = (int) $this->st['ssh_rate'];
            }
            $this->keys = $core->call('ssh.keys.list', timeout: 30)['keys'] ?? [];
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    /** bekleyen değişiklik varken birkaç saniyede bir: süre dolup geri alındıysa ekran güncellensin */
    public function poll(NoneCore $core): void
    {
        $had = (bool) ($this->st['pending'] ?? null);
        $this->load($core);
        if ($had && ! ($this->st['pending'] ?? null)) {
            $this->load($core, true);
            $this->dispatch('toast', type: 'error', message: __('Onaylanmadığı için SSH ayarları eski haline döndü.'));
        }
    }

    public function ask(): void
    {
        $this->resetErrorBag();
        $this->validate([
            'port' => ['required', 'integer', 'between:1,65535'],
            'rootLogin' => ['required', 'in:yes,prohibit-password,no'],
        ], [], ['port' => __('port'), 'rootLogin' => __('root girişi')]);
        $s = $this->st['settings'] ?? [];
        if ((int) ($s['port'] ?? 0) === $this->port && ($s['root_login'] ?? '') === $this->rootLogin && (bool) ($s['password_auth'] ?? true) === $this->passwordAuth) {
            $this->addError('port', __('Değişiklik yok.'));

            return;
        }
        $this->otp = '';
        $this->confirmModal = true;
    }

    public function apply(NoneCore $core): void
    {
        $this->resetErrorBag();
        if (! $this->verifyOtp($this->otp)) {
            return;
        }
        try {
            $core->call('ssh.set', ['port' => $this->port, 'root_login' => $this->rootLogin, 'password_auth' => $this->passwordAuth], timeout: 120);
            \Illuminate\Support\Facades\Cache::forget('np.sftp_port');
            $this->confirmModal = false;
            $this->dispatch('toast', type: 'ok', message: __('Yeni SSH ayarları uygulandı. Yeni bir bağlantıyla dene ve 3 dakika içinde onayla.'));
        } catch (NoneCoreException $e) {
            $this->addError('otp', $e->getMessage());
        }
        $this->load($core);
    }

    public function confirm(NoneCore $core): void
    {
        try {
            $core->call('ssh.confirm', timeout: 120);
            \Illuminate\Support\Facades\Cache::forget('np.sftp_port');
            $this->dispatch('toast', type: 'ok', message: __('SSH ayarları kalıcı hale getirildi.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core, true);
    }

    public function revert(NoneCore $core): void
    {
        try {
            $core->call('ssh.revert', timeout: 120);
            $this->dispatch('toast', type: 'ok', message: __('SSH ayarları eski haline döndü.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core, true);
    }

    public function saveRate(NoneCore $core): void
    {
        if (! array_key_exists($this->rate, self::RATES)) {
            return;
        }
        try {
            $core->call('fw.guard.set', ['ssh_rate' => $this->rate], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: $this->rate ? __('Kaba kuvvet sınırı: IP başına dakikada :n yeni bağlantı.', ['n' => $this->rate]) : __('Kaba kuvvet sınırı kapatıldı.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function openKey(string $modal, int $i = -1): void
    {
        $this->resetErrorBag();
        $this->reset('keyText', 'keyComment', 'keyOtp', 'keyTarget', 'revealed');
        if ($modal === 'remove') {
            if (! isset($this->keys[$i])) {
                return;
            }
            $this->keyTarget = $this->keys[$i];
        }
        $this->keyModal = $modal;
    }

    public function closeKey(): void
    {
        $this->reset('keyModal', 'keyText', 'keyComment', 'keyOtp', 'keyTarget', 'revealed');
    }

    public function saveKey(NoneCore $core): void
    {
        $this->resetErrorBag();
        if ($this->keyModal === 'remove' && $this->keyTarget) {
            try {
                $core->call('ssh.keys.remove', ['fingerprint' => $this->keyTarget['fingerprint']], timeout: 60);
                $this->dispatch('toast', type: 'ok', message: __('SSH anahtarı silindi.'));
                $this->closeKey();
            } catch (NoneCoreException $e) {
                $this->addError('keyOtp', $e->getMessage());
            }
            $this->load($core);

            return;
        }
        if (! in_array($this->keyModal, ['add', 'generate'], true)) {
            return;
        }
        $rules = ['keyComment' => ['nullable', 'max:64'], 'keyOtp' => ['required']];
        if ($this->keyModal === 'add') {
            $rules['keyText'] = ['required', 'max:16000'];
        }
        $this->validate($rules, [], ['keyText' => __('açık anahtar'), 'keyComment' => __('açıklama'), 'keyOtp' => __('doğrulama kodu')]);
        // anahtar eklemek root erişimi vermek demek: 2FA
        if (! $this->verifyOtp($this->keyOtp, 'keyOtp')) {
            return;
        }
        try {
            if ($this->keyModal === 'add') {
                $core->call('ssh.keys.add', ['public_key' => $this->keyText, 'comment' => trim($this->keyComment)], timeout: 60);
                $this->dispatch('toast', type: 'ok', message: __('SSH anahtarı eklendi. Artık bu anahtarla root olarak girebilirsin.'));
                $this->closeKey();
            } else {
                $r = $core->call('ssh.keys.generate', ['comment' => trim($this->keyComment)], timeout: 60);
                $name = preg_replace('/[^A-Za-z0-9._-]+/', '-', $r['key']['comment'] ?: 'nonepanel') ?: 'nonepanel';
                $this->revealed = ['ppk' => $r['ppk'], 'openssh' => $r['openssh'], 'public' => $r['public'], 'name' => trim($name, '-'), 'fingerprint' => $r['key']['fingerprint']];
                $this->keyModal = 'reveal';
                $this->keyOtp = '';
            }
        } catch (NoneCoreException $e) {
            $this->addError($this->keyModal === 'add' ? 'keyText' : 'keyComment', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        return view('livewire.security.ssh', [
            'serverIp' => request()->server('SERVER_ADDR') ?: request()->getHost(),
            'myIp' => request()->ip(),
        ])->title(__('SSH ayarları'));
    }
}
