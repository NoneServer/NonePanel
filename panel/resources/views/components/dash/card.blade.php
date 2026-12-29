@props(['id', 'title', 'span' => 'lg:col-span-12'])
{{-- Genel bakış kartı: sürükle-bırak (tutamaç), küçült/aç, menüden taşı ya da gizle. Düzen kullanıcıya kaydedilir (npDash). --}}
<section data-w="{{ $id }}" wire:key="w-{{ $id }}" x-show="shown('{{ $id }}')" x-bind:style="pos('{{ $id }}')" x-bind:class="dragCls('{{ $id }}')"
    x-on:dragover="over($event, '{{ $id }}')" x-on:dragleave="leave('{{ $id }}')" x-on:drop="drop($event, '{{ $id }}')" aria-labelledby="w-{{ $id }}-t"
    {{ $attributes->merge(['class' => "np-card np-w col-span-12 flex min-w-0 flex-col gap-3.5 !p-5 hover:transform-none {$span}"]) }}>
    <header class="flex items-center gap-1.5">
        <button type="button" draggable="true" x-on:dragstart="start($event, '{{ $id }}')" x-on:dragend="end()" class="np-grip -ml-1.5 grid h-8 w-6 flex-none place-items-center rounded-lg np-muted" title="{{ __('Sürükleyerek taşı') }}" aria-label="{{ __(':t kartını taşı', ['t' => $title]) }}">
            <svg width="12" height="16" viewBox="0 0 12 16" fill="currentColor" aria-hidden="true"><circle cx="3" cy="3" r="1.5"/><circle cx="9" cy="3" r="1.5"/><circle cx="3" cy="8" r="1.5"/><circle cx="9" cy="8" r="1.5"/><circle cx="3" cy="13" r="1.5"/><circle cx="9" cy="13" r="1.5"/></svg>
        </button>
        <h2 id="w-{{ $id }}-t" class="min-w-0 shrink truncate text-[16px] font-bold">{{ $title }}</h2>
        <div class="flex min-w-0 flex-1 items-center justify-end gap-2 overflow-hidden whitespace-nowrap">@if (isset($meta) && $meta->isNotEmpty()){{ $meta }}@endif</div>
        <button type="button" x-on:click="fold('{{ $id }}')" x-bind:aria-expanded="open('{{ $id }}')" class="grid h-8 w-8 flex-none place-items-center rounded-lg np-muted transition hover:bg-[var(--surface-2)]" title="{{ __('Küçült / aç') }}" aria-label="{{ __(':t kartını küçült ya da aç', ['t' => $title]) }}">
            <svg x-bind:class="foldCls('{{ $id }}')" class="transition-transform" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m6 9 6 6 6-6"/></svg>
        </button>
        <div class="relative flex-none" x-data="{ m: false }" x-on:click.outside="m = false" x-on:keydown.escape="m = false">
            <button type="button" x-on:click="m = !m" x-bind:aria-expanded="m" aria-haspopup="true" class="grid h-8 w-8 place-items-center rounded-lg np-muted transition hover:bg-[var(--surface-2)]" title="{{ __('Kart seçenekleri') }}" aria-label="{{ __(':t kartı seçenekleri', ['t' => $title]) }}">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg>
            </button>
            <div x-show="m" x-cloak x-on:click="m = false" role="menu" class="absolute right-0 top-[calc(100%+6px)] z-30 flex min-w-[170px] flex-col rounded-xl border p-1.5 text-[13px]" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-float)">
                <button type="button" role="menuitem" x-on:click="move('{{ $id }}', -1)" class="rounded-lg px-3 py-2 text-left hover:bg-[var(--surface-2)]">{{ __('Öne taşı') }}</button>
                <button type="button" role="menuitem" x-on:click="move('{{ $id }}', 1)" class="rounded-lg px-3 py-2 text-left hover:bg-[var(--surface-2)]">{{ __('Geriye taşı') }}</button>
                <button type="button" role="menuitem" x-on:click="hide('{{ $id }}')" class="rounded-lg px-3 py-2 text-left hover:bg-[var(--surface-2)]">{{ __('Kartı gizle') }}</button>
            </div>
        </div>
    </header>
    <div x-show="open('{{ $id }}')" class="flex min-h-0 flex-1 flex-col gap-3.5">{{ $slot }}</div>
</section>
