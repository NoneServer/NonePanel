{{-- Menü sırası (karar #134): yukarı/aşağı ile sırala, alt menüleri aç, kaydet ya da varsayılana dön --}}
<div class="flex flex-col gap-3" x-data="npMenuOrder" data-items="{{ json_encode($items) }}" x-on:np-menu-reset.window="reload($event.detail.items)" wire:ignore.self>
    <ol class="flex flex-col gap-1.5" aria-label="{{ __('Menü öğeleri') }}">
        <template x-for="(it, i) in items" :key="it.key">
            <li class="np-mo-item rounded-xl border transition-colors" x-bind:class="moved === it.key && 'is-moved'">
                <div class="flex items-center gap-2 px-3 py-2">
                    <span class="w-6 text-right font-mono text-[12px] np-muted" x-text="i + 1"></span>
                    <span class="min-w-0 flex-1 truncate text-[14px] font-semibold" x-text="it.label"></span>
                    <button type="button" x-show="it.children.length" x-on:click="toggle(it.key)" class="rounded-lg px-2 py-1 text-[12px] np-muted" x-bind:aria-expanded="open === it.key" x-text="open === it.key ? @js(__('Alt menüyü gizle')) : @js(__('Alt menü')) + ' (' + it.children.length + ')'"></button>
                    <button type="button" x-on:click="move(i, -1)" x-bind:disabled="i === 0" class="grid h-8 w-8 place-items-center rounded-lg border disabled:opacity-30" style="border-color:var(--border)" aria-label="{{ __('Yukarı taşı') }}" data-np-tip="{{ __('Yukarı taşı') }}"><x-icon name="chevron" :size="15" class="-rotate-90" /></button>
                    <button type="button" x-on:click="move(i, 1)" x-bind:disabled="i === items.length - 1" class="grid h-8 w-8 place-items-center rounded-lg border disabled:opacity-30" style="border-color:var(--border)" aria-label="{{ __('Aşağı taşı') }}" data-np-tip="{{ __('Aşağı taşı') }}"><x-icon name="chevron" :size="15" class="rotate-90" /></button>
                </div>
                <ol x-show="open === it.key" x-cloak class="flex flex-col gap-1 border-t px-3 py-2 pl-11" style="border-color:var(--border)">
                    <template x-for="(c, j) in it.children" :key="c.id">
                        <li class="np-mo-sub flex items-center gap-2 rounded-lg px-2 py-1 transition-colors" x-bind:class="moved === it.key + '/' + c.id && 'is-moved'">
                            <span class="min-w-0 flex-1 truncate text-[13px]" x-text="c.label"></span>
                            <button type="button" x-on:click="moveSub(i, j, -1)" x-bind:disabled="j === 0" class="grid h-7 w-7 place-items-center rounded-lg border disabled:opacity-30" style="border-color:var(--border)" aria-label="{{ __('Yukarı taşı') }}"><x-icon name="chevron" :size="14" class="-rotate-90" /></button>
                            <button type="button" x-on:click="moveSub(i, j, 1)" x-bind:disabled="j === it.children.length - 1" class="grid h-7 w-7 place-items-center rounded-lg border disabled:opacity-30" style="border-color:var(--border)" aria-label="{{ __('Aşağı taşı') }}"><x-icon name="chevron" :size="14" class="rotate-90" /></button>
                        </li>
                    </template>
                </ol>
            </li>
        </template>
    </ol>
    <div class="flex flex-wrap items-center gap-2">
        <button type="button" x-on:click="save()" class="np-btn np-btn-primary !py-2 text-[13px]" x-bind:disabled="!dirty">{{ __('Sırayı kaydet') }}</button>
        <button type="button" wire:click="resetOrder" class="np-btn !py-2 text-[13px]">{{ $scope === 'customer' ? __('Yöneticinin sırasına dön') : __('Varsayılan sıraya dön') }}</button>
        @if ($custom)<span class="text-[12px] np-muted">{{ __('Özel sıra kullanılıyor.') }}</span>@endif
    </div>
</div>
