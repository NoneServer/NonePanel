@php
    $D = \App\Livewire\Dashboard::class;
    $h = (int) now()->format('G');
    $pill = fn ($s) => match ($s) { 'active' => ['np-badge-ok', __('çalışıyor')], 'activating', 'reloading' => ['np-badge-warn', __('başlıyor')], 'deactivating' => ['np-badge-warn', __('duruyor')], 'failed' => ['np-badge-accent', __('hata')], default => ['np-badge-off', __('durduruldu')] };
@endphp
<div @if (! $pending) wire:poll.5s="poll" @endif x-data="npDash" data-ids='@json($D::WIDGETS)' data-layout='@json($layout)' class="flex flex-col gap-6">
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
        <div class="flex items-center gap-2">
            <x-dash.toolbar :titles="['health' => __('Sunucu sağlığı'), 'quick' => __('Hızlı bakış'), 'jobs' => __('Süren işler'), 'rings' => __('Kaynaklar'), 'services' => __('Servisler'), 'orbit' => __('Sunucu canlı'), 'server' => __('Sunucu bilgisi'), 'system' => __('Sistem bilgisi'), 'updates' => __('Güncellemeler'), 'watchdog' => __('Bekçi'), 'security' => __('Güvenlik'), 'maintenance' => __('Bakım ve yedek'), 'procs' => __('En çok kaynak kullananlar'), 'disks' => __('Diskler'), 'mysql' => __('MariaDB'), 'network' => __('Ağ'), 'audit' => __('Son işlemler')]" />
            <span class="np-badge np-badge-ok font-mono"><span class="np-beat h-[7px] w-[7px] rounded-full bg-current"></span>{{ __('canlı · 5 sn') }}</span>
        </div>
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

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)">
            <span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span>
            <div><div class="font-bold">{{ $error }}</div><div class="text-sm np-muted">{!! \App\Support\Locale::html('Sunucuda :cmd ile kontrol et. Sayfa 5 saniyede bir yeniden dener.', ['cmd' => '<span class="font-mono">systemctl status nonecore</span>']) !!}</div></div>
        </div>
    @endif

    @php
        $titles = ['health' => __('Sunucu sağlığı'), 'quick' => __('Hızlı bakış'), 'jobs' => __('Süren işler'), 'rings' => __('Kaynaklar'), 'services' => __('Servisler'),
            'orbit' => __('Sunucu canlı'), 'server' => __('Sunucu bilgisi'), 'system' => __('Sistem bilgisi'), 'updates' => __('Güncellemeler'), 'watchdog' => __('Bekçi'),
            'security' => __('Güvenlik'), 'maintenance' => __('Bakım ve yedek'), 'procs' => __('En çok kaynak kullananlar'), 'disks' => __('Diskler'),
            'mysql' => __('MariaDB'), 'network' => __('Ağ'), 'audit' => __('Son işlemler')];
        $X = $extra;
        $lvl = ['critical' => ['var(--accent)', 'var(--accent-text)', 'var(--accent-soft)'], 'warning' => ['var(--warning)', 'var(--warning)', 'var(--warning-soft, color-mix(in srgb, var(--warning) 14%, transparent))'], 'info' => ['var(--info)', 'var(--info)', 'var(--info-soft)']];
        $scoreLabel = $score >= 95 ? __('Mükemmel') : ($score >= 80 ? __('İyi') : ($score >= 60 ? __('Dikkat') : __('Kritik')));
        $scoreColor = $score >= 95 ? 'var(--success)' : ($score >= 80 ? 'var(--chart-cpu)' : ($score >= 60 ? 'var(--warning)' : 'var(--accent)'));
        $ago = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->diffForHumans() : '—';
    @endphp

    @if ($rings)
    <div class="grid grid-cols-12 gap-4" wire:key="dash-grid">

        {{-- Sağlık puanı + dikkat gerektirenler --}}
        <x-dash.card id="health" :title="$titles['health']">
            <x-slot:meta><span class="np-badge font-mono" style="background:color-mix(in srgb, {{ $scoreColor }} 16%, transparent);color:{{ $scoreColor }}">{{ $score }}/100 · {{ $scoreLabel }}</span></x-slot:meta>
            <div class="flex flex-wrap items-start gap-5">
                <div class="flex flex-none flex-col items-center gap-1.5">
                    <svg width="112" height="112" viewBox="0 0 112 112" role="img" aria-label="{{ __('Sağlık puanı :s / 100, :l', ['s' => $score, 'l' => $scoreLabel]) }}">
                        <circle cx="56" cy="56" r="46" fill="none" stroke="var(--track)" stroke-width="10"/>
                        <circle cx="56" cy="56" r="46" fill="none" stroke="{{ $scoreColor }}" stroke-width="10" stroke-linecap="round" stroke-dasharray="{{ round(289 * $score / 100) }} 289" transform="rotate(-90 56 56)" class="np-ring-value"/>
                        <text x="56" y="62" text-anchor="middle" font-size="26" font-weight="800" fill="var(--text)" font-family="JetBrains Mono Variable, monospace">{{ $score }}</text>
                    </svg>
                    <span class="text-[13px] font-bold" style="color:{{ $scoreColor }}">{{ $scoreLabel }}</span>
                </div>
                <div class="flex min-w-[260px] flex-1 flex-col gap-2">
                    @forelse ($attention as $it)
                        @php [$bc, $tc, $bg] = $lvl[$it['level']]; @endphp
                        <div class="flex flex-wrap items-center gap-3 rounded-2xl border p-3" style="border-color:{{ $bc }}" wire:key="att-{{ md5($it['id']) }}" role="{{ $it['level'] === 'critical' ? 'alert' : 'status' }}">
                            <span class="grid h-9 w-9 flex-none place-items-center rounded-xl" style="background:{{ $bg }};color:{{ $tc }}"><x-icon :name="$it['level'] === 'info' ? 'info' : 'alert'" :size="18" /></span>
                            <div class="min-w-0 flex-[1_1_240px]">
                                <div class="text-[14px] font-semibold">{{ $it['title'] }}</div>
                                <div class="text-[12.5px] np-muted">{{ $it['body'] }}</div>
                            </div>
                            <div class="flex flex-none flex-wrap items-center gap-1.5">
                                @if (! empty($it['start']))<button type="button" wire:click="startService('{{ $it['start'] }}')" class="np-btn np-btn-primary !py-1.5 text-[13px]">{{ __('Başlat') }}</button>@endif
                                @if (! empty($it['hostdns']))
                                    <button type="button" wire:click="recheckHostDns" wire:loading.attr="disabled" wire:target="recheckHostDns" class="np-btn !py-1.5 text-[13px]">{{ __('Yeniden denetle') }}</button>
                                    @if (! empty($it['fixable']))<button type="button" wire:click="fixHostDns" wire:loading.attr="disabled" wire:target="fixHostDns" class="np-btn np-btn-primary !py-1.5 text-[13px]">{{ __('Kaydı ekle') }}</button>@endif
                                @endif
                                @if (! empty($it['update']))<button type="button" wire:click="askUpdate(true)" class="np-btn np-btn-primary !py-1.5 text-[13px]">{{ __('Güvenlik güncellemelerini kur') }}</button>@endif
                                @if (! empty($it['link']))<a href="{{ $it['link'] }}" wire:navigate class="np-btn !py-1.5 text-[13px]">{{ $it['linkText'] }}</a>@endif
                                <div class="relative" x-data="{ z: false }" x-on:click.outside="z = false" x-on:keydown.escape="z = false">
                                    <button type="button" x-on:click="z = !z" x-bind:aria-expanded="z" aria-haspopup="true" class="np-btn !px-2.5 !py-1.5 text-[13px]" title="{{ __('Bir süre gizle') }}" aria-label="{{ __('Bir süre gizle') }}"><x-icon name="clock" :size="15" /></button>
                                    <div x-show="z" x-cloak x-on:click="z = false" role="menu" class="absolute right-0 top-[calc(100%+6px)] z-30 flex min-w-[150px] flex-col rounded-xl border p-1.5 text-[13px]" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-float)">
                                        <button type="button" role="menuitem" wire:click="snooze('{{ $it['id'] }}', 24)" class="rounded-lg px-3 py-2 text-left hover:bg-[var(--surface-2)]">{{ __('24 saat gizle') }}</button>
                                        <button type="button" role="menuitem" wire:click="snooze('{{ $it['id'] }}', 168)" class="rounded-lg px-3 py-2 text-left hover:bg-[var(--surface-2)]">{{ __('7 gün gizle') }}</button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    @empty
                        <div class="flex items-center gap-3 rounded-2xl p-4" style="background:var(--success-soft)">
                            <span style="color:var(--success)"><x-icon name="check" :size="22" /></span>
                            <div><div class="text-[14px] font-semibold">{{ __('Dikkat gerektiren bir şey yok') }}</div><div class="text-[12.5px] np-muted">{{ __('Servisler, diskler, yedekler, güncellemeler ve sunucu adı denetlendi.') }}</div></div>
                        </div>
                    @endforelse
                </div>
            </div>
        </x-dash.card>

        {{-- Hızlı bakış: sayılar --}}
        <x-dash.card id="quick" :title="$titles['quick']">
            @php $cn = $X['counts'] ?? []; @endphp
            <div class="grid gap-2.5" style="grid-template-columns:repeat(auto-fit,minmax(150px,1fr))">
                @foreach ([['accounts', __('Hesap'), 'accounts.index', 'users'], ['domains', __('Alan adı'), 'domains.index', 'globe'], ['mailboxes', __('Posta kutusu'), 'mail.index', 'mail'], ['databases', __('Veritabanı'), 'mysql.databases', 'db']] as [$k, $lb, $rt, $ic])
                    <a href="{{ route($rt) }}" wire:navigate class="np-tile flex items-center gap-3 transition hover:brightness-95">
                        <span class="grid h-10 w-10 flex-none place-items-center rounded-xl" style="background:var(--surface);color:var(--accent-text)"><x-icon :name="$ic" :size="18" /></span>
                        <span><span class="block font-mono text-[22px] font-bold leading-none">{{ $cn[$k] ?? '—' }}</span><span class="text-xs np-muted">{{ $lb }}</span></span>
                    </a>
                @endforeach
                <div class="np-tile flex items-center gap-3">
                    <span class="grid h-10 w-10 flex-none place-items-center rounded-xl" style="background:var(--surface)"><x-icon name="code" :size="18" /></span>
                    <span><span class="block font-mono text-[22px] font-bold leading-none">{{ $X['procs']['total'] ?? '—' }}</span><span class="text-xs np-muted">{{ __('Süreç') }}</span></span>
                </div>
                <div class="np-tile flex items-center gap-3">
                    <span class="grid h-10 w-10 flex-none place-items-center rounded-xl" style="background:var(--surface)"><x-icon name="mail" :size="18" /></span>
                    <span><span class="block font-mono text-[22px] font-bold leading-none" @if (($X['mail_queue'] ?? 0) >= 20) style="color:var(--warning)" @endif>{{ ($X['mail_queue'] ?? -1) < 0 ? '—' : $X['mail_queue'] }}</span><span class="text-xs np-muted">{{ ($X['mail_queue'] ?? -1) < 0 ? __('Posta kurulu değil') : __('Posta kuyruğu') }}</span></span>
                </div>
            </div>
        </x-dash.card>

        {{-- Süren işler (karar #112) --}}
        @php $jobIcon = ['update' => 'refresh', 'component' => 'box', 'php' => 'code', 'waf' => 'shield', 'scan' => 'shield', 'backup' => 'box', 'app' => 'code', 'git' => 'code']; @endphp
        <x-dash.card id="jobs" :title="$titles['jobs']" aria-live="polite">
            <x-slot:meta>@if (count($jobs))<span class="np-badge np-badge-warn">{{ count($jobs) }}</span>@endif</x-slot:meta>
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
        </x-dash.card>

        {{-- Kaynak halkaları + nabız --}}
        <x-dash.card id="rings" :title="$titles['rings']">
            <div class="grid gap-3" style="grid-template-columns:repeat(auto-fit,minmax(220px,1fr))">
                @foreach ($rings as $r)
                    <article class="flex items-center gap-[18px] rounded-2xl border p-4" style="border-color:var(--border)" wire:key="ring-{{ $loop->index }}">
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
                <article class="flex flex-col gap-2 rounded-2xl p-4" style="background:var(--ink);color:#fff">
                    <div class="flex items-center justify-between"><span class="text-[13px] font-semibold" style="color:#B9B5CC">{{ __('Sunucu nabzı') }}</span><span class="text-xs font-bold" style="color:{{ $pulseOk ? '#3DD68C' : '#F5B83D' }}">● {{ $pulseOk ? __('İyi') : __('Yoğun') }}</span></div>
                    <div class="font-mono text-[26px] font-bold">{{ number_format($load[0], 2) }} <span class="text-[13px] font-normal" style="color:#B9B5CC">{{ __('yük ort.') }}</span></div>
                    <svg viewBox="0 0 240 56" width="100%" height="56" preserveAspectRatio="none" aria-hidden="true">@if ($pulse)<polyline points="{{ $pulse }}" fill="none" stroke="#F0353D" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round"/>@endif</svg>
                    <div class="text-xs" style="color:#B9B5CC">{{ __('1 · 5 · 15 dk:') }} {{ number_format($load[0], 2) }} · {{ number_format($load[1], 2) }} · {{ number_format($load[2], 2) }}</div>
                </article>
            </div>
        </x-dash.card>

        {{-- Servisler: tek liste, sorunlular üstte, gruplara ayrılmış --}}
        <x-dash.card id="services" :title="$titles['services']" span="lg:col-span-6">
            <x-slot:meta><span class="hidden text-[13px] np-muted sm:inline">{{ __(':a çalışıyor · :b durduruldu', ['a' => $running, 'b' => $stopped]) }}</span></x-slot:meta>
            <div class="-mr-2 flex max-h-[560px] flex-col overflow-y-auto pr-2">
                @php $prevHead = null; @endphp
                @forelse ($allServices as $s)
                    @php
                        [$pc, $pt] = $pill($s['state']); $active = $s['state'] === 'active';
                        $isProb = $s['state'] !== 'active' && ($s['state'] === 'failed' || $s['enabled'] === 'enabled');
                        $head = $isProb ? __('Dikkat') : __($D::GROUPS[$s['group']] ?? $s['group']);
                    @endphp
                    @if ($head !== $prevHead)
                        <div class="sticky top-0 z-[1] flex items-center gap-2 pb-1 pt-3 text-[11.5px] font-bold uppercase tracking-[0.6px] first:pt-0" style="background:var(--surface);color:{{ $isProb ? 'var(--accent-text)' : 'var(--text-muted)' }}">{{ $head }}</div>
                        @php $prevHead = $head; @endphp
                    @endif
                    <div class="flex items-center gap-3 border-b py-2.5" style="border-color:var(--border)" wire:key="svc-{{ $s['unit'] }}">
                        <span class="h-2.5 w-2.5 flex-none rounded-full" style="background:{{ $active ? 'var(--success)' : ($isProb ? 'var(--accent)' : 'var(--text-muted)') }}"></span>
                        <div class="min-w-0 flex-1">
                            <div class="truncate text-sm font-semibold">{{ __($s['title']) }}</div>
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
                    <p class="py-4 text-sm np-muted">{{ __('Kurulu servis bulunamadı.') }}</p>
                @endforelse
            </div>
        </x-dash.card>

        {{-- Sunucu canlılığı (yörünge) --}}
        @php $oOff = collect($orbit['svc'])->where('s', 'off')->count(); $oOn = collect($orbit['svc'])->where('s', 'on')->count(); @endphp
        <x-dash.card id="orbit" :title="$titles['orbit']" span="lg:col-span-6">
            <x-slot:meta>
                @if ($oOff)<span class="np-badge np-badge-accent">{{ __(':a/:b servis · :c durdu', ['a' => $oOn, 'b' => count($orbit['svc']), 'c' => $oOff]) }}</span>
                @else<span class="np-badge np-badge-ok">{{ __(':a/:b servis çalışıyor', ['a' => $oOn, 'b' => count($orbit['svc'])]) }}</span>@endif
            </x-slot:meta>
            <div class="flex flex-1 flex-col justify-center gap-3" x-data="npOrbit" data-state='@json($orbit)' data-host="{{ \Illuminate\Support\Str::before($info['hostname'] ?? 'NonePanel', '.') }}" data-l-off="{{ __('durdu') }}" data-l-idle="{{ __('kapalı (devre dışı)') }}">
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
            </div>
            <div class="grid grid-cols-2 gap-2.5 sm:grid-cols-4">
                <div class="np-tile"><div class="text-xs np-muted">{{ __('Çalışma') }}</div><div class="text-sm font-bold">{{ $uptime }}</div></div>
                <div class="np-tile"><div class="text-xs np-muted">{{ __('İşlemci') }}</div><div class="font-mono text-sm font-bold">%{{ $orbit['cpu'] }}</div></div>
                <div class="np-tile"><div class="text-xs np-muted">{{ __('Gelen') }}</div><div class="font-mono text-sm font-bold">{{ $D::n($orbit['rx']) }} Mbit/s</div></div>
                <div class="np-tile"><div class="text-xs np-muted">{{ __('Giden') }}</div><div class="font-mono text-sm font-bold">{{ $D::n($orbit['tx']) }} Mbit/s</div></div>
            </div>
        </x-dash.card>

        <x-dash.card id="server" :title="$titles['server']" span="lg:col-span-4">
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-3 text-[13px]">
                <dt class="np-muted">{{ __('Hostname') }}</dt><dd class="text-right font-mono break-all">{{ $info['hostname'] }}</dd>
                <dt class="np-muted">{{ __('Ana IP') }}</dt><dd class="text-right font-mono">{{ $info['primary_ip'] }}</dd>
                <dt class="np-muted">{{ __('Paylaşılan IP') }}</dt><dd class="text-right font-mono leading-relaxed">@foreach ($info['addresses'] as $a){{ explode('/', $a['address'])[0] }}@if (! $loop->last) · @endif @endforeach</dd>
                <dt class="np-muted">{{ __('Nameserver') }}</dt><dd class="text-right font-mono leading-relaxed">@forelse ($nameservers as $ns){{ $ns }}<br>@empty<span class="font-sans np-muted">{{ __('Ayarlanmadı') }}</span>@endforelse</dd>
                <dt class="np-muted">{{ __('Senin IP\'n') }}</dt><dd class="text-right"><span class="np-badge np-badge-ok font-mono">{{ $clientIp }}</span></dd>
                <dt class="np-muted">{{ __('Son giriş') }}</dt><dd class="text-right">@if ($user->previous_login_at){{ $user->previous_login_at->translatedFormat('j M H:i') }} · {{ $user->previous_login_ip === $clientIp ? __('aynı IP') : $user->previous_login_ip }}@else<span class="np-muted">{{ __('İlk giriş') }}</span>@endif</dd>
            </dl>
        </x-dash.card>

        <x-dash.card id="system" :title="$titles['system']" span="lg:col-span-4">
            <x-slot:meta><span class="font-mono text-[18px] font-bold" style="color:var(--accent-text)" x-data="npClock" data-time="{{ $info['server_time'] }}" data-tz="{{ $info['timezone'] }}" x-text="now"></span></x-slot:meta>
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-3 text-[13px]">
                <dt class="np-muted">{{ __('Dağıtım') }}</dt><dd class="text-right font-semibold">{{ $info['os'] }}</dd>
                <dt class="np-muted">{{ __('Kernel') }}</dt><dd class="text-right font-mono break-all">{{ $info['kernel'] }}</dd>
                <dt class="np-muted">{{ __('Platform') }}</dt><dd class="text-right">{{ $platform }}</dd>
                <dt class="np-muted">{{ __('İşlemci') }}</dt><dd class="text-right">{{ __(':n çekirdek', ['n' => $info['resources']['cpu_cores']]) }} · x86-64-{{ $info['cpu_level'] }}</dd>
                <dt class="np-muted">{{ __('Çalışma süresi') }}</dt><dd class="text-right">{{ $uptime }}</dd>
                <dt class="np-muted">{{ __('Saat dilimi') }}</dt><dd class="text-right">{{ $info['timezone'] }}</dd>
            </dl>
        </x-dash.card>

        <x-dash.card id="updates" :title="$titles['updates']" span="lg:col-span-4" wire:init="loadUpdates">
            <x-slot:meta>
                @if ($updates['running'] ?? false)<span class="np-badge np-badge-warn"><span class="np-beat h-[7px] w-[7px] rounded-full bg-current"></span>{{ __('Güncelleniyor') }}</span>
                @elseif (($updates['kernel'] ?? false) || ($updates['reboot_needed'] ?? false))<span class="np-badge np-badge-warn" title="{{ __('Yeniden başlatma gerekecek') }}">{{ __('yeniden başlatma') }}</span>
                @elseif ($updates && $updates['total'] === 0)<span class="np-badge np-badge-ok">{{ __('Sistem güncel') }}</span>@endif
            </x-slot:meta>
            <p class="-mt-2 text-[13px] np-muted">@if ($updates){{ __('Son kontrol') }} {{ \Illuminate\Support\Carbon::parse($updates['checked_at'])->translatedFormat('j M H:i') }} · <button type="button" wire:click="loadUpdates(true)" class="font-semibold" style="color:var(--accent-text)">{{ __('Şimdi kontrol et') }}</button>@else {{ __('Kontrol ediliyor…') }}@endif</p>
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
        </x-dash.card>

        {{-- Bekçi: çöken servisleri yeniden başlatır --}}
        <x-dash.card id="watchdog" :title="$titles['watchdog']" span="lg:col-span-4">
            <x-slot:meta>
                @if (! $wd)<span class="np-badge np-badge-off">{{ __('bilinmiyor') }}</span>
                @elseif (! empty($wd['enabled']))<span class="np-badge np-badge-ok"><span class="np-beat h-[7px] w-[7px] rounded-full bg-current"></span>{{ __('nöbette') }}</span>
                @else<span class="np-badge np-badge-warn">{{ __('duraklatıldı') }}</span>@endif
            </x-slot:meta>
            <p class="-mt-1.5 text-[13px] np-muted">{{ __('Beklenmedik şekilde duran servisleri dakikada bir denetler ve yeniden başlatır. Bir saatte 3 denemede kalkmayan servis için seni uyarır ve bırakır.') }}</p>
            @if ($wd)
                <div class="grid grid-cols-3 gap-2.5">
                    <div class="np-tile"><div class="font-mono text-2xl font-bold">{{ $wd['watched'] ?? 0 }}</div><div class="text-xs np-muted">{{ __('izlenen') }}</div></div>
                    <div class="np-tile"><div class="font-mono text-2xl font-bold" @if ($wd['recovered_24h'] ?? 0) style="color:var(--warning)" @endif>{{ $wd['recovered_24h'] ?? 0 }}</div><div class="text-xs np-muted">{{ __('kurtarma · 24 sa') }}</div></div>
                    <div class="np-tile" @if (count($wd['gave_up'] ?? [])) style="background:var(--accent-soft)" @endif><div class="font-mono text-2xl font-bold" @if (count($wd['gave_up'] ?? [])) style="color:var(--accent-text)" @endif>{{ count($wd['gave_up'] ?? []) }}</div><div class="text-xs np-muted">{{ __('vazgeçilen') }}</div></div>
                </div>
                @php $evName = ['restarted' => __('yeniden başlatıldı'), 'failed' => __('başlatılamadı'), 'gave_up' => __('vazgeçildi'), 'recovered' => __('kendiliğinden düzeldi')]; @endphp
                <ul class="flex flex-col gap-1.5 text-[13px]">
                    @forelse (array_slice($wd['events'] ?? [], 0, 4) as $ev)
                        <li class="flex items-center justify-between gap-2"><span class="min-w-0 truncate"><span class="font-semibold">{{ __($ev['title'] ?: $ev['unit']) }}</span> <span class="np-muted">{{ $evName[$ev['action']] ?? $ev['action'] }}</span></span><span class="flex-none text-xs np-muted">{{ $ago($ev['at']) }}</span></li>
                    @empty
                        <li class="np-muted">{{ __('Henüz müdahale gerekmedi.') }}</li>
                    @endforelse
                </ul>
                <div class="mt-auto"><button type="button" wire:click="watchdogToggle" wire:loading.attr="disabled" wire:target="watchdogToggle" class="np-btn w-full">{{ ! empty($wd['enabled']) ? __('Bekçiyi duraklat') : __('Bekçiyi aç') }}</button></div>
            @endif
        </x-dash.card>

        {{-- Güvenlik özeti --}}
        <x-dash.card id="security" :title="$titles['security']" span="lg:col-span-4">
            @php $fwOn = (bool) ($net['firewall']['active'] ?? false); $tfa = (bool) $user->two_factor_confirmed_at; @endphp
            <div class="grid grid-cols-2 gap-2.5">
                <a href="{{ route('security.ssh') }}" wire:navigate class="np-tile"><div class="font-mono text-2xl font-bold">{{ ($X['ssh_failed_24h'] ?? -1) < 0 ? '—' : $X['ssh_failed_24h'] }}</div><div class="text-xs np-muted">{{ __('başarısız SSH girişi · 24 sa') }}</div></a>
                <a href="{{ route('security.autoban') }}" wire:navigate class="np-tile"><div class="font-mono text-2xl font-bold">{{ $X['blocks']['temp'] ?? 0 }}<span class="text-[13px] font-normal np-muted"> + {{ $X['blocks']['perm'] ?? 0 }}</span></div><div class="text-xs np-muted">{{ __('engelli IP (geçici + kalıcı)') }}</div></a>
            </div>
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-[13px]">
                <dt class="np-muted">{{ __('Güvenlik duvarı') }}</dt><dd class="text-right">@if ($fwOn)<span class="np-badge np-badge-ok">{{ __('açık') }}</span>@else<span class="np-badge np-badge-accent">{{ __('kapalı') }}</span>@endif</dd>
                <dt class="np-muted">{{ __('Senin iki adımlı doğrulaman') }}</dt><dd class="text-right">@if ($tfa)<span class="np-badge np-badge-ok">{{ __('açık') }}</span>@else<span class="np-badge np-badge-warn">{{ __('kapalı') }}</span>@endif</dd>
                <dt class="np-muted">{{ __('Güvenlik güncellemesi') }}</dt><dd class="text-right">@if ($updates)<span class="np-badge {{ ($updates['security'] ?? 0) ? 'np-badge-warn' : 'np-badge-ok' }}">{{ ($updates['security'] ?? 0) ? __(':n bekliyor', ['n' => $updates['security']]) : __('yok') }}</span>@else — @endif</dd>
            </dl>
            <div class="mt-auto flex gap-2"><a href="{{ route('security.firewall') }}" wire:navigate class="np-btn flex-1 !py-1.5 text-[13px]">{{ __('Güvenlik duvarı') }}</a><a href="{{ route('security.autoban') }}" wire:navigate class="np-btn flex-1 !py-1.5 text-[13px]">{{ __('Otomatik engelleme') }}</a></div>
        </x-dash.card>

        {{-- Bakım ve yedek --}}
        <x-dash.card id="maintenance" :title="$titles['maintenance']" span="lg:col-span-4">
            @php $bl = $backup['last'] ?? null; $bState = ['ok' => ['np-badge-ok', __('başarılı')], 'partial' => ['np-badge-warn', __('uyarılı')], 'failed' => ['np-badge-accent', __('başarısız')]][$bl['state'] ?? ''] ?? ['np-badge-off', '—']; @endphp
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-[13px]">
                <dt class="np-muted">{{ __('Son yedek') }}</dt><dd class="text-right">@if ($bl){{ $ago($bl['at']) }} <span class="np-badge {{ $bState[0] }} ml-1">{{ $bState[1] }}</span>@else<span class="np-muted">{{ __('henüz yok') }}</span>@endif</dd>
                <dt class="np-muted">{{ __('Zamanlanmış yedek') }}</dt><dd class="text-right">@if (! empty($backup['local']))<span class="np-badge np-badge-ok">{{ __('her gün :t', ['t' => $backup['time'] ?? '']) }}</span>@else<span class="np-badge np-badge-warn">{{ __('kapalı') }}</span>@endif</dd>
                <dt class="np-muted">{{ __('Otomatik SSL') }}</dt><dd class="text-right">@if ($maint['auto_ssl'] === null) — @elseif ($maint['auto_ssl'])<span class="np-badge np-badge-ok">{{ __('açık') }}</span>@else<span class="np-badge np-badge-warn">{{ __('kapalı') }}</span>@endif</dd>
                <dt class="np-muted">{{ __('NonePanel') }}</dt><dd class="truncate text-right font-mono" title="{{ $maint['np']['current'] ?? '' }}">{{ \Illuminate\Support\Str::before($maint['np']['current'] ?? '—', '+') }}@if (! empty($maint['np']['available'])) <span class="np-badge np-badge-warn ml-1 font-sans">{{ __(':v hazır', ['v' => $maint['np']['latest']]) }}</span>@endif</dd>
                <dt class="np-muted">{{ __('Sistem güncellemeleri') }}</dt><dd class="text-right">{{ $updates ? __(':n paket', ['n' => $updates['total']]) : '—' }}</dd>
            </dl>
            <div class="mt-auto flex gap-2"><a href="{{ route('backup.index') }}" wire:navigate class="np-btn flex-1 !py-1.5 text-[13px]">{{ __('Yedekleme') }}</a><a href="{{ route('updates.index') }}" wire:navigate class="np-btn flex-1 !py-1.5 text-[13px]">{{ __('Güncellemeler') }}</a></div>
        </x-dash.card>

        {{-- En çok kaynak kullanan süreçler --}}
        <x-dash.card id="procs" :title="$titles['procs']" span="lg:col-span-6">
            <x-slot:meta><a href="{{ route('server.tools') }}" wire:navigate class="text-[13px] underline np-muted">{{ __('Tüm süreçler') }}</a></x-slot:meta>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[420px] border-collapse text-[13px]">
                    <thead><tr class="text-left np-muted"><th class="pb-2 font-semibold">{{ __('Süreç') }}</th><th class="pb-2 font-semibold">{{ __('Kullanıcı') }}</th><th class="pb-2 text-right font-semibold">CPU</th><th class="pb-2 text-right font-semibold">{{ __('Bellek') }}</th></tr></thead>
                    <tbody>
                        @forelse ($X['procs']['top'] ?? [] as $p)
                            <tr class="border-t" style="border-color:var(--border)" wire:key="proc-{{ $p['pid'] }}">
                                <td class="max-w-[220px] truncate py-2 font-mono" title="{{ $p['cmd'] }}">{{ \Illuminate\Support\Str::limit($p['cmd'], 40) }} <span class="np-muted">{{ $p['pid'] }}</span></td>
                                <td class="py-2">{{ $p['user'] }}</td>
                                <td class="py-2 text-right font-mono" @if ($p['cpu'] >= 50) style="color:var(--warning)" @endif>%{{ $D::n($p['cpu']) }}</td>
                                <td class="py-2 text-right font-mono">{{ $p['rss_mb'] >= 1024 ? $D::n($p['rss_mb'] / 1024).' GB' : round($p['rss_mb']).' MB' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-3 np-muted">{{ __('Süreç listesi alınamadı.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </x-dash.card>

        {{-- Diskler --}}
        <x-dash.card id="disks" :title="$titles['disks']" span="lg:col-span-6">
            <div class="flex flex-col gap-3.5">
                @forelse ($X['disks'] ?? [] as $d)
                    @php $dc = $d['percent'] >= 95 ? 'var(--accent)' : ($d['percent'] >= 85 ? 'var(--warning)' : 'var(--chart-disk)'); @endphp
                    <div wire:key="disk-{{ md5($d['mount']) }}">
                        <div class="mb-1.5 flex flex-wrap items-baseline justify-between gap-2 text-[13px]"><span><span class="font-mono font-semibold">{{ $d['mount'] }}</span> <span class="text-xs np-muted">{{ $d['device'] }} · {{ $d['fstype'] }}</span></span><span class="font-mono">{{ $D::n($d['used_gb']) }} / {{ $D::n($d['total_gb']) }} GB · %{{ round($d['percent']) }}</span></div>
                        <div class="h-2 overflow-hidden rounded-full" style="background:var(--track)" role="img" aria-label="{{ __(':m yüzde :p dolu', ['m' => $d['mount'], 'p' => round($d['percent'])]) }}"><div class="h-full rounded-full transition-all duration-500" style="width:{{ max(1, $d['percent']) }}%;background:{{ $dc }}"></div></div>
                    </div>
                @empty
                    <p class="text-[13px] np-muted">{{ __('Disk bilgisi alınamadı.') }}</p>
                @endforelse
            </div>
        </x-dash.card>


        <x-dash.card id="mysql" :title="$titles['mysql']" span="lg:col-span-6">
            <x-slot:meta><div class="truncate font-mono text-xs np-muted">@if ($mysql['running'] ?? false){{ preg_replace('/-MariaDB.*/', '', $mysql['version']) }} · {{ $mysql['bind'] === '127.0.0.1' ? __('yalnızca').' ' : '' }}{{ $mysql['bind'] }}:{{ $mysql['port'] }}@else {{ __('çalışmıyor') }} @endif</div></x-slot:meta>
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
        </x-dash.card>

        <x-dash.card id="network" :title="$titles['network']" span="lg:col-span-6">
            <x-slot:meta><div class="hidden truncate font-mono text-xs np-muted sm:block">{{ $net['iface'] ?? '' }}@if ($net['speed_mbps'] ?? 0) · {{ $net['speed_mbps'] >= 1000 ? ($net['speed_mbps'] / 1000).' Gbit/s' : $net['speed_mbps'].' Mbit/s' }}@endif @foreach ($net['addresses'] ?? [] as $a) · {{ $a['address'] }}@endforeach</div></x-slot:meta>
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
        </x-dash.card>

        <x-dash.card id="audit" :title="$titles['audit']">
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
        </x-dash.card>
    </div>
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
