@php
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $apps = $data['apps'] ?? [];
    $state = function ($a) {
        if ($a['action'] === 'install') return [__('Kuruluyor'), 'var(--warning-soft)', 'var(--warning)'];
        if ($a['action'] === 'update') return [__('Güncelleniyor'), 'var(--warning-soft)', 'var(--warning)'];
        if ($a['status'] === 'failed') return [__('Kurulum başarısız'), 'var(--accent-soft)', 'var(--accent-text)'];
        if ($a['update_to'] !== '') return [__('Yeni sürüm: :v', ['v' => $a['update_to']]), 'var(--info-soft, var(--surface-2))', 'var(--info, inherit)'];
        return [__('Çalışıyor'), 'var(--success-soft)', 'var(--success)'];
    };
    $tile = fn ($key, $size = 44) => '<span class="grid shrink-0 place-items-center rounded-2xl text-[17px] font-bold text-white" style="width:'.$size.'px;height:'.$size.'px;background:'.\App\Livewire\WebApps\Index::tint($key).'" aria-hidden="true">'.e(mb_strtoupper(mb_substr($key === 'phpbb' ? 'B' : $key, 0, 1))).'</span>';
@endphp
<div class="flex flex-col gap-6" @if ($this->running() && $modal !== 'log') wire:poll.3s="load" @endif>
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Uygulama kurulumu') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Hazır uygulamaları tek tıkla kur ve güncel tut. Her uygulama resmi kaynağından en son kararlı sürümüyle, özeti doğrulanarak indirilir; veritabanı kendiliğinden açılır. Güncellemeden önce site dosyaları ve veritabanı yedeklenir, sorun çıkarsa geri dönülür.') }}</p>
        </div>
        @if (! $customer && count($accounts) > 1)
            <select wire:model.live="account" class="np-input sm:!w-auto sm:min-w-[220px]" aria-label="{{ __('Hesap') }}">
                @foreach ($accounts as $u)<option value="{{ $u }}">{{ $u }}</option>@endforeach
            </select>
        @endif
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($data)
        @if (count($apps))
            <section class="flex flex-col gap-3">
                <h2 class="text-[13px] font-semibold uppercase tracking-[0.6px] np-muted">{{ __('Kurulu uygulamalar') }}</h2>
                @foreach ($apps as $a)
                    @php [$label, $bg, $fg] = $state($a); @endphp
                    <article wire:key="wa-{{ $a['id'] }}" class="np-card np-rise flex flex-col gap-4 !p-6">
                        <div class="flex flex-wrap items-start gap-4">
                            {!! $tile($a['app']) !!}
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-[17px] font-bold">{{ $a['title'] }}</h3>
                                    @if ($a['version'])<span class="font-mono text-[13px] np-muted">{{ $a['version'] }}</span>@endif
                                    <span class="np-badge" style="background:{{ $bg }};color:{{ $fg }}">{{ $label }}</span>
                                </div>
                                <div class="mt-1 flex flex-col gap-0.5 text-[13px] np-muted">
                                    <a href="{{ $a['url'] }}" target="_blank" rel="noopener" class="truncate font-mono hover:underline">{{ preg_replace('#^https?://#', '', $a['url']) }}</a>
                                    <span>{{ __('Klasör') }}: <span class="font-mono">~/{{ $a['dir'] }}</span> · {{ __('Veritabanı') }}: <span class="font-mono">{{ $a['db'] }}</span>@if ($a['admin']) · {{ __('Yönetici') }}: <span class="font-mono">{{ $a['admin'] }}</span>@endif</span>
                                    @if ($a['data_dir'])<span>{{ __('Veri klasörü') }}: <span class="font-mono">~/{{ $a['data_dir'] }}</span></span>@endif
                                </div>
                            </div>
                            <div class="flex flex-wrap gap-2">
                                @if ($a['running'])
                                    <button type="button" wire:click="openLog('{{ $a['id'] }}')" class="np-btn">{{ __('İzle') }}</button>
                                @else
                                    @if ($a['admin_url'])
                                        <a href="{{ $a['admin_url'] }}" target="_blank" rel="noopener" class="np-btn">{{ __('Yönetim paneli') }}<x-icon name="external" :size="14" /></a>
                                    @endif
                                    @if ($a['update_to'] !== '' && $a['can_update'] && $canInstall)
                                        <button type="button" wire:click="askUpdate('{{ $a['id'] }}')" class="np-btn np-btn-primary">{{ __('Güncelle') }}</button>
                                    @endif
                                @endif
                            </div>
                        </div>
                        @if ($a['running'])<x-progress :label="$a['action'] === 'update' ? __('Güncelleniyor…') : __('Kuruluyor…')" />@endif
                        @if ($a['error'] !== '' && ! $a['running'])
                            <div class="rounded-2xl p-4 text-[13px]" style="background:var(--accent-soft);color:var(--accent-text)" role="alert">{{ $a['error'] }}</div>
                        @endif
                        @if ($a['update_to'] !== '' && ! $a['can_update'])
                            <p class="rounded-2xl p-4 text-[13px] np-muted" style="background:var(--surface-2)">{{ __(':t :v yayımlandı. Bu uygulama tek tıkla güncellenmez; güncellemeyi kendi yönetim panelinden yap (önce yedek al).', ['t' => $a['title'], 'v' => $a['update_to']]) }}</p>
                        @endif
                        <div class="flex flex-wrap gap-2 border-t pt-4" style="border-color:var(--border)">
                            <button type="button" wire:click="openLog('{{ $a['id'] }}')" class="np-btn !py-1.5 text-[13px]">{{ \App\Support\Locale::c('Günlük', 'kayıt') }}</button>
                            <span class="flex-1"></span>
                            <button type="button" wire:click="askRemove('{{ $a['id'] }}')" class="np-btn !px-2.5 !py-1.5" aria-label="{{ __('Kaldır') }}" title="{{ __('Kaldır') }}" @disabled($a['running'])><x-icon name="trash" :size="15" /></button>
                        </div>
                    </article>
                @endforeach
            </section>
        @endif

        <section class="flex flex-col gap-3">
            <div class="flex items-center gap-3">
                <h2 class="flex-1 text-[13px] font-semibold uppercase tracking-[0.6px] np-muted">{{ __('Yeni uygulama kur') }}</h2>
                <button type="button" wire:click="refreshCatalog" class="np-btn !px-2.5 !py-1.5" aria-label="{{ __('Sürümleri yenile') }}" title="{{ __('Sürümleri yenile') }}"><x-icon name="refresh" :size="15" /></button>
            </div>
            @if ($modal === null && collect($catalog['apps'] ?? [])->contains(fn ($d) => $d['latest'] === ''))
                <div wire:poll.8s="refreshCatalog" class="hidden"></div>
            @endif
            @unless ($canInstall)
                <div class="np-card text-sm np-muted">{{ __('Uygulama kurulumu paketinde yok; hizmet sağlayıcınla görüş. Kurulu uygulamalarını yine de görebilir ve kaldırabilirsin.') }}</div>
            @endunless
            <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                @foreach ($catalog['apps'] ?? [] as $d)
                    @php
                        $problem = match (true) {
                            ! $d['php_ok'] => __('En az PHP :v gerekir; hesabın PHP sürümü :p.', ['v' => $d['php_min'], 'p' => $catalog['php']]),
                            count($d['missing']) > 0 => __('PHP :p için eksik eklentiler: :e', ['p' => $catalog['php'], 'e' => implode(', ', $d['missing'])]),
                            $d['room'] !== '' => $d['room'],
                            default => '',
                        };
                    @endphp
                    <article wire:key="cat-{{ $d['key'] }}" class="np-card np-rise flex flex-col gap-3 !p-5">
                        <div class="flex items-center gap-3">
                            {!! $tile($d['key'], 40) !!}
                            <div class="min-w-0 flex-1">
                                <h3 class="text-[16px] font-bold">{{ $d['title'] }}</h3>
                                <span class="text-[12px] np-muted">{{ $d['latest'] !== '' ? __('Sürüm :v', ['v' => $d['latest']]) : __('Sürüm bilgisi alınıyor…') }}</span>
                            </div>
                        </div>
                        <p class="flex-1 text-[13px] leading-6 np-muted">{{ \App\Livewire\WebApps\Index::about($d['key']) }}@if ($d['own_domain']) {{ __('Kendi alan adı ya da alt alan adı gerekir.') }}@endif</p>
                        @if ($problem)
                            <p class="rounded-xl p-3 text-[12px]" style="background:var(--warning-soft);color:var(--warning)">{{ $problem }}</p>
                        @endif
                        <div class="flex items-center gap-2">
                            <span class="flex-1 text-[12px] np-muted">{{ $d['update'] ? __('Tek tıkla güncellenir') : __('Kendi panelinden güncellenir') }}</span>
                            <button type="button" wire:click="openInstall('{{ $d['key'] }}')" class="np-btn np-btn-primary !py-1.5 text-[13px]" @disabled($problem !== '' || ! $canInstall || count($apps) >= ($data['max'] ?? 20))>{{ __('Kur') }}</button>
                        </div>
                    </article>
                @endforeach
            </div>
        </section>
    @endif

    @if ($modal === 'install')
        @php $d = $this->def($fApp); $hosts = $this->hostsFor($fApp); @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[5vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-i">
            <form wire:submit="install" role="dialog" aria-modal="true" aria-labelledby="wi-title" class="np-rise w-full max-w-[640px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <div class="flex items-center gap-3">
                    {!! $tile($fApp, 40) !!}
                    <h2 id="wi-title" class="text-xl font-bold">{{ __(':t kur', ['t' => $d['title'] ?? $fApp]) }}</h2>
                </div>
                <p class="mt-2 text-[13px] np-muted">{{ __('Sürüm :v · veritabanı ve kullanıcısı kendiliğinden açılır.', ['v' => $d['latest'] ?: '—']) }}</p>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5 {{ ($d['own_domain'] ?? false) ? 'sm:col-span-2' : '' }}"><label for="wi-h" class="text-[12px] font-semibold np-muted">{{ __('Alan adı') }}</label>
                        <select id="wi-h" wire:model.live="fHost" class="np-input">
                            <option value="">{{ __('— seç —') }}</option>
                            @foreach ($hosts as $h)<option value="{{ $h['host'] }}" @disabled($h['why'] !== '')>{{ $h['host'] }}@if ($h['why'] !== '') ({{ $h['why'] }})@endif</option>@endforeach
                        </select>
                        @if ($d['own_domain'] ?? false)<span class="text-[12px] np-muted">{{ __('Sitenin kökü uygulamanın :d klasörü olur; gerekirse önce Alan adları sayfasından bir alt alan adı (ör. app.alanadi.com) ekle.', ['d' => $fApp === 'laravel' ? 'public/' : 'web/']) }}</span>@endif
                    </div>
                    @unless ($d['own_domain'] ?? false)
                        <div class="flex flex-col gap-1.5"><label for="wi-p" class="text-[12px] font-semibold np-muted">{{ __('Alt klasör (isteğe bağlı)') }}</label>
                            <div class="flex items-center gap-1"><span class="font-mono np-muted">/</span><input id="wi-p" wire:model="fPath" class="np-input font-mono" placeholder="{{ __('boş = sitenin kökü') }}" maxlength="40" spellcheck="false" autocomplete="off"></div>
                            <span class="text-[12px] np-muted">{{ __('Ör. magaza → :h/magaza', ['h' => $fHost ?: 'example.com']) }}</span></div>
                    @endunless
                    <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="wi-t" class="text-[12px] font-semibold np-muted">{{ __('Site adı') }}</label>
                        <input id="wi-t" wire:model="fTitle" class="np-input" maxlength="80" required autocomplete="off"></div>
                    @unless ($fApp === 'laravel')
                        <div class="flex flex-col gap-1.5"><label for="wi-u" class="text-[12px] font-semibold np-muted">{{ __('Yönetici kullanıcı adı') }}</label>
                            <input id="wi-u" wire:model="fUser" class="np-input font-mono" maxlength="32" spellcheck="false" autocomplete="off"></div>
                        <div class="flex flex-col gap-1.5"><label for="wi-m" class="text-[12px] font-semibold np-muted">{{ __('Yönetici e-postası') }}</label>
                            <input id="wi-m" type="email" wire:model="fMail" class="np-input" required autocomplete="off"></div>
                        <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="wi-pw" class="text-[12px] font-semibold np-muted">{{ __('Yönetici parolası') }}</label>
                            <div class="flex items-center gap-2" x-data="{ show: false }">
                                <input id="wi-pw" x-bind:type="show ? 'text' : 'password'" wire:model="fPass" class="np-input font-mono" minlength="12" maxlength="72" autocomplete="new-password" spellcheck="false">
                                <button type="button" class="np-btn !px-2.5" x-on:click="show = !show" aria-label="{{ __('Parolayı göster') }}"><x-icon name="eye" :size="15" /></button>
                                <button type="button" class="np-btn !px-2.5" x-on:click="$copy($wire.fPass)" aria-label="{{ __('Kopyala') }}"><x-icon name="copy" :size="15" /></button>
                                <button type="button" class="np-btn !px-2.5" wire:click="regenerate" aria-label="{{ __('Yeni parola üret') }}" title="{{ __('Yeni parola üret') }}"><x-icon name="refresh" :size="15" /></button>
                            </div>
                            <span class="text-[12px] np-muted">{{ __('En az 12 karakter; küçük harf, büyük harf ve rakam. Parola kaydedilmez: şimdi kopyala ve güvenli bir yerde sakla.') }}</span></div>
                    @endunless
                    @if ($d['locale'] ?? false)
                        <div class="flex flex-col gap-1.5"><label for="wi-l" class="text-[12px] font-semibold np-muted">{{ __('Uygulamanın dili') }}</label>
                            <select id="wi-l" wire:model="fLocale" class="np-input"><option value="tr">Türkçe</option><option value="en">English</option></select></div>
                    @endif
                    <div class="sm:col-span-2">{!! $err('modal') !!}</div>
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="install">
                        <span wire:loading.remove wire:target="install">{{ __('Kur') }}</span><span wire:loading wire:target="install">{{ __('Başlatılıyor…') }}</span>
                    </button>
                </div>
            </form>
        </div>
    @elseif ($modal === 'log')
        @php $la = $this->app($target); @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeLog()" wire:key="m-l" @if ($logRunning) wire:poll.2s="refreshLog" @endif>
            <div role="dialog" aria-modal="true" aria-labelledby="wl-title" class="np-rise flex w-full max-w-[860px] flex-col rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 id="wl-title" class="min-w-0 flex-1 text-xl font-bold">{{ __(':t · günlük', ['t' => $la['title'] ?? $target]) }}</h2>
                    <button type="button" wire:click="refreshLog" class="np-btn !px-2.5 !py-1.5" aria-label="{{ \App\Support\Locale::c('Yenile', 'liste') }}"><x-icon name="refresh" :size="15" /></button>
                </div>
                @if ($logRunning)<x-progress class="mt-4" :label="($la['action'] ?? '') === 'update' ? __('Güncelleniyor…') : __('Kuruluyor…')" />@endif
                @if ($fresh && ($fresh['id'] ?? '') === $target && ($fresh['user'] ?? '') !== '' && ($la['admin'] ?? ''))
                    <div class="mt-4 rounded-2xl border p-4" style="border-color:var(--border);background:var(--surface-2)">
                        <div class="text-[13px] font-semibold">{{ __('Yönetici girişi') }}</div>
                        <p class="mt-0.5 text-[12px] np-muted">{!! \App\Support\Locale::html('Parola :now gösteriliyor; kaydet. Unutursan uygulamanın kendi "parolamı unuttum" bağlantısını kullan.', ['now' => '<strong>'.e(__('yalnızca şimdi')).'</strong>']) !!}</p>
                        <div class="mt-3 grid gap-3 sm:grid-cols-3">
                            @if ($la['admin_url'] ?? '')<x-copy-field label="Yönetim paneli" :value="$la['admin_url']" />@endif
                            @if (($la['app'] ?? '') === 'prestashop')<x-copy-field label="E-posta (giriş adı)" :value="$fresh['mail']" />@else<x-copy-field label="Kullanıcı" :value="$fresh['user']" />@endif
                            <x-copy-field label="Parola" :value="$fresh['pass']" />
                        </div>
                    </div>
                @endif
                <pre x-data x-np-scroll-end class="mt-4 max-h-[60vh] min-h-[200px] overflow-auto whitespace-pre-wrap break-all rounded-2xl p-4 font-mono text-[12px] leading-[1.6]" style="background:var(--surface-2)">{{ count($logLines) ? implode("\n", $logLines) : __('Kayıt yok.') }}</pre>
                @if (! $logRunning && $la && $la['status'] === 'ready' && $la['admin_url'])
                    <div class="mt-4 flex flex-wrap items-center gap-2 text-sm">
                        <span class="np-muted">{{ __('Hazır:') }}</span>
                        <a href="{{ $la['url'] }}" target="_blank" rel="noopener" class="np-btn !py-1.5 text-[13px]">{{ __('Siteyi aç') }}<x-icon name="external" :size="14" /></a>
                        <a href="{{ $la['admin_url'] }}" target="_blank" rel="noopener" class="np-btn np-btn-primary !py-1.5 text-[13px]">{{ __('Yönetim paneli') }}<x-icon name="external" :size="14" /></a>
                    </div>
                @endif
                <div class="mt-5 flex justify-end"><button type="button" wire:click="closeLog" class="np-btn">{{ __('Kapat') }}</button></div>
            </div>
        </div>
    @elseif (in_array($modal, ['remove', 'update'], true))
        @php $ra = $this->app($target); @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-{{ $modal }}">
            <div role="dialog" aria-modal="true" aria-labelledby="wr-title" class="np-rise w-full max-w-[520px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                @if ($modal === 'remove')
                    <h2 id="wr-title" class="text-xl font-bold">{{ __(':t kaldırılsın mı?', ['t' => ($ra['title'] ?? '').' · '.preg_replace('#^https?://#', '', $ra['url'] ?? '')]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Uygulamanın klasörü (~/:d) karantinaya taşınır; sunucu yöneticisi Karantina\'dan geri alabilir. Site bu adreste artık açılmaz.', ['d' => $ra['dir'] ?? '']) }}</p>
                    <label class="mt-4 flex items-start gap-2.5 text-sm"><input type="checkbox" wire:model="dropDb" class="mt-1"><span>{{ __('Veritabanını da sil (:db)', ['db' => $ra['db'] ?? '']) }}<br><span class="text-[12px] np-muted">{{ __('Silmeden önce yedeği karantinaya alınır.') }}</span></span></label>
                @else
                    <h2 id="wr-title" class="text-xl font-bold">{{ __(':t :v sürümüne güncellensin mi?', ['t' => $ra['title'] ?? '', 'v' => $ra['update_to'] ?? '']) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Önce site dosyaları ve veritabanı ~/.app-backups altına yedeklenir. Güncelleme sırasında site birkaç dakika bakım modunda olabilir; bir adım başarısız olursa yedek kendiliğinden geri yüklenir.') }}</p>
                @endif
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    @if ($modal === 'remove')
                        <button type="button" wire:click="doRemove" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Kaldır') }}</button>
                    @else
                        <button type="button" wire:click="doUpdate" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Güncelle') }}</button>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
