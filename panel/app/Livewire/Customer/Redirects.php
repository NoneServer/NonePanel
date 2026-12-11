<?php

namespace App\Livewire\Customer;

use App\Livewire\Domains\Redirects as RootRedirects;
use Livewire\Attributes\Layout;

/**
 * Müşterinin yönlendirmeleri (karar #90). Root bileşeninin aynısı; müşteri portunda NoneCore kapsamlı
 * (CustomerCore) olduğundan yalnızca kendi alan adlarını görür, hesap adı her işlemde zorla kendisi.
 */
#[Layout('layouts::user')]
class Redirects extends RootRedirects
{
    public function open(string $modal, string $target = ''): void
    {
        $this->account = auth('customer')->user()->username;
        parent::open($modal, $target);
    }

    public function render()
    {
        $me = auth('customer')->user();
        $this->account = $me->username;
        $this->mAccount = $me->username;
        $list = collect($this->rows)->flatMap(fn ($a) => collect($a['redirects'])->map(fn ($r) => $r + ['username' => $a['username']]))
            ->when($this->host !== '', fn ($c) => $c->where('host', $this->host))->sortBy(fn ($r) => [$r['host'], $r['path']])->values();
        $hosts = collect($this->rows[0]['domains'] ?? [])->pluck('name')->values();

        return view('livewire.domains.redirects', [
            'list' => $list,
            'accounts' => collect([$me->username => $me]),
            'hostOptions' => $hosts->all(),
            'allHosts' => $hosts,
        ])->title(__('Yönlendirmeler'));
    }
}
