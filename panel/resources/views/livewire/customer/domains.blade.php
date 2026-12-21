@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $kindLabel = ['primary' => __('birincil'), 'addon' => __('ek alan adı'), 'sub' => __('alt alan adı')];
    $doms = collect($acc['domains'] ?? [])->sortBy(fn ($d) => [['primary' => 0, 'addon' => 1, 'sub' => 2][$d['kind']] ?? 3, $d['name']]);
    $lim = fn ($n) => $n === -1 ? '∞' : $n;
    $modalC = 'np-rise w-full max-w-[540px] rounded-3xl border p-7';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $u = $me->username;
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Alan adları') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Birincil alan adın, ek alan adların ve alt alan adların. Her biri kendi klasöründen yayınlanır; ücretsiz SSL sertifikasını buradan alabilirsin.') }}</p>
        </div>
        <div class="flex gap-2">
            <button type="button" wire:click="open('sub')" class="np-btn">{{ __('Alt alan adı ekle') }}</button>
            <button type="button" wire:click="open('addon')" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Alan adı ekle') }}</button>
        </div>
    </section>

    <p class="-mt-2 text-[13px] np-muted">{{ __('Ek alan adı: :a / :al · Alt alan adı: :s / :sl', ['a' => $doms->where('kind', 'addon')->count(), 'al' => $lim($limits['addon']), 's' => $doms->where('kind', 'sub')->count(), 'sl' => $lim($limits['sub'])]) }}</p>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-col gap-3">
        @foreach ($doms as $d)
            @php $ssl = $d['ssl']; $exp = $ssl ? \Illuminate\Support\Carbon::parse($ssl['not_after']) : null; @endphp
            <article wire:key="d-{{ $d['name'] }}" class="np-card np-rise flex flex-col gap-3 !p-5">
                <div class="flex flex-wrap items-center gap-2">
                    <a href="http{{ $d['ssl_active'] ? 's' : '' }}://{{ $d['name'] }}" target="_blank" rel="noopener noreferrer" class="text-[15px] font-bold hover:underline">{{ $d['name'] }}</a>
                    <span class="np-badge np-badge-off">{{ $kindLabel[$d['kind']] ?? $d['kind'] }}</span>
                    @if ($d['redirected'])<span class="np-badge np-badge-warn">{{ __('yönlendiriliyor') }}</span>@endif
                    <div class="ml-auto flex flex-wrap gap-2">
                        @if ($d['kind'] !== 'primary')
                            <button type="button" wire:click="open('edit', '{{ $d['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ __('Düzenle') }}</button>
                            <button type="button" wire:click="open('delete', '{{ $d['name'] }}')" class="np-btn !py-1.5 text-[13px]" aria-label="{{ __(':n kaldır', ['n' => $d['name']]) }}"><x-icon name="trash" :size="14" /></button>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap gap-x-3 text-[13px] np-muted">
                    @if ($d['www'])<span>www.{{ $d['name'] }}</span>@endif
                    <span class="font-mono">{{ $d['docroot_rel'] }}</span>
                    @unless ($d['docroot_exists'])<span style="color:var(--accent-text)">{{ __('klasör yok') }}</span>@endunless
                </div>
                <div class="flex flex-wrap items-center gap-3 rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">
                    @if ($ssl)
                        <span class="np-badge np-badge-ok">SSL</span>
                        <span>{{ __(':t tarihine kadar', ['t' => $exp->translatedFormat('j M Y')]) }}@if ($ssl['type'] === 'acme') · Let's Encrypt @endif</span>
                        <label class="flex cursor-pointer items-center gap-1.5"><input type="checkbox" wire:click="toggle('{{ $d['name'] }}', 'force_https')" @checked($ssl['force_https'])>{{ __('HTTPS\'e yönlendir') }}</label>
                        @if ($ssl['type'] === 'acme')<label class="flex cursor-pointer items-center gap-1.5"><input type="checkbox" wire:click="toggle('{{ $d['name'] }}', 'auto_renew')" @checked($ssl['auto_renew'])>{{ __('Otomatik yenile') }}</label>@endif
                        <span class="ml-auto flex gap-2">
                            @if ($ssl['type'] === 'acme')<button type="button" wire:click="open('ssl', '{{ $d['name'] }}')" class="np-btn !py-1 text-[12px]">{{ __('Yenile') }}</button>@endif
                            <button type="button" x-data x-on:click="$dispatch('ssl-own-open', { domain: @js($d['name']) })" class="np-btn !py-1 text-[12px]">{{ $ssl['type'] === 'acme' ? __('Kendi sertifikan') : __('Yenisini kur') }}</button>
                            <button type="button" wire:click="open('sslRemove', '{{ $d['name'] }}')" class="np-btn !py-1 text-[12px]">{{ __('Kaldır') }}</button>
                        </span>
                    @elseif (! empty($d['ssl_via']))
                        <span class="np-badge np-badge-ok">SSL</span>
                        <span>{{ __(':d joker sertifikasıyla korunuyor.', ['d' => $d['ssl_via']]) }}</span>
                        <button type="button" wire:click="open('ssl', '{{ $d['name'] }}')" class="ml-auto np-btn !py-1 text-[12px]">{{ __('Kendi sertifikasını al') }}</button>
                    @else
                        <span class="np-muted">{{ __('SSL sertifikası yok; site yalnızca http:// ile açılır.') }}</span>
                        <span class="ml-auto flex flex-wrap gap-2">
                            <button type="button" x-data x-on:click="$dispatch('ssl-own-open', { domain: @js($d['name']) })" class="np-btn !py-1.5 text-[13px]">{{ __('Kendi sertifikan') }}</button>
                            @if ($freeSsl)<button type="button" wire:click="open('ssl', '{{ $d['name'] }}')" class="np-btn np-btn-primary !py-1.5 text-[13px]">{{ __('Ücretsiz SSL al') }}</button>@endif
                        </span>
                    @endif
                </div>
            </article>
        @endforeach
    </section>

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="m-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="dm-title" class="{{ $modalC }}" style="{{ $mstyle }}" x-trap.noscroll="true">
                @if ($modal === 'addon')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __('Alan adı ekle') }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="flex flex-col gap-2"><label for="dm-n" class="text-[13px] font-semibold">{{ __('Alan adı') }}</label>
                            <input id="dm-n" wire:model="mName" class="np-input font-mono" placeholder="ornek.com" autofocus spellcheck="false">{!! $err('mName') !!}</div>
                        <label class="flex cursor-pointer items-center gap-3"><input type="checkbox" wire:model="mWww"><span class="text-sm">{{ __('www ile de açılsın') }}</span></label>
                        @include('livewire.customer.partials.docroot')
                        <p class="text-[12px] np-muted">{{ __('Alan adının DNS kayıtları bu sunucuyu göstermeli; alan adı firmasında nameserver olarak bu sunucunun nameserver\'larını yaz.') }}</p>
                    </div>
                @elseif ($modal === 'sub')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __('Alt alan adı ekle') }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="flex flex-col gap-2"><label for="dm-p" class="text-[13px] font-semibold">{{ __('Alt alan adı') }}</label>
                            <div class="flex flex-wrap items-center gap-2"><input id="dm-p" wire:model="mPrefix" class="np-input max-w-[180px] font-mono" placeholder="blog" autofocus spellcheck="false"><span class="font-mono">.</span>
                                <select wire:model="mParent" class="np-input min-w-0 flex-1 font-mono" aria-label="{{ __('Alan adı') }}">@foreach ($parents as $p)<option value="{{ $p }}">{{ $p }}</option>@endforeach</select></div>{!! $err('mPrefix') !!}</div>
                        @include('livewire.customer.partials.docroot')
                    </div>
                @elseif ($modal === 'edit')
                    <h2 id="dm-title" class="text-xl font-bold">{{ $target }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                            @if (collect($acc['domains'] ?? [])->firstWhere('name', $target)['kind'] === 'addon')
                                <label class="flex cursor-pointer items-center gap-3"><input type="checkbox" wire:model="mWww"><span class="text-sm">{{ __('www ile de açılsın') }}</span></label>
                            @endif
                        @include('livewire.customer.partials.docroot')
                    </div>
                @elseif ($modal === 'delete')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __(':d kaldır', ['d' => $target]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Site yayından kalkar. Onaylamak için alan adını yaz.') }}</p>
                    <input wire:model="confirm" class="np-input mt-4 font-mono" autocomplete="off" spellcheck="false" placeholder="{{ $target }}">{!! $err('confirm') !!}
                    <label class="mt-4 flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="deleteFiles" class="mt-1"><span class="text-sm">{{ __('Klasörünü de kaldır (bir süre karantinada saklanır)') }}</span></label>
                @elseif ($modal === 'ssl')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __(':d için SSL', ['d' => $target]) }}</h2>
                    <p class="mt-2 text-sm np-muted">@if ($wildcard){{ __('Let\'s Encrypt\'ten ücretsiz joker sertifika alınır ve süresi dolmadan kendiliğinden yenilenir. Doğrulama DNS kaydıyla yapılır.') }}@else{{ __('Let\'s Encrypt\'ten ücretsiz sertifika alınır ve süresi dolmadan kendiliğinden yenilenir. Alan adının DNS kaydı bu sunucuyu göstermeli; birkaç saniye sürer.') }}@endif</p>
                    <label class="mt-4 flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model.live="wildcard" class="mt-1"><span class="text-sm">{{ __('Joker sertifika (*.:d)', ['d' => $target]) }}<span class="block text-[12px] np-muted">{{ __('Tüm alt alan adlarını kapsar. Alan adının DNS\'i bu sunucuda olmalı; 1–3 dakika sürebilir.') }}</span></span></label>
                    @if (! $wildcard && (collect($acc['domains'] ?? [])->firstWhere('name', $target)['www'] ?? false))
                        <label class="mt-3 flex cursor-pointer items-center gap-3"><input type="checkbox" wire:model="includeWww"><span class="text-sm">{{ __('www.:d için de', ['d' => $target]) }}</span></label>
                    @endif
                    {!! $err('ssl') !!}
                @elseif ($modal === 'sslRemove')
                    <h2 id="dm-title" class="text-xl font-bold">{{ __('Sertifikayı kaldır') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __(':d yalnızca http:// ile açılır. İstediğinde yeniden alabilirsin.', ['d' => $target]) }}</p>
                    {!! $err('ssl') !!}
                @endif
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">
                        <span wire:loading.remove wire:target="save">{{ ['delete' => __('Kaldır'), 'sslRemove' => __('Kaldır'), 'ssl' => __('Sertifika al')][$modal] ?? __('Kaydet') }}</span>
                        <span wire:loading wire:target="save">{{ __('Lütfen bekle…') }}</span></button>
                </div>
            </form>
        </div>
    @endif
    <livewire:customer.ssl-custom />
</div>
