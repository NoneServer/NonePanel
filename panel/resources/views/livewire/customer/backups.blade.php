@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $hb = function ($n) { $n = (int) $n; return $n >= 1073741824 ? number_format($n / 1073741824, 1, ',', '.').' GB' : ($n >= 1048576 ? number_format($n / 1048576, 1, ',', '.').' MB' : max(1, (int) ceil($n / 1024)).' KB'); };
    $tag = ['daily' => __('Günlük'), 'weekly' => __('Haftalık'), 'monthly' => __('Aylık'), 'manual' => __('Elle')];
    $stateName = ['running' => __('sürüyor'), 'ok' => __('tamam'), 'partial' => __('uyarılarla'), 'failed' => __('başarısız')];
    $stateColor = ['running' => 'var(--warning)', 'ok' => 'var(--success)', 'partial' => 'var(--warning)', 'failed' => 'var(--accent-text)'];
    $fmt = fn ($t) => \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->translatedFormat('j M Y H:i');
    $running = ($job['state'] ?? '') === 'running';
    $modal = 'np-rise w-full rounded-3xl border p-7';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $scrim = 'fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]';
    $own = collect($runs)->filter(fn ($r) => isset($r['accounts'][$me]));
@endphp
<div class="flex flex-col gap-6" @if ($running) wire:poll.2s="poll" @endif>
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Yedekler') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Sunucunun aldığı yedeklerde hesabının dosyaları ve veritabanları birlikte saklanır. Bir şey ters giderse sitenin tamamını, yalnızca bir klasörünü ya da tek bir veritabanını eski haline döndürebilirsin.') }}</p>
        </div>
        @if ($canRemote)
            <a href="{{ route('u.backups.remote') }}" wire:navigate class="np-btn inline-flex items-center gap-2"><x-icon name="box" :size="16" />{{ __('Kendi Drive / OneDrive yedeğim') }}</a>
        @endif
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($excluded)
        <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
            <span class="np-muted"><x-icon name="box" :size="32" /></span>
            <h2 class="text-lg font-bold">{{ __('Hesabın sunucu yedeklemesine dahil değil') }}</h2>
            <p class="max-w-[520px] text-sm np-muted">{{ $canRemote ? __('Yedek hizmeti için hizmet sağlayıcınla görüş. Bu arada kendi Google Drive ya da OneDrive hesabına yedek alabilirsin.') : __('Yedek hizmeti için hizmet sağlayıcınla görüş.') }}</p>
        </div>
    @else
        <section class="grid gap-3 sm:grid-cols-2">
            {{-- sunucu yedeğini yönetici açar; müşteri bunu değiştiremez (0.1.5: kafa karıştırmasın diye açıkça yazılır) --}}
            <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Sunucu yedeği (hizmet sağlayıcın yönetir)') }}</div>
                @if ($settings['local'] ?? false)
                    <div class="mt-1 text-lg font-bold" style="color:var(--success)">{{ __('Her gün :t', ['t' => $settings['time'] ?? '']) }}</div>
                    <div class="text-[12px] np-muted">{{ __('Saklama: :d günlük, :w haftalık, :m aylık', ['d' => $settings['keep_daily'] ?? 0, 'w' => $settings['keep_weekly'] ?? 0, 'm' => $settings['keep_monthly'] ?? 0]) }}</div>
                @else
                    <div class="mt-1 text-lg font-bold">{{ __('Bu sunucuda alınmıyor') }}</div>
                    <div class="text-[12px] np-muted">{{ $canRemote ? __('Sunucunun kendi yedeklemesini yalnızca hizmet sağlayıcın açabilir. Sen kendi Google Drive ya da OneDrive hesabına yedek alabilirsin.') : __('Sunucunun kendi yedeklemesini yalnızca hizmet sağlayıcın açabilir.') }}</div>
                @endif
            </div>
            <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Saklanan yedek') }}</div>
                <div class="mt-1 text-lg font-bold">{{ $own->count() }}</div>
                <div class="text-[12px] np-muted">{{ __('Toplam :s', ['s' => $hb($own->sum(fn ($r) => $r['accounts'][$me]['size'] ?? 0))]) }}</div></div>
        </section>

        @if ($job)
            <section class="np-card flex flex-wrap items-center gap-3 !p-5" style="border-color:{{ $stateColor[$job['state']] ?? 'var(--border)' }}" aria-live="polite">
                @if ($running)<span class="inline-block h-4 w-4 animate-spin rounded-full border-2" style="border-color:var(--warning);border-top-color:transparent"></span>
                @else<span class="h-2.5 w-2.5 rounded-full" style="background:{{ $stateColor[$job['state']] ?? 'var(--border)' }}"></span>@endif
                <span class="font-semibold">{{ $job['title'] }}</span>
                <span class="text-[13px]" style="color:{{ $stateColor[$job['state']] ?? 'inherit' }}">{{ $running && ($job['progress'] ?? '') ? $job['progress'] : ($stateName[$job['state']] ?? $job['state']) }}</span>
                <button type="button" wire:click="$set('showLog', true)" class="ml-auto text-[13px] underline">{{ __('Günlüğü göster') }}</button>
            </section>
        @endif

        <section class="flex flex-col gap-2.5">
            @forelse ($own as $r)
                @php $a = $r['accounts'][$me]; @endphp
                <article wire:key="run-{{ $r['id'] }}" class="np-card np-rise flex flex-wrap items-center gap-3 !p-5">
                    <span class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="box" :size="16" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><span class="font-semibold">{{ $fmt($r['started']) }}</span>
                            @foreach ($r['tags'] as $t)<span class="np-badge" style="background:var(--surface-2)">{{ $tag[$t] ?? $t }}</span>@endforeach</div>
                        <div class="mt-0.5 text-[13px] np-muted">
                            @if ($a['error'] ?? '')<span style="color:var(--accent-text)">{{ $a['error'] }}</span>
                            @else{{ $hb($a['size']) }} · {{ ($a['files'] ?? false) ? __('dosyalar') : __('dosya yok') }}@if ($a['dbs'] ?? []) · <span class="font-mono">{{ implode(', ', $a['dbs']) }}</span>@endif
                                @if ($a['warnings'] ?? [])<span class="ml-1" style="color:var(--warning)" title="{{ implode('; ', $a['warnings']) }}">· {{ __('uyarı') }}</span>@endif
                            @endif
                        </div>
                    </div>
                    @if ($canRestore && ! ($a['error'] ?? '') && ($a['size'] ?? 0) > 0)
                        <button type="button" wire:click="download('{{ $r['id'] }}')" class="np-btn !py-2 text-[13px]" wire:loading.attr="disabled" wire:target="download">{{ __('İndir') }}</button>
                        <button type="button" wire:click="openRestore('{{ $r['id'] }}')" class="np-btn !py-2 text-[13px]" @disabled($running)>{{ __('Geri yükle') }}</button>
                    @endif
                </article>
            @empty
                <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                    <span class="np-muted"><x-icon name="box" :size="32" /></span>
                    <h2 class="text-lg font-bold">{{ __('Henüz yedek yok') }}</h2>
                    <p class="max-w-[460px] text-sm np-muted">{{ ($settings['local'] ?? false) ? __('İlk otomatik yedek her gün :t civarında alınır.', ['t' => $settings['time'] ?? '']) : ($canRemote ? __('Hizmet sağlayıcın sunucu yedeğini açarsa yedekler burada görünür. O zamana kadar sağ üstteki “Kendi Drive / OneDrive yedeğim” ile kendi bulut hesabına yedek alabilirsin.') : __('Hizmet sağlayıcın sunucu yedeğini açarsa yedekler burada görünür.')) }}</p>
                </div>
            @endforelse
        </section>
        @if (! $canRestore && $own->isNotEmpty())
            <p class="flex items-start gap-2 text-[13px] np-muted"><x-icon name="shield" :size="15" /><span>{{ __('Paketinde kendi kendine geri yükleme yok; bir yedeğe dönmek için hizmet sağlayıcınla görüş.') }}</span></p>
        @endif
    @endif

    @if ($restoreRun)
        @php $ra = $this->arc($restoreRun); @endphp
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-restore">
            <form wire:submit="startRestore" role="dialog" aria-modal="true" aria-labelledby="mrs-title" class="{{ $modal }} max-w-[560px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="mrs-title" class="text-xl font-bold">{{ __('Geri yükle') }}</h2>
                <p class="mt-1 text-sm np-muted">{{ __(':date yedeğinden', ['date' => $fmt(collect($runs)->firstWhere('id', $restoreRun)['started'] ?? now())]) }}</p>
                <div class="mt-5 flex flex-col gap-3">
                    <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="rWhat" value="all" class="mt-1" @checked($rWhat === 'all')><span><span class="block text-sm font-semibold">{{ __('Her şey') }}</span><span class="block text-[13px] np-muted">{{ __('Tüm dosyalar ve tüm veritabanları') }}</span></span></label>
                    @if ($ra['files'] ?? false)
                        <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="rWhat" value="files" class="mt-1" @checked($rWhat === 'files')><span><span class="block text-sm font-semibold">{{ __('Yalnızca dosyalar') }}</span><span class="block text-[13px] np-muted">{{ __('Tümü ya da tek bir klasör') }}</span></span></label>
                        @if ($rWhat === 'files')
                            <div class="ml-7 flex flex-col gap-1.5"><label for="rs-path" class="text-[12px] font-semibold np-muted">{{ __('Klasör') }}</label>
                                <select id="rs-path" wire:model="rPath" class="np-input font-mono"><option value="">{{ __('Tüm dosyalar') }}</option>@foreach ($ra['dirs'] ?? [] as $d)<option value="{{ $d }}">{{ $d }}</option>@endforeach</select></div>
                        @endif
                    @endif
                    @if ($ra['dbs'] ?? [])
                        <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="rWhat" value="db" class="mt-1" @checked($rWhat === 'db')><span class="text-sm font-semibold">{{ __('Tek veritabanı') }}</span></label>
                        @if ($rWhat === 'db')
                            <div class="ml-7"><select wire:model="rDB" class="np-input font-mono" aria-label="{{ __('Veritabanı') }}">@foreach ($ra['dbs'] as $d)<option value="{{ $d }}">{{ $d }}</option>@endforeach</select></div>
                        @endif
                    @endif
                    <div class="rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">{{ __('Yedekteki dosyalar mevcutların üzerine yazılır; yedekte olmayan yeni dosyalar silinmez. Geri yüklenen veritabanının mevcut hali önce karantinaya alınır.') }}</div>
                    <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="rAck" class="mt-1"><span class="text-sm">{{ __('Mevcut içeriğin üzerine yazılacağını anladım.') }}</span></label>
                    {!! $err('restore') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="startRestore">{{ __('Geri yükle') }}</button>
                </div>
            </form>
        </div>
    @endif

    @if ($showLog && $job)
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-job">
            <div role="dialog" aria-modal="true" aria-labelledby="mj-title" class="{{ $modal }} max-w-[760px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <div class="flex flex-wrap items-center gap-3"><h2 id="mj-title" class="text-xl font-bold">{{ $job['title'] }}</h2>
                    <span class="text-sm font-semibold" style="color:{{ $stateColor[$job['state']] ?? 'inherit' }}">{{ $stateName[$job['state']] ?? $job['state'] }}</span></div>
                <pre class="mt-4 max-h-[50vh] overflow-auto whitespace-pre-wrap rounded-xl p-4 font-mono text-[12px]" style="background:var(--surface-2)">{{ implode("\n", $job['log'] ?? []) }}</pre>
                <div class="mt-5 flex justify-end"><button type="button" wire:click="closeModals" class="np-btn">{{ __('Kapat') }}</button></div>
            </div>
        </div>
    @endif
</div>
