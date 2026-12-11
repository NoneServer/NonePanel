@php
    $soon = fn ($eol) => $eol && \Illuminate\Support\Carbon::parse($eol)->isFuture() && now()->diffInDays(\Illuminate\Support\Carbon::parse($eol)) < 90;
    $fmt = fn ($d) => \Illuminate\Support\Carbon::parse($d)->translatedFormat('j F Y');
@endphp
<div @if ($busy && ! $pending) wire:poll.3s="load" @endif class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('PHP sürümleri') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Her hesap bu sürümlerden birini kullanır. Sürüm başına eklentileri ve php.ini ayarlarını ayrı yönetebilirsin.') }}</p>
        </div>
        <div class="flex flex-wrap items-center gap-2.5">
            @if ($busy)<span class="np-badge np-badge-warn"><span class="np-beat h-[7px] w-[7px] rounded-full bg-current"></span>{{ __('paket işlemi sürüyor') }}</span>@endif
            <button type="button" wire:click="refreshRepo" class="np-btn inline-flex items-center gap-2" title="{{ __('Remi deposunu yeniden sorgula: yeni çıkan sürümler listeye gelir') }}">
                <span wire:loading.remove wire:target="refreshRepo" class="inline-flex"><x-icon name="refresh" :size="17" /></span><span wire:loading wire:target="refreshRepo">…</span>{{ __('Depoyu yenile') }}
            </button>
        </div>
    </section>

    {{-- Panel dışında kaldırılmış ama hesapların kullandığı sürümler --}}
    @foreach (collect($versions)->where('missing', true) as $m)
        <section class="np-card np-rise flex flex-wrap items-center gap-4" role="alert" style="border-color:var(--accent)" wire:key="miss-{{ $m['version'] }}">
            <div class="grid h-12 w-12 flex-none place-items-center rounded-[14px]" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="24" /></div>
            <div class="min-w-0 flex-1">
                <div class="font-bold">{{ __('PHP :v sunucuda yok, ama :n hesap bu sürümü kullanıyor', ['v' => $m['version'], 'n' => count($m['accounts'])]) }}</div>
                <div class="text-sm np-muted">{{ __('Sürüm panel dışında kaldırılmış olmalı. Bu hesapların siteleri PHP çalıştıramaz:') }} <span class="font-mono">{{ implode(', ', $m['accounts']) }}</span></div>
            </div>
            <div class="flex flex-wrap gap-2">
                @if ($m['available'])<button type="button" wire:click="ask('install', '{{ $m['version'] }}')" class="np-btn np-btn-primary" @disabled($busy)>{{ __('Yeniden kur') }}</button>@endif
                <button type="button" wire:click="askMove('{{ $m['version'] }}')" class="np-btn">{{ __('Hesapları taşı…') }}</button>
            </div>
        </section>
    @endforeach

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif
    @if ($mode !== 'full')
        <div class="np-card flex items-start gap-3" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="22" /></span>
            <div class="text-sm"><div class="font-bold">{{ __('Sınırlı PHP modu') }}</div><div class="np-muted">{{ __('Bu işlemci (:cpu) çoklu PHP sürümünü desteklemiyor; yalnızca dağıtımın PHP\'si kullanılabilir.', ['cpu' => 'x86-64-'.($mode === 'limited' ? 'v2' : '?')]) }}</div></div></div>
    @endif

    <section class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3">
        @foreach (collect($versions)->where('missing', false) as $v)
            @php
                $isDef = $v['version'] === $default;
                $running = $v['job_running'];
                $op = $v['job']['op'] ?? null;
            @endphp
            <article wire:key="v-{{ $v['version'] }}" class="np-card np-rise flex flex-col gap-4" @unless ($v['installed']) style="border-style:dashed" @endunless>
                <div class="flex items-start gap-3.5">
                    <div class="grid h-14 w-14 flex-none place-items-center rounded-2xl font-mono text-lg font-bold"
                        style="background:{{ $v['installed'] ? 'var(--accent-soft)' : 'var(--surface-2)' }};color:{{ $v['installed'] ? 'var(--accent-text)' : 'var(--text-muted)' }}">{{ $v['version'] }}</div>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-1.5">
                            <h2 class="text-lg font-bold">PHP {{ $v['version'] }}</h2>
                            @if ($isDef)<span class="np-badge np-badge-ok">{{ __('varsayılan') }}</span>@endif
                            @if ($v['eol_passed'])<span class="np-badge np-badge-accent">{{ __('destek bitti') }}</span>
                            @elseif ($soon($v['eol']))<span class="np-badge np-badge-warn">{{ __('destek bitiyor') }}</span>@endif
                        </div>
                        <div class="mt-0.5 text-[13px] np-muted">
                            @if ($v['installed']) <span class="font-mono">{{ $v['patch'] }}</span> · @endif
                            @if ($v['eol']) {{ $v['eol_passed'] ? __('güvenlik desteği :d tarihinde bitti', ['d' => $fmt($v['eol'])]) : __('güvenlik desteği :d tarihine kadar', ['d' => $fmt($v['eol'])]) }}
                            @else {{ __('yeni sürüm · destek tarihi NonePanel güncellemesiyle eklenecek') }} @endif
                        </div>
                    </div>
                </div>

                @if ($v['installed'])
                    <div class="flex flex-wrap gap-2 text-[13px]">
                        <span class="np-tile !px-3 !py-2"><span class="np-muted">{{ __('Hesaplar:') }}</span> <strong>{{ count($v['accounts']) }}</strong></span>
                        @if ($v['panel_uses'])<span class="np-tile !px-3 !py-2" title="{{ __('Panelin kendisi bu sürümle çalışıyor; kaldırılamaz') }}">{{ __('Panel bu sürümü kullanıyor') }}</span>@endif
                        @if ($v['protected'])<span class="np-tile inline-flex items-center gap-1.5 !px-3 !py-2" title="{{ __('Kullanımda olduğu için sunucuda dnf ile de kaldırılamaz (korumalı paket)') }}"><span style="color:var(--success)"><x-icon name="shield" :size="15" /></span>{{ __('korumalı') }}</span>@endif
                        @if ($v['updates'])<span class="np-tile !px-3 !py-2" style="color:var(--warning)">{{ __(':n güncelleme bekliyor', ['n' => $v['updates']]) }}</span>@endif
                    </div>
                @endif

                @if ($running)
                    <div class="flex items-center gap-2.5 rounded-xl px-3.5 py-3 text-sm" style="background:var(--info-soft)">
                        <span class="np-beat h-2 w-2 rounded-full" style="background:var(--info)"></span>
                        {{ ['install' => __('Kuruluyor…'), 'update' => __('Güncelleniyor…'), 'remove' => __('Kaldırılıyor…'), 'ext-install' => __('Eklenti kuruluyor…'), 'ext-remove' => __('Eklenti kaldırılıyor…')][$op] ?? __('Çalışıyor…') }}
                    </div>
                @endif

                <div class="mt-auto flex flex-wrap gap-2 border-t pt-3.5" style="border-color:var(--border)">
                    @if ($v['installed'])
                        <a href="{{ route('php.extensions', ['surum' => $v['version']]) }}" wire:navigate class="np-btn inline-flex !h-10 items-center !px-3.5 text-[13px]">{{ __('Eklentiler') }}</a>
                        <a href="{{ route('php.ini', ['surum' => $v['version']]) }}" wire:navigate class="np-btn inline-flex !h-10 items-center !px-3.5 text-[13px]">{{ __('php.ini') }}</a>
                        @unless ($isDef)<button type="button" wire:click="setDefault('{{ $v['version'] }}')" class="np-btn !h-10 !px-3.5 text-[13px]" @disabled($v['eol_passed']) @if ($v['eol_passed']) title="{{ __('Desteği biten sürüm varsayılan yapılamaz') }}" @endif>{{ __('Varsayılan yap') }}</button>@endunless
                        <div class="ml-auto flex gap-2">
                            <button type="button" wire:click="ask('update', '{{ $v['version'] }}')" class="grid h-10 w-10 place-items-center rounded-xl border" style="background:var(--surface-2);border-color:var(--border)" title="{{ __('Güncelle') }}" aria-label="{{ __('PHP :v güncelle', ['v' => $v['version']]) }}" @disabled($busy)><x-icon name="refresh" :size="17" /></button>
                            @if (! $v['panel_uses'] && ! $v['accounts'] && ! $isDef)
                                <button type="button" wire:click="ask('remove', '{{ $v['version'] }}')" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" title="{{ __('Kaldır') }}" aria-label="{{ __('PHP :v kaldır', ['v' => $v['version']]) }}" @disabled($busy)><x-icon name="trash" :size="17" /></button>
                            @endif
                        </div>
                    @elseif ($v['available'])
                        <button type="button" wire:click="ask('install', '{{ $v['version'] }}')" class="np-btn {{ $v['eol_passed'] ? '' : 'np-btn-primary' }} inline-flex !h-10 items-center gap-1.5 !px-4 text-[13px]" @disabled($busy)><x-icon name="plus" :size="16" />{{ __('Kur') }}</button>
                        @if ($v['eol_passed'])<span class="self-center text-[12px] np-muted">{{ __('Yalnızca eski siteler için önerilir.') }}</span>@endif
                    @endif
                </div>
            </article>
        @endforeach
    </section>

    @if ($pending)
        @php
            $pv = $pending['version'];
            $row = collect($versions)->firstWhere('version', $pv);
            [$mt, $mb, $mc] = match ($pending['kind']) {
                'install' => [__('PHP :v kurulsun mu?', ['v' => $pv]), __('Sürüm, sık kullanılan eklentilerle (MySQL, mbstring, GD, intl, opcache, zip…) birlikte kurulur. Hesaplar bu sürümü ancak sen seçince kullanır.').(($row['eol_passed'] ?? false) ? ' '.__('Bu sürümün güvenlik desteği bitti; yalnızca güncellenemeyen eski siteler için kur.') : ''), __('Kur')],
                'update' => [__('PHP :v güncellensin mi?', ['v' => $pv]), __('Sürümün tüm paketleri güncellenir. Bu sürümü kullanan siteler kesintisiz yeniden yüklenir.'), __('Güncelle')],
                'remove' => [__('PHP :v kaldırılsın mı?', ['v' => $pv]), __('Sürüm, eklentileri ve php.ini ayarlarıyla birlikte kaldırılır.'), __('Kaldır')],
            };
        @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.cancel()" wire:key="pv-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="pv-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="pv-title" class="text-xl font-bold">{{ $mt }}</h2>
                <p class="mt-2 text-sm leading-relaxed np-muted">{{ $mb }}</p>
                @if ($pending['kind'] === 'remove')
                    <div class="mt-4 flex flex-col gap-2"><label for="pv-c" class="text-[13px] font-semibold">{!! \App\Support\Locale::html('Onaylamak için :x yaz', ['x' => '<span class="font-mono">'.e($pv).'</span>']) !!}</label>
                        <input id="pv-c" wire:model="confirmVersion" class="np-input font-mono" autocomplete="off" autofocus>
                        @error('confirmVersion')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                @endif
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="cancel" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="confirm" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ $mc }}</button></div>
            </div>
        </div>
    @endif

    @if ($moving)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('moving', null)" wire:key="mv-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="mv-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="mv-title" class="text-xl font-bold">{{ __('PHP :v kullanan hesapları taşı', ['v' => $moving['from']]) }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Seçilen sürüme geçen hesapların siteleri hemen yeniden çalışır. Eski kodlar yeni sürümde uyumsuz olabilir; mümkünse en yakın sürümü seç.') }}</p>
                <div class="mt-4 flex flex-col gap-2"><label for="mv-to" class="text-[13px] font-semibold">{{ __('Hedef sürüm') }}</label>
                    <select id="mv-to" wire:model="moveTo" class="np-input">
                        @foreach (collect($versions)->where('installed', true) as $iv)<option value="{{ $iv['version'] }}" @selected($moveTo === $iv['version'])>PHP {{ $iv['version'] }}{{ $iv['version'] === $default ? ' ('.__('varsayılan').')' : '' }}</option>@endforeach
                    </select>
                    @error('moveTo')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="$set('moving', null)" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="move" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Taşı') }}</button></div>
            </div>
        </div>
    @endif
</div>
