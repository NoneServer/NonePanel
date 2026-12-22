<?php

namespace App\Livewire\Domains;

use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Layout('layouts::app')]
#[Title('SSL sertifikaları')]
class Ssl extends Component
{
    #[Url(as: 'ara', except: '')]
    public string $q = '';

    #[Url(as: 'durum', except: '')]
    public string $filter = ''; // '' | none | expiring | error

    public array $rows = [];
    public array $config = [];
    public ?string $error = null;

    // ayarlar
    public bool $editConfig = false;
    public string $env = 'production';
    public string $email = '';
    public string $directory = '';
    public string $caBundle = '';
    public bool $autoSsl = true;

    /** issue | upload | remove */
    public ?string $modal = null;
    public string $target = '';
    public bool $includeWww = true;
    public bool $wildcard = false; // joker sertifika, DNS-01 (#107)
    public string $cert = '';
    public string $key = '';
    public string $chain = '';
    public array $warnings = [];

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        $this->fillConfig();
        $this->editConfig = ($this->config['email'] ?? '') === '';
    }

    #[On('ssl-own-done')]
    public function load(NoneCore $core): void
    {
        try {
            $this->rows = $core->call('ssl.status')['accounts'];
            $this->config = $core->call('ssl.config');
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function fillConfig(): void
    {
        $this->env = $this->config['environment'] ?? 'production';
        $this->email = $this->config['email'] ?? (auth()->user()->email ?? '');
        $this->directory = $this->env === 'custom' ? ($this->config['directory'] ?? '') : '';
        $this->caBundle = $this->config['ca_bundle'] ?? '';
        $this->autoSsl = (bool) ($this->config['auto_ssl'] ?? true);
    }

    public function saveConfig(NoneCore $core): void
    {
        $this->validate([
            'email' => ['required', 'email:rfc', 'max:190'],
            'env' => ['in:production,staging,custom'],
            'directory' => ['required_if:env,custom', 'nullable', 'url:https', 'max:300'],
            'caBundle' => ['nullable', 'string', 'max:200'],
        ], ['directory.required_if' => __('Özel ACME sunucusu için dizin adresi gerekli.')], ['email' => __('e-posta'), 'directory' => __('dizin adresi')]);
        try {
            $core->call('ssl.config.set', ['environment' => $this->env, 'email' => $this->email, 'directory' => $this->directory, 'ca_bundle' => $this->caBundle, 'auto_ssl' => $this->autoSsl]);
            $this->editConfig = false;
            $this->dispatch('toast', type: 'ok', message: __('SSL ayarları kaydedildi.'));
        } catch (NoneCoreException $e) {
            $this->addError('directory', $e->getMessage());
        }
        $this->load($core);
    }

    private function row(string $u): ?array
    {
        return collect($this->rows)->firstWhere('domain', $u);
    }

    public function open(string $modal, string $u): void
    {
        if (! $this->row($u)) {
            return;
        }
        $this->resetErrorBag();
        $this->reset('cert', 'key', 'chain', 'warnings');
        $this->includeWww = true;
        $this->wildcard = false;
        $this->modal = $modal;
        $this->target = $u;
    }

    public function close(): void
    {
        $this->reset('modal', 'target', 'cert', 'key', 'chain', 'warnings');
    }

    public function issue(NoneCore $core): void
    {
        if (($this->config['email'] ?? '') === '') {
            $this->addError('issue', __('Önce yukarıdaki SSL ayarlarından e-posta adresini kaydet.'));

            return;
        }
        @set_time_limit(300);
        try {
            $row = $this->row($this->target);
            $r = $core->call('ssl.issue', ['username' => $row['username'] ?? '', 'domain' => $this->target, 'include_www' => $this->includeWww, 'wildcard' => $this->wildcard], timeout: 540);
            $msg = __(':d için sertifika alındı, :t tarihine kadar geçerli.', ['d' => $this->target, 't' => \Carbon\Carbon::parse($r['ssl']['not_after'])->translatedFormat('j F Y')]);
            if ($r['warnings']) {
                $this->warnings = $r['warnings'];
                $this->modal = 'done';
                $this->dispatch('toast', type: 'ok', message: $msg);
            } else {
                $this->dispatch('toast', type: 'ok', message: $msg);
                $this->close();
            }
        } catch (NoneCoreException $e) {
            $this->addError('issue', $e->getMessage());
        }
        $this->load($core);
    }

    public function upload(NoneCore $core): void
    {
        $this->validate([
            'cert' => ['required', 'string', 'max:65000'],
            'key' => ['required', 'string', 'max:16000'],
            'chain' => ['nullable', 'string', 'max:65000'],
        ], [], ['cert' => __('sertifika'), 'key' => __('özel anahtar'), 'chain' => __('ara sertifikalar')]);
        try {
            $r = $core->call('ssl.install', ['username' => $this->row($this->target)['username'] ?? '', 'domain' => $this->target, 'cert' => $this->cert, 'key' => $this->key, 'chain' => $this->chain], timeout: 60);
            $this->reset('cert', 'key', 'chain'); // anahtar bileşen durumunda kalmasın
            $this->dispatch('toast', type: 'ok', message: __('Sertifika yüklendi.'));
            if ($r['warnings']) {
                $this->warnings = $r['warnings'];
                $this->modal = 'done';
            } else {
                $this->close();
            }
        } catch (NoneCoreException $e) {
            $this->addError('cert', $e->getMessage());
        }
        $this->load($core);
    }

    public function toggle(NoneCore $core, string $u, string $field): void
    {
        $row = $this->row($u);
        if (! $row || ! $row['ssl'] || ! in_array($field, ['force_https', 'auto_renew'], true)) {
            return;
        }
        try {
            $core->call('ssl.set', ['username' => $row['username'], 'domain' => $u, $field => ! $row['ssl'][$field]]);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function remove(NoneCore $core): void
    {
        try {
            $core->call('ssl.remove', ['username' => $this->row($this->target)['username'] ?? '', 'domain' => $this->target]);
            $this->dispatch('toast', type: 'ok', message: __('Sertifika kaldırıldı; site yalnızca HTTP ile yayınlanıyor.'));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError('remove', $e->getMessage());
        }
        $this->load($core);
    }

    /** satır durumu: [etiket, rozet sınıfı, sıralama] */
    public static function state(array $r): array
    {
        $s = $r['ssl'];
        if (! $s && ! empty($r['via'])) {
            return [__('Joker sertifika (:d)', ['d' => $r['via']]), 'np-badge-ok', 'ok'];
        }
        if (! $s) {
            return [__('Sertifika yok'), 'np-badge-off', 'none'];
        }
        if (! $r['active']) {
            return [__('Sertifika dosyası yok'), 'np-badge-accent', 'error'];
        }
        if ($r['days_left'] < 0) {
            return [__('Süresi dolmuş'), 'np-badge-accent', 'error'];
        }
        if (! empty($s['last_error'])) {
            return [__('Yenileme başarısız'), 'np-badge-accent', 'error'];
        }
        if ($r['days_left'] <= 21) {
            return [__(':n gün kaldı', ['n' => $r['days_left']]), 'np-badge-warn', 'expiring'];
        }

        return [__('Geçerli · :n gün', ['n' => $r['days_left']]), 'np-badge-ok', 'ok'];
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $list = collect($this->rows)
            ->when($q !== '', fn ($c) => $c->filter(fn ($r) => str_contains($r['domain'], $q) || str_contains($r['username'], $q)))
            ->when($this->filter !== '', fn ($c) => $c->filter(fn ($r) => self::state($r)[2] === $this->filter))
            ->sortBy('domain')->values();
        $counts = collect($this->rows)->countBy(fn ($r) => self::state($r)[2]);

        return view('livewire.domains.ssl', ['list' => $list, 'counts' => $counts]);
    }
}
