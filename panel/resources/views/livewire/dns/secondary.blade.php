@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('İkincil DNS') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Bölgelerin bir kopyası başka bir DNS sunucusunda tutulursa bu sunucu kapandığında da alan adları çözülmeye devam eder. Burada yazdığın sunucular bölgeleri buradan çekebilir (aktarım) ve her değişiklikte haberdar edilir.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <form wire:submit="save" class="flex flex-col gap-5">
        <section class="np-card flex flex-col gap-4 !p-6">
            <h2 class="text-[15px] font-bold">{{ __('İkincil sunucular') }}</h2>
            @forelse ($servers as $i => $s)
                <div wire:key="sec-{{ $i }}" class="grid items-end gap-3 sm:grid-cols-[220px_minmax(0,1fr)_auto]">
                    <div class="flex flex-col gap-2"><label for="sec-ip-{{ $i }}" class="text-[13px] font-semibold">{{ __('IP adresi') }}</label>
                        <input id="sec-ip-{{ $i }}" wire:model="servers.{{ $i }}.ip" class="np-input font-mono" placeholder="203.0.113.53" autocomplete="off"></div>
                    <div class="flex flex-col gap-2"><label for="sec-n-{{ $i }}" class="text-[13px] font-semibold">{{ __('Not') }}</label>
                        <input id="sec-n-{{ $i }}" wire:model="servers.{{ $i }}.note" class="np-input" maxlength="120" placeholder="{{ __('ör. ns3 — ikinci sunucu') }}"></div>
                    <button type="button" wire:click="remove({{ $i }})" class="grid h-11 w-11 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __('Kaldır') }}"><x-icon name="trash" :size="16" /></button>
                </div>
            @empty
                <p class="text-sm np-muted">{{ __('İkincil sunucu yok; bölgeler yalnızca bu sunucuda.') }}</p>
            @endforelse
            <div><button type="button" wire:click="add" class="np-btn inline-flex items-center gap-2 !py-2 text-[13px]" @disabled(count($servers) >= 6)><x-icon name="plus" :size="14" />{{ __('Sunucu ekle') }}</button></div>
        </section>

        <section class="np-card !p-6 text-[13px]">
            <div class="font-semibold">{{ __('İkincil sunucuda yapılacaklar') }}</div>
            <ol class="mt-1.5 list-decimal space-y-1 pl-5 np-muted">
                <li>{!! \App\Support\Locale::html('Her alan adını "slave / secondary" olarak ekle; birincil (master) sunucu: :ip', ['ip' => '<span class="font-mono" style="color:var(--text)">'.e($serverIp).'</span>']) !!}</li>
                <li>{{ __('İkincil sunucu bu sunucunun 53/TCP portuna ulaşabilmeli (açık).') }}</li>
                <li>{{ __('İkincil sunucunun adını (ör. ns3.ornek.com) Nameserver ayarlarına ekle; alan adı firmasında da nameserver olarak yaz.') }}</li>
            </ol>
            <p class="mt-2 np-muted">{{ __('Yeni bölgeler ikincil sunuculara kendiliğinden açılır. Aktarım yalnızca yazdığın IP\'lere izinlidir.') }}</p>
        </section>
        {!! $err('save') !!}
        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ __('Kaydet ve uygula') }}</span><span wire:loading wire:target="save">{{ __('Uygulanıyor…') }}</span></button></div>
    </form>
</div>
