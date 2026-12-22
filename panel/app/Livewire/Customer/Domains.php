<?php

namespace App\Livewire\Customer;

use App\Services\CustomerCore;
use App\Services\Features;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\On;
use Livewire\Component;

/** Müşterinin alan adları, alt alan adları ve SSL sertifikaları (karar #90). */
#[Layout('layouts::user')]
class Domains extends Component
{
    public array $acc = [];
    public ?string $error = null;

    public ?string $modal = null; // addon | sub | edit | delete | ssl | sslRemove
    public string $target = '';
    public string $mName = '';
    public string $mPrefix = '';
    public string $mParent = '';
    public bool $mWww = true;
    public string $mDocMode = 'auto';
    public string $mDocRoot = '';
    public string $confirm = '';
    public bool $deleteFiles = false;
    public bool $includeWww = true;
    public bool $wildcard = false; // joker sertifika (#107)

    public function mount(CustomerCore $core): void
    {
        $this->load($core);
    }

    #[On('ssl-own-done')]
    public function load(CustomerCore $core): void
    {
        try {
            $this->acc = $core->call('domain.list', timeout: 30)['accounts'][0] ?? [];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function domain(string $name): ?array
    {
        return collect($this->acc['domains'] ?? [])->firstWhere('name', $name);
    }

    private function count(string $kind): int
    {
        return collect($this->acc['domains'] ?? [])->where('kind', $kind)->count();
    }

    public function open(string $modal, string $target = ''): void
    {
        $this->resetErrorBag();
        $this->reset('mName', 'mPrefix', 'confirm', 'deleteFiles', 'mDocRoot');
        $this->mWww = true;
        $this->includeWww = true;
        $this->wildcard = false;
        $this->mDocMode = 'auto';
        $this->target = '';
        if (in_array($modal, ['edit', 'delete', 'ssl', 'sslRemove'], true)) {
            $d = $this->domain($target);
            if (! $d || (in_array($modal, ['edit', 'delete'], true) && $d['kind'] === 'primary')) {
                return;
            }
            $this->target = $target;
            $this->mWww = (bool) $d['www'];
            $this->includeWww = (bool) $d['www'];
            $this->mDocMode = $d['docroot_custom'] ? 'custom' : 'auto';
            $this->mDocRoot = $d['docroot_custom'] ? $d['docroot_rel'] : '';
        }
        if ($modal === 'sub') {
            $this->mParent = collect($this->acc['domains'] ?? [])->whereIn('kind', ['primary', 'addon'])->first()['name'] ?? '';
        }
        $this->modal = $modal;
    }

    public function close(): void
    {
        $this->reset('modal', 'target', 'confirm', 'deleteFiles');
    }

    private function checkDocRoot(): void
    {
        if ($this->mDocMode !== 'custom') {
            return;
        }
        $this->mDocRoot = trim(preg_replace('#^/home/[^/]+/#', '', trim($this->mDocRoot)), '/ ');
        $this->validate(['mDocRoot' => ['required', 'max:200', 'regex:#^[A-Za-z0-9_][A-Za-z0-9._-]*(/[A-Za-z0-9_][A-Za-z0-9._-]*)*$#']],
            ['mDocRoot.regex' => __('Klasör adında yalnızca harf, rakam ve . _ - kullanılabilir; nokta ile başlayamaz.')], ['mDocRoot' => __('klasör')]);
    }

    public function save(CustomerCore $core): void
    {
        $this->resetErrorBag();
        $me = auth('customer')->user();
        try {
            switch ($this->modal) {
                case 'addon':
                case 'sub':
                    $sub = $this->modal === 'sub';
                    if ($sub) {
                        $this->mPrefix = mb_strtolower(trim($this->mPrefix));
                        $parents = collect($this->acc['domains'] ?? [])->whereIn('kind', ['primary', 'addon'])->pluck('name')->implode(',');
                        $this->validate(['mPrefix' => ['required', 'regex:/^(?!-)[a-z0-9-]{1,63}(?<!-)$/', 'not_in:www'], 'mParent' => ['required', 'in:'.$parents]],
                            ['mPrefix.regex' => __('Yalnızca küçük harf, rakam ve tire; tire ile başlayıp bitemez.'), 'mPrefix.not_in' => __('www alt alan adı olarak eklenemez; alan adıyla birlikte yayınlanır.')],
                            ['mPrefix' => __('alt alan adı'), 'mParent' => __('alan adı')]);
                        $name = $this->mPrefix.'.'.$this->mParent;
                        $field = 'mPrefix';
                    } else {
                        $this->mName = preg_replace('/^www\./', '', mb_strtolower(trim(preg_replace('#^https?://#i', '', trim($this->mName)), " /\t.")));
                        $this->validate(['mName' => ['required', 'max:253', 'regex:/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/']],
                            ['mName.regex' => __('Geçerli bir alan adı yaz (ör. ornek.com). Türkçe karakterli alan adları için punycode (xn--) kullan.')], ['mName' => __('alan adı')]);
                        $name = $this->mName;
                        $field = 'mName';
                    }
                    $this->checkDocRoot();
                    $limit = (int) Features::effective($me, $sub ? 'subdomains' : 'domains');
                    $count = $this->count($sub ? 'sub' : 'addon');
                    if ($limit !== -1 && $count >= $limit) {
                        $this->addError($field, $sub
                            ? __('Alt alan adı sınırın dolu (:count/:limit). Daha fazlası için hizmet sağlayıcınla görüş.', ['count' => $count, 'limit' => $limit])
                            : __('Ek alan adı sınırın dolu (:count/:limit). Daha fazlası için hizmet sağlayıcınla görüş.', ['count' => $count, 'limit' => $limit]));

                        return;
                    }
                    try {
                        $core->call('domain.add', ['name' => $name, 'kind' => $sub ? 'sub' : 'addon', 'www' => $sub ? false : $this->mWww, 'docroot' => $this->mDocMode === 'custom' ? $this->mDocRoot : ''], timeout: 60);
                        \App\Support\AutoSsl::ensureEmail(app(\App\Services\NoneCore::class));
                    } catch (NoneCoreException $e) {
                        $this->addError($field, $e->getMessage());

                        return;
                    }
                    $this->dispatch('toast', type: 'ok', message: __(':d eklendi.', ['d' => $name]));
                    $this->close();
                    break;
                case 'edit':
                    $this->checkDocRoot();
                    $core->call('domain.set', ['name' => $this->target, 'www' => $this->mWww, 'docroot' => $this->mDocMode === 'custom' ? $this->mDocRoot : ''], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: __(':d güncellendi.', ['d' => $this->target]));
                    $this->close();
                    break;
                case 'delete':
                    if (trim($this->confirm) !== $this->target) {
                        $this->addError('confirm', __('Onay için alan adını aynen yaz.'));

                        return;
                    }
                    $r = $core->call('domain.remove', ['name' => $this->target, 'confirm' => $this->target, 'delete_files' => $this->deleteFiles], timeout: 60);
                    $this->dispatch('toast', type: 'ok', message: $this->deleteFiles && ! empty($r['quarantined'])
                        ? __(':d kaldırıldı; klasörü karantinaya taşındı.', ['d' => $this->target])
                        : __(':d kaldırıldı; dosyaları hesapta duruyor.', ['d' => $this->target]));
                    $this->close();
                    break;
                case 'ssl':
                    @set_time_limit(300);
                    $r = $core->call('ssl.issue', ['domain' => $this->target, 'include_www' => $this->includeWww, 'wildcard' => $this->wildcard], timeout: 540);
                    $this->dispatch('toast', type: 'ok', message: __(':d için sertifika alındı, :t tarihine kadar geçerli.', ['d' => $this->target, 't' => \Carbon\Carbon::parse($r['ssl']['not_after'])->translatedFormat('j F Y')]));
                    $this->close();
                    break;
                case 'sslRemove':
                    $core->call('ssl.remove', ['domain' => $this->target]);
                    $this->dispatch('toast', type: 'ok', message: __(':d için sertifika kaldırıldı.', ['d' => $this->target]));
                    $this->close();
                    break;
            }
        } catch (NoneCoreException $e) {
            $this->addError(['edit' => 'mDocRoot', 'delete' => 'confirm', 'ssl' => 'ssl', 'sslRemove' => 'ssl'][$this->modal] ?? 'ssl', $e->getMessage());
        }
        $this->load($core);
    }

    public function toggle(CustomerCore $core, string $name, string $field): void
    {
        $d = $this->domain($name);
        if (! $d || ! $d['ssl'] || ! in_array($field, ['force_https', 'auto_renew'], true)) {
            return;
        }
        try {
            $core->call('ssl.set', ['domain' => $name, $field => ! $d['ssl'][$field]]);
        } catch (NoneCoreException $e) {
            $this->dispatch('toast', type: 'error', message: $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $me = auth('customer')->user();

        return view('livewire.customer.domains', [
            'me' => $me,
            'freeSsl' => (bool) Features::effective($me, 'ssl'),
            'limits' => ['addon' => (int) Features::effective($me, 'domains'), 'sub' => (int) Features::effective($me, 'subdomains')],
            'parents' => collect($this->acc['domains'] ?? [])->whereIn('kind', ['primary', 'addon'])->pluck('name'),
        ])->title(__('Alan adları'));
    }
}
