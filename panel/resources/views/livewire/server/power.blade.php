@php
    $s = $status;
    $mode = ['reboot' => __('Yeniden başlatma'), 'poweroff' => __('Kapatma')];
    $at = ! empty($s['at']) ? \Illuminate\Support\Carbon::parse($s['at'])->timezone(config('app.timezone')) : null;
    $boot = ! empty($s['booted_at']) ? \Illuminate\Support\Carbon::parse($s['booted_at'])->timezone(config('app.timezone')) : null;
@endphp
<div @if (! $pending && ! $startedIn) wire:poll.30s="refresh" @endif class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Güç yönetimi') }}</h1>
        <p class="mt-1.5 text-[15px] np-muted">{{ __('Sunucuyu yeniden başlat ya da kapat; hemen veya ileri bir zamana planla.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    {{-- Durum --}}
    @if ($startedIn)
        <section class="np-card np-rise flex flex-col items-center gap-3 py-10 text-center" x-data="{ n: {{ $startedIn }} }" x-init="setInterval(() => n > 0 && n--, 1000)">
            <div class="grid h-16 w-16 place-items-center rounded-2xl" style="background:var(--warning-soft);color:var(--warning)"><x-icon name="refresh" :size="30" /></div>
            <h2 class="text-xl font-bold" x-text="n > 0 ? @js(__('İşlem :n saniye içinde başlıyor')).replace(':n', n) : @js(__('Sunucu bağlantısı kesiliyor'))"></h2>
            <p class="max-w-md text-sm np-muted">{{ __('Yeniden başlatmada sunucu genellikle 1–2 dakikada geri gelir; sonra bu sayfayı yenile. Kapatmada sunucuyu sanallaştırma ya da veri merkezi panelinden açman gerekir.') }}</p>
        </section>
    @elseif (! empty($s['scheduled']))
        <section class="np-card np-rise flex flex-wrap items-center gap-5" style="border-color:var(--warning)"
            x-data="{ left: {{ max(0, (int) ($s['in_sec'] ?? 0)) }}, fmt(t) { const d = Math.floor(t / 86400), h = Math.floor(t % 86400 / 3600), m = Math.floor(t % 3600 / 60), s = t % 60; return (d ? d + ' ' + @js(__('gün')) + ' ' : '') + String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0') + ':' + String(s).padStart(2, '0') } }"
            x-init="setInterval(() => left > 0 && left--, 1000)">
            <div class="grid h-14 w-14 flex-none place-items-center rounded-2xl" style="background:var(--warning-soft);color:var(--warning)"><x-icon name="{{ $s['mode'] === 'reboot' ? 'refresh' : 'pause' }}" :size="26" /></div>
            <div class="min-w-0 flex-1">
                <div class="text-[13px] font-semibold" style="color:var(--warning)">{{ __('Planlanmış :s', ['s' => mb_strtolower($mode[$s['mode']] ?? $s['mode'])]) }}</div>
                <div class="font-mono text-[28px] font-bold tracking-tight" x-text="fmt(left)">—</div>
                <div class="text-sm np-muted">{{ $at?->translatedFormat('j F Y, l H:i') }} @if (! empty($s['message'])) · “{{ $s['message'] }}” @endif</div>
            </div>
            <button type="button" wire:click="ask('cancel')" class="np-btn">{{ __('İptal et') }}</button>
        </section>
    @else
        <section class="np-card np-rise flex flex-wrap items-center gap-5">
            <div class="grid h-14 w-14 flex-none place-items-center rounded-2xl" style="background:var(--success-soft);color:var(--success)"><x-icon name="shield" :size="26" /></div>
            <div class="min-w-0 flex-1">
                <div class="text-lg font-bold">{{ __('Planlanmış işlem yok') }}</div>
                <div class="text-sm np-muted">{{ __('Son açılış') }}: {{ $boot?->translatedFormat('j F H:i') }} · {{ __(':d süredir açık', ['d' => $boot?->diffForHumans(syntax: \Carbon\CarbonInterface::DIFF_ABSOLUTE, parts: 2)]) }}</div>
            </div>
            @if (! empty($s['updates_running']))<span class="np-badge np-badge-warn">{{ __('güncelleme sürüyor') }}</span>@endif
        </section>
    @endif

    {{-- Eylemler --}}
    <section class="grid gap-4 md:grid-cols-2">
        <article class="np-card flex flex-col gap-3">
            <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--info-soft);color:var(--info)"><x-icon name="refresh" :size="24" /></div>
            <h2 class="text-lg font-bold">{{ __('Yeniden başlat') }}</h2>
            <p class="text-sm np-muted">{{ __('Kernel güncellemesinden sonra ya da sorun gidermek için. Siteler 1–2 dakika erişilemez.') }}</p>
            <button type="button" wire:click="ask('reboot')" class="np-btn np-btn-primary mt-auto self-start" @disabled($startedIn)>{{ __('Yeniden başlat…') }}</button>
        </article>
        <article class="np-card flex flex-col gap-3">
            <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="pause" :size="24" /></div>
            <h2 class="text-lg font-bold">{{ \App\Support\Locale::c('Kapat', 'güç') }}</h2>
            <p class="text-sm np-muted">{{ __('Sunucu tamamen kapanır.') }} <strong>{{ __('Panelden yeniden açılamaz;') }}</strong> {{ __('sanallaştırma ya da veri merkezi panelinden açman gerekir.') }}</p>
            <button type="button" wire:click="ask('poweroff')" class="np-btn mt-auto self-start" style="color:var(--accent-text)" @disabled($startedIn)>{{ __('Kapat…') }}</button>
        </article>
    </section>

    {{-- Pencere --}}
    @if ($pending)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="pw-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="pw-title" class="np-rise w-full max-w-[500px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($pending === 'cancel')
                    <h2 id="pw-title" class="text-xl font-bold">{{ __('Planlanmış işlem iptal edilsin mi?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Sunucu planlandığı zamanda yeniden başlamayacak ya da kapanmayacak.') }}</p>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="confirm" class="np-btn np-btn-primary">{{ __('İptal et') }}</button></div>
                @else
                    <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--{{ $pending === 'reboot' ? 'info' : 'accent' }}-soft);color:var(--{{ $pending === 'reboot' ? 'info' : 'accent-text' }})"><x-icon :name="$pending === 'reboot' ? 'refresh' : 'pause'" :size="24" /></div>
                    <h2 id="pw-title" class="mb-1 mt-4 text-xl font-bold">{{ $pending === 'reboot' ? __('Sunucuyu yeniden başlat') : __('Sunucuyu kapat') }}</h2>
                    @if ($pending === 'poweroff')<p class="text-sm" style="color:var(--accent-text)">{{ __('Kapandıktan sonra panelden yeniden açılamaz.') }}</p>@endif

                    <fieldset class="mt-4">
                        <legend class="mb-2 text-[13px] font-semibold">{{ __('Ne zaman?') }}</legend>
                        <div class="grid grid-cols-3 gap-2">
                            @foreach (['now' => __('Hemen'), 'delay' => __('Dakika sonra'), 'at' => __('Belirli zaman')] as $k => $label)
                                <label class="cursor-pointer rounded-xl border-2 px-3 py-2.5 text-center text-sm font-semibold" style="border-color:{{ $when === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $when === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                                    <input type="radio" wire:model.live="when" value="{{ $k }}" class="sr-only">{{ __($label) }}
                                </label>
                            @endforeach
                        </div>
                    </fieldset>
                    @if ($when === 'delay')
                        <div class="mt-3 flex flex-col gap-2">
                            <label for="pw-delay" class="text-[13px] font-semibold">{{ __('Kaç dakika sonra') }}</label>
                            <input id="pw-delay" type="number" min="1" max="44640" wire:model="delay" class="np-input font-mono">
                            <div class="flex flex-wrap gap-1.5">@foreach ([5, 15, 30, 60, 180] as $m)<button type="button" wire:click="$set('delay', {{ $m }})" class="rounded-lg px-2.5 py-1 text-[13px] font-semibold" style="background:var(--surface-2)">{{ $m < 60 ? __(':n dk', ['n' => $m]) : __(':n sa', ['n' => $m / 60]) }}</button>@endforeach</div>
                            @error('delay')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @elseif ($when === 'at')
                        <div class="mt-3 flex flex-col gap-2">
                            <label for="pw-at" class="text-[13px] font-semibold">{{ __('Zaman') }} <span class="font-normal np-muted">{{ __('(sunucu saati, :tz)', ['tz' => config('app.timezone')]) }}</span></label>
                            <input id="pw-at" type="datetime-local" wire:model="at" class="np-input font-mono" min="{{ now()->format('Y-m-d\TH:i') }}" max="{{ now()->addDays(31)->format('Y-m-d\TH:i') }}">
                            @error('at')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    @if ($when !== 'now')
                        <div class="mt-3 flex flex-col gap-2">
                            <label for="pw-msg" class="text-[13px] font-semibold">{{ __('Duyuru') }} <span class="font-normal np-muted">{{ __('(SSH\'deki kullanıcılara gösterilir)') }}</span></label>
                            <input id="pw-msg" wire:model="message" maxlength="120" class="np-input" placeholder="{{ __('Bakım: çekirdek güncellemesi') }}">
                            @error('message')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                        </div>
                    @endif
                    @error('force')
                        <label class="mt-4 flex items-start gap-2.5 rounded-xl p-3.5 text-sm" style="background:var(--warning-soft)"><input type="checkbox" wire:model="force" class="mt-0.5 h-[18px] w-[18px] flex-none" style="accent-color:var(--accent)"><span>{{ $message }}</span></label>
                    @enderror
                    <div class="mt-4 flex flex-col gap-2"><label for="pw-otp" class="text-[13px] font-semibold">{{ __('İki adımlı doğrulama kodu') }}</label>
                        <input id="pw-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" class="np-input font-mono text-lg tracking-[6px]">
                        @error('otp')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                    <div class="mt-6 flex justify-end gap-2.5">
                        <button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="button" wire:click="confirm" wire:loading.attr="disabled" class="np-btn np-btn-primary">
                            {{ $when === 'now' ? ($pending === 'reboot' ? __('Şimdi yeniden başlat') : __('Şimdi kapat')) : __('Planla') }}
                        </button>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>
