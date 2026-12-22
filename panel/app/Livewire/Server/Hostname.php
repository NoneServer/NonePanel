<?php

namespace App\Livewire\Server;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('Sunucu adı')]
class Hostname extends Component
{
    public string $current = '';
    public string $hostname = '';
    public bool $confirming = false;
    public ?array $dns = null;
    public ?array $pc = null;          // panel sertifikası durumu (#119)
    public bool $confirmReset = false;

    public function mount(NoneCore $core): void
    {
        $this->current = $this->hostname = gethostname();
        $this->checkDns();
        $this->loadCert($core);
    }

    #[On('ssl-own-done')]
    public function refreshCert(NoneCore $core): void
    {
        $this->loadCert($core);
    }

    private function loadCert(NoneCore $core): void
    {
        try {
            $this->pc = $core->call('panel.cert.status');
        } catch (NoneCoreException $e) {
            $this->pc = ['error' => $e->getMessage()];
        }
    }

    /** Sunucu adı için Let's Encrypt sertifikası alır; panel ve müşteri paneli bu sertifikayla açılır */
    public function issueCert(NoneCore $core): void
    {
        @set_time_limit(400);
        try {
            $r = $core->call('panel.cert.issue', [], timeout: 380);
            \Illuminate\Support\Facades\Cache::forget('np.panel.public_root');
            $na = \Carbon\Carbon::parse($r['cert']['not_after'] ?? now())->translatedFormat('j F Y');
            $this->dispatch('toast', type: 'ok', message: __('Panel sertifikası alındı, :t tarihine kadar geçerli. Tarayıcıda sayfayı yenile.', ['t' => $na]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->loadCert($core);
    }

    public function resetCert(NoneCore $core): void
    {
        try {
            $core->call('panel.cert.reset');
            \Illuminate\Support\Facades\Cache::forget('np.panel.public_root');
            $this->dispatch('toast', type: 'ok', message: __('Panel yeniden kurulum sertifikasını kullanıyor.'));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->confirmReset = false;
        $this->loadCert($core);
    }

    /** Sunucu adının DNS'te bu sunucuyu gösterip göstermediği (mail ve SSL için önemli) */
    private function checkDns(): void
    {
        $ips = @gethostbynamel($this->current) ?: [];
        $this->dns = ['resolves' => (bool) $ips, 'ips' => $ips];
    }

    protected function rules(): array
    {
        return ['hostname' => ['required', 'max:253', 'regex:/^([a-z0-9]([a-z0-9-]{0,61}[a-z0-9])?\.){2,}[a-z]{2,63}$/']];
    }

    protected function messages(): array
    {
        return ['hostname.regex' => __('En az üç parçalı tam bir ad yaz (ör. sunucu1.ornek.com). Alan adının kendisini (ornek.com) kullanma.')];
    }

    public function ask(): void
    {
        $this->hostname = mb_strtolower(trim($this->hostname));
        $this->validate($this->rules(), $this->messages(), ['hostname' => __('sunucu adı')]);
        if ($this->hostname === $this->current) {
            $this->addError('hostname', __('Sunucu adı zaten bu.'));

            return;
        }
        $this->confirming = true;
    }

    public function save(NoneCore $core): void
    {
        $this->validate($this->rules(), $this->messages(), ['hostname' => __('sunucu adı')]);
        try {
            $core->call('system.hostname.set', ['hostname' => $this->hostname]);
            $this->current = $this->hostname;
            $this->checkDns();
            $this->loadCert($core);
            $this->dispatch('toast', type: 'ok', message: __('Sunucu adı :hostname oldu.', ['hostname' => $this->hostname]));
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->confirming = false;
    }

    public function render()
    {
        return view('livewire.server.hostname');
    }
}
