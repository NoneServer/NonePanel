@php
    $subs = $tab === 'subs';
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $autoRoot = '/home/'.($mAccount ?: '…').'/'.($target ?: ($subs ? (($mPrefix ?: 'blog').'.'.($mParent ?: '…')) : ($mName ?: __('alanadi.com')))).'/public_html';
    $kindLabel = ['primary' => __('birincil'), 'addon' => __('ek alan adı'), 'sub' => __('alt alan adı')];
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ $subs ? __('Alt alan adları') : __('Alan adları') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ $subs
                ? __('Hesabın alan adlarının altında (ör. blog.ornek.com). Her biri kendi klasöründen yayınlanır; aynı hesap kullanıcısı ve PHP ayarlarıyla çalışır.')
                : __('Bir hesaba birden fazla site eklenebilir. Her ek alan adı aynı hesap kullanıcısıyla, kendi klasöründen yayınlanır: /home/<hesap>/<alan adı>/public_html.') }}</p>
        </div>
        <button type="button" wire:click="open('add')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled($accounts->isEmpty())>
            <x-icon name="plus" :size="18" />{{ $subs ? __('Alt alan adı ekle') : __('Alan adı ekle') }}
        </button>
    </section>

    <section class="flex flex-wrap gap-3">
        <select wire:model.live="account" class="np-input sm:!w-auto sm:min-w-[220px]" aria-label="{{ __('Hesap') }}">
            <option value="">{{ __('Tüm hesaplar') }}</option>
            @foreach ($accounts as $a)<option value="{{ $a->username }}" @selected($account === $a->username)>{{ $a->domain }} ({{ $a->username }})</option>@endforeach
        </select>
        <div class="relative min-w-[200px] flex-1">
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
            <input wire:model.live.debounce.250ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('Alan adı ara') }}" aria-label="{{ __('Ara') }}">
        </div>
    </section>

    @if ($account && isset($usage[$account]))
        @php [$c, $l] = $usage[$account][$subs ? 'sub' : 'addon']; @endphp
        <p class="-mt-2 text-[13px] np-muted">{{ $subs ? __('Alt alan adı') : __('Ek alan adı') }}: <strong style="color:var(--text)">{{ $c }} / {{ $l === -1 ? __('Sınırsız') : $l }}</strong></p>
    @endif

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-col gap-3">
        @forelse ($list as $d)
            <article wire:key="dm-{{ $d['name'] }}" class="np-card np-rise grid items-center gap-4 !p-5 md:grid-cols-[minmax(0,1fr)_auto]">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <a href="http{{ $d['ssl_active'] ? 's' : '' }}://{{ $d['name'] }}" target="_blank" rel="noopener noreferrer" class="font-bold hover:underline">{{ $d['name'] }}</a>
                        <span class="np-badge np-badge-off">{{ $kindLabel[$d['kind']] ?? $d['kind'] }}</span>
                        @if ($d['ssl_active'])<span class="np-badge np-badge-ok">SSL</span>@endif
                        @if ($d['docroot_custom'])<span class="np-badge np-badge-off">{{ __('özel klasör') }}</span>@endif
                        @if ($d['redirected'])<span class="np-badge np-badge-warn">{{ __('yönlendiriliyor') }}</span>@endif
                        @if ($d['status'] === 'suspended')<span class="np-badge np-badge-off">{{ __('hesap askıda') }}</span>@endif
                        @unless ($d['docroot_exists'])<span class="np-badge np-badge-accent" title="{{ __('Tutarlılık denetimi sayfasından "Onar" ile düzeltilebilir.') }}">{{ __('klasör yok') }}</span>@endunless
                    </div>
                    <div class="mt-1 flex flex-wrap gap-x-3 text-[13px] np-muted">
                        <span>{{ $accounts[$d['username']]->domain ?? $d['username'] }} ({{ $d['username'] }})</span>
                        @if ($d['www'])<span>www.{{ $d['name'] }}</span>@endif
                        <span class="font-mono">{{ $d['docroot'] }}</span>
                        @if ($d['redirects'])<span>{{ __(':n yönlendirme', ['n' => $d['redirects']]) }}</span>@endif
                    </div>
                </div>
                <div class="flex items-center gap-2 md:justify-end">
                    <a href="{{ route('domains.ssl', ['ara' => $d['name']]) }}" wire:navigate class="np-btn inline-flex items-center gap-2 !h-10 !px-3.5 text-sm"><x-icon name="shield" :size="16" />SSL</a>
                    <a href="{{ route('domains.redirects', ['hesap' => $d['username'], 'alan' => $d['name']]) }}" wire:navigate class="np-btn inline-flex items-center !h-10 !px-3.5 text-sm">{{ __('Yönlendir') }}</a>
                    <a href="{{ route('domains.rules', ['alan' => $d['name']]) }}" wire:navigate class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)" aria-label="{{ __(':s web sunucusu kuralları', ['s' => $d['name']]) }}" title="{{ __('Web sunucusu kuralları') }}"><x-icon name="cog" :size="17" /></a>
                    @if ($d['kind'] !== 'primary')
                        <button type="button" wire:click="open('edit', '{{ $d['name'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)" aria-label="{{ __(':u düzenle', ['u' => $d['name']]) }}" title="{{ __('Düzenle') }}"><x-icon name="edit" :size="17" /></button>
                        <button type="button" wire:click="open('delete', '{{ $d['name'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':s kaldır', ['s' => $d['name']]) }}" title="{{ __('Kaldır') }}"><x-icon name="trash" :size="17" /></button>
                    @endif
                </div>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                <span class="np-muted"><x-icon name="globe" :size="32" /></span>
                <h2 class="text-lg font-bold">{{ $q !== '' ? __('Eşleşen alan adı yok') : ($subs ? __('Henüz alt alan adı yok') : __('Henüz hesap yok')) }}</h2>
                @if ($subs && $q === '')<p class="text-sm np-muted">{{ __('Alt alan adı ekleyerek blog, mağaza ya da test sitesi gibi ayrı siteler açabilirsin.') }}</p>@endif
            </div>
        @endforelse
    </section>

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="dmm-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="dmm-title" class="np-rise w-full max-w-[540px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($modal === 'add')
                    <h2 id="dmm-title" class="text-xl font-bold">{{ $subs ? __('Alt alan adı ekle') : __('Alan adı ekle') }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="flex flex-col gap-2">
                            <label for="dm-acc" class="text-[13px] font-semibold">{{ __('Hesap') }}</label>
                            <select id="dm-acc" wire:model.live="mAccount" class="np-input">
                                @foreach ($accounts as $a)
                                    @php [$c, $l] = $usage[$a->username][$subs ? 'sub' : 'addon'] ?? [0, 0]; @endphp
                                    <option value="{{ $a->username }}" @selected($mAccount === $a->username)>{{ $a->domain }} ({{ $a->username }}) · {{ $c }}/{{ $l === -1 ? '∞' : $l }}</option>
                                @endforeach
                            </select>
                            {!! $err('mAccount') !!}
                        </div>
                        @if ($subs)
                            <div class="flex flex-col gap-2">
                                <label for="dm-pre" class="text-[13px] font-semibold">{{ __('Alt alan adı') }}</label>
                                <div class="flex items-center gap-2">
                                    <input id="dm-pre" wire:model="mPrefix" class="np-input min-w-0 flex-1 font-mono" placeholder="blog" autocomplete="off" spellcheck="false" autofocus>
                                    <span class="font-mono np-muted">.</span>
                                    <select wire:model="mParent" class="np-input min-w-0 flex-1 font-mono" aria-label="{{ __('Alan adı') }}">
                                        @foreach ($parents as $pn)<option value="{{ $pn }}" @selected($mParent === $pn)>{{ $pn }}</option>@endforeach
                                    </select>
                                </div>
                                {!! $err('mPrefix') !!}{!! $err('mParent') !!}
                            </div>
                        @else
                            <div class="flex flex-col gap-2">
                                <label for="dm-name" class="text-[13px] font-semibold">{{ __('Alan adı') }}</label>
                                <input id="dm-name" wire:model="mName" class="np-input font-mono" placeholder="{{ __('ornek.com') }}" autocomplete="off" spellcheck="false" autofocus>
                                {!! $err('mName') !!}
                                <label class="mt-1 flex cursor-pointer items-center gap-2.5 text-sm"><input type="checkbox" wire:model="mWww" class="h-[18px] w-[18px]" style="accent-color:var(--accent)" @checked($mWww)> {{ __('www ile de yayınla') }}</label>
                            </div>
                        @endif

                        <fieldset class="flex flex-col gap-2">
                            <legend class="mb-2 text-[13px] font-semibold">{{ __('Klasör') }}</legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach (['auto' => [__('Otomatik'), $autoRoot], 'custom' => [__('Özel klasör'), __('ör. public_html/blog')]] as $k => [$t, $h])
                                    <label class="cursor-pointer rounded-xl border-2 px-3.5 py-2.5" style="border-color:{{ $mDocMode === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $mDocMode === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                                        <input type="radio" wire:model.live="mDocMode" value="{{ $k }}" class="sr-only" @checked($mDocMode === $k)><span class="block text-sm font-semibold">{{ $t }}</span><span class="block break-all font-mono text-[12px] np-muted">{{ $h }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @if ($mDocMode === 'custom')
                                <div class="mt-1 flex items-center gap-1.5"><span class="font-mono text-sm np-muted">/home/{{ $mAccount }}/</span><input wire:model="mDocRoot" class="np-input min-w-0 flex-1 font-mono" placeholder="public_html/blog" autocomplete="off" spellcheck="false" aria-label="{{ __('Özel klasör') }}"></div>
                                <p class="text-[12px] np-muted">{{ __('public_html içinde (cPanel\'deki gibi, ör. public_html/blog) ya da alan adı adlı bir klasörde olmalı. Klasör yoksa oluşturulur; varsa dosyalar korunur.') }}</p>
                            @endif
                            {!! $err('mDocRoot') !!}
                        </fieldset>
                        <p class="text-[13px] np-muted">{{ __('Alan adının DNS kaydı (A / AAAA) bu sunucunun IP\'sini göstermeli. Klasör zaten varsa içindeki dosyalar korunur.') }}</p>
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Ekle') }}</button></div>

                @elseif ($modal === 'edit')
                    <h2 id="dmm-title" class="text-xl font-bold">{{ __(':u düzenle', ['u' => $target]) }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <fieldset class="flex flex-col gap-2">
                            <legend class="mb-2 text-[13px] font-semibold">{{ __('Klasör') }}</legend>
                            <div class="grid gap-2 sm:grid-cols-2">
                                @foreach (['auto' => [__('Otomatik'), $autoRoot], 'custom' => [__('Özel klasör'), __('ör. public_html/blog')]] as $k => [$t, $h])
                                    <label class="cursor-pointer rounded-xl border-2 px-3.5 py-2.5" style="border-color:{{ $mDocMode === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $mDocMode === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                                        <input type="radio" wire:model.live="mDocMode" value="{{ $k }}" class="sr-only" @checked($mDocMode === $k)><span class="block text-sm font-semibold">{{ $t }}</span><span class="block break-all font-mono text-[12px] np-muted">{{ $h }}</span>
                                    </label>
                                @endforeach
                            </div>
                            @if ($mDocMode === 'custom')
                                <div class="mt-1 flex items-center gap-1.5"><span class="font-mono text-sm np-muted">/home/{{ $mAccount }}/</span><input wire:model="mDocRoot" class="np-input min-w-0 flex-1 font-mono" placeholder="public_html/blog" autocomplete="off" spellcheck="false" aria-label="{{ __('Özel klasör') }}"></div>
                                <p class="text-[12px] np-muted">{{ __('public_html içinde (cPanel\'deki gibi, ör. public_html/blog) ya da alan adı adlı bir klasörde olmalı. Klasör yoksa oluşturulur; varsa dosyalar korunur.') }}</p>
                            @endif
                            {!! $err('mDocRoot') !!}
                        </fieldset>
                        @if (! str_starts_with($target, 'www.') && ! $subs)
                            <label class="flex cursor-pointer items-center gap-2.5 text-sm"><input type="checkbox" wire:model="mWww" class="h-[18px] w-[18px]" style="accent-color:var(--accent)" @checked($mWww)> {{ __('www ile de yayınla') }}</label>
                        @endif
                        <p class="text-[13px] np-muted">{{ __('Klasör değişince site yeni klasörden yayınlanır; eski klasördeki dosyalar taşınmaz ve silinmez.') }}</p>
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button></div>

                @elseif ($modal === 'done' && $done)
                    <h2 id="dmm-title" class="text-xl font-bold">{{ __(':d hazır', ['d' => $done['name']]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ $done['existing'] ? __('Klasör zaten vardı; içindeki dosyalar korundu.') : __('Dosyalarını bu klasöre SFTP ile yükle:') }}</p>
                    <div class="mt-4"><x-copy-field label="Klasör" :value="$done['docroot']" /></div>
                    <p class="mt-4 text-[13px] np-muted">{{ __('SFTP ile hesabın kendi kullanıcı adıyla bağlanılır; klasör hesabın ana dizininde görünür.') }}</p>
                    <div class="mt-6 flex flex-wrap justify-end gap-2.5">
                        <a href="{{ route('domains.ssl', ['ara' => $done['name']]) }}" wire:navigate class="np-btn inline-flex items-center gap-2"><x-icon name="shield" :size="16" />{{ __('SSL sertifikası al') }}</a>
                        <button type="button" wire:click="close" class="np-btn np-btn-primary">{{ __('Tamam') }}</button>
                    </div>

                @elseif ($modal === 'delete')
                    <h2 id="dmm-title" class="text-xl font-bold">{{ __(':s kaldırılsın mı?', ['s' => $target]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Site yayından kalkar; sertifikası ve yönlendirmeleri silinir. Hesabın kendisi ve diğer siteleri etkilenmez.') }}</p>
                    <label class="mt-4 flex cursor-pointer items-start gap-2.5 rounded-xl px-3.5 py-3 text-sm" style="background:var(--surface-2)">
                        <input type="checkbox" wire:model="deleteFiles" class="mt-0.5 h-[18px] w-[18px]" style="accent-color:var(--accent)">
                        <span>{{ __('Klasörünü de kaldır') }}<span class="block text-[13px] np-muted">{{ __('Klasör karantinaya taşınır ve saklama süresi dolunca silinir. İşaretlemezsen dosyalar hesapta kalır.') }}</span></span>
                    </label>
                    <div class="mt-4 flex flex-col gap-2">
                        <label for="dm-confirm" class="text-[13px] font-semibold">{!! \App\Support\Locale::html('Onaylamak için :x yaz', ['x' => '<span class="font-mono">'.e($target).'</span>']) !!}</label>
                        <input id="dm-confirm" wire:model="confirm" class="np-input font-mono" autocomplete="off" spellcheck="false" autofocus>
                        {!! $err('confirm') !!}
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaldır') }}</button></div>
                @endif
            </form>
        </div>
    @endif
</div>
