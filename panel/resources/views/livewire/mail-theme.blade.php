@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $lbl = 'text-[13px] font-semibold';
    $seg = fn ($on) => $on ? 'background:var(--accent-soft);color:var(--accent-text);border-color:var(--accent)' : 'border-color:var(--border)';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('E-posta teması') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Panelin gönderdiği bütün e-postaların ortak görünümü: bildirimler, hesap açılışı, sipariş ve ödeme e-postaları.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist" aria-label="{{ __('Alt bilgi dili') }}">
                @foreach (\App\Support\Locale::SUPPORTED as $code => $lname)
                    <button type="button" role="tab" aria-selected="{{ $lang === $code ? 'true' : 'false' }}" wire:click="setLang('{{ $code }}')" class="rounded-[10px] px-3 py-2 text-sm font-semibold" style="{{ $lang === $code ? 'background:var(--accent-soft);color:var(--accent-text)' : '' }}">{{ $lname }}</button>
                @endforeach
            </div>
            <a href="{{ route('notifications.templates') }}" wire:navigate class="np-btn">{{ __('E-posta şablonları') }}</a>
        </div>
    </section>

    @unless ($mailReady)
        <div class="np-card flex items-center gap-3 !py-4" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="20" /></span>
            <p class="text-sm">{{ __('SMTP sunucusu henüz girilmedi; tema kaydedilir ama e-posta gitmez.') }} <a href="{{ route('notifications.settings') }}" wire:navigate class="font-semibold underline">{{ __('E-posta ayarları') }}</a></p></div>
    @endunless

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <form wire:submit="save" class="flex flex-col gap-5">
            <section class="np-card flex flex-col gap-4">
                <h2 class="text-lg font-bold">{{ __('Marka') }}</h2>
                <div class="flex flex-col gap-2"><label for="th-brand" class="{{ $lbl }}">{{ __('Marka adı') }}</label>
                    <input id="th-brand" wire:model.live.debounce.400ms="t.brand" maxlength="60" class="np-input">{!! $err('t.brand') !!}</div>
                <div class="flex flex-col gap-2"><label for="th-logo" class="{{ $lbl }}">{{ __('Logo adresi') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                    <input id="th-logo" wire:model.live.debounce.600ms="t.logo" maxlength="500" placeholder="https://ornek.com/logo.png" class="np-input font-mono text-[13px]">
                    {!! $err('t.logo') ?: '<p class="text-[12px] np-muted">'.e(__('Herkese açık bir https adresindeki PNG ya da JPG (yaklaşık 36 px yükseklikte gösterilir). Boşsa marka adı yazılır. Bazı e-posta uygulamaları görselleri alıcı izin verene kadar göstermez; o zaman marka adı görünür.')).'</p>' !!}</div>
                <label class="flex cursor-pointer items-center gap-3 rounded-xl px-3.5 py-3 text-sm" style="background:var(--surface-2)">
                    <input type="checkbox" wire:model.live="t.show_server" class="h-[18px] w-[18px]" style="accent-color:var(--accent)"> {{ __('Sunucu adını göster') }}</label>
            </section>

            <section class="np-card flex flex-col gap-4">
                <h2 class="text-lg font-bold">{{ __('Renkler ve düzen') }}</h2>
                <div class="grid gap-3 sm:grid-cols-3">
                    @foreach (['color' => __('Vurgu rengi'), 'bg' => __('Arka plan'), 'button_text' => __('Düğme ve bant yazısı')] as $k => $l)
                        <div class="flex flex-col gap-2"><label for="th-{{ $k }}" class="{{ $lbl }}">{{ $l }}</label>
                            <div class="flex gap-2">
                                <input type="color" wire:model.live="t.{{ $k }}" class="h-[46px] w-[50px] flex-none cursor-pointer rounded-[var(--radius-lg)] border p-1" style="border-color:var(--border)" aria-label="{{ $l }}">
                                <input id="th-{{ $k }}" wire:model.live.debounce.500ms="t.{{ $k }}" maxlength="7" class="np-input min-w-0 font-mono uppercase">
                            </div>{!! $err('t.'.$k) !!}</div>
                    @endforeach
                </div>
                <div class="flex flex-col gap-2"><span class="{{ $lbl }}">{{ __('Başlık') }}</span>
                    <div class="grid gap-2 sm:grid-cols-3">
                        @foreach (['bar' => __('İnce renkli çizgi'), 'band' => __('Renkli bant'), 'none' => __('Sade')] as $v => $l)
                            <button type="button" wire:click="$set('t.header', '{{ $v }}')" class="rounded-xl border px-3 py-2.5 text-[13px] font-semibold" style="{{ $seg(($t['header'] ?? 'bar') === $v) }}">{{ $l }}</button>
                        @endforeach
                    </div></div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-2"><span class="{{ $lbl }}">{{ __('Hizalama') }}</span>
                        <div class="grid grid-cols-2 gap-2">
                            @foreach (['left' => __('Sola'), 'center' => __('Ortaya')] as $v => $l)
                                <button type="button" wire:click="$set('t.align', '{{ $v }}')" class="rounded-xl border px-3 py-2.5 text-[13px] font-semibold" style="{{ $seg(($t['align'] ?? 'left') === $v) }}">{{ $l }}</button>
                            @endforeach
                        </div></div>
                    <div class="flex flex-col gap-2"><label for="th-font" class="{{ $lbl }}">{{ __('Yazı tipi') }}</label>
                        <select id="th-font" wire:model.live="t.font" class="np-input">
                            <option value="sans">{{ __('Modern (sistem yazı tipi)') }}</option>
                            <option value="serif">{{ __('Klasik (serifli)') }}</option>
                            <option value="mono">{{ __('Teknik (eş aralıklı)') }}</option>
                        </select></div>
                </div>
                <div class="flex flex-col gap-2"><label for="th-radius" class="{{ $lbl }}">{{ __('Köşe yuvarlaklığı') }} <span class="font-mono font-normal np-muted">{{ (int) ($t['radius'] ?? 14) }} px</span></label>
                    <input id="th-radius" type="range" min="0" max="24" step="2" wire:model.live="t.radius" style="accent-color:var(--accent)">{!! $err('t.radius') !!}</div>
            </section>

            <section class="np-card flex flex-col gap-3">
                <div><h2 class="text-lg font-bold">{{ __('Alt bilgi') }}</h2>
                    <p class="mt-0.5 text-[13px] np-muted">{{ __('Her e-postanın en altında görünür. Adres, iletişim bilgileri ya da yasal not yazabilirsin. {sunucu} ve {tarih} kullanılabilir. Dile göre ayrı kaydedilir (üstten dil seç).') }}</p></div>
                <x-md-editor id="th-footer" model="t.footer" :rows="5" :label="__('Alt bilgi')" :preview="$footerPreview" live />
                {!! $err('t.footer') !!}
            </section>

            <div class="flex flex-wrap items-center justify-end gap-2.5">
                <button type="button" wire:click="restoreDefault" class="np-btn mr-auto">{{ __('Varsayılan tema') }}</button>
                <button type="button" wire:click="sendTest" class="np-btn" wire:loading.attr="disabled" wire:target="sendTest" @disabled(! $mailReady)>
                    <span wire:loading.remove wire:target="sendTest">{{ __('Bana deneme gönder') }}</span><span wire:loading wire:target="sendTest">{{ __('Gönderiliyor…') }}</span></button>
                <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaydet') }}</button>
            </div>
        </form>

        <section class="flex flex-col gap-3 xl:sticky xl:top-6 xl:self-start">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-bold">{{ __('Önizleme') }}</h2>
                <select wire:model.live="sample" class="np-input !h-10 !w-auto text-[13px]" aria-label="{{ __('Örnek e-posta') }}">
                    <option value="customer_payment">{{ __('Müşteri: ödeme alındı') }}</option>
                    <option value="customer_expiring">{{ __('Müşteri: süre doluyor') }}</option>
                    <option value="admin_alert">{{ __('Yönetici bildirimi') }}</option>
                </select>
            </div>
            <div class="overflow-hidden rounded-2xl border" style="border-color:var(--border)">
                <div class="border-b px-4 py-3 text-[13px]" style="background:var(--surface);border-color:var(--border)"><span class="np-muted">{{ __('Konu:') }}</span> <span class="font-semibold">{{ $preview['subject'] }}</span></div>
                {{-- sandbox: önizlemede betik ve bağlantılar çalışmaz --}}
                <iframe sandbox="" srcdoc="{{ $preview['html'] }}" title="{{ __('E-posta önizlemesi') }}" class="block h-[600px] w-full" style="background:#f3f3f6"></iframe>
            </div>
        </section>
    </div>
</div>
