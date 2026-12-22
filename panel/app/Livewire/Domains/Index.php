<?php

namespace App\Livewire\Domains;

use App\Models\Account;
use App\Services\Features;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Alan adları ve alt alan adları (karar #70). Sekmeyi rota belirler. */
#[Layout('layouts::app')]
class Index extends Component
{
    public string $tab = 'domains'; // domains | subs

    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    #[Url(as: 'ara', except: '')]
    public string $q = '';

    public array $rows = [];
    public ?string $error = null;

    /** add | edit | delete | done */
    public ?string $modal = null;
    public string $mAccount = '';
    public string $mName = '';      // ek alan adı
    public string $mPrefix = '';    // alt alan adı: blog
    public string $mParent = '';    // alt alan adı: alpha.test
    public bool $mWww = true;
    public string $mDocMode = 'auto'; // auto | custom
    public string $mDocRoot = '';
    public string $target = '';
    public string $confirm = '';
    public bool $deleteFiles = false;
    public array $done = [];

    public function mount(NoneCore $core, string $tab = 'domains'): void
    {
        $this->tab = $tab;
        $this->load($core);
    }

    public function load(NoneCore $core): void
    {
        try {
            $this->rows = $core->call('domain.list')['accounts'];
            $this->error = null;
        } catch (NoneCoreException $e) {
            $this->error = $e->getMessage();
        }
    }

    private function acc(string $u): ?array
    {
        return collect($this->rows)->firstWhere('username', $u);
    }

    /** Hesabın sınırı dolduysa mesaj; -1 sınırsız */
    private function limitReached(string $u, string $kind): ?string
    {
        $a = Account::with('package')->where('username', $u)->first();
        if (! $a) {
            return __('Hesap bulunamadı.');
        }
        $key = $kind === 'sub' ? 'subdomains' : 'domains';
        $limit = (int) Features::effective($a, $key);
        $count = collect($this->acc($u)['domains'] ?? [])->where('kind', $kind === 'sub' ? 'sub' : 'addon')->count();
        if ($limit === -1 || $count < $limit) {
            return null;
        }

        return $kind === 'sub'
            ? __(':domain için alt alan adı sınırı dolu (:count/:limit). Sınırı Hesap özellikleri\'nden artırabilirsin.', ['domain' => $a->domain, 'count' => $count, 'limit' => $limit])
            : __(':domain için ek alan adı sınırı dolu (:count/:limit). Sınırı Hesap özellikleri\'nden artırabilirsin.', ['domain' => $a->domain, 'count' => $count, 'limit' => $limit]);
    }

    public function open(string $modal, string $target = ''): void
    {
        $this->resetErrorBag();
        $this->reset('mName', 'mPrefix', 'confirm', 'deleteFiles', 'done', 'mDocRoot');
        $this->mWww = true;
        $this->mDocMode = 'auto';
        if ($modal === 'add') {
            $this->mAccount = $this->account ?: (collect($this->rows)->first()['username'] ?? '');
            $this->mParent = $this->acc($this->mAccount)['domains'][0]['name'] ?? '';
        } elseif ($modal === 'edit') {
            $row = $this->find($target);
            if (! $row || $row[1]['kind'] === 'primary') {
                return;
            }
            $this->target = $target;
            $this->mAccount = $row[0];
            $this->mWww = (bool) $row[1]['www'];
            $this->mDocMode = $row[1]['docroot_custom'] ? 'custom' : 'auto';
            $this->mDocRoot = $row[1]['docroot_custom'] ? $row[1]['docroot_rel'] : '';
        } elseif ($modal === 'delete') {
            $row = $this->find($target);
            if (! $row || $row[1]['kind'] === 'primary') {
                return;
            }
            $this->target = $target;
            $this->mAccount = $row[0];
        }
        $this->modal = $modal;
    }

    public function updatedMAccount(): void
    {
        $this->mParent = $this->acc($this->mAccount)['domains'][0]['name'] ?? '';
    }

    public function close(): void
    {
        $this->reset('modal', 'target', 'confirm', 'deleteFiles', 'done');
    }

    /** [hesap, alan adı satırı] */
    private function find(string $name): ?array
    {
        foreach ($this->rows as $a) {
            foreach ($a['domains'] as $d) {
                if ($d['name'] === $name) {
                    return [$a['username'], $d];
                }
            }
        }

        return null;
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        if ($this->modal === 'add') {
            $this->add($core);
        } elseif ($this->modal === 'edit') {
            $this->edit($core);
        } elseif ($this->modal === 'delete') {
            $this->remove($core);
        }
    }

    private function add(NoneCore $core): void
    {
        $sub = $this->tab === 'subs';
        $this->validate(['mAccount' => ['required', 'exists:accounts,username']], [], ['mAccount' => __('hesap')]);
        if ($sub) {
            $this->mPrefix = mb_strtolower(trim($this->mPrefix));
            $this->validate([
                'mPrefix' => ['required', 'regex:/^(?!-)[a-z0-9-]{1,63}(?<!-)$/', 'not_in:www'],
                'mParent' => ['required', 'in:'.collect($this->acc($this->mAccount)['domains'] ?? [])->pluck('name')->implode(',')],
            ], ['mPrefix.regex' => __('Yalnızca küçük harf, rakam ve tire; tire ile başlayıp bitemez.'), 'mPrefix.not_in' => __('www alt alan adı olarak eklenemez; alan adıyla birlikte yayınlanır.')],
                ['mPrefix' => __('alt alan adı'), 'mParent' => __('alan adı')]);
            $name = $this->mPrefix.'.'.$this->mParent;
            $field = 'mPrefix';
        } else {
            $this->mName = mb_strtolower(trim(preg_replace('#^https?://#i', '', trim($this->mName)), " /\t."));
            $this->mName = preg_replace('/^www\./', '', $this->mName);
            $this->validate(['mName' => ['required', 'max:253', 'regex:/^(?=.{1,253}$)([a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z][a-z0-9-]{1,62}$/']],
                ['mName.regex' => __('Geçerli bir alan adı yaz (ör. ornek.com). Türkçe karakterli alan adları için punycode (xn--) kullan.')], ['mName' => __('alan adı')]);
            $name = $this->mName;
            $field = 'mName';
        }
        if (! $this->checkDocRoot()) {
            return;
        }
        if ($msg = $this->limitReached($this->mAccount, $sub ? 'sub' : 'addon')) {
            $this->addError($field, $msg);

            return;
        }
        try {
            $r = $core->call('domain.add', ['username' => $this->mAccount, 'name' => $name, 'kind' => $sub ? 'sub' : 'addon', 'www' => $sub ? false : $this->mWww,
                'docroot' => $this->mDocMode === 'custom' ? $this->mDocRoot : ''], timeout: 60);
            \App\Support\AutoSsl::ensureEmail(app(\App\Services\NoneCore::class));
            $this->done = ['name' => $name, 'docroot' => $r['domain']['docroot'], 'existing' => $r['existing_dir'], 'username' => $this->mAccount];
            $this->modal = 'done';
            $this->dispatch('toast', type: 'ok', message: __(':d eklendi.', ['d' => $name]));
        } catch (NoneCoreException $e) {
            $this->addError($field, $e->getMessage());
        }
        $this->load($core);
    }

    /** Özel klasör: ana dizine göre; asıl denetim NoneCore'da */
    private function checkDocRoot(): bool
    {
        if ($this->mDocMode !== 'custom') {
            return true;
        }
        $this->mDocRoot = trim(preg_replace('#^/home/[^/]+/#', '', trim($this->mDocRoot)), '/ ');
        $this->validate(['mDocRoot' => ['required', 'max:200', 'regex:#^[A-Za-z0-9_][A-Za-z0-9._-]*(/[A-Za-z0-9_][A-Za-z0-9._-]*)*$#']],
            ['mDocRoot.regex' => __('Klasör adında yalnızca harf, rakam ve . _ - kullanılabilir; nokta ile başlayamaz.')], ['mDocRoot' => __('klasör')]);

        return true;
    }

    private function edit(NoneCore $core): void
    {
        if (! $this->checkDocRoot()) {
            return;
        }
        try {
            $core->call('domain.set', ['username' => $this->mAccount, 'name' => $this->target, 'www' => $this->mWww,
                'docroot' => $this->mDocMode === 'custom' ? $this->mDocRoot : ''], timeout: 60);
            $this->dispatch('toast', type: 'ok', message: __(':d güncellendi.', ['d' => $this->target]));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError('mDocRoot', $e->getMessage());
        }
        $this->load($core);
    }

    private function remove(NoneCore $core): void
    {
        if (trim($this->confirm) !== $this->target) {
            $this->addError('confirm', __('Onay için alan adını aynen yaz.'));

            return;
        }
        try {
            $r = $core->call('domain.remove', ['username' => $this->mAccount, 'name' => $this->target, 'confirm' => $this->target, 'delete_files' => $this->deleteFiles], timeout: 60);
            $msg = $this->deleteFiles && ! empty($r['quarantined'])
                ? __(':d kaldırıldı; klasörü karantinaya taşındı.', ['d' => $this->target])
                : __(':d kaldırıldı; dosyaları hesapta duruyor.', ['d' => $this->target]);
            $this->dispatch('toast', type: empty($r['warning']) ? 'ok' : 'error', message: $msg.(empty($r['warning']) ? '' : ' '.$r['warning']));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError('confirm', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $q = mb_strtolower(trim($this->q));
        $kinds = $this->tab === 'subs' ? ['sub'] : ['primary', 'addon'];
        $list = collect($this->rows)
            ->when($this->account !== '', fn ($c) => $c->where('username', $this->account))
            ->flatMap(fn ($a) => collect($a['domains'])->map(fn ($d) => $d + ['username' => $a['username'], 'status' => $a['status'],
                'redirects' => collect($a['redirects'])->where('host', $d['name'])->count()]))
            ->whereIn('kind', $kinds)
            ->when($q !== '', fn ($c) => $c->filter(fn ($d) => str_contains($d['name'], $q) || str_contains($d['username'], $q)))
            ->sortBy(fn ($d) => [$d['username'], $d['kind'] === 'primary' ? 0 : 1, $d['name']])->values();

        $usage = [];
        foreach (Account::with('package')->get() as $a) {
            $doms = collect($this->acc($a->username)['domains'] ?? []);
            $usage[$a->username] = [
                'addon' => [$doms->where('kind', 'addon')->count(), (int) Features::effective($a, 'domains')],
                'sub' => [$doms->where('kind', 'sub')->count(), (int) Features::effective($a, 'subdomains')],
            ];
        }

        return view('livewire.domains.index', [
            'list' => $list,
            'accounts' => Account::orderBy('domain')->get(['username', 'domain'])->keyBy('username'),
            'usage' => $usage,
            'parents' => collect($this->acc($this->mAccount)['domains'] ?? [])->pluck('name'),
        ])->title($this->tab === 'subs' ? __('Alt alan adları') : __('Alan adları'));
    }
}
