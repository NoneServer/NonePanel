{{-- Komut paleti (Ctrl/⌘ K): menü sayfaları ve (root'ta) hesaplar / alan adları. Süzme ve klavye np-alpine.js → npPalette --}}
@php
    $npLower = fn ($s) => mb_strtolower((string) $s);
    $npPalItems = collect($items);
@endphp
<div x-data="npPalette" x-on:np-palette-open.window="show()">
    <div x-show="open" x-cloak class="fixed inset-0 z-[60] flex items-start justify-center p-4 pt-[12vh]" style="background:var(--scrim)" x-on:click.self="close()" x-on:keydown.escape.window="close()">
        <div role="dialog" aria-modal="true" aria-label="{{ __('Ara veya komut yaz') }}" class="np-rise flex max-h-[70vh] w-full max-w-[640px] flex-col overflow-hidden rounded-3xl border" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="open">
            <label class="flex items-center gap-3 border-b px-5 py-4 np-muted" style="border-color:var(--border)">
                <x-icon name="search" />
                <input x-ref="q" x-model="q" type="search" role="combobox" aria-expanded="true" aria-controls="np-pal-list" autocomplete="off" spellcheck="false"
                       placeholder="{{ $placeholder }}" class="min-w-0 flex-1 bg-transparent text-[16px] outline-none" style="color:var(--text)"
                       x-on:keydown.down.prevent="move(1)" x-on:keydown.up.prevent="move(-1)" x-on:keydown.enter.prevent="go()">
                <kbd class="rounded-md border px-1.5 py-0.5 font-mono text-[11px]" style="border-color:var(--border);background:var(--surface-2)">Esc</kbd>
            </label>
            <ul id="np-pal-list" x-ref="list" role="listbox" class="np-scroll flex-1 overflow-y-auto p-2">
                @foreach ($npPalItems as $it)
                    <li role="option" data-text="{{ $npLower($it['label'].' '.($it['sub'] ?? '').' '.($it['extra'] ?? '')) }}" data-kind="{{ $it['kind'] }}" @if ($it['kind'] !== 'page') hidden @endif
                        class="rounded-xl aria-selected:bg-[var(--surface-2)]">
                        <a href="{{ $it['href'] }}" wire:navigate x-on:click="close()" class="flex items-center gap-3 rounded-xl px-3 py-2.5">
                            <span class="grid h-8 w-8 flex-none place-items-center rounded-lg" style="background:var(--surface-2)"><x-icon :name="$it['icon']" :size="16" /></span>
                            <span class="min-w-0 flex-1 truncate text-[14px]">{{ $it['label'] }}</span>
                            @if (! empty($it['sub']))<span class="truncate text-[12px] np-muted">{{ $it['sub'] }}</span>@endif
                        </a>
                    </li>
                @endforeach
            </ul>
            <p x-show="empty" x-cloak class="px-5 pb-5 text-sm np-muted">{{ __('Sonuç yok.') }}</p>
            <div class="flex flex-wrap gap-x-4 gap-y-1 border-t px-5 py-2.5 text-[11px] np-muted" style="border-color:var(--border)">
                <span>↑ ↓ {{ __('gezin') }}</span><span>Enter {{ __('aç') }}</span><span>Esc {{ __('kapat') }}</span>
            </div>
        </div>
    </div>
</div>
