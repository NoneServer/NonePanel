@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $meta = $st['meta'] ?? null;
    $active = ($st['settings']['mode'] ?? 'off') !== 'off';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Ülke engelleme') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Seçtiğin ülkelerden gelen bağlantıları engelle ya da yalnızca seçtiğin ülkelere izin ver. Yalnızca yönetim portlarını kapsarsa siteler herkese açık kalır; SSH ve panele sadece istediğin ülkelerden ulaşılır. Beyaz listedeki adresler ve yerel ağ hiç etkilenmez.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="grid gap-3 sm:grid-cols-3">
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Durum') }}</div>
            <div class="mt-1 text-lg font-bold" style="color:{{ $active ? 'var(--success)' : 'inherit' }}">{{ match ($st['settings']['mode'] ?? 'off') { 'deny' => __('Seçilenler engelli'), 'allow' => __('Yalnızca seçilenler'), default => __('Kapalı') } }}</div>
            @if ($active)<div class="text-[12px] np-muted">{{ __(':n paket düşürüldü', ['n' => number_format($st['dropped'] ?? 0, 0, ',', app()->getLocale() === 'tr' ? '.' : ',')]) }}</div>@endif</div>
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Ülke veritabanı') }}</div>
            <div class="mt-1 text-lg font-bold">{{ $meta['month'] ?? __('İndirilmedi') }}</div>
            <div class="text-[12px] np-muted">@if ($meta){{ __(':n aralık', ['n' => number_format($meta['rows'], 0, ',', app()->getLocale() === 'tr' ? '.' : ',')]) }} · @endif<button type="button" wire:click="update" wire:loading.attr="disabled" wire:target="update" class="underline">{{ __('Şimdi güncelle') }}</button></div>
            @if ($st['last_error'] ?? '')<div class="mt-1 text-[12px]" style="color:var(--accent-text)">{{ $st['last_error'] }}</div>@endif</div>
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Bağlandığın adres') }}</div>
            <div class="mt-1 font-mono text-lg font-bold">{{ $myIp }}</div>
            <div class="text-[12px] np-muted">{{ $myCountry ?: __('yerel ağ / bilinmiyor') }}</div></div>
    </section>

    <form wire:submit="save" class="np-card np-rise flex flex-col gap-5 !p-6">
        <fieldset class="flex flex-col gap-2"><legend class="mb-2 text-sm font-semibold">{{ __('Mod') }}</legend>
            @foreach (['off' => [__('Kapalı'), __('Ülkeye göre hiçbir engel yok.')], 'deny' => [__('Seçilen ülkeleri engelle'), __('Seçtiğin ülkelerden gelen bağlantılar düşürülür; diğerleri serbest.')], 'allow' => [__('Yalnızca seçilen ülkelere izin ver'), __('Seçmediğin bütün ülkeler (ve konumu bilinmeyen adresler) düşürülür. En sıkı seçenek.')]] as $k => [$t, $d])
                <label wire:key="gm-{{ $k }}" class="flex cursor-pointer items-start gap-3 rounded-xl border px-4 py-3" style="border-color:{{ $mode === $k ? 'var(--accent)' : 'var(--border)' }}"><input type="radio" wire:model.live="mode" value="{{ $k }}" class="mt-1" @checked($mode === $k)>
                    <span><span class="block text-sm font-semibold">{{ $t }}</span><span class="block text-[13px] np-muted">{{ $d }}</span></span></label>
            @endforeach
        </fieldset>

        @if ($mode !== 'off')
            <fieldset class="flex flex-col gap-2"><legend class="mb-2 text-sm font-semibold">{{ __('Kapsam') }}</legend>
                <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="scope" value="admin" class="mt-1" @checked($scope === 'admin')>
                    <span><span class="block text-sm font-semibold">{{ __('Yalnızca yönetim portları (önerilen)') }}</span><span class="block text-[13px] np-muted">{{ __('SSH, panel ve MySQL: :p. Web siteleri ve e-posta herkese açık kalır.', ['p' => implode(', ', $st['ports'] ?? [])]) }}</span></span></label>
                <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="scope" value="all" class="mt-1" @checked($scope === 'all')>
                    <span><span class="block text-sm font-semibold">{{ __('Tüm portlar') }}</span><span class="block text-[13px] np-muted">{{ __('Sunucuya o ülkelerden hiçbir yoldan ulaşılamaz; siteler de açılmaz.') }}</span></span></label>
            </fieldset>

            <div class="flex flex-col gap-3">
                <div class="text-sm font-semibold">{{ __('Ülkeler') }} <span class="np-muted">({{ count($selected) }})</span></div>
                @if ($selected)
                    <div class="flex flex-wrap gap-2">
                        @foreach ($selected as $c => $n)
                            <button type="button" wire:key="gs-{{ $c }}" wire:click="toggle('{{ $c }}')" class="np-badge np-badge-accent inline-flex items-center gap-1.5 !py-1" aria-label="{{ __(':n kaldır', ['n' => $n]) }}">{{ $n }} <span class="font-mono text-[11px] opacity-70">{{ $c }}</span> <x-icon name="x" :size="12" /></button>
                        @endforeach
                    </div>
                @endif
                <div class="relative max-w-[420px]"><span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="16" /></span>
                    <input type="search" wire:model.live.debounce.250ms="q" class="np-input !pl-9" placeholder="{{ __('Ülke ara') }}" aria-label="{{ __('Ülke ara') }}"></div>
                <div class="grid max-h-[320px] gap-1 overflow-y-auto rounded-xl border p-2 sm:grid-cols-2 lg:grid-cols-3" style="border-color:var(--border)">
                    @forelse ($list as $c => $n)
                        <label wire:key="gc-{{ $c }}" class="flex cursor-pointer items-center gap-2.5 rounded-lg px-2.5 py-1.5 text-sm hover:bg-[var(--surface-2)]"><input type="checkbox" wire:click="toggle('{{ $c }}')" @checked(in_array($c, $countries, true))>
                            <span class="min-w-0 flex-1 truncate">{{ $n }}</span><span class="font-mono text-[11px] np-muted">{{ $c }}</span></label>
                    @empty
                        <div class="col-span-full py-6 text-center text-sm np-muted">{{ $meta ? __('Eşleşen ülke yok') : __('Ülke listesi için önce veritabanını indir.') }}</div>
                    @endforelse
                </div>
            </div>
            <p class="text-[12px] np-muted">{!! \App\Support\Locale::html('Kendi adresin engellenecekse kayıt reddedilir. Farklı ülkelerden bağlanıyorsan sabit IP\'ni :link ekle.', ['link' => '<a href="'.route('security.allow').'" class="underline">'.e(__('beyaz listeye')).'</a>']) !!}</p>
        @endif

        <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="autoUpdate" class="mt-1" @checked($autoUpdate)>
            <span><span class="block text-sm font-semibold">{{ __('Ülke veritabanını her ay otomatik güncelle') }}</span><span class="block text-[13px] np-muted">{{ __('Otomatik engelleme olaylarındaki ülke bilgisi de bu veritabanından gelir.') }}</span></span></label>
        {!! $err('save') !!}
        <div class="flex items-center justify-between gap-3">
            <a href="https://db-ip.com" target="_blank" rel="noopener" class="text-[12px] np-muted underline">IP Geolocation by DB-IP</a>
            <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaydet') }}</button>
        </div>
    </form>
</div>
