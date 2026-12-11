@props(['label', 'value'])
{{-- Kopyalanabilir değer. Kopyalandı geri bildirimi düğmede gösterilir (tarayıcı alert'i yok, karar #44). --}}
<div {{ $attributes->merge(['class' => 'flex flex-col gap-1.5']) }} x-data="{ done: false, copy() { navigator.clipboard?.writeText(@js($value)).then(() => { this.done = true; setTimeout(() => this.done = false, 1600) }) } }">
    <span class="text-[12px] font-semibold np-muted">{{ __($label) }}</span>
    <div class="flex items-center gap-2 rounded-xl border px-3.5 py-2.5" style="background:var(--surface-2);border-color:var(--border)">
        <code class="flex-1 select-all break-all font-mono text-[14px]">{{ $value }}</code>
        <button type="button" x-on:click="copy" class="grid h-8 w-8 flex-none place-items-center rounded-lg" x-bind:style="done ? 'color:var(--success)' : 'color:var(--text-muted)'" x-bind:aria-label="done ? @js(__('Kopyalandı')) : @js(__(':s kopyala', ['s' => __($label)]))" x-bind:title="done ? @js(__('Kopyalandı')) : @js(__('Kopyala'))">
            <svg x-show="!done" width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><rect x="9" y="9" width="11" height="11" rx="2"/><path d="M5 15V5a2 2 0 0 1 2-2h8"/></svg>
            <svg x-show="done" x-cloak width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg>
        </button>
    </div>
</div>
