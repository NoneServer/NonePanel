@php
    $C = \App\Livewire\Mysql\Settings::class;
    $cur = $data['current'] ?? [];
    $defs = collect($data['settings'] ?? [])->keyBy('key');
    $ramGb = isset($data['ram_bytes']) ? \App\Support\Locale::num($data['ram_bytes'] / 1073741824, 1) : '?';
    $up = $st['Uptime'] ?? 0;
    $profiles = [
        'light' => [__('Hafif'), __('Az sayıda küçük site; RAM\'in büyük kısmı PHP\'ye kalır.')],
        'balanced' => [__('Dengeli'), __('Çoğu sunucu için: WordPress ve orta boy e-ticaret siteleri.')],
        'heavy' => [__('Yoğun veritabanı'), __('Büyük veritabanları, çok sorgu; diske yazma saniyede bir.')],
        'custom' => [\App\Support\Locale::c('Özel', 'profil'), __('Değerleri kendin belirle.')],
    ];
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Ayarlar ve performans profilleri') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('MariaDB\'nin bellek ve bağlantı ayarları. Profiller sunucunun RAM\'ine (:ram GB) göre hesaplanır. Kaydetmek MariaDB\'yi yeniden başlatır; başlamazsa eski ayarlara dönülür.', ['ram' => $ramGb]) }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="grid grid-cols-2 gap-3 lg:grid-cols-5">
        <div class="np-card"><div class="text-[13px] np-muted">{{ __('Çalışma süresi') }}</div><div class="mt-1 text-xl font-bold">{{ $up >= 86400 ? __(':d gün :h saat', ['d' => intdiv($up, 86400), 'h' => intdiv($up % 86400, 3600)]) : __(':h sa :m dk', ['h' => intdiv($up, 3600), 'm' => intdiv($up % 3600, 60)]) }}</div></div>
        <div class="np-card"><div class="text-[13px] np-muted">{{ __('Bağlantı (şu an / en çok)') }}</div><div class="mt-1 text-xl font-bold">{{ $st['Threads_connected'] ?? '—' }} / {{ $st['Max_used_connections'] ?? '—' }} <span class="text-sm font-normal np-muted">/ {{ $cur['max_connections'] ?? '—' }}</span></div></div>
        <div class="np-card" title="{{ __('Okumaların ne kadarı bellekten karşılandı. %99\'un altındaysa tampon havuzunu büyütmek faydalı olabilir.') }}"><div class="text-[13px] np-muted">{{ __('Tampon isabet oranı') }}</div><div class="mt-1 text-xl font-bold" @if ($hit !== null && $hit < 99) style="color:var(--warning)" @endif>{{ $hit !== null ? '%'.\App\Support\Locale::num($hit, 2) : '—' }}</div></div>
        <div class="np-card" title="{{ __('Geçici tabloların ne kadarı diske yazıldı. Yüksekse geçici tablo sınırlarını artır.') }}"><div class="text-[13px] np-muted">{{ __('Diske düşen geçici tablo') }}</div><div class="mt-1 text-xl font-bold" @if ($tmpDisk !== null && $tmpDisk > 25) style="color:var(--warning)" @endif>{{ $tmpDisk !== null ? '%'.\App\Support\Locale::num($tmpDisk, 1) : '—' }}</div></div>
        <div class="np-card"><div class="text-[13px] np-muted">{{ __('Yavaş sorgu') }}</div><div class="mt-1 text-xl font-bold">{{ $st['Slow_queries'] ?? '—' }}</div></div>
    </section>

    <section class="np-card flex flex-col gap-4">
        <h2 class="text-lg font-bold">{{ __('Profil') }}</h2>
        <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($profiles as $k => [$t, $h])
                @php $pv = $data['profiles'][$k] ?? null; @endphp
                <button type="button" wire:click="pick('{{ $k }}')" class="rounded-2xl border-2 p-4 text-left transition" style="border-color:{{ $profile === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $profile === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}" aria-pressed="{{ $profile === $k ? 'true' : 'false' }}">
                    <span class="block font-bold">{{ $t }}</span>
                    <span class="mt-1 block text-[13px] np-muted">{{ $h }}</span>
                    @if ($pv)<span class="mt-2 block font-mono text-[12px] np-muted">{{ __('havuz') }} {{ $pv['innodb_buffer_pool_size'] }} · {{ $pv['max_connections'] }} {{ __('bağlantı') }}</span>@endif
                </button>
            @endforeach
        </div>
    </section>

    <form wire:submit="ask" class="np-card flex flex-col gap-1 !p-0 overflow-hidden">
        <div class="flex flex-wrap items-center justify-between gap-2 px-6 pt-5 pb-3"><h2 class="text-lg font-bold">{{ __('Ayarlar') }}</h2><span class="text-[13px] np-muted">{{ __('Sağdaki değer şu an çalışan değer.') }}</span></div>
        @foreach ($C::HELP as $k => [$t, $h])
            @php $d = $defs[$k] ?? ['kind' => 'int']; @endphp
            <div class="grid items-center gap-3 border-t px-6 py-3.5 md:grid-cols-[minmax(0,1fr)_200px_110px]" style="border-color:var(--border)" wire:key="ms-{{ $k }}">
                <div class="min-w-0">
                    <label for="ms-{{ $k }}" class="text-sm font-semibold">{{ __($t) }} <span class="font-mono text-[12px] font-normal np-muted">{{ $k }}</span></label>
                    <div class="mt-0.5 text-[12px] np-muted">{{ __($h) }}</div>
                </div>
                @if ($d['kind'] === 'bool')
                    <select id="ms-{{ $k }}" wire:model.live="values.{{ $k }}" class="np-input"><option value="ON" @selected(($values[$k] ?? '') === 'ON')>{{ __('Açık') }}</option><option value="OFF" @selected(($values[$k] ?? '') === 'OFF')>{{ __('Kapalı') }}</option></select>
                @elseif ($d['kind'] === 'enum')
                    <select id="ms-{{ $k }}" wire:model.live="values.{{ $k }}" class="np-input">@foreach ($d['enum'] as $o)<option value="{{ $o }}" @selected(($values[$k] ?? '') === $o)>{{ $o }}</option>@endforeach</select>
                @else
                    <input id="ms-{{ $k }}" wire:model.live.debounce.500ms="values.{{ $k }}" value="{{ $values[$k] ?? '' }}" class="np-input font-mono" spellcheck="false" placeholder="{{ $d['kind'] === 'size' ? '128M' : '' }}">
                @endif
                <span class="font-mono text-[13px] np-muted md:text-right" title="{{ __('Şu an çalışan değer') }}">{{ $cur[$k] ?? '—' }}</span>
            </div>
        @endforeach
        @error('values')<p class="border-t px-6 py-3 text-[13px] font-semibold" style="color:var(--accent-text);border-color:var(--border)" role="alert">{{ $message }}</p>@enderror
        <div class="flex flex-wrap items-center justify-end gap-2.5 border-t px-6 py-4" style="border-color:var(--border)">
            <span class="mr-auto text-[13px] np-muted">{{ __('Boş bırakılan ayar MariaDB varsayılanını kullanır.') }}</span>
            <button type="submit" class="np-btn np-btn-primary">{{ __('Kaydet ve yeniden başlat') }}</button>
        </div>
    </form>

    @if ($confirming)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirming', false)">
            <div role="dialog" aria-modal="true" aria-labelledby="msc-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="msc-title" class="text-xl font-bold">{{ __('MariaDB yeniden başlatılsın mı?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Ayarlar uygulanırken veritabanı birkaç saniye kapalı kalır; bu sırada siteler "veritabanına bağlanılamadı" hatası verebilir. Yeni ayarlarla başlamazsa eski ayarlara dönülür.') }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('confirming', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="save" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ __('Yeniden başlat') }}</span><span wire:loading wire:target="save">{{ __('Uygulanıyor…') }}</span></button></div>
            </div>
        </div>
    @endif
</div>
