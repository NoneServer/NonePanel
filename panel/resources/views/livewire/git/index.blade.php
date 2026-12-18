@php
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $repos = $data['repos'] ?? [];
    $state = function ($r) {
        if ($r['running']) return [__('Yayınlanıyor'), 'var(--warning-soft)', 'var(--warning)'];
        return match ($r['result']) {
            'success' => [__('Yayında'), 'var(--success-soft)', 'var(--success)'],
            '' => [__('Henüz yayınlanmadı'), 'var(--surface-2)', 'inherit'],
            default => [__('Son yayın başarısız'), 'var(--accent-soft)', 'var(--accent-text)'],
        };
    };
@endphp
<div class="flex flex-col gap-6" @if ($this->running() && $modal !== 'log') wire:poll.3s="load" @endif>
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Git ile yayınlama') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('GitHub, GitLab, Bitbucket ya da başka bir Git sunucusundaki depoyu sitenin klasörüne yayınla; elle ya da her push\'ta webhook ile otomatik. Sunucuda elle değiştirilmiş dosyaların üzerine yazılmaz.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            @if (! $customer && count($accounts) > 1)
                <select wire:model.live="account" class="np-input sm:!w-auto sm:min-w-[220px]" aria-label="{{ __('Hesap') }}">
                    @foreach ($accounts as $u)<option value="{{ $u }}">{{ $u }}</option>@endforeach
                </select>
            @endif
            @if ($data)
                <button type="button" wire:click="openCreate" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled(count($repos) >= ($data['max'] ?? 20))><x-icon name="plus" :size="16" />{{ __('Yeni yayın') }}</button>
            @endif
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($data)
        @forelse ($repos as $r)
            @php [$label, $bg, $fg] = $state($r); @endphp
            <article wire:key="repo-{{ $r['name'] }}" class="np-card np-rise flex flex-col gap-4 !p-6">
                <div class="flex flex-wrap items-start gap-4">
                    <span class="grid h-11 w-11 place-items-center rounded-2xl" style="background:var(--surface-2)"><x-icon name="refresh" :size="20" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <h2 class="text-[17px] font-bold">{{ $r['name'] }}</h2>
                            <span class="np-badge" style="background:{{ $bg }};color:{{ $fg }}">{{ $label }}</span>
                        </div>
                        <div class="mt-1 flex flex-col gap-0.5 text-[13px] np-muted">
                            <span class="truncate font-mono">{{ $r['url'] }} · {{ $r['branch'] }}</span>
                            <span>→ <span class="font-mono">~/{{ $r['path'] }}</span>@if ($r['app']) · {{ __('Python uygulaması: :a', ['a' => $r['app']]) }}@endif @if ($r['composer']) · composer install @endif</span>
                            @if ($r['commit'])<span>{{ __('Son sürüm:') }} <span class="font-mono">{{ $r['commit'] }}</span>@if ($r['deploy_at']) · {{ \Illuminate\Support\Carbon::parse($r['deploy_at'])->diffForHumans() }}@endif</span>@endif
                        </div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        @if ($r['running'])
                            <button type="button" wire:click="openLog('{{ $r['name'] }}')" class="np-btn">{{ __('İzle') }}</button>
                        @else
                            <button type="button" wire:click="deploy('{{ $r['name'] }}')" class="np-btn np-btn-primary" @disabled($r['ssh'] && ! $r['public_key'])>{{ __('Yayınla') }}</button>
                        @endif
                    </div>
                </div>
                @if ($r['running'])<x-progress :label="__('Yayınlanıyor…')" />@endif

                @if ($r['ssh'])
                    <div class="flex flex-col gap-2 rounded-2xl p-4" style="background:var(--surface-2)">
                        <div class="text-[13px] font-semibold">{{ __('Deploy anahtarı (özel depo)') }}</div>
                        @if ($r['public_key'])
                            <div class="flex items-center gap-2">
                                <code class="min-w-0 flex-1 truncate font-mono text-[12px]">{{ $r['public_key'] }}</code>
                                <button type="button" class="np-btn !py-1.5 text-[13px]" data-v="{{ $r['public_key'] }}" x-data x-on:click="$copy($el.dataset.v)">{{ __('Kopyala') }}</button>
                            </div>
                            <p class="text-[12px] np-muted">{{ __('GitHub: depo → Settings → Deploy keys → Add deploy key (yazma izni gerekmez). GitLab: Settings → Repository → Deploy keys. GitHub, GitLab ve Bitbucket\'a 443 portundan bağlanılır; başka sunucularda SSH 22 kapalıdır, https adresi kullan.') }}</p>
                        @else
                            <div class="flex flex-wrap items-center gap-3">
                                <p class="min-w-0 flex-1 text-[12px] np-muted">{{ __('Özel depoya erişmek için bu yayına özel bir anahtar oluştur ve açık anahtarı depoya ekle.') }}</p>
                                <button type="button" wire:click="makeKey('{{ $r['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ __('Deploy anahtarı oluştur') }}</button>
                            </div>
                        @endif
                    </div>
                @endif

                <details class="rounded-2xl p-4" style="background:var(--surface-2)">
                    <summary class="cursor-pointer text-[13px] font-semibold">{{ __('Otomatik yayın (webhook)') }}</summary>
                    <div class="mt-3 flex flex-col gap-2">
                        <div class="flex items-center gap-2">
                            <code class="min-w-0 flex-1 truncate font-mono text-[12px]">{{ $this->hookUrl($r) }}</code>
                            <button type="button" class="np-btn !py-1.5 text-[13px]" data-v="{{ $this->hookUrl($r) }}" x-data x-on:click="$copy($el.dataset.v)">{{ __('Kopyala') }}</button>
                            <button type="button" wire:click="rotateHook('{{ $r['name'] }}')" class="np-btn !px-2.5 !py-1.5" aria-label="{{ __('Yeni adres oluştur') }}" title="{{ __('Yeni adres oluştur') }}"><x-icon name="refresh" :size="14" /></button>
                        </div>
                        <p class="text-[12px] np-muted">{{ __('Bu adresi deponun webhook ayarına ekle (GitHub: Settings → Webhooks, içerik türü fark etmez, yalnızca push olayı). Adres gizli anahtar içerir; paylaşma. Panelin sertifikası güvenilir değilse GitHub\'da SSL doğrulamasını kapatman gerekir.') }}</p>
                    </div>
                </details>

                <div class="flex flex-wrap gap-2 border-t pt-4" style="border-color:var(--border)">
                    <button type="button" wire:click="openLog('{{ $r['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ \App\Support\Locale::c('Günlük', 'kayıt') }}</button>
                    @if (! $r['running'] && $r['result'] !== '')
                        <button type="button" wire:click="askFresh('{{ $r['name'] }}')" class="np-btn !py-1.5 text-[13px]">{{ __('Sıfırdan klonla') }}</button>
                    @endif
                    <span class="flex-1"></span>
                    <button type="button" wire:click="openEdit('{{ $r['name'] }}')" class="np-btn !px-2.5 !py-1.5" aria-label="{{ __('Düzenle') }}"><x-icon name="edit" :size="15" /></button>
                    <button type="button" wire:click="askRemove('{{ $r['name'] }}')" class="np-btn !px-2.5 !py-1.5" aria-label="{{ __('Kaldır') }}" @disabled($r['running'])><x-icon name="trash" :size="15" /></button>
                </div>
            </article>
        @empty
            <section class="np-card np-rise flex flex-col items-start gap-3 !p-7">
                <h2 class="text-[17px] font-bold">{{ __('Henüz yayın yok') }}</h2>
                <ol class="list-decimal pl-5 text-[14px] leading-7 np-muted">
                    <li>{{ __('"Yeni yayın" ile depo adresini, dalı ve hedef klasörü gir (ör. public_html ya da public_html/site).') }}</li>
                    <li>{{ __('Herkese açık depo için https adresi yeter; özel depo için git@… adresi ve deploy anahtarı kullan.') }}</li>
                    <li>{{ __('"Yayınla" ile ilk klonlamayı yap; sonra her push\'ta otomatik yayın için webhook adresini depoya ekle.') }}</li>
                </ol>
            </section>
        @endforelse
    @endif

    @if ($modal === 'edit')
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-e">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="ge-title" class="np-rise w-full max-w-[640px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="ge-title" class="text-xl font-bold">{{ $fCreate ? __('Yeni yayın') : __(':n yayınını düzenle', ['n' => $fName]) }}</h2>
                <div class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div class="flex flex-col gap-1.5"><label for="ge-n" class="text-[12px] font-semibold np-muted">{{ __('Ad') }}</label>
                        <input id="ge-n" wire:model="fName" class="np-input font-mono" placeholder="site" @readonly(! $fCreate) maxlength="30" spellcheck="false" autocomplete="off"></div>
                    <div class="flex flex-col gap-1.5"><label for="ge-b" class="text-[12px] font-semibold np-muted">{{ __('Dal') }}</label>
                        <input id="ge-b" wire:model="fBranch" class="np-input font-mono" placeholder="main" spellcheck="false" autocomplete="off"></div>
                    <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="ge-u" class="text-[12px] font-semibold np-muted">{{ __('Depo adresi') }}</label>
                        <input id="ge-u" wire:model="fUrl" class="np-input font-mono" placeholder="https://github.com/kullanici/depo.git" spellcheck="false" autocomplete="off">
                        <span class="text-[12px] np-muted">{{ __('Herkese açık: https://… · Özel: git@github.com:kullanici/depo.git (deploy anahtarıyla)') }}</span></div>
                    @if (count($data['apps'] ?? []))
                        <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="ge-a" class="text-[12px] font-semibold np-muted">{{ __('Python uygulaması (isteğe bağlı)') }}</label>
                            <select id="ge-a" wire:model.live="fApp" class="np-input" @disabled(! $fCreate && $fApp === '')>
                                <option value="">{{ __('— yok (site dosyaları) —') }}</option>
                                @foreach ($data['apps'] as $a)<option value="{{ $a['name'] }}">{{ $a['name'] }} · ~/{{ $a['root'] }}</option>@endforeach
                            </select>
                            <span class="text-[12px] np-muted">{{ __('Seçilirse yayından sonra requirements.txt kurulur ve uygulama yeniden başlar.') }}</span></div>
                    @endif
                    <div class="flex flex-col gap-1.5 sm:col-span-2"><label for="ge-p" class="text-[12px] font-semibold np-muted">{{ __('Hedef klasör') }}</label>
                        <div class="flex items-center gap-1"><span class="font-mono np-muted">~/</span><input id="ge-p" wire:model="fPath" list="ge-paths" class="np-input font-mono" placeholder="public_html" @readonly(! $fCreate || $fApp !== '') spellcheck="false"></div>
                        <datalist id="ge-paths">@foreach ($data['sites'] ?? [] as $s)<option value="{{ $s['root'] }}">{{ $s['host'] }}</option>@endforeach</datalist>
                        <span class="text-[12px] np-muted">{{ $fCreate ? __('Boş ya da yalnızca varsayılan karşılama sayfası olan bir klasör olmalı. Sonradan değişmez.') : __('Hedef klasör sonradan değişmez.') }}</span></div>
                    <label class="flex items-start gap-2.5 text-sm sm:col-span-2"><input type="checkbox" wire:model="fComposer" class="mt-1"><span>{{ __('Yayından sonra composer install çalıştır') }}<br><span class="text-[12px] np-muted">{{ __('composer.json varsa; Laravel, Symfony gibi PHP projeleri için.') }}</span></span></label>
                    <div class="sm:col-span-2">{!! $err('modal') !!}</div>
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ $fCreate ? __('Oluştur') : __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    @elseif ($modal === 'log')
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[6vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-l" @if ($logRunning) wire:poll.2s="refreshLog" @endif>
            <div role="dialog" aria-modal="true" aria-labelledby="gl-title" class="np-rise flex w-full max-w-[860px] flex-col rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                <div class="flex flex-wrap items-center gap-3">
                    <h2 id="gl-title" class="min-w-0 flex-1 text-xl font-bold">{{ __(':n · yayın günlüğü', ['n' => $target]) }}</h2>
                    <button type="button" wire:click="refreshLog" class="np-btn !px-2.5 !py-1.5" aria-label="{{ \App\Support\Locale::c('Yenile', 'liste') }}"><x-icon name="refresh" :size="15" /></button>
                </div>
                @if ($logRunning)<x-progress class="mt-4" :label="__('Yayınlanıyor…')" />@endif
                <pre x-data x-np-scroll-end class="mt-4 max-h-[60vh] min-h-[200px] overflow-auto whitespace-pre-wrap break-all rounded-2xl p-4 font-mono text-[12px] leading-[1.6]" style="background:var(--surface-2)">{{ count($logLines) ? implode("\n", $logLines) : __('Kayıt yok.') }}</pre>
                <div class="mt-5 flex justify-end"><button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Kapat') }}</button></div>
            </div>
        </div>
    @elseif (in_array($modal, ['remove', 'fresh'], true))
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('modal', null)" wire:key="m-{{ $modal }}">
            <div role="dialog" aria-modal="true" aria-labelledby="gr-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="{{ $mstyle }}" x-trap.noscroll="true">
                @if ($modal === 'remove')
                    <h2 id="gr-title" class="text-xl font-bold">{{ __(':n kaldırılsın mı?', ['n' => $target]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Yayın tanımı ve webhook adresi silinir. Sitenin dosyaları klasöründe kalır.') }}</p>
                @else
                    <h2 id="gr-title" class="text-xl font-bold">{{ __(':n sıfırdan klonlansın mı?', ['n' => $target]) }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Klasörün şu anki hâli karantinaya taşınır (silinmez, Sunucu işlemleri → Karantina\'dan geri alınabilir) ve depo yeniden klonlanır. Sunucuda elle değiştirilmiş dosyalar varsa bu sürümde yer almaz.') }}</p>
                @endif
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('modal', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    @if ($modal === 'remove')
                        <button type="button" wire:click="doRemove" class="np-btn np-btn-primary">{{ __('Kaldır') }}</button>
                    @else
                        <button type="button" wire:click="doFresh" class="np-btn np-btn-primary">{{ __('Sıfırdan klonla') }}</button>
                    @endif
                </div>
            </div>
        </div>
    @endif
</div>
