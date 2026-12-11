<div @if ($jobRunning || $busy) wire:poll.3s="load" @endif class="flex flex-col gap-5">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('PHP eklentileri') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Kurulu eklentileri aç ya da kapat, depodan yenisini kur. Değişiklik o sürümü kullanan tüm sitelere uygulanır.') }}</p>
        </div>
        <a href="{{ route('php.versions') }}" wire:navigate class="np-btn inline-flex items-center">{{ __('Sürümler') }}</a>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-wrap items-center gap-3">
        <div class="flex gap-1.5 overflow-x-auto rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist" aria-label="{{ __('PHP sürümü') }}">
            @foreach ($installed as $v)
                <button type="button" role="tab" aria-selected="{{ $version === $v ? 'true' : 'false' }}" wire:click="$set('version', '{{ $v }}')" class="rounded-[10px] px-3.5 py-2 font-mono text-sm font-semibold"
                    style="{{ $version === $v ? 'background:var(--accent-soft);color:var(--accent-text)' : 'color:var(--text-muted)' }}">{{ $v }}</button>
            @endforeach
        </div>
        <label class="relative min-w-[200px] flex-1">
            <span class="sr-only">{{ __('Eklenti ara') }}</span>
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="18" /></span>
            <input type="search" wire:model.live.debounce.250ms="q" placeholder="{{ __('redis, resim, excel, sqlsrv…') }}" class="np-input pl-11" autocomplete="off">
        </label>
        <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)">
            @foreach (['installed' => __('Kurulu'), 'popular' => __('Popüler'), 'all' => __('Tümü')] as $k => $l)
                <button type="button" wire:click="$set('show', '{{ $k }}')" class="rounded-[10px] px-3.5 py-2 text-sm font-semibold" aria-pressed="{{ $show === $k ? 'true' : 'false' }}"
                    style="{{ $show === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ __($l) }} <span class="ml-1 font-mono text-xs np-muted">{{ $counts[$k] }}</span></button>
            @endforeach
        </div>
    </section>

    @if ($jobRunning)
        <div class="flex items-center gap-2.5 rounded-xl px-4 py-3 text-sm" style="background:var(--info-soft)"><span class="np-beat h-2 w-2 rounded-full" style="background:var(--info)"></span>{{ __('Paket işlemi sürüyor') }}{{ $lastJob ? ': '.$this->short($lastJob) : '' }}… {{ __('Liste bitince güncellenecek.') }}</div>
    @endif

    <section class="np-card !p-0 overflow-hidden" wire:loading.class="opacity-60" wire:target="version,toggle">
        @forelse ($list as $p)
            <div wire:key="ep-{{ $p['package'] }}" class="grid items-center gap-3 border-b px-5 py-3.5 md:grid-cols-[minmax(0,1fr)_auto]" style="border-color:var(--border)">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono text-[14px] font-bold">{{ $this->short($p['package']) }}</span>
                        @if ($p['installed'])<span class="font-mono text-[12px] np-muted">{{ $p['version'] }}</span>@endif
                        @if ($p['base'])<span class="np-badge np-badge-off">{{ __('temel') }}</span>@endif
                        @if ($p['popular'] && ! $p['installed'])<span class="np-badge np-badge-ok">{{ __('popüler') }}</span>@endif
                    </div>
                    <div class="mt-0.5 text-[13px] {{ $p['tr'] ? '' : 'np-muted' }}" title="{{ $p['summary'] }}">{{ $p['tr'] ? __($p['tr']) : ($p['summary'] ?: '—') }}</div>
                </div>
                <div class="flex flex-wrap items-center gap-2.5 md:justify-end">
                    @if ($p['installed'])
                        @foreach ($p['extensions'] as $e)
                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1 text-[13px]" style="background:var(--surface-2)">
                                <span class="font-mono">{{ $e['name'] }}</span>
                                <button type="button" role="switch" aria-checked="{{ $e['enabled'] ? 'true' : 'false' }}" aria-label="{{ $e['name'] }} {{ $e['enabled'] ? __('kapat') : __('aç') }}"
                                    wire:click="toggle('{{ $p['package'] }}', '{{ $e['name'] }}', {{ $e['enabled'] ? 'false' : 'true' }})" class="relative h-6 w-10 rounded-full transition-colors" style="background:{{ $e['enabled'] ? 'var(--success)' : 'var(--track)' }}">
                                    <span class="absolute top-[3px] h-[18px] w-[18px] rounded-full bg-white transition-all" style="left:{{ $e['enabled'] ? '19px' : '3px' }}"></span>
                                </button>
                            </label>
                        @endforeach
                        @unless ($p['base'])
                            <button type="button" wire:click="askRemove('{{ $p['package'] }}')" class="grid h-9 w-9 place-items-center rounded-lg" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':s kaldır', ['s' => $this->short($p['package'])]) }}" title="{{ __('Kaldır') }}" @disabled($busy)><x-icon name="trash" :size="16" /></button>
                        @endunless
                    @else
                        <button type="button" wire:click="install('{{ $p['package'] }}')" class="np-btn inline-flex !h-9 items-center gap-1.5 !px-3 text-[13px]" @disabled($busy)><x-icon name="plus" :size="15" />{{ __('Kur') }}</button>
                    @endif
                </div>
            </div>
        @empty
            <p class="px-5 py-10 text-center text-sm np-muted">{{ __('Eşleşen eklenti yok.') }}@if ($show === 'installed') <button type="button" wire:click="$set('show', 'all')" class="font-semibold underline">{{ __('Depodakilerde ara') }}</button>@endif</p>
        @endforelse
    </section>

    @if ($removing)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('removing', null)" wire:key="ext-rm">
            <div role="dialog" aria-modal="true" aria-labelledby="er-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="er-title" class="text-xl font-bold">{{ __(':s kaldırılsın mı?', ['s' => $this->short($removing)]) }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('PHP :v kullanan sitelerde bu eklentiye ihtiyaç duyan kod çalışmaz. Geçici olarak devre dışı bırakmak için kaldırmak yerine anahtarı kapatabilirsin.', ['v' => $version]) }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('removing', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="remove" class="np-btn np-btn-primary">{{ __('Kaldır') }}</button></div>
            </div>
        </div>
    @endif
</div>
