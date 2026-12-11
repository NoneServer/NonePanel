<?php

namespace App\Livewire\Domains;

use App\Models\Account;
use App\Services\NoneCore;
use App\Services\NoneCoreException;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Yönlendirmeler: bir alan adının tamamını ya da tek bir adresini başka bir adrese (301/302). */
#[Layout('layouts::app')]
class Redirects extends Component
{
    #[Url(as: 'hesap', except: '')]
    public string $account = '';

    #[Url(as: 'alan', except: '')]
    public string $host = '';

    public array $rows = [];
    public ?string $error = null;

    /** add | delete */
    public ?string $modal = null;
    public string $mAccount = '';
    public string $mHost = '';
    public string $mScope = 'site'; // site | path
    public string $mPath = '/';
    public string $mTo = '';
    public int $mCode = 301;
    public bool $mKeepPath = true;
    public string $target = '';

    public function mount(NoneCore $core): void
    {
        $this->load($core);
        if ($this->host !== '' && $this->account !== '') {
            $this->open('add');
            $this->mHost = $this->host;
        }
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

    private function hosts(string $u): array
    {
        return collect(collect($this->rows)->firstWhere('username', $u)['domains'] ?? [])->pluck('name')->all();
    }

    public function open(string $modal, string $target = ''): void
    {
        $this->resetErrorBag();
        $this->modal = $modal;
        if ($modal === 'add') {
            $this->mAccount = $this->account ?: (collect($this->rows)->first()['username'] ?? '');
            $this->mHost = $this->hosts($this->mAccount)[0] ?? '';
            $this->reset('mTo', 'mPath');
            $this->mScope = 'site';
            $this->mCode = 301;
            $this->mKeepPath = true;
        } else {
            $this->target = $target;
        }
    }

    public function updatedMAccount(): void
    {
        $this->mHost = $this->hosts($this->mAccount)[0] ?? '';
    }

    public function close(): void
    {
        $this->reset('modal', 'target');
    }

    public function save(NoneCore $core): void
    {
        $this->resetErrorBag();
        if ($this->modal === 'delete') {
            $r = collect($this->rows)->flatMap(fn ($a) => collect($a['redirects'])->map(fn ($x) => $x + ['username' => $a['username']]))->firstWhere('id', $this->target);
            if ($r) {
                try {
                    $core->call('redirect.remove', ['username' => $r['username'], 'id' => $r['id']]);
                    $this->dispatch('toast', type: 'ok', message: __('Yönlendirme kaldırıldı.'));
                } catch (NoneCoreException $e) {
                    $this->dispatch('toast', type: 'error', message: $e->getMessage());
                }
            }
            $this->close();
            $this->load($core);

            return;
        }
        $this->mTo = trim($this->mTo);
        $this->mPath = '/'.ltrim(trim($this->mPath), '/');
        $this->validate([
            'mAccount' => ['required', 'exists:accounts,username'],
            'mHost' => ['required', 'in:'.implode(',', $this->hosts($this->mAccount))],
            'mScope' => ['in:site,path'],
            'mPath' => ['required_if:mScope,path', 'max:200', 'regex:#^/[A-Za-z0-9._~\-/%]*$#'],
            'mTo' => ['required', 'max:500', $this->mScope === 'site' ? 'url:http,https' : 'regex:#^(https?://\S+|/\S*)$#'],
            'mCode' => ['in:301,302'],
        ], [
            'mPath.regex' => __('Yol / ile başlamalı; harf, rakam ve . _ ~ - / % içerebilir.'),
            'mTo.url' => __('Hedef http:// ya da https:// ile başlayan tam bir adres olmalı.'),
            'mTo.regex' => __('Hedef tam bir adres (https://…) ya da / ile başlayan bir yol olmalı.'),
        ], ['mAccount' => __('hesap'), 'mHost' => __('alan adı'), 'mPath' => __('yol'), 'mTo' => __('hedef')]);
        if ($this->mScope === 'path' && $this->mPath === '/') {
            $this->addError('mPath', __('Tek bir adres için / dışında bir yol yaz; tüm siteyi yönlendirmek için "Tüm site"yi seç.'));

            return;
        }
        try {
            $core->call('redirect.add', ['username' => $this->mAccount, 'host' => $this->mHost, 'path' => $this->mScope === 'site' ? '/' : $this->mPath,
                'to' => $this->mTo, 'code' => $this->mCode, 'keep_path' => $this->mScope === 'site' && $this->mKeepPath]);
            $this->dispatch('toast', type: 'ok', message: __('Yönlendirme eklendi.'));
            $this->close();
        } catch (NoneCoreException $e) {
            $this->addError('mTo', $e->getMessage());
        }
        $this->load($core);
    }

    public function render()
    {
        $list = collect($this->rows)
            ->when($this->account !== '', fn ($c) => $c->where('username', $this->account))
            ->flatMap(fn ($a) => collect($a['redirects'])->map(fn ($r) => $r + ['username' => $a['username']]))
            ->when($this->host !== '', fn ($c) => $c->where('host', $this->host))
            ->sortBy(fn ($r) => [$r['host'], $r['path']])->values();

        return view('livewire.domains.redirects', [
            'list' => $list,
            'accounts' => Account::orderBy('domain')->get(['username', 'domain'])->keyBy('username'),
            'hostOptions' => $this->hosts($this->mAccount),
            'allHosts' => collect($this->rows)->when($this->account !== '', fn ($c) => $c->where('username', $this->account))->flatMap(fn ($a) => collect($a['domains'])->pluck('name'))->values(),
        ])->title(__('Yönlendirmeler'));
    }
}
