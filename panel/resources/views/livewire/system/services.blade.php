@php
    $C = \App\Livewire\Services::class;
    $D = \App\Livewire\Dashboard::class;
    $st = ['active' => [__('çalışıyor'), 'np-badge-ok'], 'failed' => [__('hata verdi'), 'np-badge-accent'], 'inactive' => [__('durdu'), 'np-badge-off'], 'activating' => [__('başlıyor'), 'np-badge-warn'], 'deactivating' => [__('duruyor'), 'np-badge-warn'], 'reloading' => [__('yenileniyor'), 'np-badge-warn']];
@endphp
<div class="flex flex-col gap-6" wire:poll.15s="load">
    @if ($watch)
        <div wire:poll.2s="watchTick" class="np-card hover:transform-none flex items-center gap-3 !py-3 text-[14px]" role="status" style="border-color:var(--warning)">
            <span class="np-dots" aria-hidden="true"><i></i><i></i><i></i></span>
            <span>{{ __(':s: :a sürüyor…', ['s' => __($watch['title']), 'a' => mb_strtolower(['restart' => __('Yeniden başlatma'), 'reload' => __('Yeniden yükleme'), 'start' => __('Başlatma'), 'stop' => __('Durdurma')][$watch['action']] ?? $watch['action'])]) }}</span>
        </div>
    @endif
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Servisler') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Sunucudaki servislerin durumu. Yalnızca NonePanel\'in tanıdığı servisler yönetilebilir; liste 15 saniyede bir yenilenir.') }}</p>
        </div>
        @if ($missing)
            <label class="flex cursor-pointer items-center gap-2 text-sm np-muted"><input type="checkbox" wire:model.live="showMissing" class="h-4 w-4" style="accent-color:var(--accent)"> {{ __('Kurulu olmayanları da göster') }} ({{ $missing }})</label>
        @endif
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <a href="{{ route('accounts.index') }}" wire:navigate class="np-card flex flex-wrap items-center gap-3 !py-4" @if ($fpm['failed']) style="border-color:var(--accent)" @endif>
        <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="code" :size="18" /></span>
        <div class="min-w-0 flex-1">
            <div class="font-semibold">{{ __('Hesapların PHP servisleri') }}</div>
            <div class="text-[13px] np-muted">{{ __('Her hesabın kendi PHP-FPM servisi var: :a / :b çalışıyor.', ['a' => $fpm['active'], 'b' => $fpm['total']]) }}
                @if ($fpm['failed'])<span style="color:var(--accent-text)">{{ __('Çalışmayan: :list — Tutarlılık denetiminden onarılabilir.', ['list' => implode(', ', $fpm['failed'])]) }}</span>@endif</div>
        </div>
    </a>

    @foreach ($groups as $g => $list)
        <section class="np-card np-rise" wire:key="sg-{{ $g }}">
            <h2 class="mb-2 text-lg font-bold">{{ __($C::GROUPS[$g] ?? $g) }}</h2>
            <div class="flex flex-col">
                @foreach ($list as $s)
                    @php [$label, $badge] = $st[$s['state']] ?? [$s['state'], 'np-badge-off']; $on = $s['state'] === 'active'; @endphp
                    <div class="grid items-center gap-3 border-b py-3 last:border-0 md:grid-cols-[minmax(0,1fr)_auto]" style="border-color:var(--border)" wire:key="s-{{ $s['unit'] }}">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-semibold">{{ __($s['title']) }}</span>
                                @if ($s['installed'])<span class="np-badge {{ $badge }}">{{ __($label) }}</span>@else<span class="np-badge np-badge-off">{{ __('kurulu değil') }}</span>@endif
                                @if ($s['installed'] && $s['enabled'] !== 'enabled')<span class="np-badge np-badge-warn" title="{{ __('Sunucu yeniden başlatılınca bu servis kendiliğinden başlamaz') }}">{{ __('açılışta başlamıyor') }}</span>@endif
                            </div>
                            <div class="mt-0.5 flex flex-wrap gap-x-3 font-mono text-[12px] np-muted">
                                <span>{{ $s['unit'] }}</span>
                                @if ($on && $s['pid'])<span>PID {{ $s['pid'] }}</span>@endif
                                @if ($on && $s['memory_mb'])<span>{{ $s['memory_mb'] }} MB</span>@endif
                                @if ($on && $s['since_sec'])<span>{{ __(':d süredir çalışıyor', ['d' => $D::duration($s['since_sec'])]) }}</span>@endif
                            </div>
                        </div>
                        @if ($s['installed'])
                            <div class="flex flex-wrap items-center gap-1.5 md:justify-end">
                                @if (in_array($s['kind'], ['locked', 'account'], true))
                                    <button type="button" wire:click="ask('{{ $s['unit'] }}', 'restart')" class="np-btn !h-9 !px-3 text-[13px]">{{ __('Yeniden başlat') }}</button>
                                @else
                                    @if ($on)
                                        <button type="button" wire:click="ask('{{ $s['unit'] }}', 'restart')" class="np-btn !h-9 !px-3 text-[13px]">{{ __('Yeniden başlat') }}</button>
                                        <button type="button" wire:click="ask('{{ $s['unit'] }}', 'reload')" class="np-btn !h-9 !px-3 text-[13px]" title="{{ __('Bağlantıları kesmeden yapılandırmayı yeniden okur') }}">{{ \App\Support\Locale::c('Yenile', 'servis') }}</button>
                                        <button type="button" wire:click="ask('{{ $s['unit'] }}', 'stop')" class="np-btn !h-9 !px-3 text-[13px]" style="color:var(--accent-text)">{{ __('Durdur') }}</button>
                                    @else
                                        <button type="button" wire:click="ask('{{ $s['unit'] }}', 'start')" class="np-btn np-btn-primary !h-9 !px-3 text-[13px]">{{ __('Başlat') }}</button>
                                    @endif
                                    <button type="button" wire:click="ask('{{ $s['unit'] }}', '{{ $s['enabled'] === 'enabled' ? 'disable' : 'enable' }}')" class="np-btn !h-9 !px-3 text-[13px]">{{ $s['enabled'] === 'enabled' ? __('Açılışta başlatma') : __('Açılışta başlat') }}</button>
                                @endif
                                <a href="{{ route('server.logs', ['birim' => $s['unit']]) }}" wire:navigate class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--surface-2)" title="{{ __('Günlükler') }}" aria-label="{{ __(':s günlükleri', ['s' => __($s['title'])]) }}"><x-icon name="list" :size="16" /></a>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach

    @if ($pending)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('pending', null)" wire:key="svc-ask">
            <form wire:submit="run" role="dialog" aria-modal="true" aria-labelledby="sa-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="sa-title" class="text-xl font-bold">{{ __($pending['title']) }}: {{ mb_strtolower(__($C::ACTIONS[$pending['action']])) }}?</h2>
                <p class="mt-2 text-sm np-muted">
                    @switch($pending['action'])
                        @case('stop') {{ __('Servis durdurulur; ona bağlı siteler ya da işlemler çalışmaz.') }} @break
                        @case('restart') {{ __('Servis kısa süreliğine kapanıp açılır; açık bağlantılar kesilir.') }} @break
                        @case('reload') {{ __('Yapılandırma bağlantılar kesilmeden yeniden okunur.') }} @break
                        @case('disable') {{ __('Servis şu an çalışmaya devam eder, ama sunucu yeniden başlatılınca kendiliğinden başlamaz.') }} @break
                        @case('enable') {{ __('Sunucu her açıldığında servis kendiliğinden başlar.') }} @break
                        @default {{ __('Servis başlatılır.') }}
                    @endswitch
                </p>
                @if ($pending['critical'])
                    <p class="mt-3 rounded-xl px-3.5 py-2.5 text-sm" style="background:var(--accent-soft);color:var(--accent-text)">{{ $pending['action'] === 'stop' ? __('SSH durdurulursa sunucuya uzaktan bağlanamayabilirsin. Devam etmek için doğrulama kodunu gir.') : __('SSH açılışta başlamazsa sunucuya uzaktan bağlanamayabilirsin. Devam etmek için doğrulama kodunu gir.') }}</p>
                    <div class="mt-3 flex flex-col gap-2"><label for="sa-otp" class="text-[13px] font-semibold">{{ __('İki adımlı doğrulama kodu') }}</label>
                        <input id="sa-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-np-digits="6" class="np-input font-mono text-lg tracking-[6px]" autofocus></div>
                @endif
                @error('otp')<p class="mt-2 text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('pending', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="run">{{ __($C::ACTIONS[$pending['action']]) }}</button></div>
            </form>
        </div>
    @endif
</div>
