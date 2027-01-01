@props(['id', 'model', 'rows' => 10, 'preview' => null, 'label' => null, 'live' => false])
{{-- Basit metin düzenleyici (0.1.8): Markdown biçimlendirme düğmeleri + sunucuda oluşturulan önizleme.
     Metin güvenli Markdown olarak saklanır (HTML kaçışlanır), sayfada App\Support\SafeMarkdown ile gösterilir. --}}
<div class="np-md flex flex-col gap-0 overflow-hidden rounded-xl border" style="border-color:var(--border)" x-data="npMdEditor" data-target="{{ $id }}">
    <div class="flex flex-wrap items-center gap-1 border-b px-2 py-1.5" style="border-color:var(--border);background:var(--surface-2)" role="toolbar" aria-label="{{ __('Biçimlendirme') }}">
        <button type="button" class="np-md-btn font-bold" x-on:click="wrap('**', '**')" title="{{ __('Kalın') }}" aria-label="{{ __('Kalın') }}">B</button>
        <button type="button" class="np-md-btn italic" x-on:click="wrap('*', '*')" title="{{ __('İtalik') }}" aria-label="{{ __('İtalik') }}">I</button>
        <button type="button" class="np-md-btn" x-on:click="line('## ')" title="{{ __('Başlık') }}" aria-label="{{ __('Başlık') }}">H</button>
        <button type="button" class="np-md-btn" x-on:click="line('- ')" title="{{ __('Madde listesi') }}" aria-label="{{ __('Madde listesi') }}">•</button>
        <button type="button" class="np-md-btn" x-on:click="line('1. ')" title="{{ __('Numaralı liste') }}" aria-label="{{ __('Numaralı liste') }}">1.</button>
        <button type="button" class="np-md-btn" x-on:click="line('> ')" title="{{ __('Alıntı') }}" aria-label="{{ __('Alıntı') }}"><svg width="15" height="15" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 7h4v4c0 3-1.5 5-4 6l-.7-1.3C8 14.8 8.8 13.6 9 12H7zm8 0h4v4c0 3-1.5 5-4 6l-.7-1.3c1.7-.9 2.5-2.1 2.7-3.7h-2z"/></svg></button>
        <button type="button" class="np-md-btn" x-on:click="link()" title="{{ __('Bağlantı') }}" aria-label="{{ __('Bağlantı') }}"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" aria-hidden="true"><path d="M10 14a4 4 0 0 0 5.7 0l3-3a4 4 0 0 0-5.7-5.7l-1 1M14 10a4 4 0 0 0-5.7 0l-3 3a4 4 0 0 0 5.7 5.7l1-1"/></svg></button>
        <button type="button" class="np-md-btn" x-on:click="line('---')" title="{{ __('Ayırıcı çizgi') }}" aria-label="{{ __('Ayırıcı çizgi') }}">―</button>
        @if ($preview !== null)
            <span class="flex-1"></span>
            <button type="button" class="np-md-btn !w-auto px-2.5 text-[12px] font-semibold" wire:click="togglePreview('{{ $id }}')">{{ $preview ? __('Düzenle') : __('Önizle') }}</button>
        @endif
    </div>
    @if ($preview)
        <div class="np-prose max-h-[420px] overflow-y-auto px-4 py-3 text-[14px]">{!! $preview !!}</div>
    @else
        <textarea id="{{ $id }}" @if ($live) wire:model.live.debounce.500ms="{{ $model }}" @else wire:model="{{ $model }}" @endif rows="{{ $rows }}" class="w-full resize-y border-0 bg-transparent px-3.5 py-3 text-[13.5px] leading-relaxed outline-none" style="color:var(--text)" @if ($label) aria-label="{{ $label }}" @endif></textarea>
    @endif
</div>
