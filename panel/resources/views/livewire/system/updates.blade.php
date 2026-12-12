@php $i = $info; $running = $i['running'] ?? false; @endphp
<div class="flex flex-col gap-6" @if ($running) wire:poll.5s="poll" @endif>
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Güncellemeler') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('İşletim sistemi ve kurulu paketler (dnf).') }} {{ __('Son denetim') }}: {{ ! empty($i['checked_at']) ? \Carbon\Carbon::parse($i['checked_at'])->diffForHumans() : '—' }}</p>
        </div>
        <button type="button" wire:click="refresh" class="np-btn inline-flex items-center gap-2" wire:loading.attr="disabled" wire:target="refresh" @disabled($running)><x-icon name="refresh" :size="17" /><span wire:loading.remove wire:target="refresh">{{ __('Şimdi denetle') }}</span><span wire:loading wire:target="refresh">{{ __('Depolar okunuyor…') }}</span></button>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="grid gap-4 sm:grid-cols-3">
        <div class="np-card"><div class="text-[13px] np-muted">{{ __('Bekleyen') }}</div><div class="mt-1 text-3xl font-bold">{{ $i['total'] ?? 0 }}</div></div>
        <div class="np-card"><div class="text-[13px] np-muted">{{ __('Güvenlik güncellemesi') }}</div><div class="mt-1 text-3xl font-bold" style="{{ ($i['security'] ?? 0) ? 'color:var(--accent-text)' : '' }}">{{ $i['security'] ?? 0 }}</div></div>
        <div class="np-card"><div class="text-[13px] np-muted">{{ __('Yeniden başlatma') }}</div><div class="mt-1 text-lg font-bold">
            @if ($i['reboot_needed'] ?? false)<a href="{{ route('server.power') }}" wire:navigate style="color:var(--warning)">{{ __('Gerekiyor →') }}</a>@else {{ __('Gerekmiyor') }} @endif</div>
            @if ($i['kernel'] ?? false)<div class="text-[12px] np-muted">{{ __('Çekirdek güncellemesi var; kurulunca yeniden başlatma gerekir.') }}</div>@endif</div>
    </section>

    <div wire:loading.flex wire:target="refresh" class="np-card flex-col gap-3 !p-6" role="status">
        <x-progress :label="__('Depolar okunuyor, güncellemeler aranıyor…')" :detail="__('Yavaş bağlantıda birkaç dakika sürebilir.')" />
    </div>
    @if ($running)
        @php
            $pg = $i['progress'] ?? null;
            $phase = ['download' => __('Paketler indiriliyor'), 'install' => __('Paketler kuruluyor'), 'verify' => __('Kurulum doğrulanıyor'), 'prepare' => __('Hazırlanıyor')][$pg['phase'] ?? 'prepare'] ?? __('Hazırlanıyor');
            // indirme %0–30, kurulum %30–90, doğrulama %90–100: tek çubukta tüm iş
            $val = match ($pg['phase'] ?? 'prepare') {
                'download' => ($pg['total'] ?? 0) ? 30 * $pg['done'] / $pg['total'] : null,
                'install' => ($pg['total'] ?? 0) ? 30 + 60 * $pg['done'] / $pg['total'] : null,
                'verify' => ($pg['total'] ?? 0) ? 90 + 10 * $pg['done'] / $pg['total'] : null,
                default => null,
            };
        @endphp
        <div class="np-card flex flex-col gap-3 !p-6" style="border-color:var(--info)" role="status">
            <div class="text-sm"><strong>{{ __('Güncelleme sürüyor.') }}</strong> {{ __('Sayfadan ayrılabilirsin; bitince bildirim gelir. Bu sırada sunucuyu yeniden başlatma.') }}</div>
            <x-progress :value="$val" :max="100" :label="$phase.(($pg['total'] ?? 0) ? ' · '.$pg['done'].'/'.$pg['total'] : '')" :since="$pg['started'] ?? null" :detail="$pg['line'] ?? null" />
        </div>
    @elseif ($i['total'] ?? 0)
        <div class="flex flex-wrap justify-end gap-2.5">
            <button type="button" wire:click="$set('ask', true)" class="np-btn" @disabled(! ($i['security'] ?? 0))>{{ __('Yalnızca güvenlik') }} ({{ $i['security'] ?? 0 }})</button>
            <button type="button" wire:click="$set('ask', false)" class="np-btn np-btn-primary">{{ __('Tümünü güncelle') }} ({{ $i['total'] }})</button>
        </div>
    @endif

    @if ($i['packages'] ?? [])
        <section class="np-card">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-bold">{{ __('Paketler') }}</h2>
                <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)">
                    @foreach (['all' => __('Tümü'), 'security' => __('Güvenlik')] as $k => $l)
                        <button type="button" wire:click="$set('filter', '{{ $k }}')" aria-pressed="{{ $filter === $k ? 'true' : 'false' }}" class="rounded-[10px] px-3 py-1.5 text-sm font-semibold" style="{{ $filter === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ __($l) }}</button>
                    @endforeach
                </div>
            </div>
            <div class="max-h-[420px] overflow-y-auto">
                @foreach ($packages as $p)
                    <div class="flex items-center gap-3 border-b py-2 last:border-0" style="border-color:var(--border)">
                        <span class="min-w-0 flex-1 break-all font-mono text-[13px]">{{ $p['name'] }}</span>
                        <span class="font-mono text-[12px] np-muted">{{ $p['version'] }}</span>
                        @if ($p['security'])<span class="np-badge np-badge-accent">{{ __('güvenlik') }}</span>@endif
                    </div>
                @endforeach
            </div>
        </section>
    @elseif (! $error)
        <div class="np-card flex flex-col items-center gap-3 py-10 text-center">
            <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--success-soft);color:var(--success)"><x-icon name="shield" :size="26" /></div>
            <h2 class="text-lg font-bold">{{ __('Sistem güncel') }}</h2>
        </div>
    @endif

    @if ($history)
        <section class="np-card">
            <h2 class="mb-3 text-lg font-bold">{{ __('Geçmiş') }}</h2>
            <div class="flex flex-col">
                @foreach ($history as $h)
                    <div class="grid gap-x-3 border-b py-2 text-[13px] last:border-0 sm:grid-cols-[130px_110px_minmax(0,1fr)_70px]" style="border-color:var(--border)">
                        <span class="font-mono np-muted">{{ $h['date'] }}</span>
                        @php $am = ['Install' => __('Kurulum'), 'I' => __('Kurulum'), 'Removed' => __('Kaldırma'), 'Erase' => __('Kaldırma'), 'E' => __('Kaldırma'), 'Upgrade' => __('Güncelleme'), 'U' => __('Güncelleme'), 'Reinstall' => __('Yeniden kurulum'), 'R' => __('Yeniden kurulum'), 'Downgrade' => __('Sürüm düşürme'), 'D' => __('Sürüm düşürme'), 'O' => __('Eskiyen paket')]; @endphp
                        <span class="font-semibold">{{ collect(preg_split('/\s*,\s*/', $h['actions']))->map(fn ($a) => $am[$a] ?? $a)->unique()->implode(', ') }}</span>
                        <span class="truncate font-mono np-muted" title="dnf {{ $h['command'] }}">dnf {{ $h['command'] }}</span>
                        <span class="sm:text-right np-muted">{{ $h['altered'] ? __(':n paket', ['n' => $h['altered']]) : '' }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if ($ask !== null)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('ask', null)" wire:key="up-ask">
            <div role="dialog" aria-modal="true" aria-labelledby="up-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="up-title" class="text-xl font-bold">{{ $ask ? __(':n güvenlik güncellemesi kurulsun mu?', ['n' => $i['security'] ?? 0]) : __(':n güncelleme kurulsun mu?', ['n' => $i['total'] ?? 0]) }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Arka planda çalışır, birkaç dakika sürebilir. Güncellenen servisler (ör. web sunucusu, PHP) kısa süreliğine yeniden başlayabilir.') }}@if ($i['kernel'] ?? false) {{ __('Çekirdek güncellemesi içeriyor: bittikten sonra uygun bir saatte yeniden başlatman gerekir.') }}@endif</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('ask', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="apply" class="np-btn np-btn-primary">{{ __('Başlat') }}</button></div>
            </div>
        </div>
    @endif
</div>
