@php $i = $info; $running = $i['running'] ?? false; @endphp
<div class="flex flex-col gap-6" @if ($running) wire:poll.5s="poll" @endif>
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Güncellemeler') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('İşletim sistemi ve kurulu paketler (dnf).') }} {{ __('Son denetim') }}: {{ ! empty($i['checked_at']) ? \Carbon\Carbon::parse($i['checked_at'])->diffForHumans() : '—' }}</p>
        </div>
        <button type="button" wire:click="refresh" class="np-btn inline-flex items-center gap-2" wire:loading.attr="disabled" wire:target="refresh" @disabled($running)><x-icon name="refresh" :size="17" /><span wire:loading.remove wire:target="refresh">{{ __('Şimdi denetle') }}</span><span wire:loading wire:target="refresh">{{ __('Depolar okunuyor…') }}</span></button>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    {{-- NonePanel'in kendi sürümü (karar #126) --}}
    @php
        $np = $this->np; $npJob = $np['job'] ?? null; $npRun = $np['running'] ?? false; $npLatest = $np['latest'] ?? null;
        $phases = ['download' => __('Yeni sürüm indiriliyor'), 'verify' => __('İmza ve paket doğrulanıyor'), 'snapshot' => __('Geri dönüş noktası alınıyor'), 'install' => __('Yeni sürüm kuruluyor'), 'health' => __('Panel denetleniyor'), 'restore' => __('Geri dönüş noktası geri yükleniyor')];
    @endphp
    <section class="np-card flex flex-col gap-4" wire:key="np-self">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <div class="grid h-11 w-11 place-items-center rounded-2xl" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="refresh" :size="22" /></div>
                <div>
                    <h2 class="text-lg font-bold">NonePanel</h2>
                    <div class="text-[13px] np-muted">{{ __('Kurulu sürüm') }}: <span class="font-mono">{{ $np['current'] ?? '—' }}</span>@if (! empty($np['checked_at'])) · {{ __('Son denetim') }}: {{ \Carbon\Carbon::parse($np['checked_at'])->diffForHumans() }}@endif</div>
                </div>
            </div>
            <button type="button" wire:click="npCheck" class="np-btn inline-flex items-center gap-2" wire:loading.attr="disabled" wire:target="npCheck" @disabled($npRun)><span wire:loading.remove wire:target="npCheck">{{ __('Sürümü denetle') }}</span><span wire:loading wire:target="npCheck">{{ __('Denetleniyor…') }}</span></button>
        </div>

        @if ($npError)
            <div class="text-sm" style="color:var(--accent-text)">{{ $npError }}</div>
        @elseif ($npRun)
            <div class="flex flex-col gap-3 rounded-2xl border p-4" style="border-color:var(--info)" role="status" x-data="npSelfUpd" data-url="{{ route('updates.np-status') }}" data-phase="{{ $npJob['phase'] ?? '' }}"
                @foreach ($phases as $k => $l) data-l{{ $k }}="{{ $l }}" @endforeach data-ldefault="{{ __('Hazırlanıyor') }}">
                <div class="text-sm"><strong>{{ ($npJob['kind'] ?? '') === 'rollback' ? __('Önceki sürüme dönülüyor.') : __('NonePanel güncelleniyor.') }}</strong> {{ __('Panel birkaç dakika yanıt vermeyebilir; bitince bu sayfa kendiliğinden yenilenir. Bu sırada sunucuyu yeniden başlatma.') }}</div>
                <x-progress :label="__('İlerleme')" :since="$npJob['started'] ?? null" />
                <div class="text-[13px] font-semibold" x-text="label()">{{ $phases[$npJob['phase'] ?? ''] ?? __('Hazırlanıyor') }}</div>
            </div>
        @else
            @if ($npJob && ($npJob['status'] ?? '') !== 'running' && ! empty($npJob['finished']) && \Carbon\Carbon::parse($npJob['finished'])->gt(now()->subDays(3)))
                @php
                    $st = $npJob['status'];
                    $msg = match (true) {
                        $st === 'success' && $npJob['kind'] === 'rollback' => __(':v sürümüne dönüldü.', ['v' => $npJob['to']]),
                        $st === 'success' => __(':a sürümünden :b sürümüne güncellendi.', ['a' => $npJob['from'], 'b' => $npJob['to']]),
                        $st === 'rolled_back' => __(':b sürümü kurulamadı; panel kendiliğinden :a sürümüne geri döndü. Hiçbir veri kaybolmadı.', ['a' => $npJob['from'], 'b' => $npJob['to']]),
                        default => $npJob['kind'] === 'rollback' ? __('Önceki sürüme dönülemedi.') : __('Güncelleme tamamlanamadı; kurulu sürüm değişmedi.'),
                    };
                @endphp
                <div class="flex items-start gap-3 rounded-2xl border p-4 text-sm" style="border-color:{{ $st === 'success' ? 'var(--success)' : 'var(--accent)' }}" role="status">
                    <span style="color:{{ $st === 'success' ? 'var(--success)' : 'var(--accent-text)' }}"><x-icon :name="$st === 'success' ? 'check' : 'alert'" :size="20" /></span>
                    <div><div class="font-semibold">{{ $msg }}</div>
                        <div class="text-[13px] np-muted">{{ \Carbon\Carbon::parse($npJob['finished'])->diffForHumans() }}@if ($st !== 'success' && ! empty($npJob['error'])) · <span class="font-mono">{{ $npJob['error'] }}</span>@endif @if ($st !== 'success') · <a href="{{ route('server.logs', ['birim' => $npJob['unit'].'.service']) }}" wire:navigate class="underline">{{ __('Ayrıntılı günlük') }}</a>@endif</div></div>
                </div>
            @endif

            @if (! empty($np['available']) && $npLatest)
                <div class="flex flex-col gap-3 rounded-2xl border p-4" style="border-color:var(--border)">
                    <div class="flex flex-wrap items-center gap-2">
                        <strong class="text-[15px]">{{ __('NonePanel :v kurulabilir', ['v' => $npLatest['version']]) }}</strong>
                        @if ($npLatest['security'] ?? false)<span class="np-badge np-badge-accent">{{ __('güvenlik') }}</span>@endif
                        <span class="text-[13px] np-muted">{{ ! empty($npLatest['date']) ? \Carbon\Carbon::parse($npLatest['date'])->isoFormat('LL') : '' }} · {{ round(($npLatest['size'] ?? 0) / 1048576, 1) }} MB</span>
                    </div>
                    @php $notes = $npLatest['notes'][app()->getLocale()] ?? ($npLatest['notes']['en'] ?? ($npLatest['notes']['tr'] ?? '')); @endphp
                    @if ($notes)<div class="max-h-[220px] overflow-y-auto whitespace-pre-line text-sm">{{ $notes }}</div>@endif
                    @if ($np['blocked'] ?? false)
                        <div class="text-sm" style="color:var(--warning)">{{ __('Bu sürüme geçmek için önce :v sürümüne güncellenmeli.', ['v' => $npLatest['min_version']]) }}</div>
                    @else
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <span class="text-[13px] np-muted">{{ __('Kurulumdan önce geri dönüş noktası alınır; sorun çıkarsa panel kendiliğinden geri döner.') }}</span>
                            <button type="button" wire:click="$set('npAsk', 'update')" class="np-btn np-btn-primary">{{ __('Güncelle') }}</button>
                        </div>
                    @endif
                </div>
            @elseif (($np['error'] ?? '') !== '' && ! $npLatest)
                <div class="text-sm np-muted">{{ __('Sürüm bilgisi alınamadı') }}: <span class="font-mono text-[12px]">{{ $np['error'] }}</span></div>
            @else
                <div class="flex items-center gap-2 text-sm"><span style="color:var(--success)"><x-icon name="check" :size="18" /></span>{{ __('NonePanel güncel.') }}</div>
            @endif
        @endif

        @if (($np['snapshots'] ?? []) && ! $npRun)
            <div>
                <h3 class="mb-1 text-[15px] font-bold">{{ __('Geri dönüş noktaları') }}</h3>
                <p class="mb-2 text-[13px] np-muted">{{ __('Her güncellemeden önce alınır, son 3 tanesi saklanır. Geri dönünce panel kodu ve panel veritabanı o ana döner; hesapların dosyaları, siteleri, e-postaları ve veritabanları etkilenmez.') }}</p>
                @foreach ($np['snapshots'] as $s)
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 border-b py-2 text-[13px] last:border-0" style="border-color:var(--border)">
                        <span class="np-muted" title="{{ $s['created'] }}">{{ \Carbon\Carbon::parse($s['created'])->diffForHumans() }}</span>
                        <span class="min-w-0 flex-1">{{ __('Sürüm') }}: <span class="font-mono">{{ $s['version'] }}</span>@if (! empty($s['to'])) <span class="np-muted">({{ __(':b kurulmadan önce', ['b' => $s['to']]) }})</span>@endif</span>
                        <span class="np-muted">{{ round($s['size'] / 1048576) }} MB</span>
                        <button type="button" wire:click="npAskRollback('{{ $s['id'] }}')" class="np-btn !py-1 !text-[13px]" @disabled($s['version'] === ($np['current'] ?? null))>{{ __('Bu sürüme dön') }}</button>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    <section class="grid gap-4 sm:grid-cols-3">
        <div class="np-card"><div class="text-[13px] np-muted">{{ __('Bekleyen') }}</div><div class="mt-1 text-3xl font-bold">{{ $i['total'] ?? 0 }}</div></div>
        <div class="np-card"><div class="text-[13px] np-muted">{{ __('Güvenlik güncellemesi') }}</div><div class="mt-1 text-3xl font-bold" style="{{ ($i['security'] ?? 0) ? 'color:var(--accent-text)' : '' }}">{{ $i['security'] ?? 0 }}</div></div>
        <div class="np-card"><div class="text-[13px] np-muted">{{ __('Yeniden başlatma') }}</div><div class="mt-1 text-lg font-bold">
            @if ($i['reboot_needed'] ?? false)<a href="{{ route('server.power') }}" wire:navigate style="color:var(--warning)">{{ __('Gerekiyor →') }}</a>@else {{ __('Gerekmiyor') }} @endif</div>
            @if ($i['kernel'] ?? false)<div class="text-[12px] np-muted">{{ __('Çekirdek güncellemesi var; kurulunca yeniden başlatma gerekir.') }}</div>@endif</div>
    </section>

    <div wire:loading.flex wire:target="refresh" class="np-card flex-col gap-3 !p-6" role="status">
        <x-progress :label="__('Depolar okunuyor, güncellemeler aranıyor…')" :detail="__('Yavaş bağlantıda birkaç dakika sürebilir.')" />
    </div>
    @if ($running)
        @php
            $pg = $i['progress'] ?? null;
            $phase = ['download' => __('Paketler indiriliyor'), 'install' => __('Paketler kuruluyor'), 'verify' => __('Kurulum doğrulanıyor'), 'prepare' => __('Hazırlanıyor')][$pg['phase'] ?? 'prepare'] ?? __('Hazırlanıyor');
            // indirme %0–30, kurulum %30–90, doğrulama %90–100: tek çubukta tüm iş
            $val = match ($pg['phase'] ?? 'prepare') {
                'download' => ($pg['total'] ?? 0) ? 30 * $pg['done'] / $pg['total'] : null,
                'install' => ($pg['total'] ?? 0) ? 30 + 60 * $pg['done'] / $pg['total'] : null,
                'verify' => ($pg['total'] ?? 0) ? 90 + 10 * $pg['done'] / $pg['total'] : null,
                default => null,
            };
        @endphp
        <div class="np-card flex flex-col gap-3 !p-6" style="border-color:var(--info)" role="status">
            <div class="text-sm"><strong>{{ __('Güncelleme sürüyor.') }}</strong> {{ __('Sayfadan ayrılabilirsin; bitince bildirim gelir. Bu sırada sunucuyu yeniden başlatma.') }}</div>
            <x-progress :value="$val" :max="100" :label="$phase.(($pg['total'] ?? 0) ? ' · '.$pg['done'].'/'.$pg['total'] : '')" :since="$pg['started'] ?? null" :detail="$pg['line'] ?? null" />
        </div>
    @elseif ($i['total'] ?? 0)
        <div class="flex flex-wrap justify-end gap-2.5">
            <button type="button" wire:click="$set('ask', true)" class="np-btn" @disabled(! ($i['security'] ?? 0))>{{ __('Yalnızca güvenlik') }} ({{ $i['security'] ?? 0 }})</button>
            <button type="button" wire:click="$set('ask', false)" class="np-btn np-btn-primary">{{ __('Tümünü güncelle') }} ({{ $i['total'] }})</button>
        </div>
    @endif

    @if ($i['packages'] ?? [])
        <section class="np-card">
            <div class="mb-3 flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-lg font-bold">{{ __('Paketler') }}</h2>
                <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)">
                    @foreach (['all' => __('Tümü'), 'security' => __('Güvenlik')] as $k => $l)
                        <button type="button" wire:click="$set('filter', '{{ $k }}')" aria-pressed="{{ $filter === $k ? 'true' : 'false' }}" class="rounded-[10px] px-3 py-1.5 text-sm font-semibold" style="{{ $filter === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">{{ __($l) }}</button>
                    @endforeach
                </div>
            </div>
            <div class="max-h-[420px] overflow-y-auto">
                @foreach ($packages as $p)
                    <div class="flex items-center gap-3 border-b py-2 last:border-0" style="border-color:var(--border)">
                        <span class="min-w-0 flex-1 break-all font-mono text-[13px]">{{ $p['name'] }}</span>
                        <span class="font-mono text-[12px] np-muted">{{ $p['version'] }}</span>
                        @if ($p['security'])<span class="np-badge np-badge-accent">{{ __('güvenlik') }}</span>@endif
                    </div>
                @endforeach
            </div>
        </section>
    @elseif (! $error)
        <div class="np-card flex flex-col items-center gap-3 py-10 text-center">
            <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--success-soft);color:var(--success)"><x-icon name="shield" :size="26" /></div>
            <h2 class="text-lg font-bold">{{ __('Sistem güncel') }}</h2>
        </div>
    @endif

    @if ($history)
        <section class="np-card">
            <h2 class="mb-3 text-lg font-bold">{{ __('Geçmiş') }}</h2>
            <div class="flex flex-col">
                @foreach ($history as $h)
                    <div class="grid gap-x-3 border-b py-2 text-[13px] last:border-0 sm:grid-cols-[130px_110px_minmax(0,1fr)_70px]" style="border-color:var(--border)">
                        <span class="font-mono np-muted">{{ $h['date'] }}</span>
                        @php $am = ['Install' => __('Kurulum'), 'I' => __('Kurulum'), 'Removed' => __('Kaldırma'), 'Erase' => __('Kaldırma'), 'E' => __('Kaldırma'), 'Upgrade' => __('Güncelleme'), 'U' => __('Güncelleme'), 'Reinstall' => __('Yeniden kurulum'), 'R' => __('Yeniden kurulum'), 'Downgrade' => __('Sürüm düşürme'), 'D' => __('Sürüm düşürme'), 'O' => __('Eskiyen paket')]; @endphp
                        <span class="font-semibold">{{ collect(preg_split('/\s*,\s*/', $h['actions']))->map(fn ($a) => $am[$a] ?? $a)->unique()->implode(', ') }}</span>
                        <span class="truncate font-mono np-muted" title="dnf {{ $h['command'] }}">dnf {{ $h['command'] }}</span>
                        <span class="sm:text-right np-muted">{{ $h['altered'] ? __(':n paket', ['n' => $h['altered']]) : '' }}</span>
                    </div>
                @endforeach
            </div>
        </section>
    @endif

    @if ($npAsk !== null)
        @php $snap = $npAsk === 'update' ? null : collect($np['snapshots'] ?? [])->firstWhere('id', $npAsk); @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('npAsk', null)" wire:key="np-ask">
            <div role="dialog" aria-modal="true" aria-labelledby="np-ask-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($snap === null)
                    <h2 id="np-ask-title" class="text-xl font-bold">{{ __('NonePanel :v kurulsun mu?', ['v' => $npLatest['version'] ?? '']) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Önce geri dönüş noktası alınır, sonra yeni sürüm kurulur. Panel birkaç dakika yanıt vermeyebilir; siteler, e-postalar ve veritabanları çalışmaya devam eder. Kurulum ya da denetim başarısız olursa panel kendiliğinden önceki sürüme döner.') }}</p>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('npAsk', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="npRun" class="np-btn np-btn-primary">{{ __('Güncelle') }}</button></div>
                @else
                    <h2 id="np-ask-title" class="text-xl font-bold">{{ __(':v sürümüne dönülsün mü?', ['v' => $snap['version']]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Panel kodu ve panel veritabanı :t anına döner.', ['t' => \Carbon\Carbon::parse($snap['created'])->setTimezone(config('app.timezone'))->isoFormat('LLL')]) }}</p>
                    @if (($snap['changes'] ?? 0) > 0)
                        <div class="mt-3 rounded-2xl border p-3 text-sm" style="border-color:var(--warning)">{{ __('O andan sonra panelde :n değişiklik yapıldı (hesap, alan adı, e-posta kutusu vb.). Bunların panel kayıtları kaybolur; sunucudaki karşılıkları kalır ve tutarsızlık oluşabilir. Gerekirse sonra Tutarlılık denetimini çalıştır.', ['n' => $snap['changes']]) }}</div>
                    @else
                        <p class="mt-2 text-sm np-muted">{{ __('O andan sonra panelde değişiklik yapılmadı.') }}</p>
                    @endif
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('npAsk', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="npRun" class="np-btn np-btn-primary">{{ __('Geri dön') }}</button></div>
                @endif
            </div>
        </div>
    @endif

    @if ($ask !== null)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[18vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('ask', null)" wire:key="up-ask">
            <div role="dialog" aria-modal="true" aria-labelledby="up-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="up-title" class="text-xl font-bold">{{ $ask ? __(':n güvenlik güncellemesi kurulsun mu?', ['n' => $i['security'] ?? 0]) : __(':n güncelleme kurulsun mu?', ['n' => $i['total'] ?? 0]) }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Arka planda çalışır, birkaç dakika sürebilir. Güncellenen servisler (ör. web sunucusu, PHP) kısa süreliğine yeniden başlayabilir.') }}@if ($i['kernel'] ?? false) {{ __('Çekirdek güncellemesi içeriyor: bittikten sonra uygun bir saatte yeniden başlatman gerekir.') }}@endif</p>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('ask', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="apply" class="np-btn np-btn-primary">{{ __('Başlat') }}</button></div>
            </div>
        </div>
    @endif
</div>
