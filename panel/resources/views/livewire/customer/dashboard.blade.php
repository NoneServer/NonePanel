@php
    $mb = fn ($v) => $v >= 1024 ? number_format($v / 1024, 1, ',', '.').' GB' : number_format((int) $v, 0, ',', '.').' MB';
    $kb = fn ($k) => $k < 1024 ? number_format((int) $k, 0, ',', '.').' KB' : $mb((int) round($k / 1024));
    $lim = fn ($n) => $n === -1 ? '∞' : $n;
    $diskUsed = (int) ($acc['disk_used_mb'] ?? 0); $diskMax = (int) ($acc['limits']['disk_mb'] ?? 0);
    $inUsed = (int) ($acc['inodes_used'] ?? 0); $inMax = (int) ($acc['limits']['inodes'] ?? 0);
    $pct = fn ($u, $m) => $m > 0 ? min(100, (int) round($u * 100 / $m)) : 0;
    $addons = collect($acc['domains'] ?? [])->where('kind', 'addon')->count();
    $subs = collect($acc['domains'] ?? [])->where('kind', 'sub')->count();
    $ssl = $acc['ssl'] ?? null;
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="break-all text-[30px] font-bold tracking-[-0.6px]">{{ $me->domain }}</h1>
        <p class="mt-1 text-[15px] np-muted">{{ __('Hesap') }}: <span class="font-mono">{{ $me->username }}</span> · {{ $me->package?->label() ?? __('Paket yok') }}@if ($me->expires_at) · {{ __('Bitiş: :d', ['d' => $me->expires_at->translatedFormat('j F Y')]) }}@endif</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ([[__('Disk'), isset($acc['disk_used_kb']) ? $kb((int) $acc['disk_used_kb']) : $mb($diskUsed), $diskMax ? __('/ :m', ['m' => $mb($diskMax)]) : '', $pct($diskUsed, $diskMax)], [__('Dosya sayısı'), number_format($inUsed, 0, ',', '.'), $inMax ? '/ '.number_format($inMax, 0, ',', '.') : '', $pct($inUsed, $inMax)]] as [$l, $v, $m, $p])
            <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ $l }}</div>
                <div class="mt-1 text-lg font-bold">{{ $v }} <span class="text-[13px] font-normal np-muted">{{ $m }}</span></div>
                <div class="mt-2 h-1.5 overflow-hidden rounded-full" style="background:var(--track)"><div class="h-full rounded-full" style="width:{{ $p }}%;background:{{ $p >= 90 ? 'var(--accent)' : ($p >= 75 ? 'var(--warning)' : 'var(--success)') }}"></div></div></div>
        @endforeach
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Veritabanı') }}</div><div class="mt-1 text-lg font-bold">{{ count($dbs) }} <span class="text-[13px] font-normal np-muted">/ {{ $lim($dbLimit) }}</span></div></div>
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Ek alan adı · alt alan adı') }}</div><div class="mt-1 text-lg font-bold">{{ $addons }} <span class="text-[13px] font-normal np-muted">/ {{ $lim($domainLimit) }}</span> · {{ $subs }} <span class="text-[13px] font-normal np-muted">/ {{ $lim($subLimit) }}</span></div></div>
    </section>

    <section class="grid gap-3 lg:grid-cols-2">
        <div class="np-card flex flex-col gap-3 !p-6">
            <h2 class="text-[15px] font-bold">{{ __('Site') }}</h2>
            <dl class="grid grid-cols-[140px_1fr] gap-y-2 text-sm">
                <dt class="np-muted">{{ __('Adres') }}</dt><dd><a href="https://{{ $me->domain }}" target="_blank" rel="noopener" class="font-mono underline">{{ $me->domain }}</a></dd>
                <dt class="np-muted">{{ __('PHP sürümü') }}</dt><dd class="font-mono">{{ $acc['php'] ?? $me->php }}</dd>
                <dt class="np-muted">{{ __('IP adresi') }}</dt><dd class="font-mono">{{ ($acc['ip'] ?? '') ?: (($acc['main_ip'] ?? '') ?: __('sunucunun ana IP\'si')) }}</dd>
                <dt class="np-muted">{{ __('SSL') }}</dt><dd>@if ($ssl && ($ssl['not_after'] ?? $ssl['expires'] ?? null)){{ __('Etkin, :d tarihine kadar', ['d' => \Illuminate\Support\Carbon::parse($ssl['not_after'] ?? $ssl['expires'])->translatedFormat('j M Y')]) }}@else<span class="np-muted">{{ __('Yok') }}</span>@endif</dd>
                <dt class="np-muted">{{ __('Durum') }}</dt><dd>{{ ($acc['status'] ?? $me->status) === 'active' ? __('Etkin') : __('Askıda') }}</dd>
            </dl>
        </div>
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
    </section>
</div>
