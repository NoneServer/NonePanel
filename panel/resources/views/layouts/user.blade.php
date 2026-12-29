<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="dark">
<head>
<x-head :title="$title ?? null" />
@livewireStyles
</head>
<body class="min-h-screen font-sans antialiased">
@php
    $npMe = auth('customer')->user();
    // paket özelliği kapalı modüller menüde görünmez (sayfaları da açılmaz)
    $npOn = fn ($i) => (! isset($i['feature']) || \App\Services\Features::effective($npMe, $i['feature'])) && (empty($i['billing']) || \App\Services\Billing::enabled());
    $npMenu = array_values(array_map(fn ($i) => isset($i['children']) ? ['children' => array_values(array_filter($i['children'], fn ($c) => ! is_array($c) || $npOn($c)))] + $i : $i, array_filter(\App\Services\MenuOrder::customer($npMe?->id), $npOn)));
    $npImp = session('np_impersonator');
    // süresi dolduğu için askıda (0.1.7): yalnızca Ödemeler; aracı diğer işlemleri zaten reddeder
    $npPayOnly = $npMe && $npMe->status !== 'active' && ! $npImp;
    if ($npPayOnly) {
        $npMenu = array_values(array_filter($npMenu, fn ($i) => ($i['key'] ?? '') === 'payments'));
    }
@endphp
@if ($npImp)
    <div class="sticky top-0 z-40 flex flex-wrap items-center justify-center gap-2 px-4 py-2 text-center text-[13px] font-semibold" style="background:var(--warning-soft);color:var(--text);border-bottom:2px solid var(--warning)">
        {{ __('Yönetici olarak :u hesabının panelini görüntülüyorsun.', ['u' => $npMe->username]) }}
        <form method="POST" action="{{ route('u.logout') }}" class="inline">@csrf<button type="submit" class="underline">{{ __('Çık') }}</button></form>
    </div>
@endif
<div class="flex min-h-screen flex-wrap">
    <aside data-np-side class="np-side hidden flex-col gap-5 border-r px-4 py-6 lg:sticky lg:top-0 lg:flex lg:h-screen lg:w-[248px] lg:flex-none lg:overflow-y-auto np-scroll" style="background:var(--side);border-color:var(--border)"
        x-data="npSide" data-open="{{ collect($npMenu)->first(fn ($i) => collect($i['children'] ?? [])->contains(fn ($c) => is_array($c) && isset($c['route']) && request()->routeIs($c['route'])))['key'] ?? null }}" x-on:click="onClick($event)" x-on:keydown.window="key($event)" x-on:mouseover="tip($event)" x-on:focusin="tip($event)" x-on:mouseleave="untip()" x-on:focusout="untip()">
        <div class="np-side-head flex items-center gap-1">
        <a href="{{ route('u.dashboard') }}" class="np-side-brand flex min-w-0 flex-1 items-center gap-3 px-2" wire:navigate>
            <x-logo />
            <div class="min-w-0 leading-tight">
                <x-wordmark />
                <div class="truncate text-[11px] tracking-[0.4px] np-muted">{{ $npMe->domain }}</div>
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
        @include('layouts.partials.nav', ['menu' => $npMenu])
        <div class="np-side-foot mt-auto rounded-2xl border p-4 text-[13px]" style="background:var(--surface);border-color:var(--border)">
            <div class="font-semibold">{{ $npMe->username }}</div>
            <div class="mt-0.5 truncate np-muted">{{ $npMe->package?->label() ?? __('Paket yok') }}</div>
            <a href="{{ route('u.menu') }}" wire:navigate class="mt-2 inline-flex items-center gap-1.5 text-[12px] underline np-muted">{{ __('Menüyü sırala') }}</a>
            @if ($npSup = \App\Support\Brand::support())
                <div class="mt-3 border-t pt-3" style="border-color:var(--border)">
                    <div class="text-[11px] font-semibold uppercase tracking-[1px] np-muted">{{ __('Destek') }}</div>
                    @isset($npSup['email'])<a href="mailto:{{ $npSup['email'] }}" class="mt-1 block truncate underline">{{ $npSup['email'] }}</a>@endisset
                    @isset($npSup['phone'])<a href="tel:{{ preg_replace('/[^0-9+]/', '', $npSup['phone']) }}" class="mt-1 block truncate">{{ $npSup['phone'] }}</a>@endisset
                    @isset($npSup['url'])<a href="{{ $npSup['url'] }}" target="_blank" rel="noopener" class="mt-1 block truncate underline">{{ preg_replace('#^https?://#', '', $npSup['url']) }}</a>@endisset
                </div>
            @endif
        </div>
        <a href="https://noneserver.com" target="_blank" rel="noopener" class="np-side-credit -mt-2 px-2 text-center text-[11px] np-muted hover:underline" title="noneserver.com">NonePanel · @@noneserver</a>
    </aside>

    <main class="min-w-0 flex-1 px-4 pb-28 pt-4 sm:px-6 lg:px-10 lg:pb-28 lg:pt-6">
        <header class="mb-6 flex flex-wrap items-center gap-3">
            <div class="flex min-w-0 flex-1 items-center gap-2.5 lg:hidden">
                <a href="{{ route('u.dashboard') }}" wire:navigate aria-label="{{ __('Genel bakış') }}"><x-logo :size="40" /></a>
                <div class="min-w-0"><div class="truncate text-[17px] font-bold">{{ isset($title) ? __($title) : \App\Support\Brand::name() }}</div><div class="truncate font-mono text-[11px] np-muted">{{ $npMe->domain }}</div></div>
            </div>
            <div class="hidden flex-1 lg:block"></div>
            <x-help-link panel="user" :big="true" />
            <button type="button" class="grid h-[46px] w-[46px] place-items-center rounded-[14px] border" style="background:var(--surface);border-color:var(--border)"
                x-data="npThemeToggle" x-on:click="toggle()" x-bind:aria-label="dark ? @js(__('Açık temaya geç')) : @js(__('Koyu temaya geç'))">
                <x-icon name="sun" :size="20" x-show="dark" /><x-icon name="moon" :size="20" x-show="!dark" x-cloak />
            </button>
            <x-locale-switch />
            <form method="POST" action="{{ route('u.logout') }}">@csrf
                <button type="submit" class="grid h-[46px] w-[46px] place-items-center rounded-[14px] border" style="background:var(--surface);border-color:var(--border)" aria-label="{{ __('Çıkış yap') }}"><x-icon name="logout" :size="20" /></button>
            </form>
        </header>
        {{ $slot }}
    </main>
</div>

{{-- mobil menü --}}
<div class="lg:hidden" x-data="{ sheet: false, open: null, hits: {} }" x-on:keydown.escape.window="sheet = false">
    <nav aria-label="{{ __('Alt menü') }}" class="fixed inset-x-3 bottom-3.5 z-40 grid h-[64px] grid-cols-3 items-center rounded-[22px] border text-[10px] font-semibold" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-float)">
        <a href="{{ route('u.dashboard') }}" wire:navigate class="flex flex-col items-center gap-1 {{ request()->routeIs('u.dashboard') ? '' : 'np-muted' }}"><x-icon name="home" :size="22" />{{ __('Genel') }}</a>
        <a href="{{ route('u.databases') }}" wire:navigate class="flex flex-col items-center gap-1 {{ request()->routeIs('u.databases') ? '' : 'np-muted' }}"><x-icon name="db" :size="22" />{{ __('Veritabanı') }}</a>
        <button type="button" x-on:click="sheet = true" class="flex flex-col items-center gap-1 np-muted" x-bind:aria-expanded="sheet"><x-icon name="list" :size="22" />{{ __('Diğer') }}</button>
    </nav>
    <div x-show="sheet" x-cloak class="fixed inset-0 z-50 flex items-end" style="background:var(--scrim)" x-on:click.self="sheet = false">
        <div role="dialog" aria-modal="true" aria-label="{{ __('Menü') }}" x-trap.noscroll="sheet" class="np-scroll flex max-h-[85vh] w-full flex-col gap-4 overflow-y-auto rounded-t-[28px] border-t p-5 pb-8" style="background:var(--bg);border-color:var(--border)">
            @include('layouts.partials.nav', ['menu' => $npMenu])
        </div>
    </div>
</div>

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
<div x-data="{ open: false }" x-on:np-session-expired.window="open = true" x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)">
    <div role="alertdialog" aria-modal="true" aria-labelledby="exp-title" x-trap.noscroll="open" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)">
        <h2 id="exp-title" class="mb-2 text-xl font-bold">{{ __('Oturumun süresi doldu') }}</h2>
        <p class="text-sm leading-relaxed np-muted">{{ __('Güvenlik için oturum belirli bir süre sonra kapanır (bilgisayar uyku modundayken de olabilir). Kaldığın sayfaya dönmek için yeniden giriş yapman gerekiyor.') }}</p>
        <div class="mt-6 flex justify-end"><button type="button" x-on:click="$reload()" class="np-btn np-btn-primary">{{ __('Yeniden giriş yap') }}</button></div>
    </div>
</div>
@if (session('np-toast'))@php $npt = session('np-toast'); $npt = is_array($npt) ? $npt : ['type' => 'ok', 'message' => $npt]; @endphp<div x-data="npFlash" data-type="{{ $npt['type'] ?? 'ok' }}" data-message="{{ $npt['message'] ?? '' }}"></div>@endif
<style>[x-cloak]{display:none!important}</style>
@if (auth('customer')->check() && \App\Services\Features::effective(auth('customer')->user(), 'ai_assistant'))
    @persist('ai-drawer')
        @unless ($npPayOnly)<livewire:customer.assistant-drawer />@endunless
    @endpersist
@endif
@livewireScripts
</body>
</html>
