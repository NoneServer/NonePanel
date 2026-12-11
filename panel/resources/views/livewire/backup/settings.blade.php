@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $hb = fn ($n) => number_format(((int) $n) / 1073741824, 1, ',', '.').' GB';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <a href="{{ route('backup.index') }}" wire:navigate class="text-[13px] np-muted underline">{{ __('Yedekler') }}</a>
        <h1 class="mt-1 text-[30px] font-bold tracking-[-0.6px]">{{ __('Yedekleme ayarları') }}</h1>
        <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Sunucu içi yedek: her gün belirlediğin saatte, her hesap için ayrı bir .tar.gz arşivi alınır (CWP\'deki gibi). Kaç günlük, haftalık ve aylık kopya tutulacağını sen belirlersin; eskileri kendiliğinden silinir.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <form wire:submit="save" class="np-card np-rise flex flex-col gap-6 !p-6">
        <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model.live="local" class="mt-1" @checked($local)>
            <span><span class="block text-sm font-semibold">{{ __('Her gün otomatik yedek al') }}</span><span class="block text-[13px] np-muted">{{ __('Kapalıyken yalnızca elle yedek alınır.') }}</span></span></label>

        <div class="grid gap-4 sm:grid-cols-2">
            <div class="flex flex-col gap-2"><label for="bs-dir" class="text-[13px] font-semibold">{{ __('Yedek dizini') }}</label>
                <input id="bs-dir" wire:model="dir" class="np-input font-mono" spellcheck="false">
                <p class="text-[12px] np-muted">{{ __('Boş: :free / :total', ['free' => $hb($st['disk']['free'] ?? 0), 'total' => $hb($st['disk']['total'] ?? 0)]) }}@if ($st['same_disk'] ?? false) · <span style="color:var(--warning)">{{ __('hesaplarla aynı disk') }}</span>@endif</p></div>
            <div class="flex flex-col gap-2"><label for="bs-time" class="text-[13px] font-semibold">{{ __('Saat') }}</label>
                <input id="bs-time" type="time" wire:model="time" class="np-input max-w-[160px] font-mono">
                <p class="text-[12px] np-muted">{{ __('Sunucu saatiyle (şu an :now). Gece, sitelerin en sakin olduğu saat önerilir.', ['now' => \Illuminate\Support\Str::after($st['now'] ?? '', ' ')]) }}</p></div>
        </div>

        <fieldset class="flex flex-col gap-2"><legend class="mb-2 text-sm font-semibold">{{ __('Saklama') }}</legend>
            <div class="grid gap-3 sm:grid-cols-3">
                @foreach (['keepDaily' => [__('Günlük kopya'), 90], 'keepWeekly' => [__('Haftalık kopya'), 52], 'keepMonthly' => [__('Aylık kopya'), 36]] as $k => [$l, $max])
                    <div class="flex flex-col gap-1.5"><label for="bs-{{ $k }}" class="text-[12px] font-semibold np-muted">{{ $l }}</label>
                        <input id="bs-{{ $k }}" type="number" min="0" max="{{ $max }}" wire:model="{{ $k }}" class="np-input font-mono"></div>
                @endforeach
            </div>
            <p class="text-[12px] np-muted">{{ __('Örnek: 7 + 4 + 3 = son 7 gün, son 4 hafta ve son 3 ay; bir hafta ya da bir ay mantığında. Aynı yedek birden fazla sayılabilir, disk o kadar dolmaz.') }}</p>
        </fieldset>

        <fieldset class="flex flex-col gap-2.5"><legend class="mb-2 text-sm font-semibold">{{ __('Neler yedeklensin') }}</legend>
            <label class="flex cursor-pointer items-center gap-3"><input type="checkbox" wire:model="files" @checked($files)><span class="text-sm">{{ __('Dosyalar (ana dizin; tmp hariç)') }}</span></label>
            <label class="flex cursor-pointer items-center gap-3"><input type="checkbox" wire:model="databases" @checked($databases)><span class="text-sm">{{ __('Veritabanları ve veritabanı kullanıcıları') }}</span></label>
            <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="server" class="mt-0.5" @checked($server)><span class="text-sm">{{ __('Sunucu ayarları (panel veritabanı, DNS, güvenlik duvarı, sertifikalar)') }}<span class="block text-[12px] np-muted">{{ __('Sunucu tamamen giderse yeni sunucuya taşımak için gerekir; içinde gizli anahtarlar var, dizin yalnızca root\'a açıktır.') }}</span></span></label>
            <p class="text-[12px] np-muted">{{ __('DNS kayıtları her hesap arşivine her zaman eklenir.') }}</p>
        </fieldset>

        <fieldset class="flex flex-col gap-2"><legend class="mb-2 text-sm font-semibold">{{ __('Sunucu yedeğine dahil hesaplar') }} <span class="np-muted">({{ count($included) }}/{{ count($st['accounts'] ?? []) }})</span></legend>
            <div class="grid max-h-[260px] gap-1 overflow-y-auto rounded-xl border p-2 sm:grid-cols-2 lg:grid-cols-3" style="border-color:var(--border)">
                @forelse ($st['accounts'] ?? [] as $a)
                    <label wire:key="bi-{{ $a }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-2.5 py-1.5 text-sm"><input type="checkbox" wire:model="included" value="{{ $a }}"><span class="font-mono">{{ $a }}</span></label>
                @empty
                    <div class="col-span-full py-4 text-center text-sm np-muted">{{ __('Henüz hesap yok') }}</div>
                @endforelse
            </div>
            <p class="text-[12px] np-muted">{{ __('İşareti kaldırılan hesap otomatik yedeğe girmez (elle yine yedeklenebilir). Yeni hesaplar kendiliğinden dahildir.') }}</p>
        </fieldset>

        {!! $err('save') !!}
        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button></div>
    </form>
</div>
