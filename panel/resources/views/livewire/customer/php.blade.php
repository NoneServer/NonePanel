<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('PHP') }}</h1>
        <p class="mt-1.5 max-w-[760px] text-[15px] np-muted">{{ __('Sitenin hangi PHP sürümüyle çalışacağını seç. Değişiklik tüm alan adlarında birlikte uygulanır; önce sitenin (ör. WordPress ve eklentilerinin) yeni sürümü desteklediğinden emin ol.') }}</p>
    </section>
    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif
    <form wire:submit="save" class="np-card np-rise flex max-w-[640px] flex-col gap-4 !p-6">
        <div class="text-sm">{{ __('Şu anki sürüm') }}: <span class="font-mono text-base font-bold">PHP {{ $current }}</span></div>
        @if ($canChange)
            <fieldset class="flex flex-col gap-2"><legend class="mb-2 text-[13px] font-semibold">{{ __('Sürüm') }}</legend>
                <div class="grid gap-2 sm:grid-cols-3">
                    @foreach ($allowedVersions as $v)
                        <label wire:key="v-{{ $v }}" class="cursor-pointer rounded-xl border-2 px-4 py-3 text-center font-mono font-bold" style="border-color:{{ $selected === $v ? 'var(--accent)' : 'var(--border)' }};background:{{ $selected === $v ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                            <input type="radio" wire:model.live="selected" value="{{ $v }}" class="sr-only">PHP {{ $v }}@if ($v === $current)<span class="block text-[11px] font-normal np-muted">{{ __('şu an') }}</span>@endif
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @error('selected')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" @disabled($selected === $current)>{{ __('Uygula') }}</button></div>
        @else
            <p class="text-sm np-muted">{{ __('Paketinde PHP sürümünü değiştirme izni yok. Farklı bir sürüm gerekirse hizmet sağlayıcınla görüş.') }}</p>
        @endif
    </form>
    @if (! $error && $exts)
    <section class="np-card np-rise flex flex-col gap-4 !p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-[18px] font-bold">{{ __('PHP eklentileri') }}</h2>
                <p class="mt-1 max-w-[760px] text-[13px] np-muted">{{ __('Sunucuda kurulu eklentilerden sitende hangilerinin yükleneceğini seç. Kullanmadıklarını kapatmak belleği azaltır ve saldırı yüzeyini daraltır. Listede olmayan bir eklenti gerekiyorsa hizmet sağlayıcın sunucuya kurabilir.') }}</p>
            </div>
            <label class="flex h-10 w-full max-w-[260px] items-center gap-2 rounded-xl border px-3 np-muted" style="background:var(--surface-2);border-color:var(--border)"><x-icon name="search" :size="16" />
                <input type="search" wire:model.live.debounce.250ms="q" placeholder="{{ __('Eklenti ara') }}" class="min-w-0 flex-1 bg-transparent text-[13px] outline-none" style="color:var(--text)"></label>
        </div>
        <p class="text-[12px] np-muted">{{ __(':a / :t eklenti açık · PHP :v', ['a' => count($extOn), 't' => count($exts), 'v' => $current]) }}</p>
        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-3">
            @forelse ($extList as $x)
                <label wire:key="ext-{{ $x['name'] }}" class="np-ext flex cursor-pointer items-start gap-3 rounded-xl border px-3.5 py-3 {{ $canChange ? '' : 'pointer-events-none opacity-70' }}" style="border-color:{{ in_array($x['name'], $extOn, true) ? 'color-mix(in srgb, var(--accent) 45%, var(--border))' : 'var(--border)' }}">
                    <input type="checkbox" wire:model.live="extOn" value="{{ $x['name'] }}" class="mt-0.5 h-4 w-4 flex-none" style="accent-color:var(--accent)" @disabled(! $canChange)>
                    <span class="min-w-0"><span class="flex items-center gap-2 font-mono text-[13px] font-bold">{{ $x['name'] }}@if ($x['pop'])<span class="np-badge np-badge-accent !px-1.5 !py-0 !text-[10px]">{{ __('yaygın') }}</span>@endif</span>
                        @if ($x['desc'])<span class="mt-0.5 block text-[12px] leading-snug np-muted">{{ __($x['desc']) }}</span>@endif</span>
                </label>
            @empty
                <p class="text-sm np-muted">{{ __('Aramaya uyan eklenti yok.') }}</p>
            @endforelse
        </div>
        @if ($canChange)
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" wire:click="resetExt" class="np-btn">{{ __('Tümünü aç') }}</button>
                <button type="button" wire:click="saveExt" wire:loading.attr="disabled" wire:target="saveExt" class="np-btn np-btn-primary">{{ __('Eklentileri kaydet') }}</button>
            </div>
        @endif
    </section>

    <form wire:submit="saveIni" class="np-card np-rise flex flex-col gap-4 !p-6">
        <div>
            <h2 class="text-[18px] font-bold">{{ __('PHP ayarları') }}</h2>
            <p class="mt-1 max-w-[760px] text-[13px] np-muted">{{ __('Sitenin PHP sınırları. Boş bırakılan ayar sunucunun değerini kullanır (kutunun içinde görünür). Yükleme boyutunu artırınca web sunucusunun sınırı da otomatik açılır.') }}</p>
        </div>
        @php
            $labels = ['memory_limit' => [__('Bellek sınırı'), 'MB'], 'upload_max_filesize' => [__('En büyük dosya yükleme'), 'MB'], 'post_max_size' => [__('En büyük form gönderimi'), 'MB'],
                'max_execution_time' => [__('En uzun çalışma süresi'), __('sn')], 'max_input_time' => [__('Girdi okuma süresi'), __('sn')], 'max_input_vars' => [__('En fazla form alanı'), ''],
                'session.gc_maxlifetime' => [__('Oturum ömrü'), __('sn')], 'date.timezone' => [__('Saat dilimi'), ''],
                'display_errors' => [__('Hataları sayfada göster'), ''], 'short_open_tag' => [__('Kısa açılış etiketi (<?)'), ''], 'allow_url_fopen' => [__('Adresten dosya açma (allow_url_fopen)'), '']];
            $tips = [
                'memory_limit' => __('Tek bir PHP isteğinin kullanabileceği en fazla bellek. Büyük resim işleme ya da içe aktarma "Allowed memory size exhausted" hatası veriyorsa artır.'),
                'upload_max_filesize' => __('Bir dosya yüklemede kabul edilen en büyük dosya boyutu (ör. medya kütüphanesi, tema/eklenti yükleme).'),
                'post_max_size' => __('Bir formla gönderilen verinin toplam boyutu. Dosya yükleme boyutundan küçük olamaz; panel bunu kendisi eşitler.'),
                'max_execution_time' => __('Bir PHP isteğinin en uzun çalışma süresi (saniye). Uzun süren içe/dışa aktarmalar yarıda kesiliyorsa artır.'),
                'max_input_time' => __('PHP\'nin gelen veriyi (yüklenen dosyalar dahil) okumak için bekleyeceği en uzun süre (saniye).'),
                'max_input_vars' => __('Bir formda gönderilebilecek en fazla alan sayısı. Büyük menüler ya da çok seçenekli ayar sayfaları kaydedilmiyorsa artır.'),
                'session.gc_maxlifetime' => __('Hareketsiz bir oturumun (ör. giriş yapmış kullanıcı) en fazla kaç saniye saklanacağı.'),
                'date.timezone' => __('PHP\'nin tarih ve saatleri hesapladığı saat dilimi (ör. Europe/Istanbul).'),
                'display_errors' => __('Açıkken PHP hataları ziyaretçiye sayfada gösterilir. Yalnızca hata ararken aç; yayındaki sitede kapalı olmalı.'),
                'short_open_tag' => __('<?php yerine kısa <? açılışına izin verir. Yalnızca eski kodlar ister.'),
                'allow_url_fopen' => __('PHP\'nin dosya işlevleriyle internet adreslerini açabilmesi. Birçok eklenti güncelleme ve API için ister.'),
            ];
        @endphp
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
            @foreach ($labels as $k => [$l, $unit])
                @php $kk = str_replace('.', '__', $k); @endphp
                @continue(! isset($iniMeta[$kk]))
                @php $m = $iniMeta[$kk]; $id = 'ini-'.str_replace('.', '-', $k); @endphp
                <div class="flex flex-col gap-1.5" wire:key="{{ $id }}">
                    <div class="flex items-center gap-1.5"><label for="{{ $id }}" class="text-[13px] font-semibold">{{ $l }} <span class="font-mono text-[11px] font-normal np-muted">{{ $k }}</span></label>@if (isset($tips[$k]))<x-info-tip :label="$l" :text="$tips[$k]" />@endif</div>
                    @if ($m['kind'] === 'bool')
                        <select id="{{ $id }}" wire:model="ini.{{ $kk }}" class="np-input" @disabled(! $canChange)>
                            <option value="">{{ __('Sunucunun değeri') }} ({{ in_array(strtolower((string) $m['server']), ['1', 'on'], true) ? __('açık') : __('kapalı') }})</option>
                            <option value="On">{{ __('Açık') }}</option><option value="Off">{{ __('Kapalı') }}</option>
                        </select>
                    @else
                        <div class="relative"><input id="{{ $id }}" wire:model="ini.{{ $kk }}" class="np-input font-mono {{ $unit ? 'pr-12' : '' }}" placeholder="{{ $m['server'] !== '' ? $m['server'] : __('sunucunun değeri') }}" autocomplete="off" spellcheck="false" @disabled(! $canChange)>
                            @if ($unit)<span class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-[12px] np-muted">{{ $unit }}</span>@endif</div>
                        @if ($m['kind'] !== 'tz')<span class="text-[11px] np-muted">{{ __(':a – :b', ['a' => $m['min'], 'b' => $m['max']]) }}{{ $unit ? ' '.$unit : '' }}</span>@endif
                    @endif
                </div>
            @endforeach
        </div>
        @error('ini')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
        @if ($canChange)
            <div class="flex flex-wrap justify-end gap-2">
                <button type="button" wire:click="resetIni" class="np-btn">{{ __('Sunucu değerlerine dön') }}</button>
                <button type="submit" wire:loading.attr="disabled" wire:target="saveIni" class="np-btn np-btn-primary">{{ __('Ayarları kaydet') }}</button>
            </div>
        @endif
    </form>
    @endif
    @if ($mail)
    <section class="np-card np-rise flex flex-col gap-4 !p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="min-w-0">
                <h2 class="text-[18px] font-bold">{{ __('PHP mail()') }}</h2>
                <p class="mt-1 max-w-[760px] text-[13px] np-muted">{{ __('Sitenin PHP mail() ile gönderdiği e-postalar (iletişim formları, şifre sıfırlama, sipariş bildirimleri) sunucunun posta servisinden çıkar. Gönderen adresi alan adlarından biri değilse :f kullanılır, asıl adres yanıt adresine taşınır; böylece e-postaların spam sayılmaz.', ['f' => $mail['default_from']]) }}</p>
            </div>
            @if (! $mail['ready'])<span class="np-badge np-badge-off">{{ __('Sunucuda e-posta kurulu değil') }}</span>
            @elseif ($mail['limit'] === 0)<span class="np-badge np-badge-off">{{ __('Paketinde kapalı') }}</span>
            @else<span class="np-badge np-badge-ok">{{ __('Açık') }}</span>@endif
        </div>
        @if ($mail['limit'] !== 0)
            @php $mp = $mail['limit'] > 0 ? min(100, (int) round($mail['used_hour'] * 100 / $mail['limit'])) : 0; @endphp
            <div class="max-w-[520px]">
                <div class="flex justify-between text-[13px]"><span class="np-muted">{{ __('Son bir saatte gönderilen alıcı') }}</span><span class="font-semibold">{{ $mail['used_hour'] }} / {{ $mail['limit'] < 0 ? '∞' : $mail['limit'] }}</span></div>
                <div class="mt-1.5 h-1.5 overflow-hidden rounded-full" style="background:var(--track)"><div class="h-full rounded-full" style="width:{{ $mp }}%;background:{{ $mp >= 90 ? 'var(--accent)' : ($mp >= 75 ? 'var(--warning)' : 'var(--success)') }}"></div></div>
            </div>
        @endif
        @if ($mail['recent'])
            <div class="overflow-x-auto">
                <table class="w-full text-[13px]">
                    <thead><tr class="text-left np-muted"><th class="py-2 pr-4 font-semibold">{{ __('Zaman') }}</th><th class="py-2 pr-4 font-semibold">{{ __('Gönderen') }}</th><th class="py-2 pr-4 font-semibold">{{ __('Alıcı') }}</th><th class="py-2 pr-4 font-semibold">{{ __('Konu') }}</th><th class="py-2 font-semibold">{{ __('Durum') }}</th></tr></thead>
                    <tbody>
                        @foreach ($mail['recent'] as $r)
                            <tr class="border-t" style="border-color:var(--border)">
                                <td class="py-2 pr-4 whitespace-nowrap np-muted">{{ \Illuminate\Support\Carbon::parse($r['at'])->timezone(config('app.timezone'))->translatedFormat('j M H:i') }}</td>
                                <td class="py-2 pr-4 font-mono text-[12px]">{{ $r['from'] ?: '—' }}@if (! empty($r['rewritten']))<x-info-tip :text="__('Formdaki gönderen adresi alan adlarından biri değildi; gönderen :f yapıldı, asıl adres yanıt adresine taşındı.', ['f' => $mail['default_from']])" />@endif</td>
                                <td class="py-2 pr-4">{{ $r['to'] ?? 0 }}</td>
                                <td class="py-2 pr-4 max-w-[260px] truncate" title="{{ $r['subject'] ?? '' }}">{{ $r['subject'] ?? '' }}</td>
                                <td class="py-2">@if ($r['ok'])<span style="color:var(--success)">{{ __('gönderildi') }}</span>@else<span style="color:var(--accent-text)" title="{{ \App\Livewire\Customer\Php::mailError($r['error'] ?? '') }}">{{ __('reddedildi') }}</span> <span class="text-[12px] np-muted">{{ \Illuminate\Support\Str::limit(\App\Livewire\Customer\Php::mailError($r['error'] ?? ''), 60) }}</span>@endif</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <p class="text-[13px] np-muted">{{ __('Henüz PHP mail() ile gönderim yok.') }}</p>
        @endif
    </section>
    @endif
</div>
