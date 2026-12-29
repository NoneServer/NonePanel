@php $T = \App\Livewire\Server\Tools::class; @endphp
<div @if ($tab === 'procs' && $live && ! $pending) wire:poll.5s="tick" @endif class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Sunucu araçları') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Çalışan süreçler, dinlenen portlar, donanım ve trafik geçmişi.') }}</p>
        </div>
        <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist" aria-label="{{ __('Araçlar') }}">
            @foreach ($T::TABS as $k => $label)
                <button type="button" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" wire:click="setTab('{{ $k }}')" class="rounded-[10px] px-3.5 py-2 text-sm font-semibold transition-colors"
                    style="{{ $tab === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ __($label) }}</button>
            @endforeach
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if (in_array($tab, ['procs', 'ports'], true))
        <div class="flex flex-wrap items-center gap-2">
            <label class="relative min-w-[240px] flex-1"><span class="sr-only">{{ __('Ara') }}</span>
                <span class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="16" /></span>
                <input type="search" wire:model.live.debounce.300ms="q" class="np-input !pl-9" placeholder="{{ $tab === 'procs' ? __('Komut, kullanıcı ya da süreç numarası') : __('Port, süreç ya da kullanıcı') }}">
            </label>
            @if ($tab === 'procs')
                <div class="flex gap-1.5 rounded-[12px] border p-1" style="border-color:var(--border)" role="group" aria-label="{{ __('Sıralama') }}">
                    @foreach (['cpu' => __('İşlemci'), 'mem' => __('Bellek')] as $k => $l)
                        <button type="button" wire:click="setSort('{{ $k }}')" aria-pressed="{{ $sort === $k ? 'true' : 'false' }}" class="rounded-[9px] px-3 py-1.5 text-[13px] font-semibold" style="{{ $sort === $k ? 'background:var(--surface-2)' : 'color:var(--text-muted)' }}">{{ $l }}</button>
                    @endforeach
                </div>
                <label class="flex items-center gap-2 text-[13px]"><input type="checkbox" wire:model.live="live" class="h-4 w-4"> {{ __('Canlı (5 sn)') }}</label>
            @endif
            <button type="button" wire:click="load" class="np-btn inline-flex items-center gap-1.5 !py-2 text-[13px]" wire:loading.attr="disabled" wire:target="load"><x-icon name="refresh" :size="15" /> {{ __('Yenile') }}</button>
        </div>
    @endif

    @if ($tab === 'procs')
        <section class="np-card !p-0 overflow-hidden">
            <div class="flex flex-wrap items-center justify-between gap-2 px-5 pt-4 text-[13px] np-muted">
                <span>{{ __(':n süreç (:k çekirdek iş parçacığı gösterilmiyor)', ['n' => $total - $kthreads, 'k' => $kthreads]) }}</span>
                @if (count($shownProcs) >= 150)<span>{{ __('İlk 150 gösteriliyor; aramayla daralt.') }}</span>@endif
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[820px] border-collapse text-[13px]">
                    <thead><tr class="text-left np-muted">
                        <th class="px-5 py-2.5 font-semibold">PID</th><th class="py-2.5 font-semibold">{{ __('Kullanıcı') }}</th><th class="py-2.5 text-right font-semibold">CPU</th><th class="py-2.5 text-right font-semibold">{{ __('Bellek') }}</th><th class="py-2.5 pl-4 font-semibold">{{ __('Süre') }}</th><th class="py-2.5 font-semibold">{{ __('Komut') }}</th><th class="px-5 py-2.5"></th>
                    </tr></thead>
                    <tbody>
                        @forelse ($shownProcs as $p)
                            <tr class="border-t" style="border-color:var(--border)" wire:key="p-{{ $p['pid'] }}">
                                <td class="px-5 py-2 font-mono np-muted">{{ $p['pid'] }}</td>
                                <td class="py-2">{{ $p['user'] }}</td>
                                <td class="py-2 text-right font-mono" @if ($p['cpu'] >= 50) style="color:var(--warning)" @endif>%{{ \App\Support\Locale::num($p['cpu'], 1) }}</td>
                                <td class="py-2 text-right font-mono">{{ $p['rss_mb'] >= 1024 ? \App\Support\Locale::num($p['rss_mb'] / 1024, 1).' GB' : round($p['rss_mb']).' MB' }}</td>
                                <td class="py-2 pl-4 np-muted">{{ $T::age($p['elapsed']) }}</td>
                                <td class="max-w-[420px] py-2"><div class="truncate font-mono" title="{{ $p['cmd'] }}"><span class="font-semibold">{{ $p['comm'] }}</span> <span class="np-muted">{{ \Illuminate\Support\Str::after($p['cmd'], ' ') !== $p['cmd'] ? \Illuminate\Support\Str::after($p['cmd'], ' ') : '' }}</span></div></td>
                                <td class="px-5 py-2 text-right">
                                    @if ($p['protected'])
                                        <span class="inline-grid h-8 w-8 place-items-center np-muted" title="{{ $p['why'] ?? '' }}"><svg width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-label="{{ __('Korunan süreç') }}"><rect x="5" y="11" width="14" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/></svg></span>
                                    @else
                                        <button type="button" wire:click="ask({{ $p['pid'] }})" class="np-btn !px-2.5 !py-1 text-[12px]" style="color:var(--accent-text)" aria-label="{{ __(':c (:p) sonlandır', ['c' => $p['comm'], 'p' => $p['pid']]) }}">{{ __('Sonlandır') }}</button>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="px-5 py-4 np-muted">{{ __('Eşleşen süreç yok.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
        <p class="text-[12px] np-muted">{{ __('Kilit simgeli süreçler (sistemin temel süreçleri, SSH dinleyicisi, panel ve NoneCore) buradan sonlandırılamaz; servisleri Servisler sayfasından yönet. root\'a ait süreçleri ve zorla sonlandırmayı iki adımlı doğrulama korur.') }}</p>
    @endif

    @if ($tab === 'ports')
        <section class="np-card !p-0 overflow-hidden">
            <div class="flex flex-wrap items-center gap-2 px-5 pt-4 text-[13px] np-muted">
                <span>{{ __(':n dinleme', ['n' => count($ports)]) }}</span> ·
                <span>{{ __('Güvenlik duvarı') }}: @if (! empty($firewall['active']))<span class="font-semibold" style="color:var(--success)">{{ __('açık') }}</span> · {{ implode(', ', array_merge($firewall['services'] ?? [], $firewall['ports'] ?? [])) }}@else<span class="font-semibold" style="color:var(--accent-text)">{{ __('kapalı') }}</span>@endif</span>
            </div>
            <div class="overflow-x-auto">
                <table class="w-full min-w-[640px] border-collapse text-[13px]">
                    <thead><tr class="text-left np-muted"><th class="px-5 py-2.5 font-semibold">{{ __('Port') }}</th><th class="py-2.5 font-semibold">{{ __('Protokol') }}</th><th class="py-2.5 font-semibold">{{ __('Adres') }}</th><th class="py-2.5 font-semibold">{{ __('Erişim') }}</th><th class="py-2.5 font-semibold">{{ __('Süreç') }}</th><th class="px-5 py-2.5 font-semibold">{{ __('Kullanıcı') }}</th></tr></thead>
                    <tbody>
                        @forelse ($shownPorts as $p)
                            <tr class="border-t" style="border-color:var(--border)" wire:key="port-{{ $p['proto'] }}-{{ $p['addr'] }}-{{ $p['port'] }}">
                                <td class="px-5 py-2 font-mono font-semibold">{{ $p['port'] }}</td>
                                <td class="py-2 font-mono uppercase np-muted">{{ $p['proto'] }}</td>
                                <td class="py-2 font-mono">{{ $p['addr'] }}</td>
                                <td class="py-2">@if ($p['local_only'])<span class="np-badge np-badge-off">{{ __('yalnızca sunucu içi') }}</span>@else<span class="np-badge" style="background:var(--surface-2)">{{ __('dışarıya açık (firewall izin veriyorsa)') }}</span>@endif</td>
                                <td class="py-2 font-mono">{{ $p['process'] ?? '—' }}@if (! empty($p['pid'])) <span class="np-muted">{{ $p['pid'] }}</span>@endif</td>
                                <td class="px-5 py-2">{{ $p['user'] ?? '—' }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="px-5 py-4 np-muted">{{ __('Eşleşen port yok.') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    @endif

    @if ($tab === 'hardware' && $hw)
        @php $c = $hw['cpu'] ?? []; $m = $hw['memory'] ?? []; $d = $hw['dmi'] ?? []; @endphp
        <section class="grid gap-4 lg:grid-cols-2">
            <article class="np-card flex flex-col gap-3">
                <h2 class="text-lg font-bold">{{ __('İşlemci') }}</h2>
                <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-[13px]">
                    <dt class="np-muted">{{ __('Model') }}</dt><dd class="text-right font-semibold">{{ $c['model'] ?? '—' }}</dd>
                    <dt class="np-muted">{{ __('Soket / çekirdek / iş parçacığı') }}</dt><dd class="text-right font-mono">{{ $c['sockets'] ?? 1 }} / {{ $c['cores'] ?? '?' }} / {{ $c['threads'] ?? '?' }}</dd>
                    <dt class="np-muted">{{ __('Hız') }}</dt><dd class="text-right font-mono">{{ $c['mhz'] ?? '—' }} MHz</dd>
                    <dt class="np-muted">{{ __('Önbellek') }}</dt><dd class="text-right font-mono">{{ $c['cache'] ?? '—' }}</dd>
                    <dt class="np-muted">{{ __('Özellikler') }}</dt><dd class="flex flex-wrap justify-end gap-1">@foreach ($c['features'] ?? [] as $f)<span class="np-badge font-mono" style="background:var(--surface-2)">{{ $f === 'hypervisor' ? __('sanal makine') : $f }}</span>@endforeach</dd>
                </dl>
            </article>
            <article class="np-card flex flex-col gap-3">
                <h2 class="text-lg font-bold">{{ __('Bellek ve sistem') }}</h2>
                <dl class="grid grid-cols-[auto_minmax(0,1fr)] gap-x-4 gap-y-2.5 text-[13px]">
                    <dt class="np-muted">{{ __('Bellek') }}</dt><dd class="text-right font-mono">{{ \App\Support\Locale::num(($m['total_mb'] ?? 0) / 1024, 1) }} GB</dd>
                    <dt class="np-muted">{{ __('Takas (swap)') }}</dt><dd class="text-right font-mono">@if ($m['swap_mb'] ?? 0){{ \App\Support\Locale::num($m['swap_mb'] / 1024, 1) }} GB · {{ __(':p kullanılıyor', ['p' => '%'.round(100 * (($m['swap_mb'] - ($m['swap_free_mb'] ?? 0)) / max(1, $m['swap_mb'])))]) }}@else{{ __('yok') }}@endif</dd>
                    <dt class="np-muted">{{ __('Üretici / model') }}</dt><dd class="text-right">{{ trim(($d['sys_vendor'] ?? '').' '.($d['product_name'] ?? '')) ?: '—' }}</dd>
                    <dt class="np-muted">{{ __('Anakart') }}</dt><dd class="text-right">{{ trim(($d['board_vendor'] ?? '').' '.($d['board_name'] ?? '')) ?: '—' }}</dd>
                    <dt class="np-muted">BIOS</dt><dd class="text-right">{{ trim(($d['bios_vendor'] ?? '').' '.($d['bios_version'] ?? '')) ?: '—' }}@if (! empty($d['bios_date'])) <span class="np-muted">· {{ $d['bios_date'] }}</span>@endif</dd>
                </dl>
            </article>
            <article class="np-card flex flex-col gap-3">
                <h2 class="text-lg font-bold">{{ __('Diskler') }}</h2>
                @forelse ($hw['disks'] ?? [] as $k)
                    <div class="flex items-center justify-between gap-3 text-[13px]">
                        <div class="min-w-0"><span class="font-mono font-semibold">{{ $k['name'] }}</span> <span class="np-muted">{{ trim(($k['vendor'] ?? '').' '.($k['model'] ?? '')) }}</span></div>
                        <div class="flex flex-none items-center gap-2"><span class="np-badge" style="background:var(--surface-2)">{{ $k['type'] === 'virtual' ? __('sanal disk') : $k['type'] }}</span><span class="font-mono">{{ $k['size_gb'] >= 1000 ? \App\Support\Locale::num($k['size_gb'] / 1000, 2).' TB' : \App\Support\Locale::num($k['size_gb'], 1).' GB' }}</span></div>
                    </div>
                @empty
                    <p class="text-[13px] np-muted">{{ __('Disk bulunamadı.') }}</p>
                @endforelse
                <p class="text-[12px] np-muted">{{ __('Sanal sunucularda disk türü sağlayıcının bildirdiğidir; gerçek donanımı yansıtmayabilir. Doluluk için Genel bakıştaki Diskler kartına bak.') }}</p>
            </article>
            <article class="np-card flex flex-col gap-3">
                <h2 class="text-lg font-bold">{{ __('Ağ kartları') }}</h2>
                @forelse ($hw['nics'] ?? [] as $n)
                    <div class="flex items-center justify-between gap-3 text-[13px]">
                        <div class="min-w-0"><span class="font-mono font-semibold">{{ $n['name'] }}</span> <span class="font-mono np-muted">{{ $n['mac'] }}</span>@if ($n['driver']) <span class="np-muted">· {{ $n['driver'] }}</span>@endif</div>
                        <div class="flex flex-none items-center gap-2"><span class="np-badge {{ $n['state'] === 'up' ? 'np-badge-ok' : 'np-badge-off' }}">{{ $n['state'] === 'up' ? __('bağlı') : __('bağlı değil') }}</span>@if ($n['speed_mbps'])<span class="font-mono">{{ $n['speed_mbps'] >= 1000 ? ($n['speed_mbps'] / 1000).' Gbit/s' : $n['speed_mbps'].' Mbit/s' }}</span>@endif</div>
                    </div>
                @empty
                    <p class="text-[13px] np-muted">{{ __('Ağ kartı bulunamadı.') }}</p>
                @endforelse
            </article>
        </section>
    @endif

    @if ($tab === 'traffic' && $traffic)
        @php
            $days = $traffic['days']; $mx = max(0.001, ...array_map(fn ($d) => max($d['rx'], $d['tx']), $days));
            $sumRx = array_sum(array_column($days, 'rx')); $sumTx = array_sum(array_column($days, 'tx'));
            $gb = fn ($v) => $v >= 1000 ? \App\Support\Locale::num($v / 1000, 2).' TB' : ($v >= 1 ? \App\Support\Locale::num($v, 2).' GB' : \App\Support\Locale::num($v * 1000, 0).' MB');
        @endphp
        <section class="grid gap-4 sm:grid-cols-3">
            <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Gelen · 30 gün') }}</div><div class="mt-1 font-mono text-2xl font-bold">{{ $gb($sumRx) }}</div></div>
            <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Giden · 30 gün') }}</div><div class="mt-1 font-mono text-2xl font-bold">{{ $gb($sumTx) }}</div></div>
            <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Toplam · 30 gün') }}</div><div class="mt-1 font-mono text-2xl font-bold">{{ $gb($sumRx + $sumTx) }}</div></div>
        </section>
        <section class="np-card flex flex-col gap-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <h2 class="text-lg font-bold">{{ __('Günlük trafik') }}</h2>
                <div class="flex items-center gap-4 text-[13px]"><span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background:var(--chart-disk)"></span>{{ __('Gelen') }}</span><span class="flex items-center gap-1.5"><span class="h-2.5 w-2.5 rounded-sm" style="background:var(--chart-out)"></span>{{ __('Giden') }}</span></div>
            </div>
            <svg viewBox="0 0 600 160" preserveAspectRatio="none" class="block h-48 w-full" role="img" aria-label="{{ __('Son 30 günün günlük gelen ve giden trafiği') }}">
                <line x1="0" x2="600" y1="156" y2="156" stroke="var(--border)" vector-effect="non-scaling-stroke"/>
                @foreach ($days as $i => $d)
                    @php $hr = $d['rx'] > 0 ? max(2, 150 * $d['rx'] / $mx) : 0; $ht = $d['tx'] > 0 ? max(2, 150 * $d['tx'] / $mx) : 0; @endphp
                    <g><title>{{ \Illuminate\Support\Carbon::parse($d['day'])->translatedFormat('j M') }} · {{ __('Gelen') }} {{ $gb($d['rx']) }} · {{ __('Giden') }} {{ $gb($d['tx']) }}</title>
                        <rect x="{{ $i * 20 }}" y="0" width="20" height="160" fill="transparent"/>
                        @if ($hr)<rect x="{{ $i * 20 + 2 }}" y="{{ 156 - $hr }}" width="7" height="{{ $hr }}" rx="2" fill="var(--chart-disk)"/>@endif
                        @if ($ht)<rect x="{{ $i * 20 + 11 }}" y="{{ 156 - $ht }}" width="7" height="{{ $ht }}" rx="2" fill="var(--chart-out)"/>@endif</g>
                @endforeach
            </svg>
            <div class="flex justify-between text-[11px] np-muted"><span>{{ \Illuminate\Support\Carbon::parse($days[0]['day'])->translatedFormat('j M') }}</span><span>{{ \Illuminate\Support\Carbon::parse($days[29]['day'])->translatedFormat('j M') }}</span></div>
            <details class="text-[13px]"><summary class="cursor-pointer font-semibold">{{ __('Tablo olarak göster') }}</summary>
                <table class="mt-2 w-full border-collapse"><thead><tr class="text-left np-muted"><th class="py-1.5 font-semibold">{{ __('Gün') }}</th><th class="py-1.5 text-right font-semibold">{{ __('Gelen') }}</th><th class="py-1.5 text-right font-semibold">{{ __('Giden') }}</th></tr></thead>
                    <tbody>@foreach (array_reverse($days) as $d)<tr class="border-t" style="border-color:var(--border)"><td class="py-1.5">{{ \Illuminate\Support\Carbon::parse($d['day'])->translatedFormat('j M D') }}</td><td class="py-1.5 text-right font-mono">{{ $d['has'] ? $gb($d['rx']) : '—' }}</td><td class="py-1.5 text-right font-mono">{{ $d['has'] ? $gb($d['tx']) : '—' }}</td></tr>@endforeach</tbody></table>
            </details>
            <p class="text-[12px] np-muted">{{ __('Ana ağ arayüzünün 2 saatlik ortalamalarından hesaplanır; sağlayıcının faturasındaki sayıyla birebir aynı olmayabilir. Anlık grafikler: İzleme.') }}</p>
        </section>
    @endif

    @if ($pending)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.cancel()" wire:key="kill-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="k-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="24" /></div>
                <h2 id="k-title" class="mb-2 mt-4 text-xl font-bold">{{ __(':c (:p) sonlandırılsın mı?', ['c' => $pending['comm'], 'p' => $pending['pid']]) }}</h2>
                <p class="break-all rounded-xl p-3 font-mono text-[12px]" style="background:var(--surface-2)">{{ \Illuminate\Support\Str::limit($pending['cmd'], 240) }}</p>
                <p class="mt-2 text-[13px] np-muted">{{ __('Kullanıcı: :u. Kaydedilmemiş işi kaybolabilir; bir servise aitse systemd onu yeniden başlatabilir.', ['u' => $pending['user']]) }}</p>
                <fieldset class="mt-4 flex flex-col gap-2 text-[14px]">
                    <legend class="sr-only">{{ __('Yöntem') }}</legend>
                    <label class="flex items-start gap-2.5"><input type="radio" wire:model.live="signal" value="TERM" class="mt-1"> <span><b>{{ __('Kapanmasını iste') }}</b> <span class="np-muted">(SIGTERM)</span><br><span class="text-[12px] np-muted">{{ __('Süreç toparlanıp kendisi kapanır. Önerilen.') }}</span></span></label>
                    <label class="flex items-start gap-2.5"><input type="radio" wire:model.live="signal" value="KILL" class="mt-1"> <span><b>{{ __('Zorla sonlandır') }}</b> <span class="np-muted">(SIGKILL)</span><br><span class="text-[12px] np-muted">{{ __('Hemen durdurulur; yanıt vermeyen süreçler için.') }}</span></span></label>
                </fieldset>
                @if ($pending['root'] || $signal === 'KILL')
                    <div class="mt-4 flex flex-col gap-2"><label for="otp" class="text-[13px] font-semibold">{{ __('İki adımlı doğrulama kodu') }}</label>
                        <input id="otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-np-digits="6" class="np-input font-mono text-lg tracking-[6px]">
                        @error('otp')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                @endif
                <div class="mt-6 flex justify-end gap-2.5">
                    <button type="button" wire:click="cancel" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="confirmKill" wire:loading.attr="disabled" class="np-btn np-btn-primary">{{ __('Sonlandır') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
