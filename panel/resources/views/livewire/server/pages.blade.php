<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Sunucu sayfaları') }}</h1>
        <p class="mt-1.5 max-w-[820px] text-[15px] np-muted">{{ __('Ziyaretçilerin gördüğü NonePanel sayfaları: yeni site karşılama sayfası, sunucu adında görünen "site yok" sayfası, hata ve askı sayfaları. Düzenle, önizle; istediğin zaman varsayılana dön.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @else
    <div class="grid gap-5 xl:grid-cols-[280px_minmax(0,1fr)]">
        <nav class="np-card np-rise flex flex-col gap-1 !p-3 self-start" aria-label="{{ __('Sayfalar') }}">
            @foreach ($labels as $k => [$label, $desc])
                <button type="button" wire:click="pick('{{ $k }}')" @class(['flex items-center gap-2 rounded-xl px-3 py-2.5 text-left text-[14px]', 'font-semibold' => $name === $k])
                    style="{{ $name === $k ? 'background:var(--surface-2)' : '' }}" @if ($name === $k) aria-current="true" @endif>
                    <span class="min-w-0 flex-1">{{ __($label) }}</span>
                    @if ($pages[$k]['custom'] ?? false)<span class="rounded-full px-2 py-0.5 text-[11px] font-bold" style="background:var(--accent);color:var(--on-accent)">{{ __('özel') }}</span>@endif
                </button>
            @endforeach
        </nav>

        <section class="np-card np-rise flex min-w-0 flex-col gap-4 !p-6">
            <div class="flex flex-wrap items-start gap-3">
                <div class="min-w-0 flex-1">
                    <h2 class="text-[18px] font-bold">{{ __($labels[$name][0]) }}</h2>
                    <p class="mt-1 text-[13px] np-muted">{{ __($labels[$name][1]) }}</p>
                </div>
                <span class="rounded-full px-3 py-1 text-[12px] font-semibold" style="background:var(--surface-2)">{{ ($cur['custom'] ?? false) ? __('Özel sayfa yayında') : __('Varsayılan sayfa yayında') }}</span>
            </div>

            <div class="flex flex-wrap gap-2" role="tablist">
                @foreach (['edit' => __('Düzenle ve önizle'), 'current' => __('Yayındaki sayfa'), 'default' => __('Varsayılan sayfa')] as $v => $l)
                    <button type="button" role="tab" wire:click="$set('view', '{{ $v }}')" aria-selected="{{ $view === $v ? 'true' : 'false' }}" @class(['np-btn !h-9 !py-0 text-[13px]', 'np-btn-primary' => $view === $v])>{{ $l }}</button>
                @endforeach
            </div>

            @if ($view === 'edit')
                <div class="grid gap-4 2xl:grid-cols-2">
                    <div class="flex min-w-0 flex-col gap-1.5">
                        <label for="pg-html" class="text-[13px] font-semibold">{{ __('HTML') }}</label>
                        <textarea id="pg-html" wire:model.live.debounce.700ms="html" spellcheck="false" class="np-input h-[520px] resize-y font-mono !text-[12px] leading-relaxed" style="white-space:pre;overflow:auto"></textarea>
                        @error('html')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                        <p class="text-[12px] np-muted">
                            @if ($name === 'welcome')
                                {{ __(':v yazdığın yere sitenin alan adı gelir.', ['v' => $variable]) }}
                            @elseif (in_array($name, ['panel-down'], true))
                                {{ __('Tek dosya HTML: CSS satır içi olmalı, JavaScript ve dış dosya kullanma.') }}
                            @else
                                {{ __('İstenen alan adı için <!--# echo var="host" -->, hata kodu için <!--# echo var="status" --> kullanabilirsin (nginx SSI).') }}
                            @endif
                            {{ __('Satır içi CSS kullan; sitenin güvenlik ayarları dış dosyaları ve JavaScript\'i engelleyebilir.') }}
                        </p>
                    </div>
                    <div class="flex min-w-0 flex-col gap-1.5">
                        <span class="text-[13px] font-semibold">{{ __('Önizleme') }} @if ($dirty)<span class="font-normal np-muted">· {{ __('kaydedilmemiş değişiklik') }}</span>@endif</span>
                        <iframe title="{{ __('Önizleme') }}" sandbox srcdoc="{{ $preview }}" class="h-[520px] w-full rounded-xl border" style="border-color:var(--border);background:#fff"></iframe>
                    </div>
                </div>
                @if ($name === 'welcome')
                    <label class="flex items-start gap-2 text-[13px]"><input type="checkbox" wire:model="applyExisting" class="mt-0.5">
                        <span>{{ __('Hâlâ karşılama sayfasını gösteren mevcut sitelere de uygula') }} <span class="np-muted">— {{ __('kendi dosyasını yüklemiş sitelere dokunulmaz.') }}</span></span></label>
                @endif
                <div class="flex flex-wrap items-center justify-end gap-2">
                    <button type="button" wire:click="loadDefault" class="np-btn">{{ __('Varsayılanı düzenleyiciye yükle') }}</button>
                    @if ($cur['custom'] ?? false)<button type="button" wire:click="$set('confirmReset', true)" class="np-btn">{{ __('Varsayılana dön') }}</button>@endif
                    <button type="button" wire:click="save" wire:loading.attr="disabled" wire:target="save" class="np-btn np-btn-primary" @disabled(! $dirty)>{{ __('Kaydet ve yayınla') }}</button>
                </div>
            @else
                <iframe title="{{ $view === 'current' ? __('Yayındaki sayfa') : __('Varsayılan sayfa') }}" sandbox srcdoc="{{ $preview }}" class="h-[560px] w-full rounded-xl border" style="border-color:var(--border);background:#fff"></iframe>
                <p class="text-[12px] np-muted">{{ __('Önizlemede alan adı ve hata kodu yerine örnek değerler görünür.') }}</p>
            @endif
        </section>
    </div>
    @endif

    @if ($confirmReset)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirmReset', false)" wire:key="pg-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="pg-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="pg-title" class="text-xl font-bold">{{ __('Varsayılan sayfaya dönülsün mü?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Özel sayfan silinir, NonePanel\'in varsayılan sayfası yayına girer.') }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('confirmReset', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="resetPage" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Varsayılana dön') }}</button></div>
            </div>
        </div>
    @endif
</div>
