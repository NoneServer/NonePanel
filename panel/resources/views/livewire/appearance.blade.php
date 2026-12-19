@php
    // geçersiz dosyada önizleme hata vermesin (karar #101)
    try { $preview = $logo && ! $errors->has('logo') ? $logo->temporaryUrl() : null; } catch (\Throwable) { $preview = null; }
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : ''; @endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Görünüm') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Panelin adı, logosu ve vurgu rengi. Hem yönetici hem müşteri panelinde geçerli; müşterilerin paneli kendi markanla görür.') }}</p>
    </section>

    <form wire:submit="save" class="flex flex-col gap-5">
        <section class="np-card np-rise flex flex-col gap-5 !p-6">
            <h2 class="text-[16px] font-bold">{{ __('Marka') }}</h2>
            <div class="grid gap-5 lg:grid-cols-2">
                <div class="flex flex-col gap-1.5"><label for="a-name" class="text-[13px] font-semibold">{{ __('Panel adı') }}</label>
                    <input id="a-name" wire:model="name" maxlength="40" class="np-input" placeholder="NonePanel">
                    <span class="text-[12px] np-muted">{{ __('Boş bırakırsan NonePanel adı ve logosu kullanılır. Tarayıcı sekmesinde, menüde ve giriş sayfasında görünür.') }}</span>{!! $err('name') !!}</div>
                <div class="flex flex-col gap-1.5"><span class="text-[13px] font-semibold">{{ __('Logo') }}</span>
                    <div class="flex items-center gap-4">
                        @if ($preview)<img src="{{ $preview }}" alt="" class="h-14 w-14 rounded-xl object-contain" style="background:var(--surface-2)">
                        @else<x-logo :size="56" />@endif
                        <div class="flex flex-col gap-2">
                            <label class="np-btn inline-flex cursor-pointer items-center gap-2 !py-2 text-[13px]">{{ __('Logo seç') }}<input type="file" wire:model="logo" accept="image/png,image/jpeg,image/webp" class="sr-only"></label>
                            @if ($logoUrl)<button type="button" wire:click="removeLogo" class="text-left text-[12px] underline np-muted">{{ __('Logoyu kaldır') }}</button>@endif
                        </div>
                    </div>
                    <span class="text-[12px] np-muted">{{ __('Kare, PNG/JPG/WebP, en fazla 512 KB ve 1024×1024. Şeffaf arka planlı PNG önerilir.') }}</span>{!! $err('logo') !!}</div>
            </div>
            <fieldset class="flex flex-col gap-2"><legend class="mb-1 text-[13px] font-semibold">{{ __('Vurgu rengi') }}</legend>
                <div class="flex flex-wrap gap-2.5">
                    @foreach (\App\Support\Brand::ACCENTS as $k => [$l, $hex])
                        <label class="flex cursor-pointer items-center gap-2 rounded-xl border px-3 py-2 text-[13px]" style="border-color:{{ $accent === $k ? $hex : 'var(--border)' }}">
                            <input type="radio" wire:model.live="accent" value="{{ $k }}" class="sr-only"><span class="h-4 w-4 rounded-full" style="background:{{ $hex }}"></span>{{ __($l) }}</label>
                    @endforeach
                </div>
                <span class="text-[12px] np-muted">{{ __('Tüm seçenekler beyaz metinle okunaklı (erişilebilirlik ölçütü). Kaydedince her iki temada da uygulanır.') }}</span>
            </fieldset>
            <fieldset class="flex flex-col gap-2"><legend class="mb-1 text-[13px] font-semibold">{{ __('Varsayılan tema') }}</legend>
                <div class="flex gap-4 text-sm">
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" wire:model="theme" value="dark">{{ __('Koyu') }}</label>
                    <label class="flex cursor-pointer items-center gap-2"><input type="radio" wire:model="theme" value="light">{{ \App\Support\Locale::c('Açık', 'tema') }}</label>
                </div>
                <span class="text-[12px] np-muted">{{ __('Kullanıcı üstteki düğmeyle temasını değiştirmediyse bu kullanılır.') }}</span>
            </fieldset>
        </section>

        <section class="np-card np-rise flex flex-col gap-5 !p-6">
            <h2 class="text-[16px] font-bold">{{ __('Müşteri paneli') }}</h2>
            <div class="grid gap-4 lg:grid-cols-3">
                <div class="flex flex-col gap-1.5"><label for="a-se" class="text-[13px] font-semibold">{{ __('Destek e-postası') }}</label><input id="a-se" type="email" wire:model="supportEmail" class="np-input" placeholder="destek@ornek.com">{!! $err('supportEmail') !!}</div>
                <div class="flex flex-col gap-1.5"><label for="a-sp" class="text-[13px] font-semibold">{{ __('Destek telefonu') }}</label><input id="a-sp" wire:model="supportPhone" class="np-input" placeholder="+90 212 000 00 00">{!! $err('supportPhone') !!}</div>
                <div class="flex flex-col gap-1.5"><label for="a-su" class="text-[13px] font-semibold">{{ __('Destek adresi') }}</label><input id="a-su" type="url" wire:model="supportUrl" class="np-input" placeholder="https://ornek.com/destek">{!! $err('supportUrl') !!}</div>
            </div>
            <span class="-mt-2 text-[12px] np-muted">{{ __('Doldurulanlar müşteri panelinin sol alt köşesinde "Destek" başlığıyla görünür.') }}</span>
            <div class="grid gap-4 lg:grid-cols-2">
                <div class="flex flex-col gap-1.5"><label for="a-h" class="text-[13px] font-semibold">{{ __('Giriş sayfası başlığı') }}</label><input id="a-h" wire:model="headline" maxlength="80" class="np-input" placeholder="{{ __('Siten, tek panelde.') }}">{!! $err('headline') !!}</div>
                <div class="flex flex-col gap-1.5"><label for="a-t" class="text-[13px] font-semibold">{{ __('Giriş sayfası açıklaması') }}</label><input id="a-t" wire:model="text" maxlength="200" class="np-input">{!! $err('text') !!}</div>
            </div>
            <span class="-mt-2 text-[12px] np-muted">{{ __('Boş bırakırsan varsayılan metin (Türkçe/İngilizce) kullanılır. Yazdığın metin çevrilmez.') }}</span>
        </section>

        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save,logo">{{ __('Kaydet') }}</button></div>
    </form>

    <section class="np-card np-rise flex flex-col gap-4 !p-6" x-data="{ tab: 'root' }" id="menu-sirasi">
        <div>
            <h2 class="text-[16px] font-bold">{{ __('Menü sırası') }}</h2>
            <p class="mt-1 text-[13px] np-muted">{{ __('Yan menüdeki bölümlerin ve alt sayfaların sırası. Kendi menün yalnızca sana görünür; müşteri menüsü sırası, kendi sırasını belirlememiş tüm müşterilere uygulanır.') }}</p>
        </div>
        <div class="flex gap-2" role="tablist">
            <button type="button" role="tab" x-on:click="tab = 'root'" x-bind:aria-selected="tab === 'root'" class="np-btn !h-9 !py-0 text-[13px]" x-bind:class="tab === 'root' && 'np-btn-primary'">{{ __('Yönetici menüm') }}</button>
            <button type="button" role="tab" x-on:click="tab = 'cust'" x-bind:aria-selected="tab === 'cust'" class="np-btn !h-9 !py-0 text-[13px]" x-bind:class="tab === 'cust' && 'np-btn-primary'">{{ __('Müşteri menüsü (varsayılan)') }}</button>
        </div>
        <div x-show="tab === 'root'"><livewire:menu-order-editor scope="root" /></div>
        <div x-show="tab === 'cust'" x-cloak><livewire:menu-order-editor scope="customer_default" /></div>
    </section>
</div>
