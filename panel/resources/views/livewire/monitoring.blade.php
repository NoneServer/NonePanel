@php
    $tabs = ['sunucu' => __('Sunucu'), 'siteler' => __('Siteler'), 'esikler' => __('Uyarı eşikleri')];
    $ranges = ['1h' => __('1 saat'), '24h' => __('24 saat'), '7d' => __('7 gün'), '30d' => __('30 gün')];
    $num = fn ($v, $d = 1) => \App\Support\Locale::num($v, $d);
    $pctf = fn ($v) => $v === null ? '—' : '%'.\App\Support\Locale::num($v, fmod((float) $v, 1.0) == 0.0 ? 0 : 2);
    $cores = (int) ($hist['cores'] ?? 1);
@endphp
<div class="flex flex-col gap-6" @if ($tab === 'siteler') wire:poll.30s @elseif ($tab === 'sunucu') wire:poll.60s="load" @endif>
    <section class="np-rise flex flex-wrap items-end justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('İzleme') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Sunucunun kaynak kullanımı geçmişi, sitelerin erişilebilirliği ve eşik aşılınca gelen bildirimler.') }}</p>
        </div>
        <div class="flex rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist" aria-label="{{ __('İzleme bölümleri') }}">
            @foreach ($tabs as $k => $l)
                <button type="button" role="tab" aria-selected="{{ $tab === $k ? 'true' : 'false' }}" wire:click="setTab('{{ $k }}')" class="rounded-[10px] px-3.5 py-2 text-[13px] font-semibold" style="{{ $tab === $k ? 'background:var(--accent-soft);color:var(--accent-text)' : 'color:var(--text-muted)' }}">{{ $l }}</button>
            @endforeach
        </div>
    </section>

    @if ($error)
        <div class="flex items-start gap-3 rounded-xl p-3.5 text-sm" role="alert" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="20" /><span>{{ $error }}</span></div>
    @endif

    @if ($tab === 'sunucu')
        <div class="flex flex-wrap items-center gap-2" role="group" aria-label="{{ __('Zaman aralığı') }}">
            @foreach ($ranges as $k => $l)
                <button type="button" wire:click="setRange('{{ $k }}')" aria-pressed="{{ $range === $k ? 'true' : 'false' }}" class="np-btn !h-9 !px-3.5 text-[13px]" style="{{ $range === $k ? 'border-color:var(--accent);color:var(--accent-text)' : '' }}">{{ $l }}</button>
            @endforeach
            <span class="ml-auto text-[12px] np-muted">{{ $range === '1h' ? __('dakikalık') : ($range === '24h' ? __('5 dakikalık ortalama') : ($range === '7d' ? __('30 dakikalık ortalama') : __('2 saatlik ortalama'))) }}</span>
        </div>
        @if (empty($hist['points']))
            <section class="np-card np-rise text-sm np-muted">{{ __('Henüz örnek yok. NoneCore her dakika bir örnek alır; grafikler birkaç dakika içinde dolmaya başlar.') }}</section>
        @else
            @php
                $charts = [
                    ['title' => __('CPU'), 'fields' => ['c'], 'max' => 100.0, 'unit' => 'pct', 'colors' => ['var(--chart-cpu)'], 'names' => [__('CPU')]],
                    ['title' => __('Bellek'), 'fields' => ['m'], 'max' => 100.0, 'unit' => 'pct', 'colors' => ['var(--chart-ram)'], 'names' => [__('Bellek')]],
                    ['title' => __('Sistem yükü'), 'fields' => ['l'], 'max' => null, 'unit' => 'load', 'colors' => ['var(--info)'], 'names' => [__('Yük')], 'note' => __(':n çekirdek', ['n' => $cores])],
                    ['title' => __('Disk (/)'), 'fields' => ['d'], 'max' => 100.0, 'unit' => 'pct', 'colors' => ['var(--chart-disk)'], 'names' => [__('Disk')]],
                    ['title' => __('Ağ trafiği'), 'fields' => ['rx', 'tx'], 'max' => null, 'unit' => 'bytes', 'colors' => ['var(--chart-disk)', 'var(--chart-out)'], 'names' => [__('Gelen'), __('Giden')], 'wide' => true],
                ];
                $fmtv = fn ($u, $v) => $u === 'pct' ? '%'.$num($v) : ($u === 'load' ? $num($v, 2) : \App\Livewire\Monitoring::bytes($v));
            @endphp
            <div class="grid gap-5 lg:grid-cols-2">
                @foreach ($charts as $i => $c)
                    @php $sr = $this->series($c['fields'], $c['max']); @endphp
                    <section wire:key="ch-{{ $range }}-{{ $i }}" class="np-card np-rise flex flex-col gap-3 {{ ($c['wide'] ?? false) ? 'lg:col-span-2' : '' }}">
                        <div class="flex flex-wrap items-baseline justify-between gap-2">
                            <h2 class="font-bold">{{ $c['title'] }} @if ($c['note'] ?? null)<span class="text-[12px] font-normal np-muted">· {{ $c['note'] }}</span>@endif</h2>
                            @if (count($c['fields']) > 1)
                                <div class="flex items-center gap-4 text-[12px]">
                                    @foreach ($c['fields'] as $j => $f)
                                        <span class="flex items-center gap-1.5"><span class="h-[3px] w-4 rounded-full" style="background:{{ $c['colors'][$j] }}"></span>{{ $c['names'][$j] }}@if ($sr['stats'][$f])<span class="font-mono np-muted">{{ $fmtv($c['unit'], $sr['stats'][$f]['now']) }}</span>@endif</span>
                                    @endforeach
                                </div>
                            @elseif ($st = $sr['stats'][$c['fields'][0]])
                                <div class="flex gap-4 font-mono text-[12px]">
                                    <span><span class="np-muted">{{ __('şimdi') }}</span> <strong>{{ $fmtv($c['unit'], $st['now']) }}</strong></span>
                                    <span><span class="np-muted">{{ __('ort.') }}</span> {{ $fmtv($c['unit'], $st['avg']) }}</span>
                                    <span><span class="np-muted">{{ __('en yüksek') }}</span> {{ $fmtv($c['unit'], $st['max']) }}</span>
                                </div>
                            @endif
                        </div>
                        <div class="np-chart" x-data="npChart" data-hover='@json($sr['hover'])' data-names='@json($c['names'])' data-unit="{{ $c['unit'] }}">
                            <div class="flex gap-2">
                                <div class="relative min-w-0 flex-1" x-ref="plot" x-on:mousemove="move($event)" x-on:mouseleave="leave()">
                                    <svg viewBox="0 0 1000 140" preserveAspectRatio="none" style="height:150px" role="img" aria-label="{{ $c['title'] }}">
                                        @foreach ([0.25, 0.5, 0.75] as $g)<line x1="0" x2="1000" y1="{{ 140 - 136 * $g }}" y2="{{ 140 - 136 * $g }}" stroke="var(--border)" stroke-width="1" stroke-dasharray="3 5" vector-effect="non-scaling-stroke" />@endforeach
                                        <line x1="0" x2="1000" y1="140" y2="140" stroke="var(--border)" stroke-width="1" vector-effect="non-scaling-stroke" />
                                        @foreach ($c['fields'] as $j => $f)
                                            <path d="{{ $sr['areas'][$f] }}" fill="{{ $c['colors'][$j] }}" opacity="{{ count($c['fields']) > 1 ? '0.08' : '0.14' }}" />
                                            <path d="{{ $sr['lines'][$f] }}" fill="none" stroke="{{ $c['colors'][$j] }}" stroke-width="2" stroke-linejoin="round" stroke-linecap="round" vector-effect="non-scaling-stroke" />
                                        @endforeach
                                    </svg>
                                    <div x-show="on" x-cloak class="pointer-events-none absolute bottom-0 top-0 w-px" style="background:var(--text-muted)" x-bind:style="lineStyle"></div>
                                </div>
                                <div class="flex w-[64px] flex-none flex-col justify-between py-0.5 text-right font-mono text-[11px] np-muted" style="height:150px" aria-hidden="true">
                                    <span>{{ $c['unit'] === 'pct' ? '%'.$num($sr['max'], 0) : $fmtv($c['unit'], $sr['max']) }}</span><span>{{ $c['unit'] === 'pct' ? '%'.$num($sr['max'] / 2, 0) : $fmtv($c['unit'], $sr['max'] / 2) }}</span><span>0</span>
                                </div>
                            </div>
                            <div class="np-chart-tip" x-show="on" x-cloak x-bind:style="tipStyle" x-text="text"></div>
                            <div class="mr-[72px] mt-1 flex justify-between text-[11px] np-muted" aria-hidden="true"><span>{{ $ranges[$range] }} {{ __('önce') }}</span><span>{{ __('şimdi') }}</span></div>
                        </div>
                    </section>
                @endforeach
            </div>
        @endif
    @elseif ($tab === 'siteler')
        <section class="np-card np-rise flex flex-col gap-4">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="text-lg font-bold">{{ __('Site denetimleri') }}</h2>
                    <p class="text-[13px] np-muted">{{ __('Her site seçilen aralıkta bu sunucudan açılır. Art arda başarısız denemede bildirim gelir; açılınca yine bildirilir.') }}</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <button type="button" wire:click="addAccounts" class="np-btn inline-flex items-center gap-2"><x-icon name="users" :size="17" />{{ __('Hesapları ekle') }}</button>
                    <button type="button" wire:click="newMonitor" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="17" />{{ __('Site ekle') }}</button>
                </div>
            </div>
            @if ($monitors->isEmpty())
                <p class="text-sm np-muted">{{ __('Henüz izlenen site yok. "Hesapları ekle" sunucudaki her hesabın alan adını 5 dakikada bir denetler.') }}</p>
            @else
                <div class="flex flex-col gap-3">
                    @foreach ($monitors as $m)
                        @php $st = ! $m->enabled ? 'paused' : $m->status; @endphp
                        <div wire:key="mon-{{ $m->id }}" class="rounded-2xl border p-4" style="border-color:var(--border);background:var(--surface-2)">
                            <div class="flex flex-wrap items-center gap-x-4 gap-y-2">
                                <span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-[12px] font-semibold" style="{{ match ($st) { 'up' => 'background:var(--success-soft);color:var(--success)', 'down' => 'background:var(--accent-soft);color:var(--accent-text)', default => 'background:var(--neutral-soft);color:var(--text-muted)' } }}">
                                    <x-icon :name="match ($st) { 'up' => 'check', 'down' => 'alert', 'paused' => 'pause', default => 'clock' }" :size="13" />{{ match ($st) { 'up' => __('Erişilebilir'), 'down' => __('Erişilemiyor'), 'paused' => __('Duraklatıldı'), default => __('Bekleniyor') } }}
                                </span>
                                <div class="min-w-0 flex-1">
                                    <div class="truncate font-semibold">{{ $m->name }}</div>
                                    <a href="{{ $m->url }}" target="_blank" rel="noopener noreferrer" class="block truncate font-mono text-[12px] np-muted hover:underline">{{ $m->url }}</a>
                                </div>
                                <div class="grid grid-cols-4 gap-x-5 text-right text-[12px]">
                                    <div><div class="np-muted">{{ __('Yanıt') }}</div><div class="font-mono font-semibold">{{ $m->last_ms !== null && $m->status === 'up' ? $m->last_ms.' ms' : '—' }}</div></div>
                                    <div><div class="np-muted">{{ __('24 saat') }}</div><div class="font-mono font-semibold">{{ $pctf($m->up24) }}</div></div>
                                    <div><div class="np-muted">{{ __('7 gün') }}</div><div class="font-mono">{{ $pctf($m->up7) }}</div></div>
                                    <div><div class="np-muted">{{ __('30 gün') }}</div><div class="font-mono">{{ $pctf($m->up30) }}</div></div>
                                </div>
                                <div class="flex gap-1.5">
                                    <button type="button" wire:click="checkNow({{ $m->id }})" class="np-btn !h-9 !w-9 !p-0 inline-flex items-center justify-center" aria-label="{{ __(':n şimdi dene', ['n' => $m->name]) }}" title="{{ __('Şimdi dene') }}" wire:loading.attr="disabled" wire:target="checkNow({{ $m->id }})"><x-icon name="refresh" :size="16" /></button>
                                    <button type="button" wire:click="toggle({{ $m->id }})" class="np-btn !h-9 !w-9 !p-0 inline-flex items-center justify-center" aria-label="{{ $m->enabled ? __(':n duraklat', ['n' => $m->name]) : __(':n sürdür', ['n' => $m->name]) }}" title="{{ $m->enabled ? __('Duraklat') : __('Sürdür') }}"><x-icon :name="$m->enabled ? 'pause' : 'play'" :size="16" /></button>
                                    <button type="button" wire:click="edit({{ $m->id }})" class="np-btn !h-9 !w-9 !p-0 inline-flex items-center justify-center" aria-label="{{ __(':n düzenle', ['n' => $m->name]) }}" title="{{ __('Düzenle') }}"><x-icon name="edit" :size="16" /></button>
                                    <button type="button" wire:click="$set('deleting', {{ $m->id }})" class="np-btn !h-9 !w-9 !p-0 inline-flex items-center justify-center" aria-label="{{ __(':n sil', ['n' => $m->name]) }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="16" /></button>
                                </div>
                            </div>
                            <div class="mt-3 flex gap-[2px]" role="img" aria-label="{{ __('Son 24 saat: yeşil başarılı, kırmızı kesinti, gri veri yok') }}">
                                @foreach ($m->cells as $k => $c)
                                    <span class="np-up-cell" style="background:{{ $c === null ? 'var(--track)' : ($c ? 'var(--success)' : 'var(--accent)') }};opacity:{{ $c === null ? '0.6' : '0.85' }}" title="{{ now()->subDay()->addMinutes(30 * $k)->timezone(config('app.timezone'))->format('H:i') }} · {{ $c === null ? __('veri yok') : ($c ? __('başarılı') : __('kesinti')) }}"></span>
                                @endforeach
                            </div>
                            <div class="mt-2 flex flex-wrap justify-between gap-2 text-[12px] np-muted">
                                <span>
                                    @if ($m->errorText())<strong style="color:var(--accent-text)">{{ $m->errorText() }}</strong>@if ($m->last_detail) <span class="font-mono">({{ \Illuminate\Support\Str::limit($m->last_detail, 120) }})</span>@endif · @endif
                                    @if ($m->since && $m->status !== 'unknown'){{ $m->status === 'up' ? __(':t beri erişilebilir', ['t' => $m->since->diffForHumans(null, true)]) : __(':t beri erişilemiyor', ['t' => $m->since->diffForHumans(null, true)]) }}@endif
                                    @if ($m->cert_days !== null) · <span @if ($m->cert_days < 14) style="color:var(--warning)" @endif>{{ __('SSL :n gün', ['n' => $m->cert_days]) }}</span>@endif
                                </span>
                                <span>{{ __('her :n dakikada', ['n' => $m->interval_min]) }}@if ($m->keyword) · {{ __('anahtar kelime: :k', ['k' => \Illuminate\Support\Str::limit($m->keyword, 30)]) }}@endif @if ($m->last_checked_at) · {{ __('son deneme :t', ['t' => $m->last_checked_at->diffForHumans()]) }}@endif</span>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>
    @else
        <form wire:submit="saveThresholds" class="np-card np-rise flex max-w-[760px] flex-col gap-5">
            <div>
                <h2 class="text-lg font-bold">{{ __('Uyarı eşikleri') }}</h2>
                <p class="text-[13px] np-muted">{{ __('Ortalama, belirtilen süre boyunca eşiğin üstünde kalırsa bildirim gelir (aynı konu için saatte en fazla bir). Bildirimin e-postayla gelip gelmeyeceği Bildirimler sayfasından seçilir. Disk doluluğu için ayrı bir bildirim zaten var.') }}</p>
            </div>
            @foreach (['cpu' => [__('CPU kullanımı'), 'pct', '%'], 'mem' => [__('Bellek kullanımı'), 'pct', '%'], 'load' => [__('Sistem yükü (çekirdek başına)'), 'per_core', '×']] as $k => [$label, $field, $suffix])
                <div wire:key="th-{{ $k }}" class="grid items-end gap-3 rounded-2xl border p-4 sm:grid-cols-[minmax(0,1fr)_140px_160px]" style="border-color:var(--border);background:var(--surface-2)">
                    <label class="flex items-center gap-3 text-sm font-semibold"><input type="checkbox" wire:model="th.{{ $k }}.on" class="h-4 w-4">{{ $label }}</label>
                    <div class="flex flex-col gap-1.5">
                        <label for="th-{{ $k }}-v" class="text-[12px] np-muted">{{ $k === 'load' ? __('Eşik (× çekirdek)') : __('Eşik (%)') }}</label>
                        <input id="th-{{ $k }}-v" type="number" step="{{ $k === 'load' ? '0.1' : '1' }}" wire:model="th.{{ $k }}.{{ $field }}" class="np-input !h-10 font-mono">
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="th-{{ $k }}-m" class="text-[12px] np-muted">{{ __('Süre (dakika)') }}</label>
                        <input id="th-{{ $k }}-m" type="number" wire:model="th.{{ $k }}.min" class="np-input !h-10 font-mono">
                    </div>
                    @error("th.$k.$field")<p class="text-[12px] font-semibold sm:col-span-3" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                    @error("th.$k.min")<p class="text-[12px] font-semibold sm:col-span-3" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                </div>
            @endforeach
            <div class="flex max-w-[360px] flex-col gap-1.5">
                <label for="th-fails" class="text-[13px] font-semibold">{{ __('Site için art arda başarısız deneme') }}</label>
                <input id="th-fails" type="number" min="1" max="10" wire:model="th.fails" class="np-input font-mono">
                @error('th.fails')<p class="text-[12px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else<p class="text-[12px] np-muted">{{ __('Bu kadar deneme üst üste başarısız olunca site "erişilemiyor" sayılır. Tek seferlik ağ hıçkırıkları için 2 önerilir.') }}</p>@enderror
            </div>
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaydet') }}</button></div>
        </form>
    @endif

    @if ($editing)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[12vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('editing', false)" wire:key="mon-modal">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="mon-title" class="np-rise flex w-full max-w-[520px] flex-col gap-4 rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="mon-title" class="text-xl font-bold">{{ $editId ? __('Site denetimini düzenle') : __('Site ekle') }}</h2>
                <div class="flex flex-col gap-1.5">
                    <label for="f-url" class="text-[13px] font-semibold">{{ __('Adres') }}</label>
                    <input id="f-url" wire:model="fUrl" class="np-input font-mono" placeholder="https://ornek.com" autocomplete="off" spellcheck="false" required>
                    @error('fUrl')<p class="text-[12px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="f-name" class="text-[13px] font-semibold">{{ __('Ad') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                    <input id="f-name" wire:model="fName" class="np-input" maxlength="80">
                </div>
                <div class="flex flex-col gap-1.5">
                    <label for="f-kw" class="text-[13px] font-semibold">{{ __('Anahtar kelime') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                    <input id="f-kw" wire:model="fKeyword" class="np-input" maxlength="200">
                    <p class="text-[12px] np-muted">{{ __('Yazılırsa sayfada bu metin de aranır; site açılıp hata sayfası gösterdiğinde de yakalanır.') }}</p>
                </div>
                <div class="grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5">
                        <label for="f-int" class="text-[13px] font-semibold">{{ __('Sıklık') }}</label>
                        <select id="f-int" wire:model="fInterval" class="np-input"><option value="1">{{ __('Her dakika') }}</option><option value="5">{{ __('5 dakikada bir') }}</option><option value="15">{{ __('15 dakikada bir') }}</option></select>
                    </div>
                    <div class="flex flex-col gap-1.5">
                        <label for="f-to" class="text-[13px] font-semibold">{{ __('Zaman aşımı (saniye)') }}</label>
                        <input id="f-to" type="number" min="2" max="30" wire:model="fTimeout" class="np-input font-mono">
                        @error('fTimeout')<p class="text-[12px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                    </div>
                </div>
                <label class="flex items-start gap-3 text-sm"><input type="checkbox" wire:model="fInsecure" class="mt-0.5 h-4 w-4"><span>{{ __('SSL sertifikasını doğrulama') }}<span class="block text-[12px] np-muted">{{ __('Yalnızca kendinden imzalı sertifikalı iç adresler için. Sertifikanın süresi yine gösterilir.') }}</span></span></label>
                <div class="flex justify-end gap-2.5"><button type="button" wire:click="$set('editing', false)" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaydet ve dene') }}</button></div>
            </form>
        </div>
    @endif

    @if ($deleting)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('deleting', null)" wire:key="mon-del">
            <div role="dialog" aria-modal="true" aria-labelledby="md-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="md-title" class="text-xl font-bold">{{ __('Site izlemeden çıkarılsın mı?') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Denetim geçmişi de silinir. Sitenin kendisi etkilenmez.') }}</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('deleting', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="removeMonitor" class="np-btn np-btn-primary">{{ __('Çıkar') }}</button></div>
            </div>
        </div>
    @endif
</div>
