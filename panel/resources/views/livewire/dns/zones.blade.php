@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $running = $status['running'] ?? false;
    $ns = collect($status['settings']['nameservers'] ?? [])->pluck('name');
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('DNS bölgeleri') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Bu sunucunun yanıtladığı alan adları. Bir alan adının kayıtları burada geçerli olsun diye alan adı firmasında nameserver olarak aşağıdakiler yazılı olmalı.') }}</p>
        </div>
        <button type="button" wire:click="open('add')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled(! $running)><x-icon name="plus" :size="18" />{{ __('Bölge ekle') }}</button>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @elseif (! ($status['installed'] ?? false))
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="22" /></span>
            <div class="text-sm">{!! \App\Support\Locale::html('DNS sunucusu kurulu değil. Sunucuda :cmd ile kurulabilir.', ['cmd' => '<span class="font-mono">bash installer/steps/60-dns.sh</span>']) !!}</div></div>
    @elseif (! $running)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ __('DNS sunucusu (pdns) çalışmıyor. Servisler sayfasından başlat.') }}</div></div>
    @endif

    @if ($running)
        <section class="np-card flex flex-wrap items-center gap-3 !py-4">
            <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="dns" :size="19" /></span>
            <div class="min-w-0 flex-1 text-sm">
                <div class="font-semibold">{{ __('Nameserver\'lar') }}: <span class="font-mono">{{ $ns->implode(' · ') }}</span></div>
                <div class="np-muted">{{ __('Alan adı firmasında bu adları yaz. Nameserver\'lar senin alan adının altındaysa (ör. ns1.ornek.com) firmada "glue / child nameserver" kaydı da gerekir.') }}</div>
            </div>
            <a href="{{ route('dns.nameservers') }}" wire:navigate class="np-btn">{{ __('Ayarlar') }}</a>
        </section>

        @if ($missing)
            <section class="np-card flex flex-col gap-3 !p-5" style="border-color:var(--warning)">
                <div class="flex items-center gap-2 text-sm font-semibold"><span style="color:var(--warning)"><x-icon name="alert" :size="18" /></span>{{ __('Bölgesi olmayan hesap alan adları') }}</div>
                <div class="flex flex-wrap gap-2">
                    @foreach ($missing as $m)
                        <button type="button" wire:click="create('{{ $m['zone'] }}')" wire:loading.attr="disabled" class="np-btn inline-flex items-center gap-2 !py-2 text-[13px]"><x-icon name="plus" :size="14" /><span class="font-mono">{{ $m['zone'] }}</span></button>
                    @endforeach
                </div>
                <p class="text-[12px] np-muted">{{ __('Tıklayınca bölge, kayıt şablonundan oluşturulur.') }}</p>
            </section>
        @endif

        <div class="relative max-w-[420px]">
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
            <input wire:model.live.debounce.250ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('Alan adı ya da hesap ara') }}" aria-label="{{ __('Ara') }}">
        </div>

        <section class="flex flex-col gap-2.5">
            @forelse ($rows as $z)
                <article wire:key="z-{{ $z['name'] }}" class="np-card np-rise flex flex-wrap items-center gap-4 !px-5 !py-4">
                    <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="globe" :size="18" /></span>
                    <a href="{{ route('dns.zone', ['zone' => $z['name']]) }}" wire:navigate class="min-w-0 flex-1">
                        <div class="font-bold">{{ $z['name'] }}</div>
                        <div class="text-[13px] np-muted">
                            @if ($z['account']){{ $accounts[$z['account']]->domain ?? $z['account'] }} ({{ $z['account'] }})@else{{ __('hesaba bağlı değil') }}@endif
                            · {{ __('seri') }} <span class="font-mono">{{ $z['serial'] }}</span>
                        </div>
                    </a>
                    <a href="{{ route('dns.zone', ['zone' => $z['name']]) }}" wire:navigate class="np-btn inline-flex items-center gap-2 !py-2 text-[13px]"><x-icon name="edit" :size="15" />{{ __('Kayıtlar') }}</a>
                    <button type="button" wire:click="open('delete', '{{ $z['name'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':z bölgesini sil', ['z' => $z['name']]) }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="17" /></button>
                </article>
            @empty
                <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                    <span class="np-muted"><x-icon name="dns" :size="32" /></span>
                    <h2 class="text-lg font-bold">{{ $q !== '' ? __('Eşleşen bölge yok') : __('Henüz DNS bölgesi yok') }}</h2>
                    <p class="max-w-[520px] text-sm np-muted">{{ __('Yeni hesap ya da ek alan adı açıldığında bölgesi kendiliğinden oluşturulur. Hesabı olmayan bir alan adı için de bölge ekleyebilirsin.') }}</p>
                </div>
            @endforelse
        </section>
    @endif

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[12vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="zm-{{ $modal }}">
            <form wire:submit="{{ $modal === 'add' ? 'create' : 'delete' }}" role="dialog" aria-modal="true" aria-labelledby="zm-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($modal === 'add')
                    <h2 id="zm-title" class="text-xl font-bold">{{ __('DNS bölgesi ekle') }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="flex flex-col gap-2"><label for="zm-z" class="text-[13px] font-semibold">{{ __('Alan adı') }}</label>
                            <input id="zm-z" wire:model="mZone" class="np-input font-mono" placeholder="ornek.com" autocomplete="off" spellcheck="false" autofocus>{!! $err('mZone') !!}</div>
                        <div class="flex flex-col gap-2"><label for="zm-ip" class="text-[13px] font-semibold">{{ __('IP adresi') }} <span class="font-normal np-muted">{{ __('(boşsa hesabın ya da sunucunun IP\'si)') }}</span></label>
                            <input id="zm-ip" wire:model="mIp" class="np-input font-mono" placeholder="{{ $status['server_ip'] ?? '' }}" autocomplete="off"></div>
                        <p class="text-[12px] np-muted">{{ __('Bölge, kayıt şablonundaki kayıtlarla (A, www, mail, MX, SPF, DMARC) oluşturulur; sonra düzenleyebilirsin.') }}</p>
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Oluştur') }}</button></div>
                @else
                    <h2 id="zm-title" class="text-xl font-bold">{{ __('Bölge silinsin mi?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{!! \App\Support\Locale::html(':z için bu sunucu artık yanıt vermez; alan adı bu sunucuyu nameserver olarak gösteriyorsa site ve e-posta çalışmaz. Kayıtlar silinmeden önce yedeklenir.', ['z' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e($target).'</span>']) !!}</p>
                    <div class="mt-4 flex flex-col gap-2"><label for="zm-c" class="text-[13px] font-semibold">{!! \App\Support\Locale::html('Onaylamak için :x yaz', ['x' => '<span class="font-mono">'.e($target).'</span>']) !!}</label>
                        <input id="zm-c" wire:model="confirm" class="np-input font-mono" autocomplete="off" spellcheck="false" autofocus>{!! $err('confirm') !!}</div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Sil') }}</button></div>
                @endif
            </form>
        </div>
    @endif
</div>
