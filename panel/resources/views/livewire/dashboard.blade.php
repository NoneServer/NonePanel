@php
    $D = \App\Livewire\Dashboard::class;
    $h = (int) now()->format('G');
    $pill = fn ($s) => match ($s) { 'active' => ['np-badge-ok', __('çalışıyor')], 'activating', 'reloading' => ['np-badge-warn', __('başlıyor')], 'deactivating' => ['np-badge-warn', __('duruyor')], 'failed' => ['np-badge-accent', __('hata')], default => ['np-badge-off', __('durduruldu')] };
@endphp
<div @if (! $pending) wire:poll.5s="poll" @endif class="flex flex-col gap-6">
    @if ($watch)
        <div wire:poll.2s="watchTick" class="np-card hover:transform-none flex items-center gap-3 !py-3 text-[14px]" role="status" style="border-color:var(--warning)">
            <span class="np-dots" aria-hidden="true"><i></i><i></i><i></i></span>
            <span>{{ __(':s: :a sürüyor…', ['s' => __($watch['title']), 'a' => mb_strtolower(['restart' => __('Yeniden başlatma'), 'reload' => __('Yeniden yükleme'), 'start' => __('Başlatma'), 'stop' => __('Durdurma')][$watch['action']] ?? $watch['action'])]) }}</span>
        </div>
    @endif

    {{-- Karşılama --}}
    <section class="np-rise flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ $h < 12 ? __('Günaydın') : ($h < 18 ? __('İyi günler') : __('İyi akşamlar')) }}, {{ explode(' ', $user->name)[0] }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">
                @if ($error) {{ __('Sunucu bilgisi alınamıyor.') }}
                @else
                    {{ $problems ? __(':n servis çalışmıyor.', ['n' => $problems]) : __('Tüm servisler çalışıyor.') }}
                    @if (($updates['total'] ?? 0) > 0) {{ ($updates['security'] ?? 0) ? __('Bekleyen :n güncelleme var, :s tanesi güvenlik güncellemesi.', ['n' => $updates['total'], 's' => $updates['security']]) : __('Bekleyen :n güncelleme var.', ['n' => $updates['total']]) }} @elseif ($updates) {{ __('Sistem güncel.') }} @endif
                @endif
            </p>
        </div>
        <span class="np-badge np-badge-ok font-mono"><span class="np-beat h-[7px] w-[7px] rounded-full bg-current"></span>{{ __('canlı · 5 sn') }}</span>
    </section>

    {{-- İsteğe bağlı bileşenler: kurulum yalnızca çekirdeği kurar; bir kerelik ipucu --}}
    @if (count($missingComponents))
        <section class="np-card np-rise flex flex-wrap items-center gap-4 !p-5" role="status" wire:key="comp-hint">
            <span class="grid h-11 w-11 shrink-0 place-items-center rounded-2xl" style="background:var(--surface-2)"><x-icon name="box" :size="20" /></span>
            <div class="min-w-[240px] flex-1">
                <h2 class="text-[15px] font-bold">{{ __('İstediğin bileşenleri ekle') }}</h2>
                <p class="mt-0.5 text-[13px] np-muted">{{ __('Kurulum yalnızca temel servisleri kurar. Şunlar henüz kurulu değil: :list. İhtiyacın olanları Bileşenler sayfasından tek tıkla kurabilirsin.', ['list' => implode(', ', $missingComponents)]) }}</p>
            </div>
            <div class="flex gap-2">
                <a href="{{ route('services.components') }}" wire:navigate class="np-btn np-btn-primary">{{ __('Bileşenler') }}</a>
                <button type="button" wire:click="dismissComponents" class="np-btn">{{ __('Bir daha gösterme') }}</button>
            </div>
        </section>
    @endif

    {{-- Süren işler (karar #112) --}}
    @php $jobIcon = ['update' => 'refresh', 'component' => 'box', 'php' => 'code', 'waf' => 'shield', 'scan' => 'shield', 'backup' => 'box', 'app' => 'code', 'git' => 'code']; @endphp
    <section class="np-card np-rise flex flex-col gap-4 !p-6" aria-live="polite">
        <div class="flex items-center gap-2">
            <h2 class="text-[16px] font-bold">{{ __('Süren işler') }}</h2>
            @if (count($jobs))<span class="np-badge np-badge-warn">{{ count($jobs) }}</span>@endif
        </div>
        @forelse ($jobs as $j)
            <div wire:key="job-{{ $j['kind'] }}-{{ md5($j['title']) }}" class="flex flex-col gap-2.5 rounded-2xl border p-4" style="border-color:var(--border)">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="grid h-9 w-9 flex-none place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon :name="$jobIcon[$j['kind']] ?? 'clock'" :size="17" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-[14px] font-semibold">{{ $j['title'] }}@if (! empty($j['account'])) <span class="np-badge ml-1 font-normal" style="background:var(--surface-2)">{{ $j['account'] }}</span>@endif</div>
                        @if (! empty($j['step']))<div class="text-[12px] np-muted">{{ $j['step'] }}</div>@endif
                    </div>
                    @if (\Illuminate\Support\Facades\Route::has($j['link']))<a href="{{ route($j['link']) }}" wire:navigate class="np-btn !py-1.5 text-[13px]">{{ __('Ayrıntı') }}</a>@endif
                </div>
                <x-progress :value="($j['percent'] ?? -1) >= 0 ? $j['percent'] : null" :max="100" :since="$j['started'] ?? null" :detail="$j['detail'] ?? null" />
            </div>
        @empty
            <p class="text-[13px] np-muted">{{ __('Arka planda süren iş yok. Güncelleme, virüs taraması, bileşen ya da PHP kurulumu, yedekleme gibi işler başlatınca burada ilerlemesiyle görünür.') }}</p>
        @endforelse
    </section>

    @foreach ($phpMissing as $pv => $cnt)
        <a href="{{ route('php.versions') }}" wire:navigate class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)">
            <span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span>
            <div><div class="font-bold">{{ __('PHP :v sunucuda yok, ama :n hesap kullanıyor', ['v' => $pv, 'n' => $cnt]) }}</div><div class="text-sm np-muted">{{ __('Bu sitelerde PHP çalışmıyor. Yeniden kurmak ya da hesapları başka sürüme taşımak için tıkla.') }}</div></div>
        </a>
    @endforeach
    @if (! empty($hostDns) && empty($hostDns['ok']) && empty($hostDns['reserved']))
        <div class="np-card flex flex-wrap items-center gap-3" role="alert" style="border-color:var(--warning)" wire:key="host-dns">
            <span style="color:var(--warning)"><x-icon name="globe" :size="22" /></span>
            <div class="min-w-0 flex-[1_1_320px]">
                <div class="font-bold">{{ __('Sunucu adı :h DNS\'te bu sunucuyu göstermiyor', ['h' => $hostDns['hostname']]) }}</div>
                <div class="text-sm np-muted">
                    @if (! empty($hostDns['resolves_to']))
                        {{ __('Şu an şu adresi gösteriyor: :a. Panel sunucu adıyla açılmaz, sunucu adına SSL alınamaz ve gönderilen e-postalar spama düşebilir.', ['a' => implode(', ', $hostDns['resolves_to'])]) }}
                    @else
                        {{ __('Bu ad için bir kayıt bulunamadı. Panel sunucu adıyla açılmaz, sunucu adına SSL alınamaz ve gönderilen e-postalar spama düşebilir.') }}
                    @endif
                    @if (! empty($hostDns['fixable']))
                        {{ __(':z bölgesi bu sunucuda; kaydı tek tıkla ekleyebilirsin (:h → :ip).', ['z' => $hostDns['zone'], 'h' => $hostDns['hostname'], 'ip' => $hostDns['ip']]) }}
                    @elseif (! empty($hostDns['zone']))
                        {{ __('Kayıt bu sunucudaki :z bölgesinde var; alan adının ad sunucuları bu sunucuyu göstermiyor olabilir ya da değişikliğin yayılması bekleniyor.', ['z' => $hostDns['zone']]) }}
                    @else
                        {{ __('Alan adının DNS\'i nerede yönetiliyorsa orada A kaydı aç: :h → :ip', ['h' => $hostDns['hostname'], 'ip' => $hostDns['ip']]) }}
                    @endif
                </div>
            </div>
            <div class="flex flex-none gap-2">
                <button type="button" wire:click="recheckHostDns" class="np-btn" wire:loading.attr="disabled" wire:target="recheckHostDns">{{ __('Yeniden denetle') }}</button>
                @if (! empty($hostDns['fixable']))
                    <button type="button" wire:click="fixHostDns" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="fixHostDns">{{ __('Kaydı ekle') }}</button>
                @endif
            </div>
        </div>
    @endif
    @php $rc = \App\Models\Setting::get('reconcile.last'); @endphp
    @if ($rc && $rc['total'] > 0)
        <a href="{{ route('server.reconcile') }}" wire:navigate class="np-card flex items-center gap-3" role="alert" style="border-color:{{ $rc['critical'] ? 'var(--accent)' : 'var(--warning)' }}">
            <span style="color:{{ $rc['critical'] ? 'var(--accent-text)' : 'var(--warning)' }}"><x-icon name="alert" :size="22" /></span>
            <div><div class="font-bold">{{ __('Sunucuda kayıtlarla uyuşmayan :n durum var', ['n' => $rc['total']]) }}{{ $rc['critical'] ? ' ('.__(':n kritik', ['n' => $rc['critical']]).')' : '' }}</div><div class="text-sm np-muted">{{ __('Panel dışında değiştirilmiş dosya, izin ya da servis. Ayrıntı ve "Onar" için tıkla.') }}</div></div>
        </a>
    @endif

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)">
            <span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span>
            <div><div class="font-bold">{{ $error }}</div><div class="text-sm np-muted">{!! \App\Support\Locale::html('Sunucuda :cmd ile kontrol et. Sayfa 5 saniyede bir yeniden dener.', ['cmd' => '<span class="font-mono">systemctl status nonecore</span>']) !!}</div></div>
        </div>
    @endif

    @if ($rings)
    {{-- Sağlık halkaları + nabız --}}
    <section aria-label="{{ __('Sunucu sağlığı') }}" class="grid gap-4" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
        @foreach ($rings as $r)
            <article class="np-card flex items-center gap-[18px] !p-5" wire:key="ring-{{ $loop->index }}">
                <svg width="84" height="84" viewBox="0 0 84 84" role="img" aria-label="{{ $r['aria'] }}" class="flex-none">
                    <circle cx="42" cy="42" r="34" fill="none" stroke="var(--track)" stroke-width="9"/>
                    @if ($r['show'])<circle class="np-ring-value" cx="42" cy="42" r="34" fill="none" stroke="{{ $r['color'] }}" stroke-width="9" stroke-linecap="round" stroke-dasharray="{{ $r['dash'] }}" transform="rotate(-90 42 42)"/>@endif
                    <text x="42" y="47" text-anchor="middle" font-size="17" font-weight="700" fill="var(--text)" font-family="JetBrains Mono Variable, monospace">{{ $r['pct'] }}</text>
                </svg>
                <div class="min-w-0">
                    <div class="text-[13px] font-semibold np-muted">{{ $r['label'] }}</div>
                    <div class="mt-1 font-mono text-xl font-bold">{{ $r['value'] }}</div>
                    <div class="mt-1 text-xs np-muted">{{ $r['sub'] }}</div>
                </div>
            </article>
        @endforeach
        <article class="flex flex-col gap-2 rounded-[20px] p-5" style="background:var(--ink);color:#fff">
            <div class="flex items-center justify-between"><span class="text-[13px] font-semibold" style="color:#B9B5CC">{{ __('Sunucu nabzı') }}</span><span class="text-xs font-bold" style="color:{{ $pulseOk ? '#3DD68C' : '#F5B83D' }}">● {{ $pulseOk ? __('İyi') : __('Yoğun') }}</span></div>
            <div class="font-mono text-[26px] font-bold">{{ number_format($load[0], 2) }} <span class="text-[13px] font-normal" style="color:#B9B5CC">{{ __('yük ort.') }}</span></div>
            <svg viewBox="0 0 240 56" width="100%" height="56" preserveAspectRatio="none" aria-hidden="true">@if ($pulse)<polyline points="{{ $pulse }}" fill="none" stroke="#F0353D" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>@endif</svg>
            <div class="text-xs" style="color:#B9B5CC">{{ __('1 · 5 · 15 dk:') }} {{ number_format($load[0], 2) }} · {{ number_format($load[1], 2) }} · {{ number_format($load[2], 2) }}</div>
        </article>
    </section>

    {{-- Bilgi kartları + güncellemeler --}}
    <section class="flex flex-wrap gap-4">
        <article class="np-card min-w-0 flex-[1_1_300px]">
            <h2 class="mb-3.5 text-lg font-bold">{{ __('Sunucu bilgisi') }}</h2>
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-3 text-[13px]">
                <dt class="np-muted">{{ __('Hostname') }}</dt><dd class="text-right font-mono">{{ $info['hostname'] }}</dd>
                <dt class="np-muted">{{ __('Ana IP') }}</dt><dd class="text-right font-mono">{{ $info['primary_ip'] }}</dd>
                <dt class="np-muted">{{ __('Paylaşılan IP') }}</dt><dd class="text-right font-mono leading-relaxed">@foreach ($info['addresses'] as $a){{ explode('/', $a['address'])[0] }}@if (! $loop->last) · @endif @endforeach</dd>
                <dt class="np-muted">{{ __('Nameserver') }}</dt><dd class="text-right font-mono leading-relaxed">@forelse ($nameservers as $ns){{ $ns }}<br>@empty<span class="font-sans np-muted">{{ __('Ayarlanmadı') }}</span>@endforelse</dd>
                <dt class="np-muted">{{ __('Senin IP\'n') }}</dt><dd class="text-right"><span class="np-badge np-badge-ok font-mono">{{ $clientIp }}</span></dd>
                <dt class="np-muted">{{ __('Son giriş') }}</dt><dd class="text-right">@if ($user->previous_login_at){{ $user->previous_login_at->translatedFormat('j M H:i') }} · {{ $user->previous_login_ip === $clientIp ? __('aynı IP') : $user->previous_login_ip }}@else<span class="np-muted">{{ __('İlk giriş') }}</span>@endif</dd>
            </dl>
        </article>

        <article class="np-card min-w-0 flex-[1_1_300px]" x-data="npClock" data-time="{{ $info['server_time'] }}" data-tz="{{ $info['timezone'] }}">
            <div class="mb-3.5 flex items-baseline justify-between gap-2"><h2 class="text-lg font-bold">{{ __('Sistem bilgisi') }}</h2><span class="font-mono text-[22px] font-bold" style="color:var(--accent-text)" x-text="now"></span></div>
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-3 text-[13px]">
                <dt class="np-muted">{{ __('Dağıtım') }}</dt><dd class="text-right font-semibold">{{ $info['os'] }}</dd>
                <dt class="np-muted">{{ __('Kernel') }}</dt><dd class="text-right font-mono break-all">{{ $info['kernel'] }}</dd>
                <dt class="np-muted">{{ __('Platform') }}</dt><dd class="text-right">{{ $platform }}</dd>
                <dt class="np-muted">{{ __('İşlemci') }}</dt><dd class="text-right">{{ __(':n çekirdek', ['n' => $info['resources']['cpu_cores']]) }} · x86-64-{{ $info['cpu_level'] }}</dd>
                <dt class="np-muted">{{ __('Çalışma süresi') }}</dt><dd class="text-right">{{ $uptime }}</dd>
                <dt class="np-muted">{{ __('Saat dilimi') }}</dt><dd class="text-right">{{ $info['timezone'] }}</dd>
            </dl>
        </article>

        <article class="np-card flex min-w-0 flex-[1.2_1_320px] flex-col gap-3.5" wire:init="loadUpdates">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div><h2 class="text-lg font-bold">{{ __('Güncellemeler') }}</h2>
                    <p class="mt-1 text-[13px] np-muted">@if ($updates){{ __('Son kontrol') }} {{ \Illuminate\Support\Carbon::parse($updates['checked_at'])->translatedFormat('j M H:i') }} · <button type="button" wire:click="loadUpdates(true)" class="font-semibold" style="color:var(--accent-text)">{{ __('Şimdi kontrol et') }}</button>@else {{ __('Kontrol ediliyor…') }}@endif</p></div>
                @if ($updates['running'] ?? false)<span class="np-badge np-badge-warn"><span class="np-beat h-[7px] w-[7px] rounded-full bg-current"></span>{{ __('Güncelleniyor') }}</span>
                @elseif (($updates['kernel'] ?? false) || ($updates['reboot_needed'] ?? false))<span class="np-badge np-badge-warn">{{ __('Yeniden başlatma gerekecek') }}</span>
                @elseif ($updates && $updates['total'] === 0)<span class="np-badge np-badge-ok">{{ __('Sistem güncel') }}</span>@endif
            </div>
            @if ($updates)
                <div class="grid grid-cols-3 gap-2.5">
                    <div class="np-tile"><div class="font-mono text-2xl font-bold">{{ $updates['total'] }}</div><div class="text-xs np-muted">{{ __('paket') }}</div></div>
                    <div class="np-tile" style="background:var(--accent-soft)"><div class="font-mono text-2xl font-bold" style="color:var(--accent-text)">{{ $updates['security'] }}</div><div class="text-xs" style="color:var(--accent-text)">{{ __('güvenlik') }}</div></div>
                    <div class="np-tile"><div class="font-mono text-2xl font-bold">{{ $updates['kernel'] ? 1 : 0 }}</div><div class="text-xs np-muted">{{ __('kernel') }}</div></div>
                </div>
                @if ($updates['total'] > 0)
                    <ul class="flex flex-col gap-1.5 font-mono text-[13px]">
                        @foreach (array_slice($updates['packages'], 0, 3) as $pk)
                            <li class="flex justify-between gap-2"><span class="truncate">{{ $pk['name'] }}</span><span @class(['flex-none', 'np-muted' => ! $pk['security']]) @if ($pk['security']) style="color:var(--accent-text)" @endif>{{ $pk['security'] ? __('güvenlik') : $pk['version'] }}</span></li>
                        @endforeach
                        @if ($updates['total'] > 3)<li class="np-muted">{{ __('+:n paket daha', ['n' => $updates['total'] - 3]) }}</li>@endif
                    </ul>
                    <div class="mt-auto flex flex-wrap gap-2.5">
                        <button type="button" wire:click="askUpdate(true)" class="np-btn flex-1">{{ __('Yalnızca güvenlik') }}</button>
                        <button type="button" wire:click="askUpdate(false)" class="np-btn np-btn-primary flex-1" @disabled($updates['running'])>{{ __('Tümünü güncelle') }}</button>
                    </div>
                @endif
            @endif
        </article>
    </section>

    {{-- Servisler + sunucu canlılığı --}}
    <div class="grid gap-4 lg:grid-cols-2">
    <section class="np-card min-w-0" aria-labelledby="svc-title">
        <div class="mb-3.5 flex flex-wrap items-baseline justify-between gap-2"><h2 id="svc-title" class="text-lg font-bold">{{ __('Servisler') }}</h2><span class="text-[13px] np-muted">{{ __(':a çalışıyor · :b durduruldu', ['a' => $running, 'b' => $stopped]) }}</span></div>
        <div role="tablist" aria-label="{{ __('Servis grupları') }}" class="mb-2 flex flex-wrap gap-2">
            @foreach ($groups as $g)
                @php $sel = $tab === $g['id']; @endphp
                <button type="button" role="tab" aria-selected="{{ $sel ? 'true' : 'false' }}" wire:click="setTab('{{ $g['id'] }}')" class="inline-flex h-10 items-center gap-2 rounded-full border pl-4 pr-2 text-sm font-semibold transition active:scale-95" style="border-color:var(--border);background:{{ $sel ? 'var(--text)' : 'var(--surface-2)' }};color:{{ $sel ? 'var(--bg)' : 'var(--text)' }}">
                    {{ $g['name'] }}
                    @if ($g['issue'])<span class="h-2 w-2 rounded-full" style="background:var(--warning)" aria-label="{{ __('Çalışmayan servis var') }}"></span>@endif
                    <span class="grid h-6 min-w-6 place-items-center rounded-full px-1.5 text-xs font-bold" style="background:{{ $sel ? 'var(--accent)' : 'var(--track)' }};color:{{ $sel ? '#fff' : 'var(--text-muted)' }}">{{ $g['count'] }}</span>
                </button>
            @endforeach
        </div>
        <div role="tabpanel" class="flex flex-col">
            @forelse ($tabServices as $s)
                @php [$pc, $pt] = $pill($s['state']); $active = $s['state'] === 'active'; @endphp
                <div class="flex items-center gap-3 border-b py-2.5" style="border-color:var(--border)" wire:key="svc-{{ $s['unit'] }}">
                    <span class="h-2.5 w-2.5 flex-none rounded-full" style="background:{{ $active ? 'var(--success)' : 'var(--text-muted)' }}"></span>
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-semibold">{{ __($s['title']) }}</div>
                        <div class="truncate font-mono text-xs np-muted">{{ $s['unit'] }}@if ($active) · {{ $s['memory_mb'] }} MB · {{ $D::duration($s['since_sec']) }}@endif</div>
                    </div>
                    <span class="np-badge {{ $pc }} whitespace-nowrap">{{ $pt }}</span>
                    <button type="button" wire:click="ask('{{ $s['unit'] }}', 'restart')" aria-label="{{ __(':s yeniden başlat', ['s' => __($s['title'])]) }}" title="{{ __('Yeniden başlat') }}" class="grid h-9 w-9 flex-none place-items-center rounded-[10px] border transition active:scale-95" style="border-color:var(--border);background:var(--surface-2)"><x-icon name="refresh" :size="16" wire:loading.class="animate-spin" wire:target="confirmPending" /></button>
                    @if ($s['kind'] === 'locked')
                        <span class="grid h-9 w-9 flex-none place-items-center np-muted" title="{{ __('Panel bu servis üzerinden çalışır, yalnızca yeniden başlatılabilir') }}"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-label="{{ __('Kilitli') }}"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
                    @elseif ($active)
                        <button type="button" wire:click="ask('{{ $s['unit'] }}', 'stop')" aria-label="{{ __(':s durdur', ['s' => __($s['title'])]) }}" title="{{ __('Durdur') }}" class="grid h-9 w-9 flex-none place-items-center rounded-[10px] border transition active:scale-95" style="border-color:var(--border);background:var(--surface-2);color:var(--accent-text)"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><rect x="5" y="5" width="14" height="14" rx="3"/></svg></button>
                    @else
                        <button type="button" wire:click="startService('{{ $s['unit'] }}')" aria-label="{{ __(':s başlat', ['s' => __($s['title'])]) }}" title="{{ __('Başlat') }}" class="grid h-9 w-9 flex-none place-items-center rounded-[10px] transition active:scale-95" style="background:var(--success);color:#fff"><svg width="14" height="14" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="M7 4.5v15a1 1 0 0 0 1.5.9l12-7.5a1 1 0 0 0 0-1.8l-12-7.5A1 1 0 0 0 7 4.5z"/></svg></button>
                    @endif
                </div>
            @empty
                <p class="py-4 text-sm np-muted">
                    {{ __('Bu gruptaki servis henüz kurulu değil.') }}
                </p>
            @endforelse
        </div>
    </section>

    @php $oOff = collect($orbit['svc'])->where('s', 'off')->count(); $oOn = collect($orbit['svc'])->where('s', 'on')->count(); @endphp
    <section class="np-card flex min-w-0 flex-col gap-3" aria-labelledby="orb-title" x-data="npOrbit" data-state='@json($orbit)'
        data-host="{{ \Illuminate\Support\Str::before($info['hostname'] ?? 'NonePanel', '.') }}" data-l-off="{{ __('durdu') }}" data-l-idle="{{ __('kapalı (devre dışı)') }}" wire:key="orbit">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <h2 id="orb-title" class="text-lg font-bold">{{ $error ? __('Sunucu yanıt vermiyor') : __('Sunucu canlı') }}</h2>
            @if ($error)
                <span class="np-badge np-badge-accent">{{ __('yanıt yok') }}</span>
            @elseif ($oOff)
                <span class="np-badge np-badge-accent">{{ __(':a/:b servis · :c durdu', ['a' => $oOn, 'b' => count($orbit['svc']), 'c' => $oOff]) }}</span>
            @else
                <span class="np-badge np-badge-ok">{{ __(':a/:b servis çalışıyor', ['a' => $oOn, 'b' => count($orbit['svc'])]) }}</span>
            @endif
        </div>
        <div wire:ignore class="relative">
            <svg x-ref="svg" viewBox="0 0 440 290" class="block h-auto w-full" role="img" aria-label="{{ __('Servis yörüngesi: ortada sunucu, çevresinde servisler. Dönüş hızı işlemci yükünü, akan noktalar ağ trafiğini, nokta boyutu servisin belleğini gösterir.') }}"></svg>
            <div x-ref="tip" class="pointer-events-none absolute hidden whitespace-nowrap rounded-lg border px-2.5 py-1.5 text-xs" style="background:var(--surface);border-color:var(--border)"></div>
        </div>
        <div class="flex flex-wrap justify-center gap-x-4 gap-y-1 text-xs np-muted">
            <span><span style="color:var(--success)">●</span> {{ __('çalışıyor') }}</span>
            <span><span style="color:var(--accent)">●</span> {{ __('durdu') }}</span>
            <span><span style="color:var(--text-muted)">●</span> {{ __('kapalı') }}</span>
            <span><span style="color:var(--chart-disk)">•</span> {{ __('gelen') }} <span style="color:var(--chart-out)">•</span> {{ __('giden') }}</span>
            <span>{{ __('nokta boyutu = bellek') }}</span>
        </div>
        <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
            <div class="np-tile"><div class="text-xs np-muted">{{ __('Çalışma') }}</div><div class="text-sm font-bold">{{ $uptime }}</div></div>
            <div class="np-tile"><div class="text-xs np-muted">{{ __('İşlemci') }}</div><div class="font-mono text-sm font-bold">%{{ $orbit['cpu'] }}</div></div>
            <div class="np-tile"><div class="text-xs np-muted">{{ __('Gelen') }}</div><div class="font-mono text-sm font-bold">{{ $D::n($orbit['rx']) }} Mbit/s</div></div>
            <div class="np-tile"><div class="text-xs np-muted">{{ __('Giden') }}</div><div class="font-mono text-sm font-bold">{{ $D::n($orbit['tx']) }} Mbit/s</div></div>
        </div>
    </section>
    </div>

    {{-- MySQL + Ağ --}}
    <section class="flex flex-wrap gap-4">
        <article class="np-card flex min-w-0 flex-[1_1_380px] flex-col gap-4">
            <div class="flex items-center gap-3"><div class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--info-soft);color:var(--info)"><x-icon name="db" :size="20" /></div>
                <div><h2 class="text-lg font-bold">{{ __('MariaDB') }}</h2><div class="font-mono text-xs np-muted">@if ($mysql['running'] ?? false){{ preg_replace('/-MariaDB.*/', '', $mysql['version']) }} · {{ $mysql['bind'] === '127.0.0.1' ? __('yalnızca').' ' : '' }}{{ $mysql['bind'] }}:{{ $mysql['port'] }}@else {{ __('çalışmıyor') }} @endif</div></div></div>
            @if ($mysql['running'] ?? false)
                <div class="grid grid-cols-3 gap-2.5">
                    <div class="np-tile"><div class="font-mono text-[22px] font-bold">{{ $mysql['databases'] }}</div><div class="text-xs np-muted">{{ __('veritabanı') }} · {{ $mysql['size_mb'] >= 1024 ? $D::n($mysql['size_mb'] / 1024).' GB' : $D::n($mysql['size_mb']).' MB' }}</div></div>
                    <div class="np-tile"><div class="font-mono text-[22px] font-bold">{{ $mysql['connections'] }}<span class="text-[13px] np-muted">/{{ $mysql['max_connections'] }}</span></div><div class="text-xs np-muted">{{ __('bağlantı') }}</div></div>
                    <div class="np-tile"><div class="font-mono text-[22px] font-bold">{{ $D::n($mysql['qps_avg']) }}</div><div class="text-xs np-muted">{{ __('sorgu / sn (ort.)') }}</div></div>
                </div>
                <div><div class="mb-1.5 flex justify-between text-[13px]"><span class="np-muted">{{ __('InnoDB tampon havuzu') }}</span><span class="font-mono">%{{ round($mysql['buffer_used_pct']) }} · {{ $mysql['buffer_pool_mb'] }} MB</span></div>
                    <div class="h-2 overflow-hidden rounded-full" style="background:var(--track)"><div class="h-full rounded-full transition-all duration-500" style="width:{{ max(1, $mysql['buffer_used_pct']) }}%;background:var(--info)"></div></div></div>
                <div class="flex justify-between text-[13px]"><span class="np-muted">{{ __('Yavaş sorgu (başlangıçtan beri)') }}</span><span class="font-bold" @if ($mysql['slow_queries']) style="color:var(--warning)" @endif>{{ $mysql['slow_queries'] }}</span></div>
                <div class="flex justify-between text-[13px]"><span class="np-muted">{{ __('Çalışma süresi') }}</span><span>{{ $D::duration($mysql['uptime_sec']) }}</span></div>
            @endif
        </article>

        <article class="np-card flex min-w-0 flex-[1_1_380px] flex-col gap-4">
            <div class="flex items-center gap-3"><div class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--success-soft);color:var(--success)"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 20h.01M8.5 16.4a5 5 0 0 1 7 0M5 12.9a10 10 0 0 1 14 0M1.5 9.4a15 15 0 0 1 21 0"/></svg></div>
                <div><h2 class="text-lg font-bold">{{ __('Ağ') }}</h2><div class="font-mono text-xs np-muted">{{ $net['iface'] ?? '' }}@if ($net['speed_mbps'] ?? 0) · {{ $net['speed_mbps'] >= 1000 ? ($net['speed_mbps'] / 1000).' Gbit/s' : $net['speed_mbps'].' Mbit/s' }}@endif @foreach ($net['addresses'] ?? [] as $a) · {{ $a['address'] }}@endforeach</div></div></div>
            @if ($net)
                <div class="grid grid-cols-2 gap-2.5">
                    <div class="np-tile"><div class="text-xs np-muted">{{ __('Gelen') }}</div><div class="font-mono text-xl font-bold">{{ $D::n($net['rx_mbps']) }} <span class="text-xs np-muted">{{ __('Mbit/s') }}</span></div><svg viewBox="0 0 120 26" width="100%" height="26" preserveAspectRatio="none" aria-hidden="true">@if ($rxSpark)<polyline points="{{ $rxSpark }}" fill="none" stroke="var(--success)" stroke-width="2" stroke-linejoin="round"/>@endif</svg></div>
                    <div class="np-tile"><div class="text-xs np-muted">{{ __('Giden') }}</div><div class="font-mono text-xl font-bold">{{ $D::n($net['tx_mbps']) }} <span class="text-xs np-muted">{{ __('Mbit/s') }}</span></div><svg viewBox="0 0 120 26" width="100%" height="26" preserveAspectRatio="none" aria-hidden="true">@if ($txSpark)<polyline points="{{ $txSpark }}" fill="none" stroke="var(--info)" stroke-width="2" stroke-linejoin="round"/>@endif</svg></div>
                </div>
                <div><div class="mb-2 text-[13px] np-muted">{{ __('Dinlenen portlar') }}</div>
                    <div class="flex flex-wrap gap-1.5 font-mono text-xs">
                        @foreach ($net['listening'] as $p)
                            <span class="rounded-lg px-2 py-1" style="background:{{ $p['local_only'] ? 'var(--neutral-soft)' : 'var(--surface-2)' }};color:{{ $p['local_only'] ? 'var(--text-muted)' : 'var(--text)' }}" title="{{ $p['local_only'] ? __('Yalnızca sunucu içinden erişilebilir') : __('Dışarıdan erişilebilir (firewall izin veriyorsa)') }}">{{ $p['port'] }}{{ $p['local_only'] ? ' '.__('yerel') : '' }}</span>
                        @endforeach
                    </div></div>
                <div class="flex justify-between text-[13px]"><span class="np-muted">{{ __('Firewall') }}</span><span>@if ($net['firewall']['active'])firewalld · {{ $net['firewall']['zone'] }} · {{ __(':n izin', ['n' => count($net['firewall']['services']) + count($net['firewall']['ports'])]) }} @else<span style="color:var(--accent-text)">{{ __('kapalı') }}</span>@endif</span></div>
                <div class="flex justify-between text-[13px]"><span class="np-muted">{{ __('Toplam trafik (açılıştan beri)') }}</span><span class="font-mono">↓ {{ $D::n($net['rx_total_gb'], 2) }} GB · ↑ {{ $D::n($net['tx_total_gb'], 2) }} GB</span></div>
            @endif
        </article>
    </section>

    {{-- Son işlemler --}}
    <section class="np-card">
        <h2 class="mb-3.5 text-lg font-bold">{{ __('Son işlemler') }}</h2>
        @if ($audit)
        <div class="overflow-x-auto">
            <table class="w-full min-w-[440px] border-collapse text-[13px]">
                <thead><tr class="text-left np-muted"><th class="pb-2.5 font-semibold">{{ __('Zaman') }}</th><th class="pb-2.5 font-semibold">{{ __('İşlem') }}</th><th class="pb-2.5 font-semibold">{{ __('Kanal') }}</th><th class="pb-2.5 font-semibold">{{ __('Sonuç') }}</th></tr></thead>
                <tbody>
                    @foreach ($audit as $a)
                        @php $res = ['success' => [__('başarılı'), 'var(--success)'], 'failure' => [__('hata'), 'var(--accent-text)'], 'rejected' => [__('reddedildi'), 'var(--accent-text)'], 'replay' => [__('tekrar'), 'var(--text-muted)']][$a['result']] ?? [$a['result'], 'var(--text)']; @endphp
                        <tr class="border-t" style="border-color:var(--border)">
                            <td class="py-2.5 font-mono np-muted">{{ \Illuminate\Support\Carbon::parse($a['at'])->timezone(config('app.timezone'))->translatedFormat('j M H:i') }}</td>
                            <td class="py-2.5 font-mono">{{ $a['op'] ?: '—' }}</td>
                            <td class="py-2.5">{{ ['mtls' => 'Panel', 'socket' => __('Komut satırı')][$a['transport']] ?? $a['transport'] }}</td>
                            <td class="py-2.5 font-bold" style="color:{{ $res[1] }}">{{ $res[0] }}@if (! empty($a['error_code'])) <span class="font-mono text-xs font-normal np-muted">{{ $a['error_code'] }}</span>@endif</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @else
            <p class="text-sm np-muted">{{ __('Henüz kayıt yok. Servis yönetimi ve güncellemeler gibi işlemler burada görünecek.') }}</p>
        @endif
    </section>
    @endif

    {{-- Onay modal'ı (karar #44: tarayıcı confirm'i yok) --}}
    @if ($pending)
        @php
            if ($pending['kind'] === 'update') {
                $mt = $pending['security'] ? __('Güvenlik güncellemeleri kurulsun mu?') : __('Tüm güncellemeler kurulsun mu?');
                $mb = ($pending['security'] ? __(':n güvenlik güncellemesi kurulacak.', ['n' => $updates['security'] ?? 0]) : __(':n paket kurulacak.', ['n' => $updates['total'] ?? 0]))
                    .(($updates['kernel'] ?? false) && ! $pending['security'] ? ' '.__('Kernel de güncelleneceği için ardından sunucuyu yeniden başlatman gerekecek.') : '').' '.__('İşlem arka planda sürer; sayfadan ayrılabilirsin.');
                $mc = __('Güncellemeyi başlat');
            } else {
                $stop = $pending['action'] === 'stop';
                $mt = $stop ? __(':s durdurulsun mu?', ['s' => __($pending['title'])]) : __(':s yeniden başlatılsın mı?', ['s' => __($pending['title'])]);
                $extra = ['nginx' => __('Bu sırada siteler kısa süreliğine yanıt vermez.'), 'mariadb' => __('Veritabanı kullanan siteler bu sırada hata verebilir.'), 'nonecore' => __('Panel birkaç saniye bağlantıyı kaybeder, sonra kendiliğinden yeniden bağlanır.'), 'sshd' => $stop ? __('Sunucuya SSH ile uzaktan erişimin kesilir. Panel ve NoneCore çalışmaya devam eder.') : '', 'firewalld' => $stop ? __('Güvenlik duvarı kapanır; tüm portlar dışarıya açık kalır.') : ''][$pending['unit']] ?? '';
                $mb = ($stop ? __(':s servisi durdurulacak.', ['s' => $pending['unit']]) : __(':s servisi yeniden başlatılacak.', ['s' => $pending['unit']])).($extra ? ' '.$extra : '');
                $mc = $stop ? __('Durdur') : __('Yeniden başlat');
            }
        @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.cancelPending()" wire:key="modal">
            <div role="dialog" aria-modal="true" aria-labelledby="m-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="24" /></div>
                <h2 id="m-title" class="mb-2 mt-4 text-xl font-bold">{{ $mt }}</h2>
                <p class="text-sm leading-relaxed np-muted">{{ $mb }}</p>
                @if (($pending['critical'] ?? false))
                    <div class="mt-4 flex flex-col gap-2"><label for="otp" class="text-[13px] font-semibold">{{ __('İki adımlı doğrulama kodu') }}</label>
                        <input id="otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-np-digits="6" class="np-input font-mono text-lg tracking-[6px]" autofocus>
                        @error('otp')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                @endif
                <div class="mt-6 flex justify-end gap-2.5">
                    <button type="button" wire:click="cancelPending" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="confirmPending" wire:loading.attr="disabled" class="np-btn np-btn-primary"><span wire:loading.remove wire:target="confirmPending">{{ $mc }}</span><span wire:loading wire:target="confirmPending">{{ __('Çalışıyor…') }}</span></button>
                </div>
            </div>
        </div>
    @endif
</div>
