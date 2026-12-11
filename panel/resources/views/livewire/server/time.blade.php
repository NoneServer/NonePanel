@php
    $i = $info;
    $off = abs($i['offset_sec'] ?? 0);
    $offTxt = $off < 0.001 ? round($off * 1000000).' µs' : ($off < 1 ? round($off * 1000, 1).' ms' : round($off, 2).' '.__('sn'));
    $stateTxt = ['selected' => [__('kullanılıyor'), 'np-badge-ok'], 'candidate' => [\App\Support\Locale::c('yedek', 'ntp'), 'np-badge-off'], 'unreachable' => [__('ulaşılamıyor'), 'np-badge-accent'], 'other' => ['—', 'np-badge-off']];
@endphp
<div wire:poll.30s="load" class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Saat ve saat dilimi') }}</h1>
        <p class="mt-1.5 text-[15px] np-muted">{{ __('Sunucu saati; günlükler, zamanlanmış görevler, SSL ve 2FA kodları için doğru olmalı.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($i)
    <section class="np-card np-rise grid gap-5 md:grid-cols-[auto_1fr] md:items-center">
        <div x-data="{ t: new Date(@js($i['now'])).getTime(), d: Date.now(), tz: @js($i['timezone']) }" x-init="setInterval(() => $refs.c.textContent = new Date(t + Date.now() - d).toLocaleTimeString('{{ app()->getLocale() === 'en' ? 'en-GB' : 'tr-TR' }}', { timeZone: tz }), 1000)">
            <div class="font-mono text-[44px] font-bold leading-none tracking-tight" style="color:var(--signal)" x-ref="c">{{ \Illuminate\Support\Carbon::parse($i['now'])->format('H:i:s') }}</div>
            <div class="mt-2 text-sm np-muted">{{ \Illuminate\Support\Carbon::parse($i['now'])->timezone($i['timezone'])->translatedFormat('j F Y, l') }} · {{ $i['timezone'] }}</div>
        </div>
        <dl class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
            <div class="np-tile"><dt class="text-[12px] np-muted">{{ __('Eşitleme') }}</dt><dd class="mt-1"><span class="np-badge {{ $i['synchronized'] ? 'np-badge-ok' : 'np-badge-warn' }}">{{ $i['synchronized'] ? __('eşit') : __('eşit değil') }}</span></dd></div>
            <div class="np-tile"><dt class="text-[12px] np-muted">{{ __('Sapma') }}</dt><dd class="mt-1 font-mono font-semibold">{{ $offTxt }}</dd></div>
            <div class="np-tile"><dt class="text-[12px] np-muted">{{ \App\Support\Locale::c('Kaynak', 'saat') }}</dt><dd class="mt-1 truncate font-mono text-[13px] font-semibold">{{ $i['reference'] ?: '—' }}</dd></div>
            <div class="np-tile"><dt class="text-[12px] np-muted">{{ __('Katman') }}</dt><dd class="mt-1 font-mono font-semibold">{{ $i['stratum'] ?: '—' }}</dd></div>
        </dl>
    </section>
    @endif

    <section class="grid items-start gap-4 lg:grid-cols-2">
        <form wire:submit="saveTimezone" class="np-card flex flex-col gap-4">
            <div><h2 class="text-lg font-bold">{{ __('Saat dilimi') }}</h2><p class="mt-1 text-sm np-muted">{{ __('Panel de saatleri bu dilimde gösterir.') }}</p></div>
            <select wire:model="timezone" class="np-input" aria-label="{{ __('Saat dilimi') }}">
                @foreach ($grouped as $region => $list)
                    <optgroup label="{{ $region }}">@foreach ($list as $z)<option value="{{ $z }}" @selected($z === $timezone)>{{ str_replace('_', ' ', $z) }}</option>@endforeach</optgroup>
                @endforeach
            </select>
            @error('timezone')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" @disabled($timezone === ($i['timezone'] ?? null))>{{ __('Kaydet') }}</button></div>
        </form>

        <form wire:submit="saveServers" class="np-card flex flex-col gap-4">
            <div><h2 class="text-lg font-bold">{{ __('NTP sunucuları') }}</h2><p class="mt-1 text-sm np-muted">{{ __('Saat bu sunuculardan alınır.') }}</p></div>
            <div class="grid grid-cols-2 gap-2">
                @foreach (['default' => __('Varsayılan havuz'), 'custom' => __('Özel sunucular')] as $k => $label)
                    <label class="cursor-pointer rounded-xl border-2 px-3 py-2.5 text-center text-sm font-semibold" style="border-color:{{ $ntpMode === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $ntpMode === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}"><input type="radio" wire:model.live="ntpMode" value="{{ $k }}" class="sr-only">{{ __($label) }}</label>
                @endforeach
            </div>
            @if ($ntpMode === 'custom')
                <div class="flex flex-col gap-2">
                    <label for="ntp" class="text-[13px] font-semibold">{{ __('Her satıra bir sunucu') }} <span class="font-normal np-muted">{{ __('(en fazla 8)') }}</span></label>
                    <textarea id="ntp" wire:model="servers" rows="4" class="np-input !h-auto py-3 font-mono text-sm" placeholder="{{ __('time.cloudflare.com&#10;tr.pool.ntp.org') }}" spellcheck="false"></textarea>
                    @error('servers')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                </div>
            @else
                <p class="rounded-xl p-3.5 text-[13px] np-muted" style="background:var(--surface-2)">{{ __('AlmaLinux\'un NTP havuzu (2.almalinux.pool.ntp.org) kullanılır.') }}</p>
            @endif
            <div class="flex flex-wrap justify-end gap-2.5">
                <button type="button" wire:click="syncNow" class="np-btn" wire:loading.attr="disabled">{{ __('Şimdi eşitle') }}</button>
                <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaydet') }}</button>
            </div>
        </form>
    </section>

    @if (! empty($i['sources']))
    <section class="np-card">
        <h2 class="mb-3.5 text-lg font-bold">{{ __('Zaman kaynakları') }}</h2>
        <div class="overflow-x-auto">
            <table class="w-full min-w-[460px] border-collapse text-[13px]">
                <thead><tr class="text-left np-muted"><th class="pb-2.5 font-semibold">{{ __('Sunucu') }}</th><th class="pb-2.5 font-semibold">{{ __('Durum') }}</th><th class="pb-2.5 font-semibold">{{ __('Katman') }}</th><th class="pb-2.5 font-semibold">{{ __('Sapma') }}</th></tr></thead>
                <tbody>
                    @foreach ($i['sources'] as $src)
                        <tr class="border-t" style="border-color:var(--border)">
                            <td class="py-2.5 font-mono">{{ $src['name'] }}</td>
                            <td class="py-2.5"><span class="np-badge {{ $stateTxt[$src['state']][1] }}">{{ $stateTxt[$src['state']][0] }}</span></td>
                            <td class="py-2.5 font-mono">{{ $src['stratum'] }}</td>
                            <td class="py-2.5 font-mono">{{ str_replace('us', 'µs', $src['offset']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </section>
    @endif
</div>
