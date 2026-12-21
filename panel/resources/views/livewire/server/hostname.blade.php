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

    {{-- Panel sertifikası (#119) --}}
    @php
        $pcc = $pc['cert'] ?? ['type' => 'self'];
        $acme = ($pcc['type'] ?? '') === 'acme';
        $cur = $pc['current'] ?? null;
        $stale = $acme && $cur && ! in_array($current, $cur['names'] ?? [], true);
    @endphp
    <section class="np-card flex flex-col gap-4" wire:key="panel-cert">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-lg font-bold">{{ __('Panel sertifikası') }}</h2>
                <p class="mt-1 max-w-[720px] text-[13px] np-muted">{{ __('Panelin (4643) ve müşteri panelinin (4644) adresi için sertifika. Let\'s Encrypt sertifikası alınınca panel sunucu adıyla tarayıcı uyarısı olmadan açılır; GitHub webhook\'ları ve MCP istemcileri de sorunsuz bağlanır. FTP aynı sertifikayı kullanır. Süresi dolmadan kendiliğinden yenilenir.') }}</p>
            </div>
            @if ($acme)
                <span class="np-badge np-badge-ok">{{ __('Let\'s Encrypt') }}</span>
            @elseif (($pcc['type'] ?? '') === 'custom')
                <span class="np-badge np-badge-ok">{{ __('Kendi sertifikan') }}</span>
            @else
                <span class="np-badge np-badge-off">{{ __('Kurulum sertifikası') }}</span>
            @endif
        </div>
        @if (! empty($pc['error']))
            <p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $pc['error'] }}</p>
        @else
            <div class="grid gap-3 sm:grid-cols-3">
                <div class="np-tile"><div class="text-[12px] np-muted">{{ __('Adres') }}</div><div class="mt-1 break-all font-mono text-[14px] font-semibold">https://{{ $current }}:4643</div></div>
                <div class="np-tile"><div class="text-[12px] np-muted">{{ __('Veren') }}</div><div class="mt-1 text-[14px] font-semibold">{{ $cur['issuer'] ?? '—' }}</div></div>
                <div class="np-tile"><div class="text-[12px] np-muted">{{ __('Geçerlilik') }}</div><div class="mt-1 text-[14px] font-semibold">{{ ! empty($cur['not_after']) ? \Carbon\Carbon::parse($cur['not_after'])->translatedFormat('j F Y') : '—' }}</div></div>
            </div>
            @if ($stale)
                <p class="text-[13px] font-semibold" style="color:var(--warning)" role="alert">{{ __('Sertifika eski sunucu adı için alınmış; yeni ad için yeniden al.') }}</p>
            @endif
            @if (! empty($pcc['last_error']))
                <p class="text-[13px]" style="color:var(--accent-text)" role="alert">{{ __('Son deneme') }}: {{ $pcc['last_error'] }}</p>
            @endif
            @php $dnsBlock = ($pc['dns_required'] ?? true) && ! ($pc['dns_ok'] ?? false); @endphp
            @if ($dnsBlock)
                <p class="text-[13px] np-muted">{{ __('Önce sunucu adının A kaydı bu sunucunun IP\'sini göstermeli ve 80 portu açık olmalı; doğrulama bu porttan yapılır.') }}</p>
            @endif
            <div class="flex flex-wrap justify-end gap-2.5">
                @if ($acme || ($pcc['type'] ?? '') === 'custom')
                    <button type="button" wire:click="$set('confirmReset', true)" class="np-btn">{{ __('Kurulum sertifikasına dön') }}</button>
                @endif
                <button type="button" x-data x-on:click="$dispatch('ssl-own-open')" class="np-btn">{{ __('Kendi sertifikanı kur') }}</button>
                <button type="button" wire:click="issueCert" wire:loading.attr="disabled" wire:target="issueCert" class="np-btn np-btn-primary" @disabled($dnsBlock)>
                    <span wire:loading.remove wire:target="issueCert">{{ $acme ? __('Şimdi yenile') : __('Let\'s Encrypt sertifikası al') }}</span>
                    <span wire:loading wire:target="issueCert">{{ __('Alınıyor… (1 dakikayı bulabilir)') }}</span>
                </button>
            </div>
        @endif
    </section>

    @if ($confirmReset)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirmReset', false)" wire:key="pc-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="pc-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="pc-title" class="text-xl font-bold">{{ __('Kurulum sertifikasına dönülsün mü?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Panel yeniden kurulumda üretilen sertifikayı kullanır; tarayıcılar uyarı gösterir. Let\'s Encrypt sertifikası artık yenilenmez.') }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('confirmReset', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="resetCert" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Dön') }}</button></div>
            </div>
        </div>
    @endif

    @if ($confirming)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirming', false)" wire:key="hn-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="hn-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="hn-title" class="text-xl font-bold">{{ __('Sunucu adı değiştirilsin mi?') }}</h2>
                <p class="mt-2 text-sm np-muted"><span class="font-mono">{{ $current }}</span> → <span class="font-mono font-semibold" style="color:var(--text)">{{ $hostname }}</span></p>
                <ul class="mt-4 flex list-disc flex-col gap-1.5 pl-5 text-sm np-muted">
                    <li>{{ __('DNS\'te bu ad için sunucunun IP\'sini gösteren A kaydı olmalı.') }}</li>
                    <li>{{ __('E-posta kurulduğunda IP\'nin ters DNS (PTR) kaydı da bu adı göstermeli.') }}</li>
                    <li>{{ __('Panel sertifikası IP adresiyle çalıştığı için panele erişim etkilenmez.') }}</li>
                    @if (($pc['cert']['type'] ?? '') === 'acme')<li>{{ __('Panelin Let\'s Encrypt sertifikası eski ad içindir; ad değişince aşağıdan yeniden al.') }}</li>@endif
                </ul>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('confirming', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="save" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Değiştir') }}</button></div>
            </div>
        </div>
    @endif
    <livewire:ssl-custom scope="panel" />
</div>
