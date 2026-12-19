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
        ['icon' => 'folder', 'label' => __('Disk'), 'value' => isset($acc['disk_used_kb']) ? $kb((int) $acc['disk_used_kb']) : $mb($diskUsedMb), 'of' => ($L['disk_mb'] ?? 0) > 0 ? $mb($L['disk_mb']) : '∞', 'p' => $pct($diskUsedMb, $L['disk_mb'] ?? 0), 'route' => 'u.files'],
        ['icon' => 'list', 'label' => __('Dosya sayısı'), 'value' => $nf($acc['inodes_used'] ?? 0), 'of' => ($L['inodes'] ?? 0) > 0 ? $nf($L['inodes']) : '∞', 'p' => $pct($acc['inodes_used'] ?? 0, $L['inodes'] ?? 0), 'route' => null],
        ['icon' => 'db', 'label' => __('Veritabanı'), 'value' => $nf(count($dbs)), 'of' => $lim($dbLimit), 'p' => $pct(count($dbs), $dbLimit), 'route' => 'u.databases'],
    ];
    if ($mailLimit !== null) {
        $usage[] = ['icon' => 'mail', 'label' => __('E-posta kutusu'), 'value' => $nf($mail['boxes']), 'of' => $lim($mailLimit), 'p' => $pct($mail['boxes'], $mailLimit), 'route' => 'u.mail', 'sub' => $mail['used_kb'] ? __(':s posta', ['s' => $kb($mail['used_kb'])]) : null];
    }
    $usage[] = ['icon' => 'globe', 'label' => __('Ek alan adı'), 'value' => $nf($addons), 'of' => $lim($domainLimit), 'p' => $pct($addons, $domainLimit), 'route' => 'u.domains', 'sub' => __(':n alt alan adı / :l', ['n' => $subs, 'l' => $lim($subLimit)])];
    $memUsed = (int) ($acc['memory_mb_used'] ?? 0); $memMax = (int) ($L['memory_mb'] ?? 0);
    $tasks = (int) ($acc['tasks_used'] ?? 0); $tasksMax = (int) ($L['tasks'] ?? 0);
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-end justify-between gap-4">
        <div class="min-w-0">
            <p class="text-[13px] np-muted">{{ __('Hoş geldin') }}, <span class="font-mono">{{ $me->username }}</span></p>
            <h1 class="break-all text-[30px] font-bold tracking-[-0.6px]">{{ $me->domain }}</h1>
            <p class="mt-1 text-[14px] np-muted">{{ $me->package?->label() ?? __('Paket yok') }}@if ($me->expires_at) · {{ __('Bitiş: :d', ['d' => $me->expires_at->translatedFormat('j F Y')]) }}@endif
                · @if (($acc['status'] ?? $me->status) === 'active')<span style="color:var(--success)">{{ __('Etkin') }}</span>@else<span style="color:var(--accent-text)">{{ __('Askıda') }}</span>@endif</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <a href="https://{{ $me->domain }}" target="_blank" rel="noopener" class="np-btn inline-flex items-center gap-2"><x-icon name="external" :size="16" />{{ __('Siteyi aç') }}</a>
            @if (\App\Services\Features::effective($me, 'file_manager'))<a href="{{ route('u.files') }}" wire:navigate class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="folder" :size="16" />{{ __('Dosya yöneticisi') }}</a>@endif
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($warnings)
        <section class="np-card np-rise flex flex-col gap-2 !p-5" style="border-color:var(--warning)" role="status">
            <div class="flex items-center gap-2 text-[14px] font-bold"><span style="color:var(--warning)"><x-icon name="alert" :size="18" /></span>{{ __('Dikkat gerektiren siteler') }}</div>
            <ul class="flex flex-col gap-1 text-[13px]">
                @foreach ($warnings as $w)
                    <li><span class="font-mono font-semibold">{{ $w['name'] }}</span> —
                        @if ($w['kind'] === 'nossl'){{ __('SSL sertifikası yok; ziyaretçiler "güvenli değil" uyarısı görür.') }}
                        @elseif ($w['kind'] === 'expired'){{ __('SSL sertifikasının süresi doldu.') }}
                        @else{{ __('SSL sertifikasının süresi :n gün içinde doluyor.', ['n' => max(0, $w['days'])]) }}@endif
                    </li>
                @endforeach
            </ul>
            <a href="{{ route('u.domains') }}" wire:navigate class="self-start text-[13px] font-semibold underline">{{ __('Alan adları ve SSL\'e git') }}</a>
        </section>
    @endif

    <section class="grid gap-3 sm:grid-cols-2 {{ count($usage) >= 5 ? 'xl:grid-cols-5' : 'xl:grid-cols-4' }}" aria-label="{{ __('Kullanım') }}">
        @foreach ($usage as $u)
            <div class="np-card np-rise flex flex-col gap-1 !p-5">
                <div class="flex items-center gap-2 text-[13px] np-muted"><x-icon :name="$u['icon']" :size="15" />{{ $u['label'] }}</div>
                <div class="text-[22px] font-bold leading-tight">{{ $u['value'] }} <span class="text-[13px] font-normal np-muted">/ {{ $u['of'] }}</span></div>
                <div class="mt-1 h-1.5 overflow-hidden rounded-full" style="background:var(--track)" role="progressbar" aria-valuenow="{{ $u['p'] }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ $u['label'] }}"><div class="h-full rounded-full" style="width:{{ $u['p'] }}%;background:{{ $barColor($u['p']) }}"></div></div>
                <div class="mt-0.5 flex items-center justify-between text-[12px] np-muted"><span>{{ $u['sub'] ?? ($u['of'] === '∞' ? __('sınırsız') : __('%:p kullanılıyor', ['p' => $u['p']])) }}</span>
                    @if ($u['route'])<a href="{{ route($u['route']) }}" wire:navigate class="underline">{{ __('Yönet') }}</a>@endif</div>
            </div>
        @endforeach
    </section>

    <section class="grid gap-3 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)]">
        <div class="np-card np-rise flex flex-col gap-3 !p-6">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-[15px] font-bold">{{ __('Son 30 gün') }}</h2>
                <a href="{{ route('u.stats') }}" wire:navigate class="text-[13px] underline np-muted">{{ __('Ayrıntılı istatistikler') }}</a>
            </div>
            <div class="grid grid-cols-3 gap-3">
                <div><div class="text-[12px] np-muted">{{ __('Ziyaretçi') }}</div><div class="text-[20px] font-bold">{{ $nf($tot['visitors'] ?? 0) }}</div></div>
                <div><div class="text-[12px] np-muted">{{ __('Sayfa görüntüleme') }}</div><div class="text-[20px] font-bold">{{ $nf($tot['pages'] ?? 0) }}</div></div>
                <div><div class="text-[12px] np-muted">{{ __('Bant genişliği') }}</div><div class="text-[20px] font-bold">{{ $bytes($tot['bytes'] ?? 0) }}</div></div>
            </div>
            @if (($tot['hits'] ?? 0) > 0)
                <svg viewBox="0 0 300 64" preserveAspectRatio="none" class="block h-16 w-full" role="img" aria-label="{{ __('Günlük ziyaretçi, son 30 gün') }}">
                    <line x1="0" x2="300" y1="64" y2="64" stroke="var(--border)" vector-effect="non-scaling-stroke" />
                    @foreach ($series as $i => $r)
                        @php $bh = $r['visitors'] > 0 ? max(2, 60 * $r['visitors'] / $vmax) : 0; @endphp
                        <g><title>{{ \Illuminate\Support\Carbon::parse($r['day'])->translatedFormat('j M') }} · {{ __('Ziyaretçi') }} {{ $nf($r['visitors']) }} · {{ $bytes($r['bytes']) }}</title>
                            <rect x="{{ $i * 10 }}" y="0" width="10" height="64" fill="transparent" />
                            @if ($bh > 0)<rect x="{{ $i * 10 + 1.5 }}" y="{{ 64 - $bh }}" width="7" height="{{ $bh }}" rx="2" fill="var(--info)" />@endif</g>
                    @endforeach
                </svg>
            @else
                <p class="text-[13px] np-muted">{{ __('Henüz ziyaret kaydı yok. Siten ziyaret aldıkça burada görünür (5 dakikada bir güncellenir).') }}</p>
            @endif
        </div>

        <div class="np-card np-rise flex flex-col gap-3 !p-6">
            <h2 class="text-[15px] font-bold">{{ __('Kaynaklar') }}</h2>
            @foreach ([[__('Bellek (RAM)'), $mb($memUsed), $memMax > 0 ? $mb($memMax) : '∞', $pct($memUsed, $memMax)], [__('Çalışan işlem'), $nf($tasks), $tasksMax > 0 ? $nf($tasksMax) : '∞', $pct($tasks, $tasksMax)]] as [$l, $v, $of, $p])
                <div><div class="flex justify-between text-[13px]"><span class="np-muted">{{ $l }}</span><span class="font-semibold">{{ $v }} <span class="font-normal np-muted">/ {{ $of }}</span></span></div>
                    <div class="mt-1 h-1.5 overflow-hidden rounded-full" style="background:var(--track)"><div class="h-full rounded-full" style="width:{{ $p }}%;background:{{ $barColor($p) }}"></div></div></div>
            @endforeach
            <dl class="grid grid-cols-[120px_1fr] gap-y-1.5 text-[13px]">
                <dt class="np-muted">{{ __('İşlemci sınırı') }}</dt><dd>{{ ($L['cpu_percent'] ?? 0) > 0 ? __(':n çekirdek', ['n' => rtrim(rtrim(number_format($L['cpu_percent'] / 100, 2, ',', '.'), '0'), ',')]) : __('sınırsız') }}</dd>
                <dt class="np-muted">{{ __('PHP') }}</dt><dd><span class="font-mono">{{ $acc['php'] ?? $me->php }}</span> · @if (($acc['fpm_state'] ?? '') === 'active')<span style="color:var(--success)">{{ __('çalışıyor') }}</span>@else<span class="np-muted">{{ __('boşta') }}</span>@endif</dd>
                <dt class="np-muted">{{ __('IP adresi') }}</dt><dd class="font-mono">{{ ($acc['ip'] ?? '') ?: (($acc['main_ip'] ?? '') ?: '—') }}</dd>
            </dl>
        </div>
    </section>

    @if ($domains)
        <section class="np-card np-rise flex flex-col gap-3 !p-6">
            <div class="flex items-center justify-between gap-2"><h2 class="text-[15px] font-bold">{{ __('Sitelerin') }}</h2><a href="{{ route('u.domains') }}" wire:navigate class="text-[13px] underline np-muted">{{ __('Alan adlarını yönet') }}</a></div>
            <ul class="flex flex-col">
                @foreach ($domains as $d)
                    @php $ssl = $d['ssl'] ?? null; $exp = $ssl && ! empty($ssl['not_after']) ? \Illuminate\Support\Carbon::parse($ssl['not_after']) : null; @endphp
                    <li class="flex flex-wrap items-center gap-x-3 gap-y-1 border-t py-2.5 first:border-t-0" style="border-color:var(--border)">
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
        </section>
    @endif

    <section class="np-card np-rise flex flex-col gap-3 !p-6" aria-labelledby="qa-title">
        <div class="flex flex-wrap items-center justify-between gap-2"><h2 id="qa-title" class="text-[15px] font-bold">{{ __('Hızlı erişim') }}</h2><a href="{{ route('u.menu') }}" wire:navigate class="text-[13px] underline np-muted">{{ __('Sırayı değiştir') }}</a></div>
        <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6">
            @foreach ($shortcuts as $s)
                <a href="{{ route($s['route']) }}" wire:navigate class="flex flex-col items-center gap-2 rounded-2xl border px-3 py-4 text-center text-[13px] font-semibold transition-colors hover:border-[var(--accent)]" style="border-color:var(--border);background:var(--surface)">
                    <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--surface-2);color:var(--accent-text)"><x-icon :name="$s['icon']" :size="18" /></span>
                    <span class="leading-tight">{{ $s['label'] }}</span>
                </a>
            @endforeach
        </div>
    </section>

    <section class="grid gap-3 lg:grid-cols-2">
        <div class="np-card flex flex-col gap-3 !p-6">
            <h2 class="text-[15px] font-bold">{{ __('Dosya yükleme (SFTP)') }}</h2>
            <dl class="grid grid-cols-[140px_1fr] gap-y-2 text-sm">
                <dt class="np-muted">{{ __('Sunucu') }}</dt><dd class="font-mono">{{ request()->getHost() }}</dd>
                <dt class="np-muted">{{ __('Port') }}</dt><dd class="font-mono">{{ $acc['sftp_port'] ?? 22 }}</dd>
                <dt class="np-muted">{{ __('Kullanıcı adı') }}</dt><dd class="font-mono">{{ $me->username }}</dd>
                <dt class="np-muted">{{ __('Parola') }}</dt><dd>{{ __('Panel parolanla aynı') }}</dd>
                <dt class="np-muted">{{ __('Site klasörü') }}</dt><dd class="font-mono">public_html</dd>
            </dl>
            <p class="text-[12px] np-muted">{{ __('FileZilla ya da WinSCP\'de protokol olarak SFTP seç. Yalnızca kendi klasörünü görürsün.') }}</p>
        </div>
        <div class="np-card flex flex-col gap-3 !p-6">
            <h2 class="text-[15px] font-bold">{{ __('Veritabanı bağlantısı') }}</h2>
            <dl class="grid grid-cols-[140px_1fr] gap-y-2 text-sm">
                <dt class="np-muted">{{ __('Siteden') }}</dt><dd class="font-mono">localhost : 3306</dd>
                <dt class="np-muted">{{ __('Dışarıdan') }}</dt><dd><span class="font-mono">{{ ($acc['ip'] ?? '') ?: (($acc['main_ip'] ?? '') ?: request()->getHost()) }} : 3306</span> <span class="np-muted">— {{ __('yalnızca izin verdiğin IP\'lerden') }}</span></dd>
                <dt class="np-muted">{{ __('Ad öneki') }}</dt><dd class="font-mono">{{ $me->username }}_</dd>
            </dl>
            <a href="{{ route('u.databases') }}#uzaktan-erisim" wire:navigate class="self-start text-[13px] underline np-muted">{{ __('Uzaktan erişim izinleri') }}</a>
        </div>
    </section>
</div>
