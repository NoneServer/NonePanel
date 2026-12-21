<?php

namespace App\Livewire;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Ücretli / kurumsal sertifika (karar #142): CSR üret, firmadan gelen sertifikayı kur. Alan adları için
 * (root ve müşteri paneli) ve panelin kendi adresi için (yalnızca root, scope=panel). Sayfada bir kez bulunur,
 * "ssl-own-open" olayıyla açılır. Müşteri portunda Customer\SslCustom (CustomerCore hesabı zorla yazar).
 */
class SslCustom extends Component
{
    public string $scope = 'site';   // site | panel
    public bool $open = false;
    public string $username = '';
    public string $domain = '';
    public string $csr = '';
    public bool $haveKey = false;      // anahtarı kullanıcı yapıştıracak
    public array $f = ['country' => 'TR', 'state' => '', 'city' => '', 'org' => '', 'unit' => '', 'email' => '', 'www' => true];
    public string $cert = '';
    public string $chain = '';
    public string $key = '';
    public array $warnings = [];

    public function mount(string $scope = 'site'): void
    {
        $this->scope = $scope === 'panel' && ! $this instanceof Customer\SslCustom ? 'panel' : 'site';
    }

    #[On('ssl-own-open')]
    public function show(string $domain = '', string $username = ''): void
    {
        $this->resetErrorBag();
        $this->reset('cert', 'chain', 'key', 'csr', 'warnings', 'haveKey');
        $this->domain = $domain;
        $this->username = $username;
        if ($this->scope === 'site') {
            try {
                $this->csr = (string) (app(NoneCore::class)->call('ssl.csr.get', ['username' => $username, 'domain' => $domain], timeout: 20)['csr'] ?? '');
            } catch (NoneCoreException) {
            }
        }
        $this->open = true;
    }

    public function close(): void
    {
        $this->reset('open', 'cert', 'chain', 'key');
    }

    public function makeCsr(NoneCore $core): void
    {
        $this->resetErrorBag();
        $this->validate([
            'f.country' => ['required', 'regex:/^[A-Za-z]{2}$/'], 'f.state' => ['nullable', 'max:64'], 'f.city' => ['nullable', 'max:64'],
            'f.org' => ['nullable', 'max:64'], 'f.unit' => ['nullable', 'max:64'], 'f.email' => ['nullable', 'email:rfc', 'max:190'],
        ], [], ['f.country' => __('ülke kodu'), 'f.email' => __('e-posta')]);
        $p = array_intersect_key($this->f, array_flip(['country', 'state', 'city', 'org', 'unit', 'email']));
        try {
            $r = $this->scope === 'panel'
                ? $core->call('panel.cert.csr', $p, timeout: 30)
                : $core->call('ssl.csr', $p + ['username' => $this->username, 'domain' => $this->domain, 'www' => (bool) $this->f['www']], timeout: 30);
            $this->csr = $r['csr'] ?? '';
            $this->haveKey = false;
            $this->dispatch('toast', type: 'ok', message: __('CSR oluşturuldu. Kopyalayıp sertifika firmasına ver.'));
        } catch (NoneCoreException $e) {
            $this->addError('csr', $e->getMessage());
        }
    }

    public function install(NoneCore $core): void
    {
        $this->resetErrorBag();
        $this->validate(['cert' => ['required', 'string', 'max:65000'], 'chain' => ['nullable', 'string', 'max:65000'], 'key' => [$this->csr && ! $this->haveKey ? 'nullable' : 'required', 'string', 'max:16000']],
            [], ['cert' => __('sertifika'), 'chain' => __('ara sertifikalar'), 'key' => __('özel anahtar')]);
        $key = $this->csr && ! $this->haveKey ? '' : $this->key;
        try {
            $r = $this->scope === 'panel'
                ? $core->call('panel.cert.upload', ['cert' => $this->cert, 'chain' => $this->chain, 'key' => $key], timeout: 60)
                : $core->call('ssl.install', ['username' => $this->username, 'domain' => $this->domain, 'cert' => $this->cert, 'chain' => $this->chain, 'key' => $key], timeout: 60);
            $this->reset('cert', 'chain', 'key', 'csr');
            $this->warnings = $r['warnings'] ?? [];
            $this->dispatch('toast', type: 'ok', message: __('Sertifika kuruldu.'));
            $this->dispatch('ssl-own-done');
            if (! $this->warnings) {
                $this->open = false;
            }
        } catch (NoneCoreException $e) {
            $this->addError('cert', $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.ssl-custom');
    }
}
