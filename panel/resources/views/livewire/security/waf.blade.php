@php
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $installed = $status['installed'] ?? false;
    $job = ($comp['job'] ?? null) ?: (($status['building'] ?? false) ? true : null);
    $modes = ['off' => __('Kapalı'), 'detect' => __('Yalnızca izle'), 'on' => __('Engelle')];
    $badge = fn ($m) => match ($m) {
        'on' => 'background:var(--success-soft,rgba(34,197,94,.15));color:var(--success)',
        'detect' => 'background:var(--accent-soft);color:var(--accent-text)',
        default => 'background:var(--surface-2);color:var(--muted)',
    };
    $when = function ($t) { try { return \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->translatedFormat('j M H:i:s'); } catch (\Throwable) { return $t; } };
@endphp
<div class="flex flex-col gap-6" @if ($job) wire:poll.5s="load" @endif>
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Web güvenlik duvarı') }}</h1>
        <p class="mt-1.5 max-w-[800px] text-[15px] np-muted">{{ __('ModSecurity ve OWASP Core Rule Set ile sitelere gelen saldırıları (SQL enjeksiyonu, XSS, dosya yolu ve komut enjeksiyonu, tarayıcı botlar) nginx\'te durdurur. Panel portları WAF\'ın dışındadır.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($job)
        <div class="np-card np-rise flex items-center gap-4 !p-5" role="status">
            <span class="h-5 w-5 animate-spin rounded-full border-2" style="border-color:var(--accent);border-top-color:transparent"></span>
            <div class="text-sm"><div class="font-semibold">{{ __('WAF derleniyor') }}</div><div class="np-muted">{{ __('5–10 dakika sürer; siteler bu sırada çalışmaya devam eder.') }}</div></div>
        </div>
    @elseif (! $installed)
        <div class="np-card np-rise flex flex-col items-center gap-3 py-12 text-center">
            <span class="np-muted"><x-icon name="shield" :size="32" /></span>
            <h2 class="text-lg font-bold">{{ __('WAF kurulu değil') }}</h2>
            <p class="max-w-[560px] text-sm np-muted">{{ __('Sunucuda kaynak koddan derlenir (5–10 dakika), derleme araçları iş bitince kaldırılır. İlk kurulumda yalnızca izleme modunda açılır; birkaç gün kayıtlara bakıp yanlış alarmları kapattıktan sonra engellemeye geçebilirsin.') }}</p>
            <button type="button" wire:click="build" class="np-btn np-btn-primary">{{ __('Kur') }}</button>
        </div>
    @endif

    @if ($installed && ! $job)
        @if ($status['disabled'] ?? '')
            <div class="np-card flex flex-wrap items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span>
                <div class="min-w-0 flex-1 text-sm"><div class="font-semibold">{{ __('WAF geçici olarak kapalı') }}</div><div class="truncate np-muted" title="{{ $status['disabled'] }}">{{ __('nginx WAF modülünü yükleyemedi (genellikle nginx güncellemesinden sonra); siteler açık. Yeniden derlemek sorunu giderir.') }}</div></div>
                <button type="button" wire:click="build" class="np-btn np-btn-primary !py-2 text-[13px]">{{ __('Yeniden derle') }}</button></div>
        @elseif ($status['needs_build'] ?? false)
            <div class="np-card flex flex-wrap items-center gap-3 text-sm" role="status"><x-icon name="info" :size="20" />
                <span class="flex-1">{{ __('Yeni sürüm var: ModSecurity :m, CRS :c.', ['m' => $status['pins']['modsecurity'] ?? '', 'c' => $status['pins']['crs'] ?? '']) }}</span>
                <button type="button" wire:click="build" class="np-btn !py-2 text-[13px]">{{ __('Güncelle') }}</button></div>
        @endif

        <form wire:submit="save" class="np-card np-rise flex flex-col gap-5 !p-6">
            <div class="flex flex-wrap items-baseline justify-between gap-2">
                <h2 class="text-[16px] font-bold">{{ __('Genel ayar') }}</h2>
                <span class="text-[12px] np-muted">ModSecurity {{ $status['build']['modsecurity'] ?? '?' }} · CRS {{ $status['build']['crs'] ?? '?' }} · nginx {{ $status['nginx'] ?? '' }}</span>
            </div>
            <fieldset class="flex flex-col gap-2"><legend class="mb-1 text-[13px] font-semibold">{{ __('Mod') }}</legend>
                <div class="grid gap-2.5 sm:grid-cols-3">
                    @foreach (['off' => __('WAF hiçbir siteye uygulanmaz.'), 'detect' => __('Saldırılar kaydedilir ama engellenmez. Yeni kurulumda önerilir.'), 'on' => __('Eşiği aşan istekler 403 ile engellenir.')] as $k => $d)
                        <label class="flex cursor-pointer flex-col gap-1 rounded-2xl border p-4" style="border-color:{{ $mode === $k ? 'var(--accent)' : 'var(--border)' }}">
                            <span class="flex items-center gap-2 font-semibold"><input type="radio" wire:model.live="mode" value="{{ $k }}">{{ $modes[$k] }}</span>
                            <span class="text-[12px] np-muted">{{ $d }}</span></label>
                    @endforeach
                </div>
            </fieldset>
            <div class="grid gap-4 sm:grid-cols-3">
                <div class="flex flex-col gap-1.5"><label for="w-p" class="text-[12px] font-semibold np-muted">{{ __('Hassasiyet') }}</label>
                    <select id="w-p" wire:model="paranoia" class="np-input"><option value="1">{{ __('1 — standart (önerilen)') }}</option><option value="2">{{ __('2 — sıkı (daha çok yanlış alarm)') }}</option></select></div>
                <div class="flex flex-col gap-1.5"><label for="w-t" class="text-[12px] font-semibold np-muted">{{ __('Engelleme eşiği') }}</label>
                    <select id="w-t" wire:model="threshold" class="np-input"><option value="5">{{ __('5 — sıkı (önerilen)') }}</option><option value="7">7</option><option value="10">10</option><option value="15">{{ __('15 — gevşek') }}</option></select></div>
                <label class="flex items-center gap-2 self-end pb-2.5 text-sm"><input type="checkbox" wire:model="wordpress">{{ __('WordPress istisnaları') }}</label>
            </div>
            <p class="-mt-2 text-[12px] np-muted">{{ __('Her eşleşen kural isteğe puan ekler; toplam eşiği aşarsa istek engellenir. Eşiği yükseltmek yanlış alarmı azaltır ama korumayı zayıflatır — tek tek kural kapatmak daha iyidir.') }}</p>
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Uygula') }}</button></div>
        </form>

        <section class="np-card np-rise !p-0">
            <h2 class="px-6 pt-5 text-[16px] font-bold">{{ __('Siteler') }}</h2>
            <div class="overflow-x-auto">
                <table class="mt-3 w-full text-sm">
                    <thead><tr class="text-left text-[12px] np-muted"><th class="px-6 py-2 font-semibold">{{ __('Site') }}</th><th class="px-3 py-2 font-semibold">{{ __('Durum') }}</th><th class="px-3 py-2 font-semibold">{{ __('Mod') }}</th><th class="px-6 py-2 font-semibold">{{ __('Kapatılan kurallar') }}</th></tr></thead>
                    <tbody>
                        @forelse ($sites as $s)
                            <tr wire:key="s-{{ $s['host'] }}" class="border-t align-top" style="border-color:var(--border)">
                                <td class="px-6 py-3"><div class="font-semibold">{{ $s['host'] }}</div><div class="text-[12px] np-muted">{{ $s['username'] }}</div></td>
                                <td class="px-3 py-3"><span class="np-badge" style="{{ $badge($s['effective']) }}">{{ $modes[$s['effective']] ?? $s['effective'] }}</span></td>
                                <td class="px-3 py-3"><select class="np-input !py-1.5 text-[13px]" aria-label="{{ __('Mod') }}" wire:change="siteMode('{{ $s['host'] }}', $event.target.value)">
                                    <option value="" @selected($s['mode'] === '')>{{ __('Genel ayar') }}</option>
                                    @foreach ($modes as $k => $l)<option value="{{ $k }}" @selected($s['mode'] === $k)>{{ $l }}</option>@endforeach
                                </select></td>
                                <td class="px-6 py-3">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        @foreach ($s['exclude'] as $id)
                                            <span class="np-badge inline-flex items-center gap-1 font-mono" style="background:var(--surface-2)">{{ $id }}<button type="button" wire:click="removeExclusion('{{ $s['host'] }}', {{ $id }})" aria-label="{{ __('Kuralı yeniden aç') }}" class="np-muted hover:opacity-70"><x-icon name="x" :size="12" /></button></span>
                                        @endforeach
                                        <form wire:submit="addExclusion('{{ $s['host'] }}')" class="flex items-center gap-1"><input wire:model="addRule.{{ $s['host'] }}" inputmode="numeric" maxlength="6" placeholder="942100" aria-label="{{ __('Kapatılacak kural numarası') }}" class="np-input w-[92px] !py-1 font-mono text-[12px]"><button type="submit" class="np-btn !px-2 !py-1" aria-label="{{ __('Ekle') }}"><x-icon name="plus" :size="13" /></button></form>
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-6 py-8 text-center np-muted">{{ __('Henüz site yok') }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        <section class="flex flex-col gap-3">
            <div class="flex flex-wrap items-center justify-between gap-3">
                <h2 class="text-[16px] font-bold">{{ __('Son olaylar') }}</h2>
                <div class="flex items-center gap-2">
                    <select wire:model.live="filter" class="np-input !py-1.5 text-[13px]" aria-label="{{ __('Site') }}"><option value="">{{ __('Tüm siteler') }}</option>@foreach ($sites as $s)<option value="{{ $s['host'] }}">{{ $s['host'] }}</option>@endforeach</select>
                    <button type="button" wire:click="load" class="np-btn !px-2.5 !py-2" aria-label="{{ \App\Support\Locale::c('Yenile', 'liste') }}"><x-icon name="refresh" :size="15" /></button>
                </div>
            </div>
            @forelse ($events as $e)
                <article wire:key="e-{{ $e['id'] }}-{{ $loop->index }}" class="np-card !p-4 text-sm">
                    <div class="flex flex-wrap items-center gap-2">
                        @if ($e['blocked'] && $e['status'] >= 400)<span class="np-badge font-semibold" style="background:var(--accent);color:var(--on-accent)">{{ __('Engellendi') }}</span>
                        @elseif ($e['blocked'])<span class="np-badge" style="background:var(--accent-soft);color:var(--accent-text)">{{ __('Engellenirdi') }}</span>
                        @else<span class="np-badge" style="background:var(--surface-2)">{{ __('Kaydedildi') }}</span>@endif
                        <span class="font-semibold">{{ $e['host'] }}</span>
                        <span class="min-w-0 flex-1 truncate font-mono text-[12px]" title="{{ $e['method'] }} {{ $e['uri'] }}">{{ $e['method'] }} {{ $e['uri'] }}</span>
                        <span class="font-mono text-[12px] np-muted">{{ $e['ip'] }}</span>
                        <span class="text-[12px] np-muted">{{ $when($e['time']) }}</span>
                    </div>
                    <ul class="mt-2 flex flex-col gap-1">
                        @foreach ($e['rules'] as $r)
                            <li class="flex flex-wrap items-center gap-2 text-[12px]">
                                <span class="font-mono font-semibold">{{ $r['id'] }}</span>
                                <span class="min-w-0 flex-1">{{ $r['msg'] }}@if ($r['data'])<span class="np-muted"> · {{ \Illuminate\Support\Str::limit($r['data'], 100) }}</span>@endif</span>
                                <button type="button" wire:click="askExclude('{{ $e['host'] }}', {{ $r['id'] }})" class="underline np-muted">{{ __('Bu sitede kapat') }}</button>
                            </li>
                        @endforeach
                    </ul>
                </article>
            @empty
                <p class="text-sm np-muted">{{ __('Kayıt yok. Saldırı ya da şüpheli istek geldiğinde burada görünür.') }}</p>
            @endforelse
        </section>
    @endif

    @if ($confirm)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirm', null)" wire:key="m-ex">
            <div role="dialog" aria-modal="true" aria-labelledby="ex-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="ex-title" class="text-xl font-bold">{{ __('Kuralı bu sitede kapat') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __(':id numaralı kural :h sitesinde artık uygulanmaz. Yalnızca yanlış alarm olduğundan eminsen kapat; diğer kurallar korumaya devam eder.', ['id' => $confirm['id'], 'h' => $confirm['host']]) }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('confirm', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="doExclude" class="np-btn np-btn-primary">{{ \App\Support\Locale::c('Kapat', 'kural') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
