{{-- Kullanım kılavuzu: panelin menüsünden bağımsız, tam sayfa belge düzeni (karar #141) --}}
@php
    $npUser = \App\Support\Panel::isUser();
    $npBack = $npUser ? route('u.dashboard') : route('dashboard');
@endphp
<!doctype html>
<html lang="{{ app()->getLocale() }}" data-theme="dark">
<head>
<x-head :title="$title ?? null" />
@livewireStyles
</head>
<body class="np-docs-body min-h-screen font-sans antialiased">
<header class="np-docs-top">
    <div class="mx-auto flex h-16 max-w-[1480px] items-center gap-3 px-4 sm:px-6">
        <a href="{{ $npUser ? route('u.help') : route('help') }}" wire:navigate class="flex min-w-0 items-center gap-2.5">
            <x-logo :size="34" />
            <span class="hidden sm:block"><x-wordmark :size="18" /></span>
            <span class="np-docs-tag">{{ __('Kılavuz') }}</span>
        </a>
        <div class="flex-1"></div>
        <button type="button" class="np-docs-searchbtn hidden md:flex" x-data x-on:click="$dispatch('np-doc-search')" aria-label="{{ __('Kılavuzda ara') }}">
            <x-icon name="search" :size="16" /><span>{{ __('Kılavuzda ara…') }}</span><kbd>/</kbd>
        </button>
        <button type="button" class="grid h-10 w-10 place-items-center rounded-xl border" style="background:var(--surface);border-color:var(--border)"
            x-data="npThemeToggle" x-on:click="toggle()" x-bind:aria-label="dark ? @js(__('Açık temaya geç')) : @js(__('Koyu temaya geç'))">
            <x-icon name="sun" :size="18" x-show="dark" /><x-icon name="moon" :size="18" x-show="!dark" x-cloak />
        </button>
        <x-locale-switch :size="40" />
        <a href="{{ $npBack }}" wire:navigate class="np-btn np-btn-primary inline-flex !h-10 items-center gap-2 !px-4 text-[13px]"><x-icon name="chevron" :size="16" class="rotate-180" /><span class="hidden sm:inline">{{ __('Panele dön') }}</span></a>
    </div>
</header>
<main class="mx-auto max-w-[1480px] px-4 pb-24 pt-6 sm:px-6">
    {{ $slot }}
</main>
<style>[x-cloak]{display:none!important}</style>
@livewireScripts
</body>
</html>
