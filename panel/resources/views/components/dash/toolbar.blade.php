@props(['titles'])
{{-- Gizlenen kartları geri getir, düzeni varsayılana döndür --}}
<div class="relative" x-data="{ t: false }" x-on:click.outside="t = false" x-on:keydown.escape="t = false">
    <button type="button" x-on:click="t = !t" x-bind:aria-expanded="t" aria-haspopup="true" class="np-btn inline-flex items-center gap-1.5 !py-1.5 text-[13px]">
        <svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/></svg>
        {{ __('Kartlar') }}<span x-show="hidden.length" x-text="hidden.length" class="np-badge np-badge-warn !px-1.5 !py-0"></span>
    </button>
    <div x-show="t" x-cloak class="absolute right-0 top-[calc(100%+6px)] z-40 flex w-[260px] flex-col gap-1 rounded-xl border p-2 text-[13px]" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-float)">
        <p class="px-2 pb-1 pt-0.5 text-xs np-muted">{{ __('Kartları başlığın solundaki tutamaçtan sürükleyerek sıralayabilirsin.') }}</p>
        <div class="px-2 pt-1 text-xs font-semibold np-muted" x-show="hidden.length">{{ __('Gizlenen kartlar') }}</div>
        @foreach ($titles as $wid => $wt)
            <button type="button" x-show="!shown('{{ $wid }}')" x-on:click="unhide('{{ $wid }}')" class="flex items-center justify-between rounded-lg px-2 py-1.5 text-left hover:bg-[var(--surface-2)]"><span>{{ $wt }}</span><span class="text-xs font-semibold" style="color:var(--accent-text)">{{ __('Göster') }}</span></button>
        @endforeach
        <p x-show="!hidden.length" class="px-2 py-1 np-muted">{{ __('Gizlenen kart yok.') }}</p>
        <button type="button" x-on:click="reset()" class="mt-1 rounded-lg border px-2 py-1.5 font-semibold" style="border-color:var(--border)">{{ __('Varsayılan düzene dön') }}</button>
    </div>
</div>
