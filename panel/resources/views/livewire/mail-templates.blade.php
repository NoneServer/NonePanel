@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $c = $catalog[$key];
@endphp
<div class="flex flex-col gap-6" x-data="{
        target: 'body',
        insert(v) {
            const el = this.$refs[this.target]; if (!el) return;
            const s = el.selectionStart ?? el.value.length, e = el.selectionEnd ?? s, t = '{' + v + '}';
            el.value = el.value.slice(0, s) + t + el.value.slice(e);
            el.dispatchEvent(new Event('input', { bubbles: true }));
            el.focus(); el.setSelectionRange(s + t.length, s + t.length);
        }
    }">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('E-posta şablonları') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Bildirim e-postalarının konusu, metni ve görünümü. Tüm e-postalar aynı tasarımı kullanır.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
        <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist" aria-label="{{ __('Şablon dili') }}">
            @foreach (\App\Support\Locale::SUPPORTED as $code => $lname)
                <button type="button" role="tab" aria-selected="{{ $lang === $code ? 'true' : 'false' }}" wire:click="setLang('{{ $code }}')" class="rounded-[10px] px-3 py-2 text-sm font-semibold" style="{{ $lang === $code ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ $lname }}</button>
            @endforeach
        </div>
        <a href="{{ route('notifications.settings') }}" wire:navigate class="np-btn inline-flex items-center gap-2"><x-icon name="cog" :size="17" />{{ __('E-posta ayarları') }}</a>
        </div>
    </section>

    @unless ($mailReady)
        <div class="np-card flex items-center gap-3 !py-4" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="20" /></span>
            <p class="text-sm">{{ __('SMTP sunucusu henüz girilmedi; şablonları düzenleyebilirsin ama e-posta gitmez.') }} <a href="{{ route('notifications.settings') }}" wire:navigate class="font-semibold underline">{{ __('E-posta ayarlarına git') }}</a></p></div>
    @endunless

    <section class="grid gap-3 md:grid-cols-3" role="tablist" aria-label="{{ __('Şablonlar') }}">
        @foreach ($catalog as $k => [$name, $desc, $to])
            <button type="button" role="tab" aria-selected="{{ $key === $k ? 'true' : 'false' }}" wire:click="pick('{{ $k }}')"
                class="np-card np-rise !p-4 text-left transition-colors" style="{{ $key === $k ? 'border-color:var(--accent);background:var(--accent-soft)' : '' }}">
                <div class="flex items-center justify-between gap-2"><span class="font-bold">{{ __($name) }}</span>
                    @if ($custom[$k])<span class="np-badge np-badge-accent">{{ __('düzenlendi') }}</span>@endif</div>
                <p class="mt-1 text-[13px] np-muted">{{ __($desc) }}</p>
                <p class="mt-2 text-[12px] font-semibold np-muted">{{ __('Kime') }}: {{ __($to) }}</p>
            </button>
        @endforeach
    </section>

    <div class="grid gap-6 xl:grid-cols-[minmax(0,1fr)_minmax(0,1fr)]">
        <form wire:submit="save" class="flex flex-col gap-5">
            <section class="np-card flex flex-col gap-4">
                <h2 class="text-lg font-bold">{{ __($c[0]) }}</h2>
                <div class="flex flex-col gap-2">
                    <label for="mt-subject" class="text-[13px] font-semibold">{{ __('Konu') }}</label>
                    <input id="mt-subject" x-ref="subject" x-on:focus="target = 'subject'" wire:model.live.debounce.400ms="tpl.subject" value="{{ $tpl['subject'] }}" maxlength="200" class="np-input">
                    {!! $err('tpl.subject') !!}
                </div>
                <div class="flex flex-col gap-2">
                    <label for="mt-body" class="text-[13px] font-semibold">{{ __('Metin') }}</label>
                    <textarea id="mt-body" x-ref="body" x-on:focus="target = 'body'" wire:model.live.debounce.400ms="tpl.body" rows="9" maxlength="5000" class="np-input !h-auto py-3 text-[15px] leading-relaxed">{{ $tpl['body'] }}</textarea>
                    {!! $err('tpl.body') ?: '<p class="text-[12px] np-muted">'.e(__('Düz metin yazılır; boş satır yeni paragraf başlatır. HTML kullanılamaz, tasarım otomatik uygulanır.')).'</p>' !!}
                </div>
                @if ($key === 'admin_alert')
                    <div class="flex flex-col gap-2">
                        <label for="mt-btn" class="text-[13px] font-semibold">{{ __('Düğme yazısı') }} <span class="font-normal np-muted">{{ __('(boş bırakılırsa düğme gösterilmez)') }}</span></label>
                        <input id="mt-btn" x-ref="button" x-on:focus="target = 'button'" wire:model.live.debounce.400ms="tpl.button" value="{{ $tpl['button'] }}" maxlength="40" class="np-input">
                        {!! $err('tpl.button') !!}
                    </div>
                @endif
                <div>
                    <p class="mb-2 text-[13px] font-semibold">{{ __('Değişkenler') }} <span class="font-normal np-muted">{{ __('— tıkla, imlecin olduğu yere eklensin') }}</span></p>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach ($vars as $v => $label)
                            <button type="button" x-on:mousedown.prevent x-on:click="insert('{{ $v }}')" class="rounded-lg border px-2.5 py-1.5 text-left text-[12px]" style="border-color:var(--border);background:var(--surface-2)" title="{{ __($label) }}">
                                <span class="font-mono font-semibold">{{ '{'.$v.'}' }}</span> <span class="np-muted">{{ __($label) }}</span></button>
                        @endforeach
                    </div>
                </div>
            </section>

            <section class="np-card flex flex-col gap-4">
                <div><h2 class="text-lg font-bold">{{ __('Ortak görünüm') }}</h2><p class="mt-0.5 text-[13px] np-muted">{{ __('Tüm şablonlarda kullanılır.') }}</p></div>
                <div class="grid gap-3 sm:grid-cols-2">
                    <div class="flex flex-col gap-2"><label for="mt-brand" class="text-[13px] font-semibold">{{ __('Marka adı') }}</label>
                        <input id="mt-brand" wire:model.live.debounce.400ms="layout.brand" value="{{ $layout['brand'] }}" maxlength="60" class="np-input">{!! $err('layout.brand') !!}</div>
                    <div class="flex flex-col gap-2"><label for="mt-color" class="text-[13px] font-semibold">{{ __('Vurgu rengi') }}</label>
                        <div class="flex gap-2">
                            <input type="color" wire:model.live="layout.color" value="{{ $layout['color'] }}" class="h-[50px] w-[58px] flex-none cursor-pointer rounded-[var(--radius-lg)] border p-1" style="border-color:var(--border);background:var(--surface-2)" aria-label="{{ __('Renk seç') }}">
                            <input id="mt-color" wire:model.live.debounce.500ms="layout.color" value="{{ $layout['color'] }}" maxlength="7" class="np-input font-mono uppercase">
                        </div>{!! $err('layout.color') !!}</div>
                </div>
                <div class="flex flex-col gap-2"><label for="mt-footer" class="text-[13px] font-semibold">{{ __('Alt bilgi') }}</label>
                    <input id="mt-footer" wire:model.live.debounce.400ms="layout.footer" value="{{ $layout['footer'] }}" maxlength="300" class="np-input">
                    {!! $err('layout.footer') ?: '<p class="text-[12px] np-muted">'.e(__('{sunucu} ve {tarih} kullanılabilir.')).'</p>' !!}</div>
                <label class="flex cursor-pointer items-center gap-3 rounded-xl px-3.5 py-3 text-sm" style="background:var(--surface-2)">
                    <input type="checkbox" wire:model.live="layout.show_server" class="h-[18px] w-[18px]" style="accent-color:var(--accent)" @checked($layout['show_server'])>
                    {{ __('Sunucu adını başlıkta göster') }}
                </label>
            </section>

            <div class="flex flex-wrap items-center justify-end gap-2.5">
                @if ($dirty)<span class="mr-auto text-[13px] font-semibold" style="color:var(--warning)">{{ __('Kaydedilmemiş değişiklik var') }}</span>@endif
                @if ($custom[$key])<button type="button" wire:click="$set('askReset', true)" class="np-btn">{{ __('Varsayılana dön') }}</button>@endif
                <button type="button" wire:click="sendTest" class="np-btn" wire:loading.attr="disabled" wire:target="sendTest" @disabled(! $mailReady)>
                    <span wire:loading.remove wire:target="sendTest">{{ __('Bana deneme gönder') }}</span><span wire:loading wire:target="sendTest">{{ __('Gönderiliyor…') }}</span></button>
                <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaydet') }}</button>
            </div>
        </form>

        <section class="flex flex-col gap-3 xl:sticky xl:top-6 xl:self-start">
            <div class="flex items-center justify-between gap-3">
                <h2 class="text-lg font-bold">{{ __('Önizleme') }}</h2>
                <span class="text-[12px] np-muted">{{ __('örnek değerlerle') }}</span>
            </div>
            <div class="overflow-hidden rounded-2xl border" style="border-color:var(--border)">
                <div class="flex flex-col gap-0.5 border-b px-4 py-3 text-[13px]" style="background:var(--surface);border-color:var(--border)">
                    <div><span class="np-muted">{{ __('Konu:') }}</span> <span class="font-semibold">{{ $preview['subject'] }}</span></div>
                    <div class="np-muted">{{ __('Kime') }}: {{ __($c[2]) }}</div>
                </div>
                {{-- sandbox: önizlemede betik ve bağlantılar çalışmaz --}}
                <iframe sandbox="" srcdoc="{{ $preview['html'] }}" title="{{ __('E-posta önizlemesi') }}" class="block h-[560px] w-full" style="background:#f3f3f6"></iframe>
            </div>
        </section>
    </div>

    @if ($pendingKey)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.set('pendingKey', null)" wire:key="mt-pending">
            <div role="dialog" aria-modal="true" aria-labelledby="mtp-title" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="mtp-title" class="text-xl font-bold">{{ __('Kaydedilmemiş değişiklik var') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('“:t” şablonunda yaptığın değişiklikler kaydedilmedi. Başka şablona geçersen kaybolur.', ['t' => __($c[0])]) }}</p>
                <div class="mt-6 flex flex-wrap justify-end gap-2.5"><button type="button" wire:click="$set('pendingKey', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="pick('{{ $pendingKey }}', true)" class="np-btn">{{ __('Kaydetmeden geç') }}</button>
                    <button type="button" wire:click="saveAndPick" class="np-btn np-btn-primary">{{ __('Kaydet ve geç') }}</button></div>
            </div>
        </div>
    @endif

    @if ($askReset)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.set('askReset', false)" wire:key="mt-reset">
            <div role="dialog" aria-modal="true" aria-labelledby="mtr-title" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="mtr-title" class="text-xl font-bold">{{ __('Varsayılana dönülsün mü?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('“:t” şablonunun konu ve metni ilk haline döner. Ortak görünüm değişmez.', ['t' => __($c[0])]) }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('askReset', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="restoreDefault" class="np-btn np-btn-primary">{{ __('Varsayılana dön') }}</button></div>
            </div>
        </div>
    @endif
</div>
