<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Sunucu adı') }}</h1>
        <p class="mt-1.5 text-[15px] np-muted">{{ __('Sunucunun tam adı (hostname). E-posta gönderiminde ve sunucu sertifikalarında kullanılır.') }}</p>
    </section>

    <section class="grid items-start gap-4 lg:grid-cols-[minmax(0,1fr)_380px]">
        <form wire:submit="ask" class="np-card flex flex-col gap-4">
            <div class="np-tile"><div class="text-[12px] np-muted">{{ __('Şu anki ad') }}</div><div class="mt-1 font-mono text-lg font-semibold">{{ $current }}</div></div>
            <div class="flex flex-col gap-2">
                <label for="hn" class="text-[13px] font-semibold">{{ __('Yeni ad') }}</label>
                <input id="hn" wire:model="hostname" class="np-input font-mono" autocomplete="off" autocapitalize="off" spellcheck="false" placeholder="{{ __('sunucu1.ornek.com') }}">
                @error('hostname')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else<p class="text-[12px] np-muted">{{ __('Alan adının kendisini değil, altında bir ad kullan (ör. sunucu1.ornek.com). Bu ad için DNS\'te sunucunun IP\'sini gösteren bir A kaydı olmalı.') }}</p>@enderror
            </div>
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary">{{ __('Değiştir…') }}</button></div>
        </form>
        <aside class="np-card flex flex-col gap-3">
            <h2 class="text-lg font-bold">{{ __('DNS kontrolü') }}</h2>
            @if ($dns['resolves'])
                <p class="flex items-start gap-2 text-sm"><span style="color:var(--success)"><x-icon name="shield" :size="18" /></span><span><span class="font-mono">{{ $current }}</span> {{ __('çözülüyor:') }} <span class="font-mono">{{ implode(', ', $dns['ips']) }}</span></span></p>
            @else
                <p class="flex items-start gap-2 text-sm"><span style="color:var(--warning)"><x-icon name="alert" :size="18" /></span><span><span class="font-mono">{{ $current }}</span> {{ __('DNS\'te çözülmüyor. E-posta gönderimi için A kaydı ve IP\'nin ters DNS (PTR) kaydı bu adı göstermeli.') }}</span></p>
            @endif
        </aside>
    </section>

    @if ($confirming)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirming', false)" wire:key="hn-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="hn-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="hn-title" class="text-xl font-bold">{{ __('Sunucu adı değiştirilsin mi?') }}</h2>
                <p class="mt-2 text-sm np-muted"><span class="font-mono">{{ $current }}</span> → <span class="font-mono font-semibold" style="color:var(--text)">{{ $hostname }}</span></p>
                <ul class="mt-4 flex list-disc flex-col gap-1.5 pl-5 text-sm np-muted">
                    <li>{{ __('DNS\'te bu ad için sunucunun IP\'sini gösteren A kaydı olmalı.') }}</li>
                    <li>{{ __('E-posta kurulduğunda IP\'nin ters DNS (PTR) kaydı da bu adı göstermeli.') }}</li>
                    <li>{{ __('Panel sertifikası IP adresiyle çalıştığı için panele erişim etkilenmez.') }}</li>
                </ul>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('confirming', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="save" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Değiştir') }}</button></div>
            </div>
        </div>
    @endif
</div>
