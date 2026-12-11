@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $copy = "navigator.clipboard.writeText(\$el.dataset.v).then(() => \$dispatch('toast', { type: 'ok', message: ".json_encode(__('Kopyalandı.'))." }))";
    $val = fn ($v) => '<button type="button" class="np-badge inline-flex items-center gap-1 font-mono !py-0.5" style="background:var(--surface-2)" data-v="'.e($v).'" x-on:click="'.e($copy).'" title="'.e(__('Kopyala')).'">'.e($v).'</button>';
    $fmt = fn ($t) => \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->translatedFormat('j M H:i');
    $statusName = ['active' => __('etkin'), 'pending' => __('bekliyor'), 'initializing' => __('hazırlanıyor'), 'moved' => __('taşınmış'), 'deactivated' => __('kapalı')];
    $modal = 'np-rise w-full rounded-3xl border p-7';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $scrim = 'fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[6vh]';
    $tokens = $st['tokens'] ?? [];
@endphp
<div class="flex flex-col gap-6" x-data>
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">Cloudflare</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Alan adını Cloudflare\'e bağla: kayıtları burada yönetmeye devam edersin, her değişiklik Cloudflare\'e kendiliğinden gönderilir. Turuncu bulutla trafiği Cloudflare üzerinden geçirebilir, SSL modunu ve önbelleği buradan ayarlayabilirsin.') }}</p>
        </div>
        @if ($tokens)<button type="button" wire:click="openLink" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Alan adı bağla') }}</button>@endif
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    {{-- bağlı bölgeler --}}
    <section class="flex flex-col gap-3">
        @forelse ($st['zones'] ?? [] as $z)
            <article wire:key="z-{{ $z['zone'] }}" class="np-card np-rise flex flex-col gap-3 !p-5">
                <div class="flex flex-wrap items-center gap-3">
                    <a href="{{ route('dns.zone', ['zone' => $z['zone']]) }}" wire:navigate class="text-[15px] font-bold hover:underline">{{ $z['zone'] }}</a>
                    <span class="np-badge" style="{{ $z['status'] === 'active' ? 'background:var(--success-soft);color:var(--success)' : 'background:var(--surface-2);color:var(--warning)' }}">{{ $statusName[$z['status']] ?? $z['status'] }}</span>
                    <span class="text-[12px] np-muted">{{ __(':n proxy kaydı', ['n' => count($z['proxied'] ?? [])]) }} · {{ $z['token'] }}</span>
                    <div class="ml-auto flex flex-wrap gap-2">
                        <button type="button" wire:click="sync('{{ $z['zone'] }}')" wire:loading.attr="disabled" class="np-btn !py-2 text-[13px]">{{ __('Şimdi eşitle') }}</button>
                        <button type="button" wire:click="openSettings('{{ $z['zone'] }}')" class="np-btn !py-2 text-[13px]">{{ __('Ayarlar') }}</button>
                        <button type="button" wire:click="$set('unlinking', '{{ $z['zone'] }}')" class="np-btn !py-2 text-[13px]">{{ __('Bağlantıyı kes') }}</button>
                    </div>
                </div>
                @if ($z['status'] !== 'active')
                    <div class="rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">{!! \App\Support\Locale::html('Cloudflare\'in alan adını etkinleştirmesi için alan adı firmasında (registrar) nameserver\'ları şunlarla değiştir: :ns. Değişiklik birkaç saat sürebilir; sonra "Şimdi eşitle" durumu tazeler.', ['ns' => implode(' ', array_map($val, $z['ns'] ?? []))]) !!}</div>
                @endif
                <div class="text-[12px] np-muted">@if ($z['last_sync']){{ __('Son eşitleme: :t (:n değişiklik)', ['t' => $fmt($z['last_sync']), 'n' => $z['changes']]) }}@else{{ __('Henüz eşitlenmedi') }}@endif</div>
                @if ($z['last_error'])<div class="rounded-xl px-4 py-2.5 text-[13px]" style="background:var(--accent-soft);color:var(--accent-text)">{{ $z['last_error'] }}</div>@endif
            </article>
        @empty
            @if ($tokens)
                <div class="np-card flex flex-col items-center gap-2 py-10 text-center"><span class="np-muted"><x-icon name="globe" :size="30" /></span>
                    <h2 class="text-lg font-bold">{{ __('Henüz bağlı alan adı yok') }}</h2><p class="text-sm np-muted">{{ __('"Alan adı bağla" ile başla.') }}</p></div>
            @endif
        @endforelse
    </section>

    {{-- API anahtarları --}}
    <section class="np-card np-rise flex flex-col gap-4 !p-6">
        <div class="flex flex-wrap items-center gap-3">
            <h2 class="text-[15px] font-bold">{{ __('Cloudflare API anahtarları') }}</h2>
            <button type="button" wire:click="$set('addingToken', true)" class="ml-auto np-btn !py-2 text-[13px]">{{ __('Anahtar ekle') }}</button>
        </div>
        @forelse ($tokens as $t)
            <div wire:key="t-{{ $t['id'] }}" class="flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3 text-sm" style="border-color:var(--border)">
                <span class="font-semibold">{{ $t['label'] }}</span><span class="font-mono text-[12px] np-muted">{{ $t['hint'] }}</span>
                <span class="text-[12px] np-muted">{{ __(':n bağlı bölge', ['n' => $t['zones']]) }}</span>
                <button type="button" wire:click="$set('removingToken', '{{ $t['id'] }}')" class="ml-auto np-btn !py-1.5 text-[13px]" aria-label="{{ __(':n kaldır', ['n' => $t['label']]) }}"><x-icon name="trash" :size="14" /></button>
            </div>
        @empty
            <p class="text-sm np-muted">{{ __('Başlamak için Cloudflare hesabından bir API anahtarı (token) oluşturup ekle. Global API Key değil, yalnızca gerekli izinleri olan bir anahtar kullan.') }}</p>
        @endforelse
    </section>

    {{-- gerçek IP --}}
    <section class="np-card np-rise flex flex-wrap items-start gap-4 !p-6">
        <div class="min-w-0 flex-1">
            <h2 class="text-[15px] font-bold">{{ __('Gerçek ziyaretçi IP\'si') }}</h2>
            <p class="mt-1 text-[13px] np-muted">{{ __('Turuncu bulut açıkken siteye gelen istekler Cloudflare\'in adreslerinden gelir. Bu ayar açıkken sitelerin günlüklerinde ve PHP\'de ziyaretçinin gerçek IP\'si görünür (yalnızca Cloudflare\'in kendi adreslerinden gelen başlığa güvenilir). Ülke engelleme de Cloudflare uçlarını 80/443\'te engellemez.') }} {{ __(':n aralık, haftalık güncellenir.', ['n' => $st['ranges'] ?? 0]) }}</p>
        </div>
        <button type="button" wire:click="setRealIP({{ ($st['real_ip'] ?? false) ? 'false' : 'true' }})" wire:loading.attr="disabled" class="np-btn {{ ($st['real_ip'] ?? false) ? '' : 'np-btn-primary' }}" aria-pressed="{{ ($st['real_ip'] ?? false) ? 'true' : 'false' }}">{{ ($st['real_ip'] ?? false) ? __('Açık — kapat') : __('Aç') }}</button>
    </section>

    @if ($addingToken)
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-tok">
            <form wire:submit="addToken" role="dialog" aria-modal="true" aria-labelledby="mt-title" class="{{ $modal }} max-w-[640px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="mt-title" class="text-xl font-bold">{{ __('Cloudflare API anahtarı ekle') }}</h2>
                <ol class="mt-4 flex list-decimal flex-col gap-2 pl-5 text-sm leading-relaxed">
                    <li>{!! \App\Support\Locale::html(':link adresini aç → “Create Token” → en alttaki “Create Custom Token” → “Get started”.', ['link' => '<a href="https://dash.cloudflare.com/profile/api-tokens" target="_blank" rel="noopener" class="underline">dash.cloudflare.com/profile/api-tokens</a>']) !!}</li>
                    <li>{!! \App\Support\Locale::html('Ad: :name. İzinler (Permissions) bölümüne şu satırları ekle: :a · :b · :c · :d', ['name' => $val('NonePanel'), 'a' => $val('Zone → Zone → Read'), 'b' => $val('Zone → DNS → Edit'), 'c' => $val('Zone → Zone Settings → Edit'), 'd' => $val('Zone → Cache Purge → Purge')]) !!}</li>
                    <li>{!! \App\Support\Locale::html('İsteğe bağlı, panelden Cloudflare\'de yeni bölge açabilmek için: :a ve :b', ['a' => $val('Zone → Zone → Edit'), 'b' => $val('Account → Account Settings → Read')]) !!}</li>
                    <li>{{ __('Zone Resources: "Include → All zones" (ya da yalnızca bağlayacağın alan adları). Gerisini olduğu gibi bırak → "Continue to summary" → "Create Token".') }}</li>
                    <li>{{ __('Gösterilen anahtarı aşağıya yapıştır. Cloudflare onu bir daha göstermez; sunucuda yalnızca root okuyabilir.') }}</li>
                </ol>
                <div class="mt-5 grid gap-4 sm:grid-cols-[180px_1fr]">
                    <div class="flex flex-col gap-1.5"><label for="mt-l" class="text-[12px] font-semibold np-muted">{{ __('Ad') }}</label><input id="mt-l" wire:model="tLabel" class="np-input" maxlength="60"></div>
                    <div class="flex flex-col gap-1.5"><label for="mt-t" class="text-[12px] font-semibold np-muted">{{ __('API anahtarı (token)') }}</label><input id="mt-t" type="password" wire:model="tToken" class="np-input font-mono" autocomplete="off"></div>
                </div>
                {!! $err('token') !!}
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="addToken">{{ __('Doğrula ve ekle') }}</button>
                </div>
            </form>
        </div>
    @endif

    @if ($linking)
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-link">
            <div role="dialog" aria-modal="true" aria-labelledby="ml-title" class="{{ $modal }} max-w-[680px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="ml-title" class="text-xl font-bold">{{ __('Alan adı bağla') }}</h2>
                <p class="mt-1 text-[13px] np-muted">{{ __('Bağlanınca buradaki kayıtlar Cloudflare\'e gönderilir. Cloudflare\'de aynı ad ve türde kayıt varsa buradaki ile değiştirilir; Cloudflare\'de elle eklenmiş diğer kayıtlara dokunulmaz.') }}</p>
                @if (count($tokens) > 1)
                    <select wire:model.live="linkToken" class="np-input mt-4" aria-label="{{ __('Anahtar') }}">@foreach ($tokens as $t)<option value="{{ $t['id'] }}">{{ $t['label'] }}</option>@endforeach</select>
                @endif
                <div class="mt-4 max-h-[50vh] overflow-y-auto" wire:loading.class="opacity-50" wire:target="linkToken,openLink">
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-[12px] np-muted"><th class="py-2 pr-4 font-semibold">{{ __('Alan adı') }}</th><th class="py-2 pr-4 font-semibold">Cloudflare</th><th></th></tr></thead>
                        <tbody>
                        @forelse ($cfZones as $cz)
                            <tr wire:key="cz-{{ $cz['zone'] }}" class="border-t" style="border-color:var(--border)">
                                <td class="py-2.5 pr-4 font-semibold">{{ $cz['zone'] }}@if (! $cz['local'])<div class="text-[11px] font-normal np-muted">{{ __('bu sunucuda DNS bölgesi yok') }}</div>@endif</td>
                                <td class="py-2.5 pr-4 text-[13px]">{{ $cz['in_cloudflare'] ? ($statusName[$cz['status']] ?? $cz['status']) : __('yok') }}</td>
                                <td class="py-2.5 text-right">
                                    @if ($cz['linked'])<span class="np-badge" style="background:var(--success-soft);color:var(--success)">{{ __('bağlı') }}</span>
                                    @elseif ($cz['local'] && $cz['in_cloudflare'])<button type="button" wire:click="link('{{ $cz['zone'] }}')" wire:loading.attr="disabled" class="np-btn np-btn-primary !py-1.5 text-[13px]">{{ __('Bağla') }}</button>
                                    @elseif ($cz['local'])<button type="button" wire:click="link('{{ $cz['zone'] }}', true)" wire:loading.attr="disabled" class="np-btn !py-1.5 text-[13px]">{{ __('Cloudflare\'de oluştur ve bağla') }}</button>@endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="3" class="py-8 text-center np-muted">{{ __('Alan adı bulunamadı.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                {!! $err('link') !!}
                <div class="mt-6 flex justify-end"><button type="button" wire:click="closeModals" class="np-btn">{{ __('Kapat') }}</button></div>
            </div>
        </div>
    @endif

    @if ($settingsZone)
        @php
            $opts = [
                'ssl' => [__('SSL/TLS modu'), ['off' => __('Kapalı'), 'flexible' => __('Esnek (sunucuya HTTP)'), 'full' => __('Tam'), 'strict' => __('Tam (katı) — önerilen')], __('Sunucuda geçerli bir sertifika varsa (Let\'s Encrypt) "Tam (katı)" seç. "Esnek" yönlendirme döngüsüne yol açabilir.')],
                'always_use_https' => [__('Her zaman HTTPS'), ['on' => __('Açık'), 'off' => __('Kapalı')], __('HTTP istekleri Cloudflare\'de HTTPS\'e yönlendirilir.')],
                'automatic_https_rewrites' => [__('Otomatik HTTPS dönüştürme'), ['on' => __('Açık'), 'off' => __('Kapalı')], __('Sayfadaki http:// bağlantıları mümkünse https:// yapılır.')],
                'min_tls_version' => [__('En düşük TLS sürümü'), ['1.0' => '1.0', '1.1' => '1.1', '1.2' => '1.2', '1.3' => '1.3'], __('1.2 önerilir.')],
                'development_mode' => [__('Geliştirme modu'), ['on' => __('Açık'), 'off' => __('Kapalı')], __('Önbelleği 3 saat atlar; tasarım değişikliklerini hemen görmek için.')],
            ];
        @endphp
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-set">
            <div role="dialog" aria-modal="true" aria-labelledby="ms-title" class="{{ $modal }} max-w-[620px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="ms-title" class="text-xl font-bold">{{ __(':z — Cloudflare ayarları', ['z' => $settingsZone]) }}</h2>
                <div class="mt-5 flex flex-col gap-4" wire:loading.class="opacity-60" wire:target="setSetting,openSettings">
                    @foreach ($opts as $k => [$label, $choices, $hint])
                        <div wire:key="o-{{ $k }}" class="flex flex-col gap-1.5">
                            <label for="o-{{ $k }}" class="text-[13px] font-semibold">{{ $label }}</label>
                            <select id="o-{{ $k }}" class="np-input" x-on:change="$wire.setSetting('{{ $k }}', $event.target.value)" @disabled(! array_key_exists($k, $zs))>
                                @if (! array_key_exists($k, $zs))<option>{{ __('okunamadı') }}</option>@endif
                                @foreach ($choices as $v => $l)<option value="{{ $v }}" @selected((string) ($zs[$k] ?? '') === (string) $v)>{{ $l }}</option>@endforeach
                            </select>
                            <p class="text-[12px] np-muted">{{ $hint }}</p>
                        </div>
                    @endforeach
                    <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl px-4 py-3" style="background:var(--surface-2)">
                        <span class="text-[13px]">{{ __('Önbelleği temizle: Cloudflare\'deki tüm kopyalar silinir, ilk istekler sunucudan yeniden alınır.') }}</span>
                        <button type="button" wire:click="purge" wire:loading.attr="disabled" class="np-btn !py-2 text-[13px]">{{ __('Temizle') }}</button>
                    </div>
                    {!! $err('settings') !!}
                </div>
                <div class="mt-6 flex justify-end"><button type="button" wire:click="closeModals" class="np-btn">{{ __('Kapat') }}</button></div>
            </div>
        </div>
    @endif

    @if ($unlinking)
        <div class="{{ $scrim }} sm:pt-[12vh]" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-unl">
            <div role="dialog" aria-modal="true" aria-labelledby="mu-title" class="{{ $modal }} max-w-[480px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="mu-title" class="text-xl font-bold">{{ __('Bağlantıyı kes') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __(':z için Cloudflare eşitlemesi durur. Cloudflare\'deki kayıtlar silinmez ve olduğu gibi kalır; alan adı Cloudflare nameserver\'larını kullanıyorsa buradaki değişiklikler artık yansımaz.', ['z' => $unlinking]) }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="unlink" class="np-btn np-btn-primary">{{ __('Bağlantıyı kes') }}</button>
                </div>
            </div>
        </div>
    @endif

    @if ($removingToken)
        <div class="{{ $scrim }} sm:pt-[12vh]" style="background:var(--scrim)" x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-rt">
            <div role="dialog" aria-modal="true" aria-labelledby="mr-title" class="{{ $modal }} max-w-[460px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="mr-title" class="text-xl font-bold">{{ __('Anahtarı kaldır') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Anahtar sunucudan silinir. Cloudflare\'de de geçersiz kılmak istersen Cloudflare → Profil → API Tokens\'tan sil.') }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="removeToken" class="np-btn np-btn-primary">{{ __('Kaldır') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
