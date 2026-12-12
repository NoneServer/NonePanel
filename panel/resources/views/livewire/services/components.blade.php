@php
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $running = collect($items)->contains(fn ($c) => $c['job']);
@endphp
<div class="flex flex-col gap-6" @if ($running) wire:poll.4s="load" @endif>
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Bileşenler') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Sunucuya isteğe bağlı yazılımlar kur ya da kaldır. Kurulum arka planda sürer; bu sayfadan ayrılabilirsin. Aynı anda tek paket işlemi yapılır (PHP ve sistem güncellemeleri dahil).') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @foreach ($groups as $g => $gl)
        @php $list = collect($items)->where('group', $g); @endphp
        @continue($list->isEmpty())
        <section class="flex flex-col gap-2.5">
            <h2 class="text-[15px] font-bold">{{ $gl }}</h2>
            <div class="grid gap-3 lg:grid-cols-2">
                @foreach ($list as $c)
                    <article wire:key="c-{{ $c['key'] }}" class="np-card np-rise flex flex-col gap-3 !p-5">
                        <div class="flex items-start gap-3">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2"><span class="text-[15px] font-bold">{{ $c['title'] }}</span>
                                    @if ($c['job'])<span class="np-badge inline-flex items-center gap-1.5" style="color:var(--warning)"><span class="inline-block h-3 w-3 animate-spin rounded-full border-2" style="border-color:var(--warning);border-top-color:transparent"></span>{{ $c['job']['op'] === 'install' ? __('kuruluyor') : __('kaldırılıyor') }}</span>
                                    @elseif ($c['builtin'])<span class="np-badge" style="background:var(--surface-2)">{{ __('panelle gelir') }}</span>
                                    @elseif ($c['installed'])<span class="np-badge" style="background:var(--success-soft);color:var(--success)">{{ __('kurulu') }}</span>
                                    @else<span class="np-badge" style="background:var(--surface-2)">{{ __('kurulu değil') }}</span>@endif
                                </div>
                                <p class="mt-1 text-[13px] np-muted">{{ $c['desc'] }}</p>
                                @if ($c['note'])<p class="mt-1 text-[12px]" style="color:var(--warning)">{{ $c['note'] }}</p>@endif
                                @if (($c['state'] ?? null) && $c['key'] === 'ftp')
                                    <p class="mt-1 text-[12px] np-muted">{{ ($c['state']['active'] ?? false) ? __('Çalışıyor') : __('Durmuş') }} · {{ ($c['state']['mode'] ?? '') === 'both' ? __('FTP + FTPS') : __('Yalnızca FTPS') }} · {{ __(':n FTP hesabı', ['n' => $c['state']['users'] ?? 0]) }}</p>
                                @endif
                                @if ($c['job'])
                                    <x-progress class="mt-3" :label="$c['job']['op'] === 'install' ? __('Kuruluyor…') : __('Kaldırılıyor…')" :since="$c['job']['started'] ?? null" :detail="$c['job']['line'] ?? null" />
                                @endif
                                @if (str_ends_with((string) $c['last'], ':failed'))<p class="mt-1 text-[12px]" style="color:var(--accent-text)">{{ __('Son işlem başarısız oldu; Sunucu işlemleri → Sistem günlükleri.') }}</p>@endif
                            </div>
                            @unless ($c['builtin'])
                                <div class="flex shrink-0 gap-2">
                                    @if ($c['key'] === 'ftp' && $c['installed'])<a href="{{ route('services.ftp') }}" wire:navigate class="np-btn !py-2 text-[13px]">{{ __('Ayarlar') }}</a>@endif
                                    @if ($c['key'] === 'waf' && $c['installed'])<a href="{{ route('security.waf') }}" wire:navigate class="np-btn !py-2 text-[13px]">{{ __('Ayarlar') }}</a>@endif
                                    @if ($c['installed'] && ($c['rebuild'] ?? false))<button type="button" wire:click="ask('{{ $c['key'] }}', 'install')" class="np-btn np-btn-primary !py-2 text-[13px]" @disabled($busy)>{{ __('Güncelle') }}</button>@endif
                                    @if ($c['installed'])
                                        <button type="button" wire:click="ask('{{ $c['key'] }}', 'remove')" class="np-btn !py-2 text-[13px]" @disabled($busy)>{{ __('Kaldır') }}</button>
                                    @else
                                        <button type="button" wire:click="ask('{{ $c['key'] }}', 'install')" class="np-btn np-btn-primary !py-2 text-[13px]" @disabled($busy)>{{ __('Kur') }}</button>
                                    @endif
                                </div>
                            @endunless
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endforeach

    @if ($confirm)
        @php $cc = collect($items)->firstWhere('key', $confirm['key']); @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirm', null)" wire:key="m-c">
            <div role="dialog" aria-modal="true" aria-labelledby="cm-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="cm-title" class="text-xl font-bold">{{ $confirm['op'] === 'install' ? __(':t kurulsun mu?', ['t' => $cc['title'] ?? '']) : __(':t kaldırılsın mı?', ['t' => $cc['title'] ?? '']) }}</h2>
                <p class="mt-2 text-sm np-muted">{{ $confirm['op'] === 'install' ? __('Paketler indirilip kurulur ve gerekli ayarlar yapılır.') : __('Servis durdurulur ve paketler kaldırılır. Ayar ve veri dosyaları silinmez; yeniden kurulunca kaldığı yerden devam eder.') }}</p>
                @if ($confirm['key'] === 'ftp' && $confirm['op'] === 'remove')<p class="mt-2 text-[13px]" style="color:var(--warning)">{{ __('FTP ile bağlanan müşteriler bağlanamaz; FTP portları güvenlik duvarında kapatılır.') }}</p>@endif
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('confirm', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="run" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="run">{{ $confirm['op'] === 'install' ? __('Kur') : __('Kaldır') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
