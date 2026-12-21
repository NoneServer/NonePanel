@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $switch = fn ($model, $on, $label) => '<button type="button" role="switch" aria-checked="'.($on ? 'true' : 'false').'" aria-label="'.e($label).'" wire:click="$toggle(\''.$model.'\')" class="relative h-6 w-11 flex-none rounded-full transition" style="background:'.($on ? 'var(--success)' : 'var(--surface-3, var(--border))').'"><span class="absolute top-0.5 h-5 w-5 rounded-full bg-white transition-all" style="left:'.($on ? '22px' : '2px').'"></span></button>';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Web sunucusu kuralları') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Alan adı başına nginx ayarları. Kaydetmeden önce nginx yapılandırmayı dener; kabul etmezse hiçbir şey değişmez.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-wrap items-center gap-3">
        <select wire:model.live="host" class="np-input sm:!w-auto sm:min-w-[320px]" aria-label="{{ __('Alan adı') }}">
            @foreach ($hosts->groupBy('username') as $u => $hs)
                <optgroup label="{{ $u }}">@foreach ($hs as $h)<option value="{{ $h['name'] }}" @selected($host === $h['name'])>{{ $h['name'] }}{{ $h['set'] ? ' ●' : '' }}</option>@endforeach</optgroup>
            @endforeach
        </select>
        @if ($acc)<span class="text-[13px] np-muted">{{ __('Hesap') }}: <strong style="color:var(--text)">{{ $acc['username'] }}</strong> · {{ __('● kuralı olan alan adları') }}</span>@endif
    </section>

    @if ($host)
        <form wire:submit="save" class="flex flex-col gap-5">
            <section class="np-card flex flex-col gap-4">
                <h2 class="text-lg font-bold">{{ __('Hazır ayarlar') }}</h2>
                @foreach ([
                    ['staticCache', $staticCache, __('Statik dosya önbelleği'), __('Resim, CSS, JS ve yazı tiplerini tarayıcı 30 gün önbellekte tutar; sayfalar daha hızlı açılır. Dosyayı değiştirince adını değiştirmen (ör. stil.css?v=2) gerekebilir.')],
                    ['securityHeaders', $securityHeaders, __('Güvenlik başlıkları'), __('Sitenin başka sitelerde çerçeve (iframe) içinde açılmasını ve dosya türü tahminini engeller, yönlendiren adres bilgisini sınırlar.')],
                    ['blockXmlrpc', $blockXmlrpc, __('xmlrpc.php engeli (WordPress)'), __('Kaba kuvvet ve DDoS saldırılarında sık kullanılan xmlrpc.php kapatılır. Jetpack ya da mobil uygulama kullanıyorsan açma.')],
                ] as [$m, $on, $t, $h])
                    <div class="flex items-start gap-3.5">{!! $switch($m, $on, $t) !!}<div><div class="text-sm font-semibold">{{ $t }}</div><div class="mt-0.5 text-[13px] np-muted">{{ $h }}</div></div></div>
                @endforeach
                <div class="grid gap-4 border-t pt-4 sm:grid-cols-2" style="border-color:var(--border)">
                    <div class="flex flex-col gap-2">
                        <label for="wr-up" class="text-[13px] font-semibold">{{ __('Yükleme sınırı (MB)') }}</label>
                        <input id="wr-up" type="number" min="1" max="2048" wire:model.live.debounce.400ms="uploadMb" value="{{ $uploadMb }}" class="np-input" placeholder="64">
                        <p class="text-[12px] np-muted">{{ __('Boş = 64 MB. PHP\'nin upload_max_filesize ve post_max_size ayarları da en az bu kadar olmalı (PHP → php.ini ayarları).') }}</p>
                        {!! $err('uploadMb') !!}
                    </div>
                    <div class="flex flex-col gap-2">
                        <label for="wr-ip" class="text-[13px] font-semibold">{{ __('Engellenen IP\'ler') }}</label>
                        <textarea id="wr-ip" rows="3" wire:model.live.debounce.400ms="denyIps" class="np-input !h-auto py-2.5 font-mono text-[13px]" placeholder="203.0.113.7&#10;198.51.100.0/24" spellcheck="false">{{ $denyIps }}</textarea>
                        <p class="text-[12px] np-muted">{{ __('Her satıra bir IP ya da ağ (CIDR). Bu adreslerden gelen istekler 403 alır.') }}</p>
                        {!! $err('denyIps') !!}
                    </div>
                </div>
            </section>

            <section class="np-card flex flex-col gap-3">
                <div>
                    <h2 class="text-lg font-bold">{{ __('Özel kurallar (nginx)') }}</h2>
                    <p class="mt-1 text-[13px] np-muted">{{ __('Sitenin server bloğuna eklenir; .htaccess yerine geçer. Ör. eski adresler için rewrite, bir klasörü IP\'ye kapatma, ek başlıklar.') }}</p>
                </div>
                <textarea rows="9" wire:model.live.debounce.400ms="custom" class="np-input !h-auto py-3 font-mono text-[13px] leading-relaxed" spellcheck="false" aria-label="{{ __('Özel kurallar (nginx)') }}" placeholder="location /admin {&#10;    allow 203.0.113.7;&#10;    deny all;&#10;}&#10;rewrite ^/old-page$ /new-page permanent;">{{ $custom }}</textarea>
                {!! $err('custom') !!}
                <p class="flex items-start gap-2 rounded-xl px-3.5 py-2.5 text-[12px]" style="background:var(--surface-2)"><span class="mt-px np-muted"><x-icon name="shield" :size="15" /></span><span class="np-muted">{{ __('Güvenlik için kullanılamayanlar: include, root, alias, *_pass (proxy_pass, fastcgi_pass…), unix soketleri, ssl_*, günlük dosyası yolları, lua/perl/js modülleri.') }}</span></p>
            </section>

            <div class="np-savebar sticky bottom-4 z-10 flex flex-wrap items-center justify-end gap-2.5 rounded-2xl border px-4 py-3" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)">
                @if ($dirty)<span class="mr-auto rounded-full px-3 py-1 text-[13px] font-semibold" style="background:var(--warning-soft);color:var(--warning)">{{ __('Kaydedilmemiş değişiklik var') }}</span>@endif
                <button type="button" wire:click="revert" class="np-btn" @disabled(! $dirty)>{{ __('Değişiklikleri at') }}</button>
                <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save"><span wire:loading.remove wire:target="save">{{ __('Kaydet ve uygula') }}</span><span wire:loading wire:target="save">{{ __('Uygulanıyor…') }}</span></button>
            </div>
        </form>
    @else
        <div class="np-card py-12 text-center text-sm np-muted">{{ __('Henüz hesap yok.') }}</div>
    @endif
</div>
