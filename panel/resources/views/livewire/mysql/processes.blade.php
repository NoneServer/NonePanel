<div @if ($live && ! $pending) wire:poll.3s="load" @endif class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Süreç listesi') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('MariaDB\'ye bağlı istemciler ve çalışan sorgular. Uzun süren bir sorgu siteyi yavaşlatıyorsa buradan durdurabilirsin.') }}</p>
        </div>
        <button type="button" wire:click="$toggle('live')" class="np-btn inline-flex items-center gap-2" aria-pressed="{{ $live ? 'true' : 'false' }}">
            @if ($live)<span class="np-beat h-2 w-2 rounded-full" style="background:var(--success)"></span>{{ __('Canlı · 3 sn') }}@else<x-icon name="play" :size="16" />{{ __('Canlı izle') }}@endif
        </button>
    </section>

    <section class="grid grid-cols-2 gap-3 md:grid-cols-4">
        @foreach ([[__('Toplam bağlantı'), $stats['total'], null], [__('Çalışan'), $stats['active'], null], [__('Boşta'), $stats['sleep'], null], [__('10 sn\'den uzun sorgu'), $stats['long'], $stats['long'] ? 'var(--warning)' : null]] as [$t, $n, $c])
            <div class="np-card"><div class="text-[13px] np-muted">{{ $t }}</div><div class="mt-1 text-3xl font-bold" @if ($c) style="color:{{ $c }}" @endif>{{ $n }}</div></div>
        @endforeach
    </section>

    <section class="flex flex-wrap items-center gap-3">
        <div class="relative min-w-[220px] flex-1">
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
            <input wire:model.live.debounce.250ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('Kullanıcı, veritabanı ya da sorgu') }}" aria-label="{{ __('Ara') }}">
        </div>
        <label class="flex cursor-pointer items-center gap-2 text-sm np-muted"><input type="checkbox" wire:model.live="showSleep" class="h-4 w-4" style="accent-color:var(--accent)" @checked($showSleep)> {{ __('Boştakileri göster') }}</label>
        <label class="flex cursor-pointer items-center gap-2 text-sm np-muted"><input type="checkbox" wire:model.live="showSystem" class="h-4 w-4" style="accent-color:var(--accent)" @checked($showSystem)> {{ __('Sistem bağlantılarını göster') }}</label>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="np-card !p-0 overflow-hidden">
        @forelse ($list as $p)
            <div wire:key="pr-{{ $p['id'] }}" class="grid items-center gap-3 border-b px-5 py-3.5 last:border-0 md:grid-cols-[minmax(0,1fr)_auto]" style="border-color:var(--border)">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2 text-[13px]">
                        <span class="font-mono font-bold">#{{ $p['id'] }}</span>
                        <span class="font-mono font-semibold">{{ $p['user'] }}</span>
                        @if ($p['account'])<span class="np-badge np-badge-off">{{ $p['account'] }}</span>@endif
                        @if ($p['db'])<span class="np-muted">→ <span class="font-mono">{{ $p['db'] }}</span></span>@endif
                        <span class="np-badge {{ $p['command'] === 'Query' ? ($p['time'] >= 10 ? 'np-badge-warn' : 'np-badge-ok') : 'np-badge-off' }}">{{ $p['command'] }}</span>
                        <span class="font-mono np-muted">{{ $p['time'] }} {{ __('sn') }}</span>
                        @if ($p['state'])<span class="np-muted">{{ $p['state'] }}</span>@endif
                        @if ($p['progress'] > 0)<span class="np-muted">%{{ round($p['progress']) }}</span>@endif
                        <span class="font-mono text-[12px] np-muted">{{ $p['host'] }}</span>
                    </div>
                    @if ($p['info'])<div class="mt-1.5 truncate font-mono text-[12px]" title="{{ $p['info'] }}">{{ $p['info'] }}</div>@endif
                </div>
                @unless ($p['system'])
                    <div class="flex gap-2 md:justify-end">
                        @if ($p['command'] === 'Query')<button type="button" wire:click="ask({{ $p['id'] }}, true)" class="np-btn !h-9 !px-3 text-[13px]">{{ __('Sorguyu durdur') }}</button>@endif
                        <button type="button" wire:click="ask({{ $p['id'] }}, false)" class="np-btn !h-9 !px-3 text-[13px]" style="color:var(--accent-text)">{{ __('Bağlantıyı kapat') }}</button>
                    </div>
                @endunless
            </div>
        @empty
            <div class="flex flex-col items-center gap-2 py-12 text-center">
                <span class="np-muted"><x-icon name="db" :size="30" /></span>
                <h2 class="text-lg font-bold">{{ __('Çalışan sorgu yok') }}</h2>
                <p class="text-sm np-muted">{{ __('Boştaki bağlantıları görmek için "Boştakileri göster"i işaretle.') }}</p>
            </div>
        @endforelse
    </section>

    @if ($pending)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.cancel()">
            <div role="dialog" aria-modal="true" aria-labelledby="pk-title" class="np-rise w-full max-w-[520px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="pk-title" class="text-xl font-bold">{{ $pending['query_only'] ? __('Sorgu durdurulsun mu?') : __('Bağlantı kapatılsın mı?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ $pending['query_only']
                    ? __(':u kullanıcısının çalışan sorgusu durdurulur; bağlantı açık kalır. Yarım kalan yazma işlemleri geri alınır.', ['u' => $pending['user']])
                    : __(':u kullanıcısının bağlantısı kapatılır; site o anki isteği tamamlayamayabilir.', ['u' => $pending['user']]) }}</p>
                @if ($pending['info'])<div class="mt-3 max-h-32 overflow-auto rounded-xl px-3.5 py-2.5 font-mono text-[12px]" style="background:var(--surface-2)">{{ $pending['info'] }}</div>@endif
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="cancel" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="kill" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ $pending['query_only'] ? __('Sorguyu durdur') : __('Bağlantıyı kapat') }}</button></div>
            </div>
        </div>
    @endif
</div>
