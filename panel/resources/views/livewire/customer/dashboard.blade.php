@php
    $nf = fn ($n) => number_format((int) $n, 0, ',', '.');
    $mb = fn ($v) => $v >= 1024 ? number_format($v / 1024, 1, ',', '.').' GB' : $nf($v).' MB';
    $kb = fn ($k) => $k < 1024 ? $nf($k).' KB' : $mb((int) round($k / 1024));
    $bytes = fn ($b) => $b >= 1073741824 ? number_format($b / 1073741824, 1, ',', '.').' GB' : ($b >= 1048576 ? number_format($b / 1048576, 1, ',', '.').' MB' : $nf($b / 1024).' KB');
    $lim = fn ($n) => $n === -1 ? '∞' : $nf($n);
    $pct = fn ($u, $m) => $m > 0 ? min(100, (int) round($u * 100 / $m)) : 0;
    $barColor = fn ($p) => $p >= 90 ? 'var(--accent)' : ($p >= 75 ? 'var(--warning)' : 'var(--success)');
    $L = $acc['limits'] ?? [];
    $diskUsedMb = (int) ($acc['disk_used_mb'] ?? 0);
    $addons = collect($domains ?: ($acc['domains'] ?? []))->where('kind', 'addon')->count();
    $subs = collect($domains ?: ($acc['domains'] ?? []))->where('kind', 'sub')->count();
    $tot = $stats['totals'] ?? [];
    // son 30 gün, boş günler sıfır
    $byDay = collect($stats['days'] ?? [])->keyBy('day');
    $series = collect(range(29, 0))->map(fn ($i) => now()->subDays($i)->format('Y-m-d'))->map(fn ($d) => ['day' => $d, 'visitors' => (int) ($byDay[$d]['visitors'] ?? 0), 'bytes' => (int) ($byDay[$d]['bytes'] ?? 0)])->all();
    $vmax = max(1, ...array_column($series, 'visitors'));
    $usage = [
        ['tone' => 'disk', 'icon' => 'folder', 'label' => __('Disk'), 'value' => isset($acc['disk_used_kb']) ? $kb((int) $acc['disk_used_kb']) : $mb($diskUsedMb), 'of' => ($L['disk_mb'] ?? 0) > 0 ? $mb($L['disk_mb']) : '∞', 'p' => $pct($diskUsedMb, $L['disk_mb'] ?? 0), 'route' => 'u.files'],
        ['tone' => 'info', 'icon' => 'list', 'label' => __('Dosya sayısı'), 'value' => $nf($acc['inodes_used'] ?? 0), 'of' => ($L['inodes'] ?? 0) > 0 ? $nf($L['inodes']) : '∞', 'p' => $pct($acc['inodes_used'] ?? 0, $L['inodes'] ?? 0), 'route' => null],
        ['tone' => 'ram', 'icon' => 'db', 'label' => __('Veritabanı'), 'value' => $nf(count($dbs)), 'of' => $lim($dbLimit), 'p' => $pct(count($dbs), $dbLimit), 'route' => 'u.databases'],
    ];
    if ($mailLimit !== null) {
        $usage[] = ['tone' => 'warning', 'icon' => 'mail', 'label' => __('E-posta hesabı'), 'value' => $nf($mail['boxes']), 'of' => $lim($mailLimit), 'p' => $pct($mail['boxes'], $mailLimit), 'route' => 'u.mail', 'sub' => $mail['used_kb'] ? __(':s posta', ['s' => $kb($mail['used_kb'])]) : null];
    }
    $usage[] = ['tone' => 'success', 'icon' => 'globe', 'label' => __('Ek alan adı'), 'value' => $nf($addons), 'of' => $lim($domainLimit), 'p' => $pct($addons, $domainLimit), 'route' => 'u.domains', 'sub' => __(':n alt alan adı / :l', ['n' => $subs, 'l' => $lim($subLimit)])];
    $memUsed = (int) ($acc['memory_mb_used'] ?? 0); $memMax = (int) ($L['memory_mb'] ?? 0);
    $tasks = (int) ($acc['tasks_used'] ?? 0); $tasksMax = (int) ($L['tasks'] ?? 0);
    $diskP = $pct($diskUsedMb, $L['disk_mb'] ?? 0);
    // halka gösterge (r=42, çevre ≈ 263.9)
    $ring = fn ($p) => round(263.9 * (100 - max(0, min(100, $p))) / 100, 1);
@endphp
@php
    $titles = ['attention' => __('Dikkat gerektirenler'), 'usage' => __('Kullanım'), 'visits' => __('Son 30 gün'), 'resources' => __('Kaynaklar'), 'mailq' => __('Giden posta'),
        'backup' => __('Yedekler'), 'apps' => __('Uygulamalar'), 'sites' => __('Sitelerin'), 'shortcuts' => __('Hızlı erişim'), 'sftp' => __('Dosya yükleme (SFTP)'), 'dbconn' => __('Veritabanı bağlantısı')];
    $lvl = ['critical' => ['var(--accent)', 'var(--accent-text)', 'var(--accent-soft)'], 'warning' => ['var(--warning)', 'var(--warning)', 'color-mix(in srgb, var(--warning) 14%, transparent)'], 'info' => ['var(--info)', 'var(--info)', 'var(--info-soft)']];
    $ago = fn ($t) => $t ? \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->diffForHumans() : '—';
@endphp
<div class="flex flex-col gap-6" x-data="npDash" data-ids='@json(\App\Livewire\Customer\Dashboard::WIDGETS)' data-layout='@json($layout)'>
    <section class="np-hero np-rise">
        <div class="relative z-10 flex flex-wrap items-center justify-between gap-6">
            <div class="min-w-0">
                <p class="text-[13px] font-semibold np-muted">{{ __('Hoş geldin') }}, <span class="font-mono">{{ $me->username }}</span></p>
                <h1 class="mt-1 break-all text-[34px] font-extrabold tracking-[-0.8px]">{{ $me->domain }}</h1>
                <div class="mt-3 flex flex-wrap items-center gap-2">
                    @if (($acc['status'] ?? $me->status) === 'active')
                        <span class="np-pill np-pill-ok"><span class="np-dot"></span>{{ __('Etkin') }}</span>
                    @else
                        <span class="np-pill np-pill-bad">{{ __('Askıda') }}</span>
                    @endif
                    <span class="np-pill"><x-icon name="box" :size="13" />{{ $me->package?->label() ?? __('Paket yok') }}</span>
                    @if ($me->expires_at)<span class="np-pill"><x-icon name="clock" :size="13" />{{ __('Bitiş: :d', ['d' => $me->expires_at->translatedFormat('j F Y')]) }}</span>@endif
                    <span class="np-pill font-mono"><x-icon name="server" :size="13" />{{ ($acc['ip'] ?? '') ?: (($acc['main_ip'] ?? '') ?: '—') }}</span>
                </div>
                <div class="mt-5 flex flex-wrap gap-2">
                    <a href="https://{{ $me->domain }}" target="_blank" rel="noopener" class="np-btn inline-flex items-center gap-2"><x-icon name="external" :size="16" />{{ __('Siteyi aç') }}</a>
                    @if (\App\Services\Features::effective($me, 'file_manager'))<a href="{{ route('u.files') }}" wire:navigate class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="folder" :size="16" />{{ __('Dosya yöneticisi') }}</a>@endif
                </div>
            </div>
            <div class="flex items-center gap-4">
                <div class="np-ring" role="img" aria-label="{{ __('Disk') }} %{{ $diskP }}">
                    <svg viewBox="0 0 100 100" aria-hidden="true"><circle cx="50" cy="50" r="42" class="np-ring-track" /><circle cx="50" cy="50" r="42" class="np-ring-val" style="stroke:{{ $barColor($diskP) }};stroke-dashoffset:{{ $ring($diskP) }}" /></svg>
                    <div class="np-ring-label"><span class="text-[22px] font-extrabold">%{{ $diskP }}</span><span class="text-[11px] np-muted">{{ __('Disk') }}</span></div>
                </div>
                <div class="text-[13px] leading-relaxed">
                    <div class="font-bold">{{ isset($acc['disk_used_kb']) ? $kb((int) $acc['disk_used_kb']) : $mb($diskUsedMb) }}</div>
                    <div class="np-muted">/ {{ ($L['disk_mb'] ?? 0) > 0 ? $mb($L['disk_mb']) : '∞' }}</div>
                </div>
            </div>
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <div class="-mb-2 flex justify-end"><x-dash.toolbar :titles="$titles" /></div>

    <div class="grid grid-cols-12 gap-4" wire:key="cdash-grid">
        <x-dash.card id="attention" :title="$titles['attention']">
            <x-slot:meta>@if (count($attention))<span class="np-badge np-badge-warn">{{ count($attention) }}</span>@else<span class="np-badge np-badge-ok">{{ __('her şey yolunda') }}</span>@endif</x-slot:meta>
            @forelse ($attention as $it)
                @php [$bc, $tc, $bg] = $lvl[$it['level']]; @endphp
                <div class="flex flex-wrap items-center gap-3 rounded-2xl border p-3" style="border-color:{{ $bc }}" wire:key="catt-{{ md5($it['id']) }}">
                    <span class="grid h-9 w-9 flex-none place-items-center rounded-xl" style="background:{{ $bg }};color:{{ $tc }}"><x-icon :name="$it['level'] === 'info' ? 'info' : 'alert'" :size="18" /></span>
                    <div class="min-w-0 flex-[1_1_240px]"><div class="break-all text-[14px] font-semibold">{{ $it['title'] }}</div><div class="text-[12.5px] np-muted">{{ $it['body'] }}</div></div>
                    <div class="flex flex-none items-center gap-1.5">
                        @if ($it['route'])<a href="{{ route($it['route']) }}" wire:navigate class="np-btn !py-1.5 text-[13px]">{{ $it['linkText'] }}</a>@endif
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
                <p class="text-[13px] np-muted">{{ __('Sertifikalar, kotalar, giden postalar, yedekler ve uygulamalar denetlendi; ilgilenmen gereken bir şey yok.') }}</p>
            @endforelse
        </x-dash.card>

        <x-dash.card id="usage" :title="$titles['usage']">
            <div class="grid gap-3 sm:grid-cols-2 {{ count($usage) >= 5 ? 'xl:grid-cols-5' : 'xl:grid-cols-4' }}">
        @foreach ($usage as $u)
            <div class="np-stat np-rise" data-tone="{{ $u['tone'] }}">
                <div class="flex items-center justify-between gap-2">
                    <span class="np-stat-ic"><x-icon :name="$u['icon']" :size="18" /></span>
                    @if ($u['route'])<a href="{{ route($u['route']) }}" wire:navigate class="np-stat-go" aria-label="{{ $u['label'] }} · {{ __('Yönet') }}"><x-icon name="chevron" :size="16" /></a>@endif
                </div>
                <div class="mt-3 text-[13px] font-semibold np-muted">{{ $u['label'] }}</div>
                <div class="text-[24px] font-extrabold leading-tight tracking-[-0.4px]">{{ $u['value'] }} <span class="text-[13px] font-medium np-muted">/ {{ $u['of'] }}</span></div>
                <div class="np-stat-bar" role="progressbar" aria-valuenow="{{ $u['p'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $u['label'] }}"><span style="width:{{ max($u['p'], $u['p'] > 0 ? 3 : 0) }}%;{{ $u['p'] >= 75 ? 'background:'.$barColor($u['p']) : '' }}"></span></div>
                <div class="mt-1.5 text-[12px] np-muted">{{ $u['sub'] ?? ($u['of'] === '∞' ? __('sınırsız') : __('%:p kullanılıyor', ['p' => $u['p']])) }}</div>
            </div>
        @endforeach
            </div>
        </x-dash.card>

        <x-dash.card id="visits" :title="$titles['visits']" span="lg:col-span-7">
            <x-slot:meta><a href="{{ route('u.stats') }}" wire:navigate class="text-[13px] underline np-muted">{{ __('Ayrıntılı istatistikler') }}</a></x-slot:meta>
            <div class="grid grid-cols-3 gap-3">
                @foreach ([['eye', __('Ziyaretçi'), $nf($tot['visitors'] ?? 0)], ['list', __('Sayfa görüntüleme'), $nf($tot['pages'] ?? 0)], ['refresh', __('Bant genişliği'), $bytes($tot['bytes'] ?? 0)]] as [$ic, $l, $v])
                    <div class="np-mini"><span class="np-mini-ic"><x-icon :name="$ic" :size="15" /></span><div class="min-w-0"><div class="truncate text-[12px] np-muted">{{ $l }}</div><div class="text-[20px] font-extrabold leading-tight">{{ $v }}</div></div></div>
                @endforeach
            </div>
            @if (($tot['hits'] ?? 0) > 0)
                <svg viewBox="0 0 300 64" preserveAspectRatio="none" class="block h-32 w-full" role="img" aria-label="{{ __('Günlük ziyaretçi, son 30 gün') }}">
                    <defs><linearGradient id="np-vg" x1="0" y1="0" x2="0" y2="1"><stop offset="0" stop-color="var(--info)" /><stop offset="1" stop-color="var(--info)" stop-opacity=".35" /></linearGradient></defs>
                    <line x1="0" x2="300" y1="64" y2="64" stroke="var(--border)" vector-effect="non-scaling-stroke" />
                    @foreach ($series as $i => $r)
                        @php $bh = $r['visitors'] > 0 ? max(2, 60 * $r['visitors'] / $vmax) : 0; @endphp
                        <g><title>{{ \Illuminate\Support\Carbon::parse($r['day'])->translatedFormat('j M') }} · {{ __('Ziyaretçi') }} {{ $nf($r['visitors']) }} · {{ $bytes($r['bytes']) }}</title>
                            <rect x="{{ $i * 10 }}" y="0" width="10" height="64" fill="transparent" />
                            @if ($bh > 0)<rect x="{{ $i * 10 + 1.5 }}" y="{{ 64 - $bh }}" width="7" height="{{ $bh }}" rx="2" fill="url(#np-vg)" class="np-vbar" />@endif</g>
                    @endforeach
                </svg>
            @else
                <p class="text-[13px] np-muted">{{ __('Henüz ziyaret kaydı yok. Siten ziyaret aldıkça burada görünür (5 dakikada bir güncellenir).') }}</p>
            @endif
        </x-dash.card>

        <x-dash.card id="resources" :title="$titles['resources']" span="lg:col-span-5">
            <div class="grid grid-cols-2 gap-3">
                @foreach ([[__('Bellek (RAM)'), $mb($memUsed), $memMax > 0 ? $mb($memMax) : '∞', $pct($memUsed, $memMax), 'var(--chart-ram)'], [__('Çalışan işlem'), $nf($tasks), $tasksMax > 0 ? $nf($tasksMax) : '∞', $pct($tasks, $tasksMax), 'var(--chart-cpu)']] as [$l, $v, $of, $p, $c])
                    <div class="np-mini flex-col !items-center text-center">
                        <div class="np-ring np-ring-sm"><svg viewBox="0 0 100 100" aria-hidden="true"><circle cx="50" cy="50" r="42" class="np-ring-track" /><circle cx="50" cy="50" r="42" class="np-ring-val" style="stroke:{{ $p >= 75 ? $barColor($p) : $c }};stroke-dashoffset:{{ $ring($p) }}" /></svg>
                            <div class="np-ring-label"><span class="text-[15px] font-extrabold">%{{ $p }}</span></div></div>
                        <div class="flex items-center gap-1 text-[12px] np-muted">{{ $l }}<x-info-tip :label="$l" :text="$l === __('Bellek (RAM)') ? \App\Support\LimitHelp::text('memory_mb') : \App\Support\LimitHelp::text('tasks')" /></div><div class="text-[13px] font-bold">{{ $v }} <span class="font-normal np-muted">/ {{ $of }}</span></div>
                    </div>
                @endforeach
            </div>
            <dl class="grid grid-cols-[120px_1fr] gap-y-1.5 text-[13px]">
                <dt class="np-muted">{{ __('İşlemci sınırı') }}</dt><dd>{{ ($L['cpu_percent'] ?? 0) > 0 ? __(':n çekirdek', ['n' => rtrim(rtrim(number_format($L['cpu_percent'] / 100, 2, ',', '.'), '0'), ',.')]) : __('sınırsız') }}</dd>
                <dt class="np-muted">{{ __('PHP') }}</dt><dd><span class="font-mono">{{ $acc['php'] ?? $me->php }}</span> · @if (($acc['fpm_state'] ?? '') === 'active')<span style="color:var(--success)">{{ __('çalışıyor') }}</span>@else<span class="np-muted">{{ __('boşta') }}</span>@endif</dd>
                <dt class="np-muted">{{ __('IP adresi') }}</dt><dd class="font-mono">{{ ($acc['ip'] ?? '') ?: (($acc['main_ip'] ?? '') ?: '—') }}</dd>
            </dl>
        </x-dash.card>

        @if ($mailq !== null)
        <x-dash.card id="mailq" :title="$titles['mailq']" span="lg:col-span-6">
            <x-slot:meta>@if (($mailq['total'] ?? 0) > 0)<span class="np-badge np-badge-warn">{{ __(':n bekliyor', ['n' => $mailq['total']]) }}</span>@elseif (! empty($mailq['installed']))<span class="np-badge np-badge-ok">{{ __('kuyruk boş') }}</span>@endif</x-slot:meta>
            @if (empty($mailq['installed']))
                <p class="text-[13px] np-muted">{{ __('Bu sunucuda e-posta servisi kurulu değil.') }}</p>
            @elseif (($mailq['total'] ?? 0) === 0)
                <div class="flex items-center gap-3 rounded-2xl p-4" style="background:var(--success-soft)"><span style="color:var(--success)"><x-icon name="check" :size="20" /></span><div class="text-[13px]">{{ __('Alan adlarından gönderilip teslim edilemeyen e-posta yok.') }}</div></div>
                <p class="text-[12px] np-muted">{{ __('Bir ileti alıcının sunucusu tarafından geçici olarak reddedilirse burada görünür; sunucu birkaç gün boyunca yeniden dener.') }}</p>
            @else
                <ul class="flex flex-col">
                    @foreach (array_slice($mailq['items'], 0, 6) as $q)
                        <li class="flex flex-wrap items-start gap-x-3 gap-y-1 border-b py-2.5 last:border-0" style="border-color:var(--border)" wire:key="mq-{{ $q['id'] }}">
                            <div class="min-w-0 flex-[1_1_260px]">
                                <div class="truncate text-[13px] font-semibold"><span class="np-muted">{{ __('Kime') }}:</span> <span class="font-mono">{{ implode(', ', $q['recipients']) }}</span></div>
                                <div class="truncate text-[12px] np-muted"><span class="font-mono">{{ $q['sender'] }}</span> · {{ $ago($q['arrival']) }}@if ($q['queue'] === 'hold') · {{ __('bekletmede') }}@endif</div>
                                @if ($q['reason'])<div class="mt-0.5 line-clamp-2 text-[12px]" style="color:var(--warning)" title="{{ $q['reason'] }}">{{ $q['reason'] }}</div>@endif
                            </div>
                            <div class="flex flex-none gap-1.5">
                                <button type="button" wire:click="retryOne('{{ $q['id'] }}')" class="np-btn !py-1 text-[12px]">{{ __('Yeniden dene') }}</button>
                                <button type="button" wire:click="askDeleteOne('{{ $q['id'] }}')" class="np-btn !py-1 text-[12px]" style="color:var(--accent-text)">{{ __('Sil') }}</button>
                            </div>
                        </li>
                    @endforeach
                </ul>
                @if ($mailq['total'] > 6)<p class="text-[12px] np-muted">{{ __('+:n ileti daha', ['n' => $mailq['total'] - 6]) }}</p>@endif
                <div class="mt-auto flex flex-wrap gap-2">
                    <button type="button" wire:click="retryMail" wire:loading.attr="disabled" wire:target="retryMail" class="np-btn flex-1 !py-1.5 text-[13px]">{{ __('Tümünü yeniden dene') }}</button>
                    <button type="button" wire:click="askDeleteMail" class="np-btn flex-1 !py-1.5 text-[13px]">{{ __('Tümünü sil') }}</button>
                </div>
                <p class="text-[12px] np-muted">{{ __('Sebep satırı alıcı sunucunun yanıtıdır. Adres yanlışsa sil; alıcı geçici olarak reddediyorsa beklemek yeterli. Sık tekrarlıyorsa hizmet sağlayıcına sebebi ilet.') }}</p>
            @endif
        </x-dash.card>
        @endif

        @if ($backup !== null)
        <x-dash.card id="backup" :title="$titles['backup']" span="lg:col-span-3">
            <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-[13px]">
                <dt class="np-muted">{{ __('Son yedek') }}</dt><dd class="text-right">@if ($backup['last']){{ $ago($backup['last']) }}@if ($backup['error']) <span class="np-badge np-badge-accent ml-1">{{ __('alınamadı') }}</span>@endif @else<span class="np-muted">{{ __('henüz yok') }}</span>@endif</dd>
                <dt class="np-muted">{{ __('Saklanan') }}</dt><dd class="text-right">{{ __(':n yedek', ['n' => $backup['count']]) }}</dd>
            </dl>
            <p class="text-[12px] np-muted">{{ __('Sunucu yedeklerinden dosya, klasör ya da veritabanı geri yükleyebilir, arşivi indirebilirsin.') }}</p>
            <a href="{{ route('u.backups') }}" wire:navigate class="np-btn mt-auto !py-1.5 text-[13px]">{{ __('Yedekler') }}</a>
        </x-dash.card>
        @endif

        <x-dash.card id="apps" :title="$titles['apps']" span="lg:col-span-3">
            @forelse (array_slice($apps, 0, 5) as $a)
                <div class="flex items-center justify-between gap-2 text-[13px]">
                    <div class="min-w-0"><div class="truncate font-semibold">{{ $a['title'] }}</div><div class="truncate font-mono text-[11.5px] np-muted">{{ preg_replace('#^https?://#', '', $a['url']) }}</div></div>
                    @if ($a['update_to'])<span class="np-badge np-badge-warn flex-none">{{ $a['update_to'] }}</span>@else<span class="np-badge np-badge-ok flex-none font-mono">{{ $a['version'] ?: '—' }}</span>@endif
                </div>
            @empty
                <p class="text-[13px] np-muted">{{ __('Kurulu hazır uygulama yok. WordPress gibi uygulamaları tek tıkla kurabilirsin.') }}</p>
            @endforelse
            <a href="{{ route('u.webapps') }}" wire:navigate class="np-btn mt-auto !py-1.5 text-[13px]">{{ __('Uygulamalar') }}</a>
        </x-dash.card>

        @if ($domains)
        <x-dash.card id="sites" :title="$titles['sites']">
            <x-slot:meta><a href="{{ route('u.domains') }}" wire:navigate class="text-[13px] underline np-muted">{{ __('Alan adlarını yönet') }}</a></x-slot:meta>
            <ul class="flex flex-col">
                @foreach ($domains as $d)
                    @php $ssl = $d['ssl'] ?? null; $exp = $ssl && ! empty($ssl['not_after']) ? \Illuminate\Support\Carbon::parse($ssl['not_after']) : null; @endphp
                    <li class="np-siterow flex flex-wrap items-center gap-x-3 gap-y-1 rounded-xl px-3 py-2.5">
                        <a href="http{{ ! empty($d['ssl_active']) ? 's' : '' }}://{{ $d['name'] }}" target="_blank" rel="noopener noreferrer" class="min-w-0 flex-1 truncate font-mono text-[14px] font-semibold hover:underline">{{ $d['name'] }}</a>
                        <span class="text-[12px] np-muted">{{ ['primary' => __('ana alan adı'), 'addon' => __('ek alan adı'), 'sub' => __('alt alan adı'), 'alias' => __('takma ad'), 'parked' => __('park')][$d['kind'] ?? ''] ?? ($d['kind'] ?? '') }}</span>
                        @if ($exp)
                            <span class="np-badge" style="background:var(--surface-2)"><span style="color:{{ $exp->isPast() ? 'var(--accent-text)' : (now()->diffInDays($exp) < 14 ? 'var(--warning)' : 'var(--success)') }}"><x-icon name="shield" :size="13" /></span> {{ __('SSL · :d', ['d' => $exp->translatedFormat('j M Y')]) }}</span>
                        @elseif (! empty($d['ssl_active']))
                            <span class="np-badge" style="background:var(--surface-2)"><span style="color:var(--success)"><x-icon name="shield" :size="13" /></span> {{ __('SSL') }}</span>
                        @else
                            <span class="np-badge" style="background:var(--surface-2)">{{ __('SSL yok') }}</span>
                        @endif
                    </li>
                @endforeach
            </ul>
        </x-dash.card>
        @endif

        <x-dash.card id="shortcuts" :title="$titles['shortcuts']">
            <x-slot:meta><a href="{{ route('u.menu') }}" wire:navigate class="text-[13px] underline np-muted">{{ __('Sırayı değiştir') }}</a></x-slot:meta>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6">
            @foreach ($shortcuts as $s)
                <a href="{{ route($s['route']) }}" wire:navigate class="np-qa flex flex-col items-center gap-2 rounded-2xl border px-3 py-4 text-center text-[13px] font-semibold">
                    <span class="np-qa-ic grid h-10 w-10 place-items-center rounded-xl"><x-icon :name="$s['icon']" :size="18" /></span>
                    <span class="leading-tight">{{ $s['label'] }}</span>
                </a>
            @endforeach
        </div>
        </x-dash.card>

        <x-dash.card id="sftp" :title="$titles['sftp']" span="lg:col-span-6">
            <dl class="grid grid-cols-[140px_1fr] gap-y-2 text-sm">
                <dt class="np-muted">{{ __('Sunucu') }}</dt><dd class="font-mono">{{ request()->getHost() }}</dd>
                <dt class="np-muted">{{ __('Port') }}</dt><dd class="font-mono">{{ $acc['sftp_port'] ?? 22 }}</dd>
                <dt class="np-muted">{{ __('Kullanıcı adı') }}</dt><dd class="font-mono">{{ $me->username }}</dd>
                <dt class="np-muted">{{ __('Parola') }}</dt><dd>{{ __('Panel parolanla aynı') }}</dd>
                <dt class="np-muted">{{ __('Site klasörü') }}</dt><dd class="font-mono">public_html</dd>
            </dl>
            <p class="text-[12px] np-muted">{{ __('FileZilla ya da WinSCP\'de protokol olarak SFTP seç. Yalnızca kendi klasörünü görürsün.') }}</p>
        </x-dash.card>

        <x-dash.card id="dbconn" :title="$titles['dbconn']" span="lg:col-span-6">
            <dl class="grid grid-cols-[140px_1fr] gap-y-2 text-sm">
                <dt class="np-muted">{{ __('Siteden') }}</dt><dd class="font-mono">localhost : 3306</dd>
                <dt class="np-muted">{{ __('Dışarıdan') }}</dt><dd><span class="font-mono">{{ ($acc['ip'] ?? '') ?: (($acc['main_ip'] ?? '') ?: request()->getHost()) }} : 3306</span> <span class="np-muted">— {{ __('yalnızca izin verdiğin IP\'lerden') }}</span></dd>
                <dt class="np-muted">{{ __('Ad öneki') }}</dt><dd class="font-mono">{{ $me->username }}_</dd>
            </dl>
            <a href="{{ route('u.databases') }}#uzaktan-erisim" wire:navigate class="self-start text-[13px] underline np-muted">{{ __('Uzaktan erişim izinleri') }}</a>
        </x-dash.card>
    </div>

    @if ($pendingMail)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('pendingMail', null)" wire:key="mq-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="mq-title" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="trash" :size="22" /></div>
                <h2 id="mq-title" class="mb-2 mt-4 text-xl font-bold">{{ __(':n ileti kuyruktan silinsin mi?', ['n' => count($pendingMail)]) }}</h2>
                <p class="text-sm leading-relaxed np-muted">{{ __('Silinen ileti alıcıya ulaşmaz ve geri getirilemez; gerekirse yeniden göndermen gerekir.') }}</p>
                <div class="mt-6 flex justify-end gap-2.5">
                    <button type="button" wire:click="$set('pendingMail', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="confirmDeleteMail" wire:loading.attr="disabled" class="np-btn np-btn-primary">{{ __('Sil') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
