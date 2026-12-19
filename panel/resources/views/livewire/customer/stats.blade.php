@php
    $d = $data; $tot = $d['totals'] ?? []; $series = $d['days'] ?? [];
    $nf = fn ($n) => number_format((int) $n, 0, ',', '.');
    $bytes = function ($b) { $u = ['B', 'KB', 'MB', 'GB', 'TB']; $i = 0; $b = (float) $b; while ($b >= 1024 && $i < 4) { $b /= 1024; $i++; } return number_format($b, $i ? 1 : 0, ',', '.').' '.$u[$i]; };
    $fmt = fn ($v) => $metric === 'bytes' ? $bytes($v) : $nf($v);
    $vals = array_map(fn ($r) => (int) ($r[$metric] ?? 0), $series);
    // eksen üst sınırı: 2, 4, 6, 8, 10 × 10^k (orta çizgi tam sayı kalsın)
    $raw = max(1, ...($vals ?: [1])); $pow = 10 ** max(0, (int) floor(log10($raw)));
    $max = $pow * collect([2, 4, 6, 8, 10])->first(fn ($c) => $c * $pow >= $raw, 10);
    if ($metric === 'bytes') { $max = $raw; }
    $n = max(1, count($series));
    $w = 1000; $h = 160; $slot = $w / $n; $gap = $n > 60 ? 1 : 2; $bw = max(1, min($slot - $gap, $slot * 0.7));
    $metrics = ['visitors' => __('Ziyaretçi'), 'pages' => __('Sayfa görüntüleme'), 'bytes' => __('Bant genişliği')];
    $label = fn ($k) => match ($k) { '(diğer)' => __('(diğer)'), '(bilinmiyor)' => __('(bilinmiyor)'), default => $k };
    $hours = $d['hours'] ?? array_fill(0, 24, 0); $hmax = max(1, ...$hours);
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Ziyaretçi istatistikleri') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Sitelerinin ziyaretçileri, en çok açılan sayfalar ve bant genişliği. Birkaç dakikada bir güncellenir; botlar ayrı sayılır.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <label class="sr-only" for="st-host">{{ __('Site') }}</label>
            <select id="st-host" wire:model.live="host" class="np-input !h-9 !w-auto text-[13px]">
                <option value="">{{ __('Tüm siteler') }}</option>
                @foreach ($d['sites'] ?? [] as $s)<option value="{{ $s }}">{{ $s }}</option>@endforeach
            </select>
            @foreach ([1 => __('Bugün'), 7 => __('7 gün'), 30 => __('30 gün'), 90 => __('90 gün'), 365 => __('12 ay')] as $k => $l)
                <button type="button" wire:click="setDays({{ $k }})" aria-pressed="{{ $days === $k ? 'true' : 'false' }}" class="np-btn !h-9 !px-3 text-[13px]" style="{{ $days === $k ? 'border-color:var(--accent);color:var(--accent-text)' : '' }}">{{ $l }}</button>
            @endforeach
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <div wire:loading.flex class="np-card flex-col !p-6" role="status"><x-progress :label="__('Hesaplanıyor…')" /></div>

    <section class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4" wire:loading.remove>
        @foreach ([[__('Ziyaretçi'), $nf($tot['visitors'] ?? 0), __('günlük tekil ziyaretçilerin toplamı')], [__('Sayfa görüntüleme'), $nf($tot['pages'] ?? 0), ''], [__('Bant genişliği'), $bytes($tot['bytes'] ?? 0), __(':n istek', ['n' => $nf($tot['hits'] ?? 0)])], [__('Bot istekleri'), $nf($tot['bot_hits'] ?? 0), __('arama motorları ve otomatik araçlar')]] as [$l, $v, $sub])
            <div class="np-card"><div class="text-[13px] np-muted">{{ $l }}</div><div class="mt-1 text-[26px] font-bold">{{ $v }}</div>@if ($sub)<div class="text-[12px] np-muted">{{ $sub }}</div>@endif</div>
        @endforeach
    </section>

    @if ($days > 1)
        <section class="np-card" wire:loading.remove>
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-[15px] font-bold">{{ $metrics[$metric] }} · {{ __('günlük') }}</h2>
                <div class="flex rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="group" aria-label="{{ __('Ölçü') }}">
                    @foreach ($metrics as $k => $l)
                        <button type="button" wire:click="setMetric('{{ $k }}')" aria-pressed="{{ $metric === $k ? 'true' : 'false' }}" class="rounded-[10px] px-3 py-1.5 text-[13px] font-semibold" style="{{ $metric === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ $l }}</button>
                    @endforeach
                </div>
            </div>
            <div class="flex gap-2">
                <div class="flex w-14 shrink-0 flex-col justify-between text-right text-[11px] np-muted" style="height:{{ $h }}px" aria-hidden="true"><span>{{ $fmt($max) }}</span><span>{{ $fmt($max / 2) }}</span><span>0</span></div>
                <svg viewBox="0 0 {{ $w }} {{ $h }}" preserveAspectRatio="none" class="block min-w-0 flex-1" style="height:{{ $h }}px" role="img" aria-label="{{ $metrics[$metric] }}">
                    @foreach ([0.5, 1] as $g)<line x1="0" x2="{{ $w }}" y1="{{ $h - ($h - 4) * $g }}" y2="{{ $h - ($h - 4) * $g }}" stroke="var(--border)" stroke-dasharray="3 5" vector-effect="non-scaling-stroke" />@endforeach
                    <line x1="0" x2="{{ $w }}" y1="{{ $h }}" y2="{{ $h }}" stroke="var(--border)" vector-effect="non-scaling-stroke" />
                    @foreach ($series as $i => $r)
                        @php $v = $vals[$i]; $bh = $v > 0 ? max(2, ($h - 4) * $v / $max) : 0; $x = $i * $slot + ($slot - $bw) / 2; @endphp
                        <g>
                            <title>{{ \Illuminate\Support\Carbon::parse($r['day'])->translatedFormat('j M Y, D') }} · {{ __('Ziyaretçi') }} {{ $nf($r['visitors']) }} · {{ __('Sayfa') }} {{ $nf($r['pages']) }} · {{ $bytes($r['bytes']) }}</title>
                            <rect x="{{ $i * $slot }}" y="0" width="{{ $slot }}" height="{{ $h }}" fill="transparent" />
                            @if ($bh > 0)<rect x="{{ $x }}" y="{{ $h - $bh }}" width="{{ $bw }}" height="{{ $bh }}" rx="{{ min(4, $bw / 2) }}" fill="var(--info)" />@endif
                        </g>
                    @endforeach
                </svg>
            </div>
            <div class="mt-1 flex justify-between pl-16 text-[11px] np-muted" aria-hidden="true">
                <span>{{ ! empty($series) ? \Illuminate\Support\Carbon::parse($series[0]['day'])->translatedFormat('j M') : '' }}</span>
                <span>{{ ! empty($series) ? \Illuminate\Support\Carbon::parse(end($series)['day'])->translatedFormat('j M') : '' }}</span>
            </div>
            <details class="mt-3 text-[13px]">
                <summary class="cursor-pointer np-muted">{{ __('Tablo olarak göster') }}</summary>
                <table class="np-table mt-2 w-full">
                    <thead><tr><th>{{ __('Gün') }}</th><th class="text-right">{{ __('Ziyaretçi') }}</th><th class="text-right">{{ __('Sayfa') }}</th><th class="text-right">{{ __('İstek') }}</th><th class="text-right">{{ __('Bant genişliği') }}</th></tr></thead>
                    <tbody>@foreach (array_reverse($series) as $r)<tr><td>{{ \Illuminate\Support\Carbon::parse($r['day'])->translatedFormat('j M Y') }}</td><td class="text-right font-mono">{{ $nf($r['visitors']) }}</td><td class="text-right font-mono">{{ $nf($r['pages']) }}</td><td class="text-right font-mono">{{ $nf($r['hits']) }}</td><td class="text-right font-mono">{{ $bytes($r['bytes']) }}</td></tr>@endforeach</tbody>
                </table>
            </details>
        </section>
    @endif

    <section class="np-card" wire:loading.remove>
        <h2 class="mb-3 text-[15px] font-bold">{{ __('Saatlere göre istekler') }}</h2>
        <div class="flex items-end gap-[2px]" style="height:90px" role="img" aria-label="{{ __('Saatlere göre istekler') }}">
            @foreach ($hours as $hr => $c)
                <div class="flex h-full flex-1 flex-col justify-end" title="{{ sprintf('%02d:00', $hr) }} · {{ $nf($c) }} {{ __('istek') }}">
                    <div style="height:{{ $c ? max(2, 86 * $c / $hmax) : 0 }}px;background:var(--info);border-radius:4px 4px 0 0"></div>
                </div>
            @endforeach
        </div>
        <div class="mt-1 flex justify-between text-[11px] np-muted" aria-hidden="true"><span>00</span><span>06</span><span>12</span><span>18</span><span>23</span></div>
    </section>

    <section class="grid gap-4 lg:grid-cols-2" wire:loading.remove>
        @foreach ([
            ['paths', __('En çok açılan sayfalar'), __('Sayfa')],
            ['referrers', __('Yönlendiren siteler'), __('Site')],
            ['countries', __('Ülkeler (ziyaretçi)'), __('Ülke')],
            ['not_found', __('Bulunamayan adresler (404)'), __('Adres')],
            ['browsers', __('Tarayıcılar (ziyaretçi)'), __('Tarayıcı')],
            ['os', __('İşletim sistemleri (ziyaretçi)'), __('Sistem')],
            ['bots', __('Botlar'), __('Bot')],
            ['status', __('Yanıt kodları (istek)'), __('Kod')],
        ] as [$key, $title, $col])
            @php $rows = $d[$key] ?? []; $top = max(1, ...(array_column($rows, 'count') ?: [1])); @endphp
            <div class="np-card">
                <h2 class="mb-2 text-[15px] font-bold">{{ $title }}</h2>
                @if (! $rows)
                    <p class="text-[13px] np-muted">{{ __('Bu dönemde kayıt yok.') }}</p>
                @else
                    <div class="max-h-[320px] overflow-y-auto">
                        @foreach ($rows as $r)
                            @php
                                $k = $r['key'];
                                $shown = match ($key) { 'countries' => $k === '??' ? __('Yerel ağ / bilinmiyor') : \App\Support\Country::name($k), 'status' => $k, default => $label($k) };
                            @endphp
                            <div class="relative flex items-center gap-3 py-1.5 text-[13px]">
                                <div class="absolute inset-y-1 left-0 rounded-[4px]" style="width:{{ max(1, 100 * $r['count'] / $top) }}%;background:var(--surface-2)" aria-hidden="true"></div>
                                <span class="relative min-w-0 flex-1 truncate {{ in_array($key, ['paths', 'not_found'], true) ? 'font-mono' : '' }}" title="{{ $shown }}">{{ $shown }}</span>
                                <span class="relative font-mono np-muted">{{ $nf($r['count']) }}</span>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endforeach
    </section>
</div>
