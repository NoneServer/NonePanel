@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $hb = function ($n) { $n = (int) $n; return $n >= 1073741824 ? number_format($n / 1073741824, 1, ',', '.').' GB' : ($n >= 1048576 ? number_format($n / 1048576, 1, ',', '.').' MB' : max(1, (int) ceil($n / 1024)).' KB'); };
    $s = $st['settings'] ?? [];
    $tag = ['daily' => __('Günlük'), 'weekly' => __('Haftalık'), 'monthly' => __('Aylık'), 'manual' => __('Elle')];
    $stateName = ['running' => __('sürüyor'), 'ok' => __('tamam'), 'partial' => __('uyarılarla'), 'failed' => __('başarısız')];
    $stateColor = ['running' => 'var(--warning)', 'ok' => 'var(--success)', 'partial' => 'var(--warning)', 'failed' => 'var(--accent-text)'];
    $fmt = fn ($t) => \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->translatedFormat('j M Y H:i');
    $running = $st['running'] ?? null;
    $modal = 'np-rise w-full rounded-3xl border p-7';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
@endphp
<div class="flex flex-col gap-6" @if ($running) wire:poll.2s="poll" @endif>
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Yedekler') }}</h1>
            <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Hesap başına dosyalar, veritabanları ve DNS kayıtları tek arşivde saklanır. Bir hesabın tamamını, yalnızca bir klasörünü ya da tek bir veritabanını geri yükleyebilirsin.') }}</p>
        </div>
        <div class="flex gap-2">
            <a href="{{ route('backup.settings') }}" wire:navigate class="np-btn inline-flex items-center">{{ __('Ayarlar') }}</a>
            <button type="button" wire:click="openRun" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled($running)><x-icon name="plus" :size="16" />{{ __('Şimdi yedekle') }}</button>
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="grid gap-3 sm:grid-cols-3">
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Zamanlanmış yedek') }}</div>
            <div class="mt-1 text-lg font-bold" style="color:{{ ($s['local'] ?? false) ? 'var(--success)' : 'inherit' }}">{{ ($s['local'] ?? false) ? __('Her gün :t', ['t' => $s['time']]) : __('Kapalı') }}</div>
            <div class="text-[12px] np-muted">{{ __('Saklama: :d günlük, :w haftalık, :m aylık', ['d' => $s['keep_daily'] ?? 0, 'w' => $s['keep_weekly'] ?? 0, 'm' => $s['keep_monthly'] ?? 0]) }}</div></div>
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Yedek dizini') }}</div>
            <div class="mt-1 font-mono text-lg font-bold">{{ $s['dir'] ?? '' }}</div>
            <div class="text-[12px] np-muted">{{ __(':used yedek · :free boş', ['used' => $hb($total), 'free' => $hb($st['disk']['free'] ?? 0)]) }}</div></div>
        <div class="np-card !p-5"><div class="text-[13px] np-muted">{{ __('Hesap') }}</div>
            <select wire:model.live="account" class="np-input mt-1" aria-label="{{ __('Hesaba göre süz') }}">
                <option value="">{{ __('Tüm hesaplar') }}</option>
                @foreach ($st['accounts'] ?? [] as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach
            </select></div>
    </section>

    @if ($st['same_disk'] ?? false)
        <div class="np-card flex items-start gap-3 !py-3.5 text-[13px]" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="18" /></span>
            <span>{{ __('Yedekler hesaplarla aynı diskte. Yanlış silme ya da bozulan bir siteye karşı korur, ama disk arızasına karşı korumaz; bunun için dış yedek gerekir.') }}</span></div>
    @endif

    @if ($running)
        <section class="np-card flex flex-col gap-3 !p-5" style="border-color:var(--warning)" aria-live="polite">
            <div class="flex flex-wrap items-center gap-3"><span class="animate-spin inline-block h-4 w-4 rounded-full border-2" style="border-color:var(--warning);border-top-color:transparent"></span>
                <span class="font-semibold">{{ $running['title'] }}</span>@if ($running['progress'] ?? '')<span class="np-badge" style="background:var(--surface-2)">{{ $running['progress'] }}</span>@endif
                <button type="button" wire:click="showJob('{{ $running['id'] }}')" class="ml-auto text-[13px] underline">{{ __('Günlüğü göster') }}</button></div>
            @if ($running['log'] ?? [])<div class="font-mono text-[12px] np-muted">{{ last($running['log']) }}</div>@endif
        </section>
    @endif

    <section class="flex flex-col gap-2.5">
        @forelse ($runs as $r)
            @php $sum = collect($r['accounts'])->sum('size') + ($r['server']['size'] ?? 0); $bad = collect($r['accounts'])->filter(fn ($a) => ($a['error'] ?? '') !== '')->count(); @endphp
            <article wire:key="run-{{ $r['id'] }}" class="np-card np-rise !p-0">
                <button type="button" wire:click="toggle('{{ $r['id'] }}')" class="flex w-full flex-wrap items-center gap-3 px-5 py-4 text-left" aria-expanded="{{ $open === $r['id'] ? 'true' : 'false' }}">
                    <span class="np-muted inline-block transition-transform {{ $open === $r['id'] ? 'rotate-90' : '' }}"><x-icon name="chevron" :size="16" /></span>
                    <span class="font-semibold">{{ $fmt($r['started']) }}</span>
                    @foreach ($r['tags'] as $t)<span class="np-badge" style="background:var(--surface-2)">{{ $tag[$t] ?? $t }}</span>@endforeach
                    @if (! ($r['finished'] ?? null))<span class="np-badge" style="color:var(--warning)">{{ __('tamamlanmadı') }}</span>@endif
                    @if ($bad)<span class="np-badge np-badge-accent">{{ __(':n hata', ['n' => $bad]) }}</span>@endif
                    <span class="ml-auto text-[13px] np-muted">{{ __(':n hesap', ['n' => count($r['accounts'])]) }} · {{ $hb($sum) }}</span>
                </button>
                @if ($open === $r['id'])
                    <div class="border-t px-5 py-3" style="border-color:var(--border)">
                        <div class="overflow-x-auto"><table class="w-full text-sm">
                            <thead><tr class="text-left text-[12px] np-muted"><th class="py-2 pr-4 font-semibold">{{ __('Hesap') }}</th><th class="py-2 pr-4 font-semibold">{{ __('Boyut') }}</th><th class="py-2 pr-4 font-semibold">{{ __('Veritabanları') }}</th><th></th></tr></thead>
                            <tbody>
                            @foreach ($r['accounts'] as $u => $a)
                                <tr wire:key="ra-{{ $r['id'] }}-{{ $u }}" class="border-t" style="border-color:var(--border)">
                                    <td class="py-2.5 pr-4 font-mono font-semibold">{{ $u }}</td>
                                    <td class="py-2.5 pr-4">@if ($a['error'] ?? '')<span style="color:var(--accent-text)">{{ $a['error'] }}</span>@else{{ $hb($a['size']) }}@if ($a['warnings'] ?? [])<span class="ml-2 text-[12px]" style="color:var(--warning)" title="{{ implode('; ', $a['warnings']) }}">{{ __('uyarı') }}</span>@endif @endif</td>
                                    <td class="py-2.5 pr-4 font-mono text-[12px]">{{ implode(', ', $a['dbs'] ?? []) ?: '—' }}</td>
                                    <td class="py-2.5 text-right"><div class="inline-flex flex-wrap justify-end gap-1.5">
                                        @if (! ($a['error'] ?? '') && ($a['size'] ?? 0) > 0)
                                            <button type="button" wire:click="download('{{ $r['id'] }}','{{ $u }}')" class="np-btn !py-1.5 text-[13px]" wire:loading.attr="disabled" wire:target="download">{{ __('İndir') }}</button>
                                            @if (in_array($u, $st['accounts'] ?? [], true))
                                                <button type="button" wire:click="openRestore('{{ $r['id'] }}','{{ $u }}')" class="np-btn !py-1.5 text-[13px]" @disabled($running)>{{ __('Geri yükle') }}</button>
                                            @else
                                                <button type="button" wire:click="openRecreate('{{ $r['id'] }}','{{ $u }}')" class="np-btn np-btn-primary !py-1.5 text-[13px]" @disabled($running) title="{{ __('Bu hesap sunucuda artık yok') }}">{{ __('Yeniden oluştur') }}</button>
                                            @endif
                                        @endif
                                    </div></td>
                                </tr>
                            @endforeach
                            @if ($r['server'] ?? null)
                                <tr class="border-t" style="border-color:var(--border)"><td class="py-2.5 pr-4 np-muted">{{ __('Sunucu ayarları') }}</td><td class="py-2.5 pr-4">{{ ($r['server']['error'] ?? '') ?: $hb($r['server']['size']) }}</td><td class="py-2.5 pr-4 text-[12px] np-muted" colspan="2">{{ __('Felaket kurtarma için; elle geri yüklenir.') }}</td></tr>
                            @endif
                            </tbody>
                        </table></div>
                        <div class="mt-3 flex flex-wrap items-center justify-between gap-2 text-[12px] np-muted">
                            <span class="font-mono">{{ ($s['dir'] ?? '').'/'.$r['id'] }}</span>
                            <button type="button" wire:click="askDelete('{{ $r['id'] }}')" class="np-btn inline-flex items-center gap-2 !py-1.5 text-[13px]" @disabled($running)><x-icon name="trash" :size="14" />{{ __('Bu yedeği sil') }}</button>
                        </div>
                    </div>
                @endif
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                <span class="np-muted"><x-icon name="box" :size="32" /></span>
                <h2 class="text-lg font-bold">{{ __('Henüz yedek yok') }}</h2>
                <p class="max-w-[460px] text-sm np-muted">{{ __('"Şimdi yedekle" ile hemen bir yedek al ya da ayarlardan her gün otomatik yedeği aç.') }}</p>
            </div>
        @endforelse
    </section>

    @if ($st['jobs'] ?? [])
        <section class="flex flex-col gap-2">
            <h2 class="text-[15px] font-bold">{{ __('Son işler') }}</h2>
            <div class="np-card !p-0">
                @foreach (array_slice($st['jobs'], 0, 10) as $j)
                    <button type="button" wire:key="job-{{ $j['id'] }}" wire:click="showJob('{{ $j['id'] }}')" class="flex w-full flex-wrap items-center gap-3 border-t px-5 py-3 text-left text-sm first:border-t-0" style="border-color:var(--border)">
                        <span class="h-2 w-2 rounded-full" style="background:{{ $stateColor[$j['state']] ?? 'var(--border)' }}"></span>
                        <span class="font-semibold">{{ $j['title'] }}</span>
                        <span class="text-[13px]" style="color:{{ $stateColor[$j['state']] ?? 'inherit' }}">{{ $stateName[$j['state']] ?? $j['state'] }}</span>
                        <span class="ml-auto text-[13px] np-muted">{{ $fmt($j['started']) }}</span>
                    </button>
                @endforeach
            </div>
        </section>
    @endif

    @if ($runModal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-run">
            <form wire:submit="startRun" role="dialog" aria-modal="true" aria-labelledby="mr-title" class="{{ $modal }} max-w-[520px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="mr-title" class="text-xl font-bold">{{ __('Şimdi yedekle') }}</h2>
                <div class="mt-5 flex flex-col gap-3">
                    <label class="flex cursor-pointer items-center gap-3"><input type="radio" wire:model.live="runScope" value="all" @checked($runScope === 'all')><span class="text-sm">{{ __('Yedeğe dahil tüm hesaplar ve sunucu ayarları') }}</span></label>
                    <label class="flex cursor-pointer items-center gap-3"><input type="radio" wire:model.live="runScope" value="some" @checked($runScope === 'some')><span class="text-sm">{{ __('Seçtiğim hesaplar') }}</span></label>
                    @if ($runScope === 'some')
                        <div class="grid max-h-[240px] gap-1 overflow-y-auto rounded-xl border p-2 sm:grid-cols-2" style="border-color:var(--border)">
                            @foreach ($st['accounts'] ?? [] as $a)
                                <label wire:key="mra-{{ $a }}" class="flex cursor-pointer items-center gap-2 rounded-lg px-2 py-1.5 text-sm"><input type="checkbox" wire:model="runAccounts" value="{{ $a }}"><span class="font-mono">{{ $a }}</span></label>
                            @endforeach
                        </div>
                    @endif
                    <p class="text-[12px] np-muted">{{ __('Elle alınan yedeklerden en yeni 5 tanesi saklanır. İş arka planda sürer; bu sayfadan ayrılabilirsin.') }}</p>
                    {!! $err('run') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="startRun">{{ __('Başlat') }}</button>
                </div>
            </form>
        </div>
    @endif

    @if ($restore)
        @php $ra = collect($runs)->firstWhere('id', $restore['run'])['accounts'][$restore['account']] ?? []; @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-restore">
            <form wire:submit="startRestore" role="dialog" aria-modal="true" aria-labelledby="mrs-title" class="{{ $modal }} max-w-[560px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="mrs-title" class="text-xl font-bold">{{ __('Geri yükle') }}</h2>
                <p class="mt-1 text-sm np-muted">{!! \App\Support\Locale::html(':account hesabı, :date yedeğinden', ['account' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e($restore['account']).'</span>', 'date' => e($fmt(collect($runs)->firstWhere('id', $restore['run'])['started'] ?? now()))]) !!}</p>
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
                        <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="rWhat" value="db" class="mt-1" @checked($rWhat === 'db')><span><span class="block text-sm font-semibold">{{ __('Tek veritabanı') }}</span></span></label>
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

    @if ($deleting)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[12vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-del">
            <div role="dialog" aria-modal="true" aria-labelledby="md-title" class="{{ $modal }} max-w-[460px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="md-title" class="text-xl font-bold">{{ __('Yedeği sil') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __(':date yedeği ve içindeki tüm hesap arşivleri kalıcı olarak silinecek. Bu geri alınamaz.', ['date' => $fmt(collect($runs)->firstWhere('id', $deleting)['started'] ?? now())]) }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="delete" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="delete">{{ __('Sil') }}</button>
                </div>
            </div>
        </div>
    @endif

    @if ($job)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-job">
            <div role="dialog" aria-modal="true" aria-labelledby="mj-title" class="{{ $modal }} max-w-[760px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <div class="flex flex-wrap items-center gap-3"><h2 id="mj-title" class="text-xl font-bold">{{ $job['title'] }}</h2>
                    <span class="text-sm font-semibold" style="color:{{ $stateColor[$job['state']] ?? 'inherit' }}">{{ $stateName[$job['state']] ?? $job['state'] }}</span></div>
                <pre class="mt-4 max-h-[50vh] overflow-auto whitespace-pre-wrap rounded-xl p-4 font-mono text-[12px]" style="background:var(--surface-2)">{{ implode("\n", $job['log'] ?? []) }}</pre>
                <div class="mt-5 flex justify-end"><button type="button" wire:click="closeModals" class="np-btn">{{ __('Kapat') }}</button></div>
            </div>
        </div>
    @endif

    @if ($recreate)
        @php $m = $recreate['meta']; @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-rc">
            <form wire:submit="doRecreate" role="dialog" aria-modal="true" aria-labelledby="rc-title" class="{{ $modal }} max-w-[560px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="rc-title" class="text-xl font-bold">{{ __('Hesabı yedekten yeniden oluştur') }}</h2>
                <p class="mt-1 text-sm np-muted">{!! \App\Support\Locale::html(':account (:domain), :date yedeğinden', ['account' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e($m['username']).'</span>', 'domain' => e($m['domain']), 'date' => e($fmt(collect($runs)->firstWhere('id', $recreate['run'])['started'] ?? now()))]) !!}</p>
                <div class="mt-5 flex flex-col gap-3">
                    <div class="grid gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-1.5"><label for="rc-p" class="text-[12px] font-semibold np-muted">{{ __('Paket') }}</label>
                            <select id="rc-p" wire:model="rcPackage" class="np-input">@foreach (\App\Models\Package::orderBy('id')->get() as $pk)<option value="{{ $pk->id }}">{{ $pk->label() }}</option>@endforeach</select></div>
                        <div class="flex flex-col gap-1.5"><label for="rc-php" class="text-[12px] font-semibold np-muted">{{ __('PHP sürümü') }}</label>
                            <select id="rc-php" wire:model="rcPhp" class="np-input">@foreach ($rcPhps as $v)<option value="{{ $v }}">PHP {{ $v }}@if ($v === $m['php']) · {{ __('yedekteki') }}@endif</option>@endforeach</select></div>
                    </div>
                    <ul class="flex list-disc flex-col gap-1 rounded-xl py-3 pl-8 pr-4 text-[13px]" style="background:var(--surface-2)">
                        <li>{{ __('Hesap aynı kullanıcı adı ve alan adıyla açılır; yeni bir SFTP/panel parolası üretilir.') }}</li>
                        @if ($m['domains'] ?? [])<li>{{ __('Ek ve alt alan adları: :d', ['d' => collect($m['domains'])->pluck('name')->join(', ')]) }}</li>@endif
                        <li>{{ __('Ardından tüm dosyalar ve veritabanları (:n) geri yüklenir.', ['n' => count($m['dbs'] ?? [])]) }}</li>
                        <li>{{ __('DNS bölgesi şablondan yeniden kurulur; SSL sertifikaları yeniden alınmalıdır.') }}</li>
                    </ul>
                    @unless ($m['php_installed'] ?? true)<p class="text-[13px]" style="color:var(--warning)">{{ __('Yedekteki PHP :v sunucuda kurulu değil; başka bir sürüm seçildi.', ['v' => $m['php']]) }}</p>@endunless
                    {!! $err('recreate') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="doRecreate"><span wire:loading.remove wire:target="doRecreate">{{ __('Oluştur ve geri yükle') }}</span><span wire:loading wire:target="doRecreate">{{ __('Hazırlanıyor…') }}</span></button>
                </div>
            </form>
        </div>
    @endif

    @if ($rcDone)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" wire:key="m-rcd">
            <div role="dialog" aria-modal="true" aria-labelledby="rcd-title" class="{{ $modal }} max-w-[520px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="rcd-title" class="text-xl font-bold">{{ __(':u yeniden oluşturuldu', ['u' => $rcDone['username']]) }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Geri yükleme arka planda sürüyor. Yeni SFTP ve müşteri paneli parolası yalnızca bir kez gösterilir:') }}</p>
                <div class="mt-4 break-all rounded-2xl p-4 text-center font-mono text-[17px] font-bold" style="background:var(--surface-2)">{{ $rcDone['password'] }}</div>
                @if ($rcDone['warnings'])<div class="mt-3 rounded-xl px-4 py-3 text-[13px]" style="background:var(--warning-soft)">{{ implode(' · ', $rcDone['warnings']) }}</div>@endif
                <div class="mt-6 flex justify-end gap-2" x-data>
                    <button type="button" class="np-btn" data-v="{{ $rcDone['password'] }}" x-on:click="navigator.clipboard.writeText($el.dataset.v).then(() => $dispatch('toast', { type: 'ok', message: @js(__('Kopyalandı.')) }))">{{ __('Kopyala') }}</button>
                    <button type="button" wire:click="$set('rcDone', null)" class="np-btn np-btn-primary">{{ __('Tamam') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
