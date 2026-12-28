<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="dark">
<head>
<x-head :title="$title ?? null" />
@livewireStyles
</head>
<body class="min-h-screen font-sans antialiased">
@php $npRootMenu = \App\Services\MenuOrder::root(); @endphp
<div class="flex min-h-screen flex-wrap">
    <aside data-np-side class="np-side hidden flex-col gap-5 border-r px-4 py-6 lg:sticky lg:top-0 lg:flex lg:h-screen lg:w-[248px] lg:flex-none lg:overflow-y-auto np-scroll" style="background:var(--side);border-color:var(--border)"
        x-data="npSide" data-open="{{ collect(config('menu'))->first(fn ($i) => collect($i['children'] ?? [])->contains(fn ($c) => is_array($c) && isset($c['route']) && (request()->routeIs($c['route']) || request()->routeIs(\Illuminate\Support\Str::before($c['route'], '.').'.*'))))['key'] ?? null }}" x-on:click="onClick($event)" x-on:keydown.window="key($event)" x-on:mouseover="tip($event)" x-on:focusin="tip($event)" x-on:mouseleave="untip()" x-on:focusout="untip()">
        <div class="np-side-head flex items-center gap-1">
        <a href="{{ route('dashboard') }}" class="np-side-brand flex min-w-0 flex-1 items-center gap-3 px-2" wire:navigate>
            <x-logo />
            <div class="leading-tight">
                <x-wordmark />
                <div class="text-[11px] tracking-[1.4px] np-muted">{{ __('ROOT') }}</div>
            </div>
        </a>
        <button type="button" x-on:click.stop="toggleMini()" class="np-side-toggle grid h-8 w-8 flex-none place-items-center rounded-lg np-muted"
            x-bind:aria-label="mini ? @js(__('Menüyü genişlet')) : @js(__('Menüyü daralt'))" x-bind:aria-expanded="!mini" x-bind:data-np-tip="mini ? @js(__('Menüyü genişlet (Ctrl+B)')) : @js(__('Menüyü daralt (Ctrl+B)'))">
            <x-icon name="chevron" :size="18" class="np-side-chev" />
        </button>
        </div>
        <div class="np-side-find" data-np-find>
            <label class="flex h-10 items-center gap-2 rounded-xl border px-3 np-muted" style="background:var(--surface);border-color:var(--border)">
                <x-icon name="search" :size="17" /><input x-ref="find" x-model="q" x-on:input="search()" x-on:keydown.enter.prevent="go()" x-on:keydown.escape="clear()" type="search" placeholder="{{ __('Menüde ara') }}" aria-label="{{ __('Menüde ara') }}" class="min-w-0 flex-1 bg-transparent text-[13px] outline-none" style="color:var(--text)">
            </label>
            <p x-show="none" x-cloak class="px-2 pt-2 text-[12px] np-muted" role="status">{{ __('Menüde eşleşen sayfa yok.') }}</p>
        </div>
        @include('layouts.partials.nav', ['menu' => $npRootMenu])
        <div class="np-side-foot mt-auto rounded-2xl border p-4" style="background:var(--surface);border-color:var(--border)">
            <div class="flex items-center gap-2 text-[13px] font-semibold">
                <span class="relative h-2.5 w-2.5"><span class="np-beat absolute inset-0 rounded-full" style="background:var(--success)"></span><span class="absolute inset-0 rounded-full" style="background:var(--success)"></span></span>
                {{ __('NoneCore bağlı') }}
            </div>
            <div class="mt-1.5 font-mono text-xs np-muted">{{ __('mTLS · TLS 1.3') }}</div>
            <a href="{{ route('appearance') }}#menu-sirasi" wire:navigate class="mt-2 inline-flex text-[12px] underline np-muted">{{ __('Menüyü sırala') }}</a>
        </div>
        <a href="https://noneserver.com" target="_blank" rel="noopener" class="np-side-credit -mt-2 px-2 text-center text-[11px] np-muted hover:underline" title="noneserver.com">NonePanel · @@noneserver</a>
    </aside>

    <main class="min-w-0 flex-1 px-4 pb-32 pt-4 sm:px-6 lg:px-10 lg:pb-28 lg:pt-6">
@php $npPower = \Illuminate\Support\Facades\Cache::get('np.power'); $npAt = ! empty($npPower['scheduled']) ? \Illuminate\Support\Carbon::parse($npPower['at'])->timezone(config('app.timezone')) : null; @endphp
        {{-- Mobil başlık (tasarım: Mobile board) --}}
        <header class="mb-5 flex h-12 items-center gap-2.5 lg:hidden">
            <a href="{{ route('dashboard') }}" wire:navigate aria-label="{{ __('Genel bakış') }}"><x-logo :size="40" /></a>
            <div class="min-w-0 flex-1">
                <div class="truncate text-[17px] font-bold">{{ isset($title) ? __($title) : \App\Support\Brand::name() }}</div>
                <div class="truncate font-mono text-[11px] np-muted">{{ gethostname() }}</div>
            </div>
            @if ($npAt)
                <a href="{{ route('server.power') }}" wire:navigate class="grid h-11 w-11 flex-none place-items-center rounded-[14px]" style="background:var(--warning-soft);color:var(--warning)" aria-label="{{ $npPower['mode'] === 'reboot' ? __('Planlanmış yeniden başlatma') : __('Planlanmış kapatma') }}: {{ $npAt->translatedFormat('j M H:i') }}"><x-icon name="{{ $npPower['mode'] === 'reboot' ? 'refresh' : 'pause' }}" :size="20" /></a>
            @endif
            <livewire:notification-bell :mobile="true" />
            <x-help-link panel="root" :big="false" />
            <button type="button" class="grid h-11 w-11 flex-none place-items-center rounded-[14px] border" style="background:var(--surface);border-color:var(--border)"
                x-data="npThemeToggle" x-on:click="toggle()" x-bind:aria-label="dark ? @js(__('Açık temaya geç')) : @js(__('Koyu temaya geç'))">
                <x-icon name="sun" :size="20" x-show="dark" /><x-icon name="moon" :size="20" x-show="!dark" x-cloak />
            </button>
        </header>
        <header class="mb-6 hidden flex-wrap items-center gap-3 lg:flex">
            <button type="button" x-data x-on:click="$dispatch('np-palette-open')" aria-haspopup="dialog" class="flex h-[46px] min-w-0 flex-1 basis-80 items-center gap-2.5 rounded-[14px] border px-3.5 text-left text-sm np-muted" style="background:var(--surface);border-color:var(--border)">
                <x-icon name="search" /><span class="min-w-0 flex-1 truncate">{{ __('Ara veya komut yaz') }}</span>
                <kbd class="rounded-md border px-1.5 py-0.5 font-mono text-[11px]" style="border-color:var(--border);background:var(--surface-2)">{{ __('Ctrl K') }}</kbd>
            </button>
            @if ($npAt)
                <a href="{{ route('server.power') }}" wire:navigate class="flex h-[46px] items-center gap-2 rounded-[14px] px-3.5 text-[13px] font-semibold" style="background:var(--warning-soft);color:var(--warning)" title="{{ __('Planlanmış işlem') }}">
                    <x-icon name="{{ $npPower['mode'] === 'reboot' ? 'refresh' : 'pause' }}" :size="18" />{{ $npPower['mode'] === 'reboot' ? __('Yeniden başlatma') : __('Kapatma') }} · {{ $npAt->isToday() ? $npAt->format('H:i') : $npAt->translatedFormat('j M H:i') }}
                </a>
            @endif
            <x-help-link panel="root" :big="true" />
            <button type="button" class="grid h-[46px] w-[46px] place-items-center rounded-[14px] border" style="background:var(--surface);border-color:var(--border)"
                x-data="npThemeToggle" x-on:click="toggle()" x-bind:aria-label="dark ? @js(__('Açık temaya geç')) : @js(__('Koyu temaya geç'))">
                <x-icon name="sun" :size="20" x-show="dark" /><x-icon name="moon" :size="20" x-show="!dark" x-cloak />
            </button>
            <x-locale-switch />
            <livewire:notification-bell />
            <form method="POST" action="{{ route('logout') }}">@csrf
                <button type="submit" class="grid h-[46px] w-[46px] place-items-center rounded-[14px] border" style="background:var(--surface);border-color:var(--border)" aria-label="{{ __('Çıkış yap') }}"><x-icon name="logout" :size="20" /></button>
            </form>
            <a href="{{ route('profile') }}" wire:navigate class="grid h-[46px] w-[46px] place-items-center rounded-[14px] border-2 text-sm font-bold" style="background:var(--ink);color:#fff;border-color:var(--signal)" title="{{ __('Profil') }}: {{ auth()->user()->name }}" aria-label="{{ __('Profil') }}">
                {{ mb_strtoupper(collect(explode(' ', auth()->user()->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->join('')) }}
            </a>
        </header>
        {{ $slot }}
    </main>
</div>

{{-- Mobil alt menü + "Diğer" paneli --}}
@php
    $npUpd = \Illuminate\Support\Facades\Cache::get('np.updates.total');
    $npFlat = collect($npRootMenu)->flatMap(fn ($i) => isset($i['children'])
        ? collect($i['children'])->map(fn ($c) => ['label' => is_array($c) ? $c['label'] : $c, 'group' => $i['label'], 'route' => is_array($c) ? ($c['route'] ?? null) : null, 'icon' => $i['icon']])
        : [['label' => $i['label'], 'group' => null, 'route' => $i['route'] ?? null, 'icon' => $i['icon']]]);
    $tab = fn ($r) => request()->routeIs($r) ? 'color:var(--accent-text)' : 'color:var(--text-muted)';
    // komut paleti: sayfalar + hesaplar ve alan adları (60 sn önbellek; NoneCore yanıt vermezse yalnızca sayfalar)
    $npPal = $npFlat->filter(fn ($m) => $m['route'])->map(fn ($m) => ['kind' => 'page', 'label' => __($m['label']), 'sub' => $m['group'] ? __($m['group']) : '', 'href' => route($m['route']), 'icon' => $m['icon']])->values();
    $npAccts = \Illuminate\Support\Facades\Cache::remember('np.palette.accounts', 60, fn () => rescue(fn () => collect(app(\App\Services\NoneCore::class)->call('domain.list', timeout: 10)['accounts'] ?? [])
        ->map(fn ($a) => ['u' => $a['username'], 'd' => collect($a['domains'] ?? [])->pluck('name')->all()])->all(), [], false));
    foreach ($npAccts as $a) {
        $npPal->push(['kind' => 'account', 'label' => $a['u'], 'sub' => __('Hesap').' · '.($a['d'][0] ?? ''), 'extra' => implode(' ', $a['d']), 'href' => route('accounts.index', ['ara' => $a['u']]), 'icon' => 'users']);
        foreach ($a['d'] as $d) {
            $npPal->push(['kind' => 'domain', 'label' => $d, 'sub' => __('Alan adı').' · '.$a['u'], 'href' => route('domains.index', ['ara' => $d]), 'icon' => 'globe']);
        }
    }
@endphp
@include('layouts.partials.palette', ['items' => $npPal, 'placeholder' => __('Sayfa, hesap ya da alan adı ara')])
<div class="lg:hidden" x-data="npSheet" x-on:keydown.escape.window="sheet = false">
    <nav aria-label="{{ __('Alt menü') }}" class="fixed inset-x-3 bottom-3.5 z-40 grid h-[68px] grid-cols-5 items-center rounded-[22px] border text-[10px] font-semibold"
         style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-float);padding-bottom:env(safe-area-inset-bottom)">
        <a href="{{ route('dashboard') }}" wire:navigate class="flex flex-col items-center gap-1" style="{{ $tab('dashboard') }}" @if (request()->routeIs('dashboard')) aria-current="page" @endif><x-icon name="home" :size="22" />{{ __('Genel') }}</a>
        <a href="{{ route('accounts.index') }}" wire:navigate class="flex flex-col items-center gap-1" style="{{ $tab('accounts.*') }}" @if (request()->routeIs('accounts.*')) aria-current="page" @endif><x-icon name="users" :size="22" />{{ __('Hesaplar') }}</a>
        <button type="button" x-on:click="show()" aria-label="{{ __('Ara veya komut yaz') }}"
            class="grid h-[52px] w-[52px] place-items-center justify-self-center rounded-[18px] border-2" style="background:var(--ink);color:#fff;border-color:var(--signal)"><x-icon name="search" :size="22" /></button>
        <a href="{{ route('updates.index') }}" wire:navigate class="relative flex flex-col items-center gap-1 {{ request()->routeIs('updates.index') ? '' : 'np-muted' }}" title="{{ __('Güncellemeler') }}"><x-icon name="refresh" :size="22" />{{ __('Güncelle') }}
            @if ($npUpd)<span class="absolute -top-1 right-[14px] grid h-[18px] min-w-[18px] place-items-center rounded-full px-1 text-[10px]" style="background:var(--signal);color:#fff">{{ $npUpd }}</span>@endif</a>
        <button type="button" x-on:click="sheet = true" class="flex flex-col items-center gap-1 np-muted" x-bind:aria-expanded="sheet"><x-icon name="list" :size="22" />{{ __('Diğer') }}</button>
    </nav>

    <div x-show="sheet" x-cloak class="fixed inset-0 z-50 flex items-end" style="background:var(--scrim)" x-on:click.self="sheet = false" x-transition.opacity>
        <div role="dialog" aria-modal="true" aria-label="{{ __('Menü') }}" x-show="sheet" x-trap.noscroll="sheet" x-transition:enter="transition duration-200 ease-out" x-transition:enter-start="translate-y-full"
             class="np-scroll flex max-h-[88vh] w-full flex-col gap-4 overflow-y-auto rounded-t-[28px] border-t p-5 pb-8" style="background:var(--bg);border-color:var(--border)">
            <div class="mx-auto h-1.5 w-10 rounded-full" style="background:var(--track)" aria-hidden="true"></div>
            <label class="flex h-[50px] items-center gap-2.5 rounded-[14px] border px-3.5 np-muted" style="background:var(--surface);border-color:var(--border)">
                <x-icon name="search" /><input x-ref="q" x-model="q" type="search" placeholder="{{ __('Menüde ara') }}" aria-label="{{ __('Menüde ara') }}" class="min-w-0 flex-1 bg-transparent text-[15px] outline-none" style="color:var(--text)">
            </label>
            {{-- Arama: düz liste --}}
            <ul x-show="q" class="flex flex-col gap-1">
                @foreach ($npFlat as $m)
                    <li x-show="match(@js(mb_strtolower(__($m['label']).' '.($m['group'] ? __($m['group']) : ''))))">
                        <a href="{{ $m['route'] ? route($m['route']) : '#' }}" @if ($m['route']) wire:navigate x-on:click="sheet = false" @endif class="flex items-center gap-3 rounded-xl px-3 py-3 {{ $m['route'] ? '' : 'np-muted' }}">
                            <x-icon :name="$m['icon']" /><span class="flex-1">{{ __($m['label']) }}</span>@if ($m['group'])<span class="text-xs np-muted">{{ __($m['group']) }}</span>@endif
                            @unless ($m['route'])<span class="text-[11px] np-muted">{{ __('yakında') }}</span>@endunless
                        </a>
                    </li>
                @endforeach
            </ul>
            {{-- Tam menü --}}
            <div x-show="!q" x-data="{ open: null, hits: {} }">@include('layouts.partials.nav', ['menu' => $npRootMenu])</div>
            <div class="flex items-center gap-3 rounded-2xl border p-3.5" style="background:var(--surface);border-color:var(--border)">
                <div class="grid h-10 w-10 flex-none place-items-center rounded-xl border-2 text-sm font-bold" style="background:var(--ink);color:#fff;border-color:var(--signal)">{{ mb_strtoupper(collect(explode(' ', auth()->user()->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->join('')) }}</div>
                <a href="{{ route('profile') }}" wire:navigate class="min-w-0 flex-1"><div class="truncate text-sm font-bold">{{ auth()->user()->name }}</div><div class="flex items-center gap-1.5 text-xs np-muted"><span class="h-2 w-2 rounded-full" style="background:var(--success)"></span>{{ __('NoneCore bağlı') }} · mTLS</div></a>
                <x-locale-switch :size="40" />
                <form method="POST" action="{{ route('logout') }}">@csrf<button type="submit" class="np-btn inline-flex items-center gap-2 !h-10 !px-3.5 text-[13px]"><x-icon name="logout" :size="17" />{{ __('Çıkış') }}</button></form>
            </div>
        </div>
    </div>
</div>
{{-- Toast bildirimleri (karar #44: tarayıcı alert'i yok) --}}
<div x-data="npToasts"
     x-on:toast.window="add($event.detail)" class="pointer-events-none fixed bottom-44 right-4 z-[60] lg:bottom-24 flex w-[min(380px,calc(100vw-2rem))] flex-col gap-2.5" aria-live="polite">
    <template x-for="t in items" :key="t.id">
        <div class="np-rise pointer-events-auto flex items-center gap-3 rounded-[14px] border px-4 py-3.5 text-sm" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-float)" x-bind:role="t.type === 'error' ? 'alert' : 'status'">
            <span class="grid h-7 w-7 flex-none place-items-center rounded-full" x-bind:style="t.type === 'error' ? 'background:var(--accent-soft);color:var(--accent-text)' : 'background:var(--success-soft);color:var(--success)'">
                <svg x-show="t.type !== 'error'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>
                <svg x-show="t.type === 'error'" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M12 7v6M12 17h.01"/></svg>
            </span>
            <span class="flex-1" x-text="t.message"></span>
            <button type="button" x-on:click="remove(t.id)" class="grid h-8 w-8 place-items-center rounded-lg np-muted" aria-label="{{ __('Kapat') }}">✕</button>
        </div>
    </template>
</div>
@if (session('np-toast'))@php $npt = session('np-toast'); $npt = is_array($npt) ? $npt : ['type' => 'ok', 'message' => $npt]; @endphp<div x-data="npFlash" data-type="{{ $npt['type'] ?? 'ok' }}" data-message="{{ $npt['message'] ?? '' }}"></div>@endif
{{-- Oturum süresi doldu (Livewire 419) — tarayıcı confirm() yerine --}}
<div x-data="{ open: false }" x-on:np-session-expired.window="open = true" x-show="open" x-cloak
     class="fixed inset-0 z-[70] flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)">
    <div x-show="open" role="alertdialog" aria-modal="true" aria-labelledby="exp-title" aria-describedby="exp-body" x-trap.noscroll="open"
         class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)">
        <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--warning-soft);color:var(--warning)">
            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg>
        </div>
        <h2 id="exp-title" class="mb-2 mt-4 text-xl font-bold">{{ __('Oturumun süresi doldu') }}</h2>
        <p id="exp-body" class="text-sm leading-relaxed np-muted">{{ __('Güvenlik için oturum belirli bir süre sonra kapanır (bilgisayar uyku modundayken de olabilir). Kaldığın sayfaya dönmek için yeniden giriş yapman gerekiyor.') }}</p>
        <div class="mt-6 flex justify-end gap-2.5">
            <button type="button" x-on:click="$reload()" class="np-btn np-btn-primary">{{ __('Yeniden giriş yap') }}</button>
        </div>
    </div>
</div>
<style>[x-cloak]{display:none!important}</style>
{{-- her sayfada asistan (#114); sayfa değişince açık kalır --}}
@persist('ai-drawer')
    <livewire:ai.drawer />
@endpersist
@livewireScripts
</body>
</html>
