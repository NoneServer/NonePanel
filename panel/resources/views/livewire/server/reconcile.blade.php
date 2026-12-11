@php $sev = ['critical' => [__('kritik'), 'np-badge-accent'], 'warning' => [__('uyarı'), 'np-badge-warn'], 'info' => [__('bilgi'), 'np-badge-off']]; @endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Tutarlılık denetimi') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Hesap kayıtları sunucuyla karşılaştırılır: panel dışında silinen dosyalar, bozulan izinler, duran servisler, kaldırılan kurallar. Her 10 dakikada bir kendiliğinden de denetlenir.') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button type="button" wire:click="check" class="np-btn inline-flex items-center gap-2" wire:loading.attr="disabled" wire:target="check,fix"><x-icon name="refresh" :size="17" /><span wire:loading.remove wire:target="check">{{ __('Yeniden denetle') }}</span><span wire:loading wire:target="check">{{ __('Denetleniyor…') }}</span></button>
            @if ($fixable)<button type="button" wire:click="$set('askAll', true)" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="check,fix">{{ __('Tümünü onar') }} ({{ $fixable }})</button>@endif
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @elseif (! $issues)
        <div class="np-card flex flex-col items-center gap-3 py-12 text-center">
            <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--success-soft);color:var(--success)"><x-icon name="shield" :size="26" /></div>
            <h2 class="text-lg font-bold">{{ __('Her şey kayıtlarla uyumlu') }}</h2>
            <p class="text-sm np-muted">{{ __('Son denetim') }}: {{ $checkedAt ? \Carbon\Carbon::parse($checkedAt)->diffForHumans() : '—' }}</p>
        </div>
    @else
        @foreach ($groups as $acc => $list)
            <section class="np-card np-rise flex flex-col gap-3" wire:key="rg-{{ $acc ?: 'sys' }}">
                <h2 class="text-lg font-bold">{{ $acc ? ($domains[$acc] ?? $acc) : __('Sunucu geneli') }} @if ($acc)<span class="font-mono text-sm font-normal np-muted">{{ $acc }}</span>@endif</h2>
                @foreach ($list as $i)
                    <div wire:key="ri-{{ $i['id'] }}" class="grid items-center gap-3 rounded-xl px-4 py-3 md:grid-cols-[minmax(0,1fr)_auto]" style="background:var(--surface-2)">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="np-badge {{ $sev[$i['severity']][1] }}">{{ $sev[$i['severity']][0] }}</span>
                                <span class="text-[12px] font-semibold uppercase tracking-wide np-muted">{{ $i['area'] }}</span>
                            </div>
                            <p class="mt-1 text-sm">{{ $i['message'] }}</p>
                            @if (! empty($i['hint']))<p class="mt-0.5 text-[13px] np-muted">{{ $i['hint'] }}</p>@endif
                        </div>
                        @if ($i['fixable'])
                            <button type="button" wire:click="fix('{{ $i['id'] }}')" class="np-btn !h-9 !px-3.5 text-sm" wire:loading.attr="disabled" wire:target="check,fix">{{ __('Onar') }}</button>
                        @else
                            <span class="text-[12px] np-muted">{{ __('elle incelenmeli') }}</span>
                        @endif
                    </div>
                @endforeach
            </section>
        @endforeach
        <p class="text-[13px] np-muted">{{ __('Son denetim') }}: {{ \Carbon\Carbon::parse($checkedAt)->diffForHumans() }}. {{ __('"Onar", ilgili dosyayı ya da ayarı hesap kaydından yeniden üretir; o dosyada elle yapılmış değişiklikler kaybolur.') }}</p>
    @endif

    @if ($askAll)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('askAll', false)" wire:key="rc-all">
            <div role="dialog" aria-modal="true" aria-labelledby="rca-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="rca-title" class="text-xl font-bold">{{ __(':n sorun onarılsın mı?', ['n' => $fixable]) }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Dosyalar ve ayarlar hesap kayıtlarından yeniden üretilir, gerekirse servisler yeniden başlatılır. Elle incelenmesi gereken sorunlara dokunulmaz.') }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('askAll', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="fix" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="fix"><span wire:loading.remove wire:target="fix">{{ __('Onar') }}</span><span wire:loading wire:target="fix">{{ __('Onarılıyor…') }}</span></button></div>
            </div>
        </div>
    @endif
</div>
