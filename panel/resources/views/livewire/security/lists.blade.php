@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $block = $kind === 'block';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ $block ? __('Kara liste') : __('Beyaz liste') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ $block
                ? __('Bu adreslerden gelen her bağlantı düşürülür: siteler, panel, SSH, e-posta. Açık oturumları da hemen kesilir. İstersen süreli engelleyebilirsin; süresi dolan kayıt kendiliğinden kalkar.')
                : __('Bu adresler güvenlik duvarına takılmaz: tüm portlara bağlanabilir ve SSH kaba kuvvet sınırından muaftır. Yalnızca güvendiğin sabit adresleri ekle (ör. ofis, yedekleme sunucusu).') }}</p>
        </div>
        <button type="button" wire:click="openAdd" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled($error)><x-icon name="plus" :size="18" />{{ __('Adres ekle') }}</button>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <div class="flex flex-wrap items-center gap-3">
        <div class="relative w-full max-w-[420px]">
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
            <input wire:model.live.debounce.250ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('IP ya da not ara') }}" aria-label="{{ __('Ara') }}">
        </div>
        <span class="text-[13px] np-muted">{!! \App\Support\Locale::html('Panele bağlandığın adres: :ip', ['ip' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e($myIp).'</span>']) !!}</span>
    </div>

    <section class="flex flex-col gap-2.5">
        @forelse ($rows as $x)
            @php $exp = $x['expires'] ?? null; @endphp
            <article wire:key="ls-{{ $x['net'] }}" class="np-card np-rise flex flex-wrap items-center gap-4 !px-5 !py-4">
                <span class="grid h-9 w-9 place-items-center rounded-xl" style="background:{{ $block ? 'var(--accent-soft)' : 'var(--success-soft)' }};color:{{ $block ? 'var(--accent-text)' : 'var(--success)' }}"><x-icon name="shield" :size="16" /></span>
                <div class="min-w-0 flex-1">
                    <div class="flex flex-wrap items-center gap-2"><span class="font-mono font-bold">{{ $x['net'] }}</span>@if ($countries[$x['net']] ?? '')<span class="np-badge" style="background:var(--surface-2)">{{ \App\Support\Country::name($countries[$x['net']]) }}</span>@endif@if ($x['auto'] ?? false)<span class="np-badge np-badge-accent">{{ __('otomatik') }}</span>@endif</div>
                    <div class="mt-0.5 flex flex-wrap gap-x-3 text-[13px] np-muted">
                        @if ($x['note'] ?? '')<span>{{ $x['note'] }}</span>@endif
                        <span>{{ \Illuminate\Support\Carbon::parse($x['added'])->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') }}</span>
                        @if ($exp)<span class="inline-flex items-center gap-1" style="color:var(--warning)"><x-icon name="clock" :size="13" />{{ __(':t kalkacak', ['t' => \Illuminate\Support\Carbon::parse($exp)->diffForHumans()]) }}</span>@elseif ($block)<span>{{ __('kalıcı') }}</span>@endif
                    </div>
                </div>
                <button type="button" wire:click="remove('{{ $x['net'] }}')" wire:loading.attr="disabled" class="np-btn inline-flex items-center gap-2 !py-2 text-[13px]" aria-label="{{ __(':n listeden çıkar', ['n' => $x['net']]) }}"><x-icon name="trash" :size="15" />{{ __('Çıkar') }}</button>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                <span class="np-muted"><x-icon name="shield" :size="32" /></span>
                <h2 class="text-lg font-bold">{{ $q !== '' ? __('Eşleşen kayıt yok') : ($block ? __('Kara liste boş') : __('Beyaz liste boş')) }}</h2>
            </div>
        @endforelse
    </section>

    @if ($adding)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="ls-add">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="ls-title" class="np-rise w-full max-w-[520px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="ls-title" class="text-xl font-bold">{{ $block ? __('Kara listeye ekle') : __('Beyaz listeye ekle') }}</h2>
                <div class="mt-5 flex flex-col gap-4">
                    <div class="flex flex-col gap-2"><label for="ls-e" class="text-[13px] font-semibold">{{ __('IP adresleri ya da ağlar') }}</label>
                        <textarea id="ls-e" wire:model="entries" rows="5" class="np-input font-mono" placeholder="203.0.113.7&#10;198.51.100.0/24&#10;2001:db8::/48" spellcheck="false" autofocus></textarea>
                        <p class="text-[12px] np-muted">{{ __('Her satıra bir adres (virgülle de ayırabilirsin). Tek IP ya da ağ; en geniş IPv4 /8, IPv6 /32. En fazla 500 adres.') }}</p>
                        {!! $err('entries') !!}</div>
                    @if ($block)
                        <div class="flex flex-col gap-2"><label for="ls-h" class="text-[13px] font-semibold">{{ __('Süre') }}</label>
                            <select id="ls-h" wire:model="hours" class="np-input">@foreach (\App\Livewire\Security\Lists::DURATIONS as $h => $l)<option value="{{ $h }}" @selected($hours === $h)>{{ __($l) }}</option>@endforeach</select></div>
                    @endif
                    <div class="flex flex-col gap-2"><label for="ls-n" class="text-[13px] font-semibold">{{ __('Not') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                        <input id="ls-n" wire:model="note" class="np-input" maxlength="120" placeholder="{{ $block ? __('ör. giriş denemesi yapan bot') : __('ör. ofis') }}">{!! $err('note') !!}</div>
                    @unless ($block)
                        <p class="rounded-xl px-3.5 py-2.5 text-[13px]" style="background:var(--warning-soft)">{{ __('Beyaz listedeki adres sunucunun bütün portlarına erişebilir. Dinamik ev IP\'lerini ekleme; adres başkasına geçebilir.') }}</p>
                        <div class="flex flex-col gap-2"><label for="ls-otp" class="text-[13px] font-semibold">{{ __('Doğrulama kodu') }}</label>
                            <input id="ls-otp" wire:model="otp" class="np-input max-w-[200px] font-mono tracking-[0.3em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000">{!! $err('otp') !!}</div>
                    @endunless
                </div>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ __('Ekle') }}</span><span wire:loading wire:target="save">{{ __('Uygulanıyor…') }}</span></button></div>
            </form>
        </div>
    @endif
</div>
