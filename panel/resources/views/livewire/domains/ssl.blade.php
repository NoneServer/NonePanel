@php
    $S = \App\Livewire\Domains\Ssl::class;
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $envs = ['production' => [__('Let\'s Encrypt'), __('Gerçek, tarayıcıların güvendiği ücretsiz sertifika.')], 'staging' => [__('Let\'s Encrypt test ortamı'), __('Denemeler için; tarayıcı güvenmez ama hız sınırı yok.')], 'custom' => [__('Özel ACME sunucusu'), __('Kurum içi CA ya da başka bir sağlayıcı.')]];
    $cur = collect($rows)->firstWhere('domain', $target);
    $switch = fn ($on, $call, $label, $disabled = false) => '<button type="button" role="switch" aria-checked="'.($on ? 'true' : 'false').'" aria-label="'.e($label).'" wire:click="'.$call.'" '.($disabled ? 'disabled' : '').' class="relative h-6 w-11 flex-none rounded-full transition-colors disabled:opacity-40" style="background:'.($on ? 'var(--success)' : 'var(--track)').'"><span class="absolute top-[3px] h-[18px] w-[18px] rounded-full bg-white transition-all" style="left:'.($on ? '23px' : '3px').'"></span></button>';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('SSL sertifikaları') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Let\'s Encrypt ile ücretsiz sertifika; bitişine 30 gün kala kendiliğinden yenilenir. İstersen kendi sertifikanı da yükleyebilirsin.') }}</p>
        </div>
        @unless ($editConfig)
            <button type="button" wire:click="$set('editConfig', true)" class="np-btn inline-flex items-center gap-2"><x-icon name="cog" :size="17" />{{ __('SSL ayarları') }}</button>
        @endunless
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($editConfig)
        <form wire:submit="saveConfig" class="np-card np-rise flex flex-col gap-4">
            <div><h2 class="text-lg font-bold">{{ __('SSL ayarları') }}</h2><p class="mt-0.5 text-[13px] np-muted">{{ __('Sertifika sağlayıcısı ve süre uyarılarının gideceği adres. Tüm hesaplar için ortaktır.') }}</p></div>
            <fieldset class="grid gap-2 md:grid-cols-3">
                <legend class="sr-only">{{ __('Sağlayıcı') }}</legend>
                @foreach ($envs as $k => [$t, $h])
                    <label class="flex cursor-pointer items-start gap-3 rounded-xl border px-3.5 py-3" style="border-color:{{ $env === $k ? 'var(--accent)' : 'var(--border)' }}">
                        <input type="radio" wire:model.live="env" value="{{ $k }}" class="mt-1" @checked($env === $k)>
                        <span class="text-sm"><span class="font-semibold">{{ __($t) }}</span><span class="block text-[13px] np-muted">{{ __($h) }}</span></span>
                    </label>
                @endforeach
            </fieldset>
            @if ($env === 'custom')
                <div class="grid gap-3 md:grid-cols-2">
                    <div class="flex flex-col gap-2"><label for="ssl-dir" class="text-[13px] font-semibold">{{ __('ACME dizin adresi') }}</label><input id="ssl-dir" wire:model="directory" value="{{ $directory }}" class="np-input font-mono text-sm" placeholder="{{ __('https://acme.ornek.com/directory') }}">{!! $err('directory') !!}</div>
                    <div class="flex flex-col gap-2"><label for="ssl-ca" class="text-[13px] font-semibold">{{ __('Güvenilen CA dosyası') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label><input id="ssl-ca" wire:model="caBundle" value="{{ $caBundle }}" class="np-input font-mono text-sm" placeholder="/etc/nonepanel/acme/ca.pem"></div>
                </div>
            @endif
            <label class="flex cursor-pointer items-start gap-3 rounded-xl border px-3.5 py-3 md:max-w-2xl" style="border-color:var(--border)">
                <input type="checkbox" wire:model="autoSsl" class="mt-1">
                <span class="text-sm"><span class="font-semibold">{{ __('Otomatik SSL') }}</span><span class="block text-[13px] np-muted">{{ __('Sertifikası olmayan alan adlarına, bu sunucuyu gösterdikleri anda Let\'s Encrypt sertifikası alınır (hesap ya da alan adı eklenince ve saatte bir denenir).') }}</span></span>
            </label>
            <div class="flex flex-col gap-2 md:max-w-md"><label for="ssl-mail" class="text-[13px] font-semibold">{{ __('E-posta') }}</label>
                <input id="ssl-mail" type="email" wire:model="email" value="{{ $email }}" class="np-input" autocomplete="email">{!! $err('email') ?: '<p class="text-[12px] np-muted">'.e(__('Sağlayıcı önemli duyuruları ve süre uyarılarını bu adrese gönderir.')).'</p>' !!}</div>
            <div class="flex justify-end gap-2.5">
                @if (($config['email'] ?? '') !== '')<button type="button" wire:click="$set('editConfig', false)" class="np-btn">{{ __('Vazgeç') }}</button>@endif
                <button type="submit" class="np-btn np-btn-primary">{{ __('Kaydet') }}</button>
            </div>
        </form>
    @elseif (($config['environment'] ?? '') !== 'production')
        <div class="np-card flex items-center gap-3 !py-4" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="20" /></span>
            <p class="text-sm">{!! \App\Support\Locale::html('Sertifikalar şu an :env ile alınıyor; tarayıcılar bunlara güvenmez. Canlı siteler için ayarlardan Let\'s Encrypt\'e geç.', ['env' => '<strong>'.e($envs[$config['environment'] ?? 'custom'][0]).'</strong>']) !!}</p></div>
    @endif

    <section class="flex flex-wrap gap-3">
        <div class="flex max-w-full gap-1.5 overflow-x-auto rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)">
            @foreach (['' => __('Tümü'), 'none' => __('Sertifikasız'), 'expiring' => __('Yakında doluyor'), 'error' => __('Sorunlu')] as $k => $l)
                <button type="button" wire:click="$set('filter', '{{ $k }}')" aria-pressed="{{ $filter === $k ? 'true' : 'false' }}" class="flex-none whitespace-nowrap rounded-[10px] px-3 py-2 text-sm font-semibold" style="{{ $filter === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ __($l) }}@if ($k !== '' && ($counts[$k] ?? 0)) <span class="ml-0.5 font-mono text-xs">{{ $counts[$k] }}</span>@endif</button>
            @endforeach
        </div>
        <div class="relative min-w-[200px] flex-1">
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="17" /></span>
            <input wire:model.live.debounce.250ms="q" value="{{ $q }}" class="np-input !pl-11" placeholder="{{ __('Alan adı ara') }}" aria-label="{{ __('Ara') }}">
        </div>
    </section>

    <section class="flex flex-col gap-3">
        @forelse ($list as $r)
            @php [$label, $badge] = $S::state($r); $s = $r['ssl']; @endphp
            <article wire:key="ssl-{{ $r['domain'] }}" class="np-card np-rise grid items-center gap-4 !p-5 lg:grid-cols-[minmax(0,1fr)_auto]">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-bold">{{ $r['domain'] }}</span>
                        <span class="np-badge {{ $badge }}">{{ $label }}</span>
                        @if (($r['kind'] ?? 'primary') !== 'primary')<span class="np-badge np-badge-off">{{ $r['kind'] === 'sub' ? __('alt alan adı') : __('ek alan adı') }}</span>@endif
                        <span class="text-[13px] np-muted">{{ $r['username'] }}</span>
                        @if ($r['status'] === 'suspended')<span class="np-badge np-badge-off">{{ __('hesap askıda') }}</span>@endif
                    </div>
                    @if ($s)
                        <div class="mt-1 flex flex-wrap gap-x-3 text-[13px] np-muted">
                            <span>{{ $s['type'] === 'acme' ? __('Otomatik (ACME)') : __('Yüklenen sertifika') }} · {{ $s['issuer'] }}</span>
                            <span>{{ __(':date tarihine kadar', ['date' => \Carbon\Carbon::parse($s['not_after'])->translatedFormat('j F Y')]) }}</span>
                            <span class="font-mono">{{ implode(', ', $s['names']) }}</span>
                        </div>
                        @if (! empty($s['last_error']))
                            <p class="mt-2 rounded-lg px-3 py-2 text-[13px]" style="background:var(--accent-soft);color:var(--accent-text)">{{ __('Son deneme') }} ({{ \Carbon\Carbon::parse($s['last_attempt'])->diffForHumans() }}): {{ $s['last_error'] }}</p>
                        @endif
                        <div class="mt-3 flex flex-wrap gap-x-5 gap-y-2 text-sm">
                            <span class="flex items-center gap-2.5">{!! $switch($s['force_https'], "toggle('{$r['domain']}', 'force_https')", __('HTTPS\'e yönlendir')) !!} {{ __('HTTPS\'e yönlendir') }}</span>
                            <span class="flex items-center gap-2.5" @if ($s['type'] !== 'acme') title="{{ __('Yalnızca Let\'s Encrypt sertifikalarında') }}" @endif>{!! $switch($s['auto_renew'], "toggle('{$r['domain']}', 'auto_renew')", __('Otomatik yenile'), $s['type'] !== 'acme') !!} {{ __('Otomatik yenile') }}</span>
                        </div>
                    @else
                        <p class="mt-1 text-[13px] np-muted">{{ __('Site yalnızca HTTP ile açılıyor; tarayıcılar "güvenli değil" uyarısı gösterir.') }}</p>
                        @php $au = $r['auto'] ?? null; @endphp
                        @if ($r['via'] ?? false)
                        @elseif ($r['no_auto'] ?? false)
                            <p class="mt-1 text-[13px] np-muted">{{ __('Sertifika elle kaldırıldığı için otomatik SSL bu alan adına dokunmuyor.') }}</p>
                        @elseif (! ($config['auto_ssl'] ?? true))
                        @elseif ($au && $au['state'] === 'dns')
                            <p class="mt-1 text-[13px] np-muted">{{ __('Otomatik SSL bekliyor: alan adı henüz bu sunucuyu göstermiyor. DNS yayılınca sertifika kendiliğinden alınır.') }}</p>
                        @elseif ($au && $au['state'] === 'failed')
                            <p class="mt-2 rounded-lg px-3 py-2 text-[13px]" style="background:var(--accent-soft);color:var(--accent-text)">{{ __('Otomatik SSL alınamadı (:t), 6 saat sonra yeniden denenecek:', ['t' => \Carbon\Carbon::parse($au['at'])->diffForHumans()]) }} {{ $au['error'] ?? '' }}</p>
                        @elseif (($config['email'] ?? '') !== '' && ($config['environment'] ?? '') !== 'custom')
                            <p class="mt-1 text-[13px] np-muted">{{ __('Otomatik SSL açık: alan adı bu sunucuyu gösteriyorsa sertifika birkaç dakika içinde gelir.') }}</p>
                        @endif
                    @endif
                </div>
                <div class="flex flex-wrap items-center gap-2 lg:justify-end">
                    <button type="button" wire:click="open('issue', '{{ $r['domain'] }}')" class="np-btn {{ $s ? '' : 'np-btn-primary' }} inline-flex items-center gap-2 !h-10 !px-3.5 text-sm"><x-icon name="shield" :size="16" />{{ $s && $s['type'] === 'acme' ? __('Yenile') : __('Let\'s Encrypt ile al') }}</button>
                    <button type="button" x-data x-on:click="$dispatch('ssl-own-open', { domain: @js($r['domain']), username: @js($r['username']) })" class="np-btn !h-10 !px-3.5 text-sm">{{ __('Kendi sertifikan (CSR)') }}</button>
                    @if ($s)<button type="button" wire:click="open('remove', '{{ $r['domain'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __('Sertifikayı kaldır') }}" title="{{ __('Kaldır') }}"><x-icon name="trash" :size="17" /></button>@endif
                </div>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-3 py-12 text-center">
                <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="shield" :size="26" /></div>
                <h2 class="text-lg font-bold">{{ $rows ? __('Eşleşen alan adı yok') : __('Henüz hesap yok') }}</h2>
            </div>
        @endforelse
    </section>

    @if ($modal && $cur)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="sslm-{{ $modal }}">
            <div role="dialog" aria-modal="true" aria-labelledby="sslm-title" class="np-rise w-full max-w-[560px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($modal === 'issue')
                    <form wire:submit="issue">
                        <h2 id="sslm-title" class="text-xl font-bold">{{ $cur['domain'] }} · Let's Encrypt</h2>
                        <ul class="mt-3 flex list-disc flex-col gap-1.5 pl-5 text-sm np-muted">
                            <li>{{ __('Alan adının DNS kaydı (A / AAAA) bu sunucuyu göstermeli; önce bu denetlenir.') }}</li>
                            <li>{{ __('Sunucunun 80 portu internete açık olmalı (doğrulama bu porttan yapılır).') }}</li>
                            <li>{{ __('Sertifika 90 gün geçerlidir; bitişine 30 gün kala kendiliğinden yenilenir.') }}</li>
                        </ul>
                        <label class="mt-4 flex cursor-pointer items-start gap-3 rounded-xl px-3.5 py-3 text-sm" style="background:var(--surface-2)">
                            <input type="checkbox" wire:model.live="wildcard" class="mt-0.5 h-[18px] w-[18px]" style="accent-color:var(--accent)">
                            <span>{!! \App\Support\Locale::html('Joker sertifika (:w)', ['w' => '<span class="font-mono">*.'.e($cur['domain']).'</span>']) !!}<span class="block text-[13px] np-muted">{{ __('Tüm alt alan adlarını tek sertifikayla kapsar; kendi sertifikası olmayan alt alan adları bunu kullanır. DNS doğrulamasıyla alınır: alan adının DNS\'i bu sunucuda (ya da bağlı Cloudflare\'da) olmalı; 80 portu ve A kaydı gerekmez. 1–3 dakika sürebilir.') }}</span></span>
                        </label>
                        @unless ($wildcard)
                        <label class="mt-2 flex cursor-pointer items-start gap-3 rounded-xl px-3.5 py-3 text-sm" style="background:var(--surface-2)">
                            <input type="checkbox" wire:model="includeWww" class="mt-0.5 h-[18px] w-[18px]" style="accent-color:var(--accent)" @checked($includeWww)>
                            <span>{!! \App\Support\Locale::html(':www adını da ekle', ['www' => '<span class="font-mono">www.'.e($cur['domain']).'</span>']) !!}<span class="block text-[13px] np-muted">{{ __('www kaydı bu sunucuyu göstermiyorsa otomatik çıkarılır.') }}</span></span>
                        </label>
                        @endunless
                        {!! $err('issue') !!}
                        <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                            <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="issue"><span wire:loading.remove wire:target="issue">{{ __('Sertifika al') }}</span><span wire:loading wire:target="issue">{{ __('Alınıyor… (1 dakikayı bulabilir)') }}</span></button></div>
                    </form>

                @elseif ($modal === 'upload')
                    <form wire:submit="upload">
                        <h2 id="sslm-title" class="text-xl font-bold">{{ $cur['domain'] }} · {{ __('sertifika yükle') }}</h2>
                        <p class="mt-1 text-sm np-muted">{!! \App\Support\Locale::html('PEM biçiminde (:begin ile başlayan metin). Anahtar parola korumalı olmamalı. Otomatik yenilenmez; süresi dolmadan yenisini yüklemen gerekir.', ['begin' => '<span class="font-mono">-----BEGIN …-----</span>']) !!}</p>
                        @foreach (['cert' => [__('Sertifika (CRT)'), 5, '-----BEGIN CERTIFICATE-----'], 'key' => [__('Özel anahtar (KEY)'), 4, '-----BEGIN PRIVATE KEY-----'], 'chain' => [__('Ara sertifikalar (CA bundle) — isteğe bağlı'), 4, '-----BEGIN CERTIFICATE-----']] as $f => [$l, $rws, $ph])
                            <div class="mt-3 flex flex-col gap-2"><label for="ssl-{{ $f }}" class="text-[13px] font-semibold">{{ __($l) }}</label>
                                <textarea id="ssl-{{ $f }}" wire:model="{{ $f }}" rows="{{ $rws }}" class="np-input !h-auto py-2.5 font-mono text-[12px]" placeholder="{{ $ph }}" spellcheck="false" autocomplete="off"></textarea>{!! $err($f) !!}</div>
                        @endforeach
                        <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Yükle') }}</button></div>
                    </form>

                @elseif ($modal === 'remove')
                    <h2 id="sslm-title" class="text-xl font-bold">{{ __('Sertifika kaldırılsın mı?') }}</h2>
                    <p class="mt-2 text-sm np-muted"><strong style="color:var(--text)">{{ $cur['domain'] }}</strong> {{ __('yalnızca HTTP ile yayınlanır. HTTPS\'e yönlendirme açıksa ziyaretçilerin tarayıcısı bir süre (HSTS) siteyi açmayabilir; yeniden sertifika almak daha iyidir.') }}</p>
                    {!! $err('remove') !!}
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="remove" class="np-btn np-btn-primary">{{ __('Kaldır') }}</button></div>

                @elseif ($modal === 'done')
                    <h2 id="sslm-title" class="text-xl font-bold">{{ __('Sertifika hazır') }}</h2>
                    <ul class="mt-3 flex flex-col gap-2 text-sm">
                        @foreach ($warnings as $w)<li class="rounded-lg px-3 py-2" style="background:var(--warning-soft)">{{ $w }}</li>@endforeach
                    </ul>
                    <div class="mt-6 flex justify-end"><button type="button" wire:click="close" class="np-btn np-btn-primary">{{ __('Tamam') }}</button></div>
                @endif
            </div>
        </div>
    @endif
    <livewire:ssl-custom />
</div>
