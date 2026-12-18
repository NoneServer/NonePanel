@php
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $apps = $data['apps'] ?? [];
    $pythons = $data['pythons'] ?? [];
    $used = collect($apps)->pluck('host')->filter()->all();
    $state = function ($a) {
        if ($a['install']['running'] ?? false) return [__('Kuruluyor'), 'var(--warning-soft)', 'var(--warning)'];
        if (! $a['installed']) return [__('Kurulmadı'), 'var(--surface-2)', 'inherit'];
        return match ($a['state']) {
            'active' => [__('Çalışıyor'), 'var(--success-soft)', 'var(--success)'],
            'activating', 'reloading' => [__('Başlıyor'), 'var(--warning-soft)', 'var(--warning)'],
            'failed' => [__('Hata'), 'var(--accent-soft)', 'var(--accent-text)'],
            default => [__('Durdu'), 'var(--surface-2)', 'inherit'],
        };
    };
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Python uygulamaları') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Django, Flask, FastAPI gibi uygulamalar. Her uygulama hesabın kendi kullanıcısıyla, ayrı bir serviste çalışır ve bağlı alan adında yayınlanır; SSL, güvenlik duvarı ve engeller geçerlidir.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if (! $customer && count($accounts) > 1)
                <select wire:model.live="account" class="np-input sm:!w-auto sm:min-w-[220px]" aria-label="{{ __('Hesap') }}">
                    @foreach ($accounts as $u)<option value="{{ $u }}">{{ $u }}</option>@endforeach
                </select>
            @endif
            @if ($data)
                <button type="button" wire:click="openCreate" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled(! count($pythons) || count($apps) >= ($data['max'] ?? 10))><x-icon name="plus" :size="16" />{{ __('Yeni uygulama') }}</button>
            @endif
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($data)
        @forelse ($apps as $a)
            @php [$label, $bg, $fg] = $state($a); @endphp
            <article wire:key="app-{{ $a['name'] }}" class="np-card np-rise flex flex-col gap-4 !p-6">
                <div class="flex flex-wrap items-start gap-4">
                    <span class="grid h-11 w-11 place-items-center rounded-2xl" style="background:var(--surface-2)"><x-icon name="code" :size="20" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-[17px] font-bold">{{ $a['name'] }}</h2>
                            <span class="np-badge" style="background:{{ $bg }};color:{{ $fg }}">{{ $label }}</span>
                        </div>
                        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-[13px] np-muted">
                            <span>{{ $a['host'] ?: __('alan adına bağlı değil') }}</span>
                            <span>Python {{ $a['python'] }} · {{ $a['kind'] === 'asgi' ? 'ASGI (uvicorn)' : 'WSGI (gunicorn)' }} · {{ trans_choice(':n işçi|:n işçi', $a['workers'], ['n' => $a['workers']]) }}</span>
                            <span class="font-mono">~/{{ $a['root'] }} · {{ $a['entry'] }}</span>
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($a['install']['running'] ?? false)
                            <button type="button" wire:click="openLog('{{ $a['name'] }}', 'install')" class="np-btn">{{ __('Kurulumu izle') }}</button>
                        @elseif (! $a['installed'])
                            <button type="button" wire:click="install('{{ $a['name'] }}')" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="install">{{ __('Kur') }}</button>
                        @elseif ($a['state'] === 'active')
                            <button type="button" wire:click="control('{{ $a['name'] }}', 'restart')" class="np-btn" wire:loading.attr="disabled" wire:target="control">{{ __('Yeniden başlat') }}</button>
                            <button type="button" wire:click="control('{{ $a['name'] }}', 'stop')" class="np-btn" wire:loading.attr="disabled" wire:target="control">{{ __('Durdur') }}</button>
                        @else
                            <button type="button" wire:click="control('{{ $a['name'] }}', 'start')" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="control">{{ __('Başlat') }}</button>
                        @endif
                    </div>
                </div>
                <div class="flex flex-wrap gap-2 border-t pt-4" style="border-color:var(--border)">
                    <button type="button" wire:click="openLog('{{ $a['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ \App\Support\Locale::c('Günlük', 'kayıt') }}</button>
                    @if ($a['installed'] && ! ($a['install']['running'] ?? false))
                        <button type="button" wire:click="install('{{ $a['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ __('Bağımlılıkları güncelle') }}</button>
                        <button type="button" wire:click="reinstall('{{ $a['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ __('Yeniden kur') }}</button>
                    @endif
                    @if (($a['install']['result'] ?? '') !== '' && ($a['install']['result'] ?? '') !== 'success')
                        <button type="button" wire:click="openLog('{{ $a['name'] }}', 'install')" class="np-btn !py-1.5 text-[13px]" style="color:var(--accent-text)">{{ __('Son kurulum başarısız') }}</button>
                    @endif
                    <span class="flex-1"></span>
                    <button type="button" wire:click="openEdit('{{ $a['name'] }}')" class="np-btn !px-2.5 !py-1.5" aria-label="{{ __('Düzenle') }}"><x-icon name="edit" :size="15" /></button>
                    <button type="button" wire:click="askRemove('{{ $a['name'] }}')" class="np-btn !px-2.5 !py-1.5" aria-label="{{ __('Kaldır') }}"><x-icon name="trash" :size="15" /></button>
                </div>
            </article>
        @empty
            <section class="np-card np-rise flex flex-col items-start gap-3 !p-7">
                <h2 class="text-[17px] font-bold">{{ __('Henüz uygulama yok') }}</h2>
                <ol class="list-decimal pl-5 text-[14px] leading-7 np-muted">
                    <li>{{ __('"Yeni uygulama" ile ad, Python sürümü ve giriş noktasını belirle; ~/apps/<ad> klasörü oluşur.') }}</li>
                    <li>{{ __('Proje dosyalarını ve requirements.txt dosyasını bu klasöre yükle (dosya yöneticisi, SFTP ya da Git).') }}</li>
                    <li>{{ __('"Kur" sanal ortamı oluşturup bağımlılıkları kurar; sonra "Başlat".') }}</li>
                </ol>
                @unless (count($pythons))<p class="text-[13px]" style="color:var(--accent-text)">{{ __('Sunucuda Python kurulu değil.') }}</p>@endunless
            </section>
        @endforelse
    @endif

    @if ($modal === 'edit')
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[5vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-e">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="ae-title" class="np-rise w-full max-w-[680px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="ae-title" class="text-xl font-bold">{{ $fCreate ? __('Yeni Python uygulaması') : __(':n uygulamasını düzenle', ['n' => $fName]) }}</h2>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5"><label for="ae-n" class="text-[12px] font-semibold np-muted">{{ __('Ad') }}</label>
                        <input id="ae-n" wire:model.blur="fName" class="np-input font-mono" placeholder="sitem" @readonly(! $fCreate) maxlength="30" spellcheck="false" autocomplete="off">
                        <span class="text-[12px] np-muted">{{ __('Küçük harf, rakam ve tire.') }}</span></div>
                    <div class="flex flex-col gap-1.5"><label for="ae-r" class="text-[12px] font-semibold np-muted">{{ __('Klasör') }}</label>
                        <input id="ae-r" wire:model="fRoot" class="np-input font-mono" placeholder="apps/{{ $fName ?: 'sitem' }}" @readonly(! $fCreate) spellcheck="false">
                        <span class="text-[12px] np-muted">{{ $fCreate ? __('Boş bırakırsan apps/<ad>. ~/apps/ altında olmalı.') : __('Klasör sonradan değişmez.') }}</span></div>
                    <div class="flex flex-col gap-1.5"><label for="ae-p" class="text-[12px] font-semibold np-muted">{{ __('Python sürümü') }}</label>
                        <select id="ae-p" wire:model="fPython" class="np-input">@foreach ($pythons as $v)<option value="{{ $v }}">Python {{ $v }}</option>@endforeach</select></div>
                    <div class="flex flex-col gap-1.5"><label for="ae-k" class="text-[12px] font-semibold np-muted">{{ __('Tür') }}</label>
                        <select id="ae-k" wire:model.live="fKind" class="np-input">
                            <option value="wsgi">{{ __('WSGI — Django, Flask (gunicorn)') }}</option>
                            <option value="asgi">{{ __('ASGI — FastAPI, Starlette, Django ASGI (uvicorn)') }}</option>
                        </select></div>
                    <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="ae-en" class="text-[12px] font-semibold np-muted">{{ __('Giriş noktası') }}</label>
                        <input id="ae-en" wire:model="fEntry" class="np-input font-mono" placeholder="{{ $fKind === 'asgi' ? 'main:app' : 'proje.wsgi:application' }}" spellcheck="false" autocomplete="off">
                        <span class="text-[12px] np-muted">{{ __('modül:nesne. Django: proje.wsgi:application · Flask: app:app · FastAPI: main:app · Fabrika işlevi: app:create_app()') }}</span></div>
                    <div class="flex flex-col gap-1.5"><label for="ae-h" class="text-[12px] font-semibold np-muted">{{ __('Alan adı') }}</label>
                        <select id="ae-h" wire:model="fHost" class="np-input">
                            <option value="">{{ __('— bağlama (yalnızca çalışsın) —') }}</option>
                            @foreach ($data['hosts'] ?? [] as $h)
                                @php $busy = in_array($h['host'], $used, true) && $h['host'] !== $fHost; @endphp
                                <option value="{{ $h['host'] }}" @disabled($h['apache'] || $busy)>{{ $h['host'] }}{{ $h['apache'] ? ' ('.__('Apache modunda').')' : ($busy ? ' ('.__('başka uygulamada').')' : '') }}</option>
                            @endforeach
                        </select>
                        <span class="text-[12px] np-muted">{{ __('Bağlanınca o alan adındaki PHP sitesinin yerine uygulama yayınlanır.') }}</span></div>
                    <div class="flex flex-col gap-1.5"><label for="ae-w" class="text-[12px] font-semibold np-muted">{{ __('İşçi sayısı') }}</label>
                        <input id="ae-w" type="number" min="1" max="8" wire:model="fWorkers" class="np-input">
                        <span class="text-[12px] np-muted">{{ __('Her işçi ayrı süreç; bellek hesabın sınırından düşer.') }}</span></div>
                    <div class="flex flex-col gap-1.5"><label for="ae-su" class="text-[12px] font-semibold np-muted">{{ __('Statik dosya adresi (isteğe bağlı)') }}</label>
                        <input id="ae-su" wire:model="fStaticUrl" class="np-input font-mono" placeholder="/static/" spellcheck="false"></div>
                    <div class="flex flex-col gap-1.5"><label for="ae-sd" class="text-[12px] font-semibold np-muted">{{ __('Statik dosya klasörü') }}</label>
                        <input id="ae-sd" wire:model="fStaticDir" class="np-input font-mono" placeholder="{{ ($fRoot ?: 'apps/'.($fName ?: 'sitem')).'/staticfiles' }}" spellcheck="false">
                        <span class="text-[12px] np-muted">{{ __('nginx doğrudan sunar (Django: collectstatic).') }}</span></div>
                    <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="ae-env" class="text-[12px] font-semibold np-muted">{{ __('Ortam değişkenleri') }}</label>
                        <textarea id="ae-env" wire:model="fEnv" rows="4" class="np-input font-mono text-[13px]" placeholder="DJANGO_SETTINGS_MODULE=proje.settings&#10;SECRET_KEY=..." spellcheck="false"></textarea>
                        <span class="text-[12px] np-muted">{{ __('Her satıra ANAHTAR=değer. Değerler sunucuda yalnızca root\'un okuyabildiği bir dosyada saklanır; değişiklik uygulama yeniden başlayınca geçerli olur.') }}</span></div>
                    <div class="sm:col-span-2">{!! $err('modal') !!}</div>
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $fCreate ? __('Oluştur') : __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    @elseif ($modal === 'log')
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-l" @if ($logRunning) wire:poll.3s="refreshLog" @endif>
            <div role="dialog" aria-modal="true" aria-labelledby="al-title" class="np-rise flex w-full max-w-[860px] flex-col rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 id="al-title" class="min-w-0 flex-1 text-xl font-bold">{{ $logKind === 'install' ? __(':n · kurulum günlüğü', ['n' => $target]) : __(':n · uygulama günlüğü', ['n' => $target]) }}</h2>
                    @if ($logRunning)<span class="np-badge" style="background:var(--warning-soft);color:var(--warning)">{{ __('sürüyor') }}</span>@endif
                    <div class="flex gap-1">
                        <button type="button" wire:click="openLog('{{ $target }}', 'run')" class="np-btn !py-1.5 text-[13px] {{ $logKind === 'run' ? 'np-btn-primary' : '' }}" aria-pressed="{{ $logKind === 'run' ? 'true' : 'false' }}">{{ __('Uygulama') }}</button>
                        <button type="button" wire:click="openLog('{{ $target }}', 'install')" class="np-btn !py-1.5 text-[13px] {{ $logKind === 'install' ? 'np-btn-primary' : '' }}" aria-pressed="{{ $logKind === 'install' ? 'true' : 'false' }}">{{ __('Kurulum') }}</button>
                        <button type="button" wire:click="refreshLog" class="np-btn !px-2.5 !py-1.5" aria-label="{{ \App\Support\Locale::c('Yenile', 'liste') }}"><x-icon name="refresh" :size="15" /></button>
                    </div>
                </div>
                <pre x-data x-np-scroll-end class="mt-4 max-h-[60vh] min-h-[200px] overflow-auto whitespace-pre-wrap break-all rounded-2xl p-4 font-mono text-[12px] leading-[1.6]" style="background:var(--surface-2)">{{ count($logLines) ? implode("\n", $logLines) : __('Kayıt yok.') }}</pre>
                <div class="mt-5 flex justify-end"><button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Kapat') }}</button></div>
            </div>
        </div>
    @elseif ($modal === 'remove')
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-r">
            <div role="dialog" aria-modal="true" aria-labelledby="ar-title" class="np-rise w-full max-w-[460px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="ar-title" class="text-xl font-bold">{{ __(':n kaldırılsın mı?', ['n' => $target]) }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Uygulama durdurulur, alan adından kaldırılır ve ortam değişkenleri silinir. Dosyalar (kod ve sanal ortam) klasöründe kalır; istersen dosya yöneticisinden silebilirsin.') }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="doRemove" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="doRemove">{{ __('Kaldır') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
