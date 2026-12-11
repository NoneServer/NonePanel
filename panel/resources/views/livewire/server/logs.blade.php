@php
    $prio = fn ($p) => match (true) { $p <= 3 => [__('hata'), 'var(--accent-text)', 'var(--accent-soft)'], $p === 4 => [__('uyarı'), 'var(--warning)', 'var(--warning-soft)'], $p === 5 => [__('önemli'), 'var(--info)', 'var(--info-soft)'], $p === 7 => [__('ayıklama'), 'var(--text-muted)', 'transparent'], default => [__('bilgi'), 'var(--text-muted)', 'var(--neutral-soft)'] };
@endphp
<div @if ($live) wire:poll.5s="load" @endif class="flex flex-col gap-5">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Sistem günlükleri') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Servislerin ve çekirdeğin kayıtları (journal). En yeniler üstte.') }}</p>
        </div>
        <button type="button" wire:click="$toggle('live')" class="np-btn inline-flex items-center gap-2" aria-pressed="{{ $live ? 'true' : 'false' }}" @if ($live) style="background:var(--success-soft);color:var(--success);border-color:transparent" @endif>
            <span @class(['h-2 w-2 rounded-full', 'np-beat' => $live]) style="background:{{ $live ? 'var(--success)' : 'var(--text-muted)' }}"></span>{{ $live ? __('Canlı · 5 sn') : __('Canlı izle') }}
        </button>
    </section>

    <section class="np-card flex flex-col gap-3 !p-4">
        <div class="grid gap-3 md:grid-cols-[minmax(0,1.2fr)_minmax(0,1fr)_minmax(0,1.4fr)]">
            <select wire:model.live="unit" class="np-input" aria-label="{{ \App\Support\Locale::c('Kaynak', 'günlük') }}">
                @foreach ($units as $group => $opts)
                    <optgroup label="{{ __($group) }}">@foreach ($opts as $v => $l)<option value="{{ $v }}" @selected($unit === (string) $v)>{{ __($l) }}</option>@endforeach</optgroup>
                @endforeach
            </select>
            <select wire:model.live="priority" class="np-input" aria-label="{{ __('Önem') }}">
                @foreach (\App\Livewire\Server\Logs::LEVELS as $v => $l)<option value="{{ $v }}" @selected($priority === $v)>{{ __($l) }}</option>@endforeach
            </select>
            <label class="relative">
                <span class="sr-only">{{ __('Günlüklerde ara') }}</span>
                <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="18" /></span>
                <input type="search" wire:model.live.debounce.400ms="q" maxlength="100" placeholder="{{ __('Metin ara') }}" class="np-input pl-11" autocomplete="off">
            </label>
        </div>
        <div class="flex flex-wrap gap-1.5" role="group" aria-label="{{ __('Zaman aralığı') }}">
            @foreach (\App\Livewire\Server\Logs::RANGES as $v => $l)
                <button type="button" wire:click="$set('since', '{{ $v }}')" class="rounded-[10px] px-3 py-1.5 text-[13px] font-semibold" aria-pressed="{{ $since === $v ? 'true' : 'false' }}"
                    style="{{ $since === $v ? 'background:var(--accent-soft);color:var(--accent-text)' : 'background:var(--surface-2);color:var(--text-muted)' }}">{{ __('Son :s', ['s' => __($l)]) }}</button>
            @endforeach
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="np-card !p-0 overflow-hidden" wire:loading.class="opacity-60" wire:target="unit,priority,since,q,older">
        @forelse ($entries as $i => $e)
            @php [$pl, $pc, $pb] = $prio($e['priority']); $t = \Illuminate\Support\Carbon::parse($e['at'])->timezone(config('app.timezone')); @endphp
            <div wire:key="lg-{{ $i }}-{{ $e['at'] }}" class="grid gap-x-4 gap-y-1 border-b px-4 py-2.5 text-[13px] md:grid-cols-[150px_180px_minmax(0,1fr)]" style="border-color:var(--border)">
                <div class="flex items-center gap-2 font-mono np-muted"><span class="h-2 w-2 flex-none rounded-full" style="background:{{ $pc }}" title="{{ $pl }}"></span>{{ $t->isToday() ? $t->format('H:i:s') : $t->translatedFormat('j M H:i:s') }}</div>
                <div class="truncate font-mono font-semibold" title="{{ $e['unit'] }}">{{ \Illuminate\Support\Str::of($e['unit'])->replaceEnd('.service', '') }}</div>
                <div class="min-w-0 whitespace-pre-wrap break-words font-mono" @if ($e['priority'] <= 4) style="color:{{ $pc }}" @endif>{{ $e['message'] }}</div>
            </div>
        @empty
            <p class="px-5 py-10 text-center text-sm np-muted">{{ __('Bu filtrelerle kayıt yok.') }}</p>
        @endforelse
    </section>
    @if ($more)
        <div class="flex justify-center"><button type="button" wire:click="older" class="np-btn" wire:loading.attr="disabled" wire:target="older">{{ __('Daha eski kayıtlar') }}</button></div>
    @endif
</div>
