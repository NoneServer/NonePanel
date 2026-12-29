@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $hb = function ($n) { $n = (int) $n; return $n >= 1073741824 ? number_format($n / 1073741824, 1, ',', '.').' GB' : ($n >= 1048576 ? number_format($n / 1048576, 1, ',', '.').' MB' : max(1, (int) ceil($n / 1024)).' KB'); };
    $pname = ['gdrive' => 'Google Drive', 'onedrive' => 'OneDrive'];
    $fmt = fn ($t) => \Illuminate\Support\Carbon::parse($t)->timezone(config('app.timezone'))->translatedFormat('j M Y H:i');
    $stateName = ['ok' => __('tamam'), 'partial' => __('uyarılarla'), 'failed' => __('başarısız')];
    $stateColor = ['ok' => 'var(--success)', 'partial' => 'var(--warning)', 'failed' => 'var(--accent-text)'];
    $running = $st['running'] ?? null;
    $modal = 'np-rise w-full rounded-3xl border p-7';
    $mstyle = 'background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)';
    $scrim = 'fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[6vh]';
    $copy = '$copy($el.dataset.v)'; // CSP uyumlu yardımcı (#108)
    $anyConfigured = ($oauth['configured']['gdrive'] ?? false) || ($oauth['configured']['onedrive'] ?? false);
    $isUser = \App\Support\Panel::isUser(); // müşteri paneli (karar #92): yalnızca kendi hesabı, kendi bulut hesabı
@endphp
<div class="flex flex-col gap-6" @if ($running) wire:poll.3s="poll" @endif>
    <section class="np-rise flex flex-wrap items-start justify-between gap-4">
        <div>
            @if ($isUser)<a href="{{ route('u.backups') }}" wire:navigate class="mb-2 inline-flex items-center gap-1 text-[13px] np-muted"><span class="inline-block" style="transform:rotate(180deg)"><x-icon name="chevron" :size="14" /></span>{{ __('Yedekler') }}</a>@endif
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ $isUser ? __('Drive / OneDrive yedeğim') : __('Dış yedekleme') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ $isUser ? __('Hesabının dosyalarını ve veritabanlarını kendi Google Drive ya da OneDrive hesabına, sunucudan çıkmadan önce şifreleyerek gönder. Her seferinde yalnızca değişen kısım gider; yedek senin bulut alanında durur.') : __('Yedekleri Google Drive ya da OneDrive hesabına, sunucudan çıkmadan önce şifreleyerek gönder. Her seferinde yalnızca değişen kısım gider; sunucu tamamen giderse bile yedeğin bulutta durur.') }}</p>
        </div>
        <div class="flex gap-2">
            @unless ($isUser)<a href="{{ route('backup.apps') }}" wire:navigate class="np-btn inline-flex items-center">{{ __('Uygulama kayıtları') }}</a>@endunless
            <button type="button" wire:click="openWizard" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled($isUser && ! $anyConfigured)><x-icon name="plus" :size="16" />{{ __('Hedef ekle') }}</button>
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if (! $anyConfigured && $isUser)
        <div class="np-card flex items-center gap-3 !p-5" style="border-color:var(--warning)"><span style="color:var(--warning)"><x-icon name="alert" :size="22" /></span>
            <div class="text-sm">{{ __('Hizmet sağlayıcın Google Drive / OneDrive bağlantısını henüz açmadı. Açıldığında buradan kendi hesabını bağlayabilirsin.') }}</div></div>
    @elseif (! $anyConfigured)
        <div class="np-card flex flex-wrap items-center gap-4 !p-5" style="border-color:var(--warning)">
            <span style="color:var(--warning)"><x-icon name="alert" :size="22" /></span>
            <div class="min-w-0 flex-1 text-sm"><div class="font-semibold">{{ __('Önce uygulama kaydı gerekiyor') }}</div>
                <div class="np-muted">{{ __('Google ve Microsoft, sunucunun senin adına bulut hesabına yazabilmesi için bir kez uygulama kaydı istiyor. Adım adım rehber hazır; 10 dakika sürer ve yalnızca bir kez yapılır.') }}</div></div>
            <a href="{{ route('backup.apps') }}" wire:navigate class="np-btn np-btn-primary inline-flex items-center">{{ __('Rehberi aç') }}</a>
        </div>
    @endif

    @if ($running)
        <section class="np-card flex flex-wrap items-center gap-3 !p-5" style="border-color:var(--warning)" aria-live="polite">
            <span class="inline-block h-4 w-4 animate-spin rounded-full border-2" style="border-color:var(--warning);border-top-color:transparent"></span>
            <span class="font-semibold">{{ $running['title'] }}</span>@if ($running['progress'] ?? '')<span class="np-badge" style="background:var(--surface-2)">{{ $running['progress'] }}</span>@endif
            @unless ($isUser)<a href="{{ route('backup.index') }}" wire:navigate class="ml-auto text-[13px] underline">{{ __('Günlüğü göster') }}</a>@endunless
        </section>
    @endif

    <section class="flex flex-col gap-3">
        @forelse ($dests as $d)
            <article wire:key="d-{{ $d['id'] }}" class="np-card np-rise flex flex-col gap-4 !p-5">
                <div class="flex flex-wrap items-start gap-4">
                    <span class="grid h-11 w-11 place-items-center rounded-2xl" style="background:var(--surface-2)"><x-icon name="box" :size="20" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2"><span class="text-[15px] font-bold">{{ $d['name'] }}</span>
                            <span class="np-badge" style="background:var(--surface-2)">{{ $pname[$d['provider']] ?? $d['provider'] }}</span>
                            @if ($d['plain'] ?? false)<span class="np-badge" style="background:var(--warning-soft)">{{ __('şifresiz') }}</span>@else<span class="np-badge np-badge-ok">{{ __('şifreli') }}</span>@endif
                            @if (($d['owner'] ?? '') && ! $isUser)<span class="np-badge" style="background:var(--surface-2)">{{ __('müşteri: :u', ['u' => $d['owner']]) }}</span>@endif
                            @if (! $d['enabled'])<span class="np-badge" style="background:var(--surface-2)">{{ __('zamanlama kapalı') }}</span>@endif</div>
                        <div class="mt-0.5 text-[13px] np-muted">{{ $d['login'] ?: '—' }} · <span class="font-mono">{{ ($d['provider'] === 'gdrive' ? 'NonePanel/' : __('Uygulamalar').'/…/').$d['folder'] }}</span></div>
                    </div>
                    <div class="flex flex-wrap gap-2">
                        <button type="button" wire:click="runNow('{{ $d['id'] }}')" class="np-btn !py-2 text-[13px]" @disabled($running)>{{ __('Şimdi yedekle') }}</button>
                        <button type="button" wire:click="browse('{{ $d['id'] }}')" class="np-btn !py-2 text-[13px]">{{ __('Yedekler ve geri yükleme') }}</button>
                        <button type="button" wire:click="openEdit('{{ $d['id'] }}')" class="np-btn !py-2 text-[13px]">{{ __('Ayarlar') }}</button>
                        @unless ($d['plain'] ?? false)<button type="button" wire:click="askKey('{{ $d['id'] }}')" class="np-btn !py-2 text-[13px]">{{ __('Şifre anahtarı') }}</button>@endunless
                        <button type="button" wire:click="askDelete('{{ $d['id'] }}')" class="np-btn !py-2 text-[13px]" aria-label="{{ __(':n kaldır', ['n' => $d['name']]) }}"><x-icon name="trash" :size="15" /></button>
                    </div>
                </div>
                <div class="grid gap-3 text-[13px] sm:grid-cols-4">
                    <div><div class="np-muted">{{ __('Zamanlama') }}</div><div class="font-semibold">{{ $d['enabled'] ? __('Her gün :t', ['t' => $d['time']]) : __('Yalnızca elle') }}</div></div>
                    <div><div class="np-muted">{{ __('Saklama') }}</div><div class="font-semibold">{{ __(':d / :w / :m', ['d' => $d['keep_daily'], 'w' => $d['keep_weekly'], 'm' => $d['keep_monthly']]) }}</div></div>
                    <div><div class="np-muted">{{ __('Kapsam') }}</div><div class="font-semibold">{{ $d['all_accounts'] ? __('Tüm hesaplar') : implode(', ', $d['accounts'] ?? []) }}@if ($d['server'] && ! ($d['owner'] ?? '')) + {{ __('sunucu ayarları') }}@endif</div></div>
                    <div><div class="np-muted">{{ __('Son yedek') }}</div>
                        @if ($d['last_run'] ?? null)<div class="font-semibold" style="color:{{ $stateColor[$d['last_state']] ?? 'inherit' }}">{{ $fmt($d['last_run']) }} · {{ $stateName[$d['last_state']] ?? $d['last_state'] }}</div>@if ($d['size'] ?? 0)<div class="np-muted">{{ __('Bulutta :s', ['s' => $hb($d['size'])]) }}</div>@endif
                        @else<div class="font-semibold">{{ __('Henüz yok') }}</div>@endif</div>
                </div>
                @if ($d['last_error'] ?? '')<div class="rounded-xl px-4 py-2.5 text-[13px]" style="background:var(--accent-soft);color:var(--accent-text)">{{ $d['last_error'] }}</div>@endif
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                <span class="np-muted"><x-icon name="box" :size="32" /></span>
                <h2 class="text-lg font-bold">{{ __('Henüz dış hedef yok') }}</h2>
                <p class="max-w-[480px] text-sm np-muted">{{ __('"Hedef ekle" ile Google Drive ya da OneDrive hesabını bağla. Bağlantı tarayıcında bir kod girmekle yapılır; parolan panele hiç yazılmaz.') }}</p>
            </div>
        @endforelse
    </section>

    {{-- sihirbaz --}}
    @if ($step)
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-data x-on:keydown.escape.window="@if ($step !== 'key') $wire.closeModals() @endif" wire:key="m-wiz">
            <div role="dialog" aria-modal="true" aria-labelledby="w-title" class="{{ $modal }} max-w-[620px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <div class="flex items-center gap-2 text-[12px] font-semibold np-muted">
                    @foreach (['provider' => __('Hizmet'), 'login' => __('Bağlan'), 'settings' => __('Ayarlar'), 'key' => __('Şifre anahtarı')] as $k => $l)
                        <span style="color:{{ $step === $k ? 'var(--text)' : 'inherit' }}">{{ $loop->iteration }}. {{ $l }}</span>@if (! $loop->last)<span>›</span>@endif
                    @endforeach
                </div>

                @if ($step === 'provider')
                    <h2 id="w-title" class="mt-3 text-xl font-bold">{{ __('Yedekler nereye gitsin?') }}</h2>
                    <div class="mt-5 grid gap-3 sm:grid-cols-2">
                        @foreach (['gdrive' => __('Google hesabındaki Drive alanına. NonePanel yalnızca kendi oluşturduğu "NonePanel" klasörünü görür.'), 'onedrive' => __('Microsoft hesabındaki OneDrive alanına. NonePanel yalnızca kendi uygulama klasörünü görür.')] as $k => $desc)
                            @php $ok = $oauth['configured'][$k] ?? false; @endphp
                            <button type="button" wire:click="choose('{{ $k }}')" @disabled(! $ok) wire:loading.attr="disabled" class="flex flex-col items-start gap-2 rounded-2xl border p-4 text-left transition-colors {{ $ok ? 'hover:border-[var(--accent)]' : 'opacity-60' }}" style="border-color:var(--border)">
                                <span class="text-[15px] font-bold">{{ $pname[$k] }}</span>
                                <span class="text-[13px] np-muted">{{ $desc }}</span>
                                @if (! $ok)<span class="text-[12px] font-semibold" style="color:var(--warning)">{{ $isUser ? __('Şu an kullanılamıyor') : __('Önce uygulama kaydı gerekiyor') }}</span>@endif
                            </button>
                        @endforeach
                    </div>
                    @if (! $isUser && ! (($oauth['configured']['gdrive'] ?? false) && ($oauth['configured']['onedrive'] ?? false)))
                        <p class="mt-3 text-[13px] np-muted">{!! \App\Support\Locale::html('Eksik olanı :link sayfasından tamamlayabilirsin.', ['link' => '<a href="'.route('backup.apps').'" class="underline">'.e(__('Uygulama kayıtları')).'</a>']) !!}</p>
                    @endif
                    {!! $err('wizard') !!}
                    <div class="mt-6 flex justify-end"><button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button></div>

                @elseif ($step === 'login')
                    <h2 id="w-title" class="mt-3 text-xl font-bold">{{ __(':p hesabını bağla', ['p' => $pname[$provider] ?? '']) }}</h2>
                    @if ($authState === 'pending')
                        <div wire:poll.5s="pollAuth">
                            <ol class="mt-4 flex list-decimal flex-col gap-1.5 pl-5 text-sm">
                                <li>{{ __('Aşağıdaki kodu kopyala.') }}</li>
                                <li>{{ __('":b" düğmesine bas; yeni sekmede giriş sayfası açılır.', ['b' => $provider === 'gdrive' ? __('Google\'da aç') : __('Microsoft\'ta aç')]) }}</li>
                                <li>{{ __('Yedeklerin gideceği hesapla giriş yap, kodu yapıştır ve izin ver.') }}</li>
                                <li>{{ __('Bu pencereye dön; bağlantı kendiliğinden tamamlanır.') }}</li>
                            </ol>
                            <div class="mt-5 flex flex-col items-center gap-3 rounded-2xl p-5" style="background:var(--surface-2)">
                                <div class="font-mono text-[32px] font-bold tracking-[0.15em]" aria-label="{{ __('Kod') }}">{{ $auth['user_code'] ?? '' }}</div>
                                <div class="flex flex-wrap justify-center gap-2">
                                    <button type="button" class="np-btn" data-v="{{ $auth['user_code'] ?? '' }}" x-on:click="{{ $copy }}">{{ __('Kodu kopyala') }}</button>
                                    <a href="{{ $auth['verification_url'] ?? '#' }}" target="_blank" rel="noopener" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="external" :size="15" />{{ $provider === 'gdrive' ? __('Google\'da aç') : __('Microsoft\'ta aç') }}</a>
                                </div>
                                <div class="font-mono text-[12px] np-muted">{{ $auth['verification_url'] ?? '' }}</div>
                            </div>
                            <div class="mt-4 flex items-center gap-2 text-[13px] np-muted"><span class="inline-block h-3.5 w-3.5 animate-spin rounded-full border-2" style="border-color:var(--border);border-top-color:var(--text)"></span>{{ __('İzin bekleniyor… Kod :m dakika geçerli.', ['m' => intdiv((int) ($auth['expires_in'] ?? 900), 60)]) }}</div>
                        </div>
                    @else
                        <div class="mt-4 rounded-xl px-4 py-3 text-sm" style="background:var(--accent-soft);color:var(--accent-text)">
                            {{ match ($authState) { 'denied' => __('İzin verilmedi. Yeniden deneyebilirsin.'), 'expired' => __('Kodun süresi doldu. Yeni bir kodla yeniden dene.'), default => __('Bağlantı tamamlanamadı.') } }}</div>
                        <div class="mt-4"><button type="button" wire:click="startAuth" class="np-btn np-btn-primary">{{ __('Yeniden dene') }}</button></div>
                    @endif
                    {!! $err('wizard') !!}
                    <div class="mt-6 flex justify-end"><button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button></div>

                @elseif ($step === 'settings')
                    <h2 id="w-title" class="mt-3 text-xl font-bold">{{ __('Yedek ayarları') }}</h2>
                    <p class="mt-1 text-sm" style="color:var(--success)">{{ __('Bağlandı: :l', ['l' => $login ?: ($pname[$provider] ?? '')]) }}</p>
                    <form wire:submit="create" class="mt-5 flex flex-col gap-4">
                        @include('livewire.backup.partials.dest-form', ['withFolder' => true])
                        {{-- şifreli / şifresiz (0.1.5) --}}
                        <fieldset class="flex flex-col gap-2">
                            <legend class="mb-1.5 text-[12px] font-semibold np-muted">{{ __('Yedekler nasıl saklansın?') }}</legend>
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3" style="border-color:{{ $mode === 'enc' ? 'var(--success)' : 'var(--border)' }}"><input type="radio" wire:model.live="mode" value="enc" class="mt-1">
                                <span><span class="block text-sm font-semibold">{{ __('Şifreli (önerilen)') }}</span><span class="block text-[13px] np-muted">{{ __('Yedekler sunucuda şifrelenip gönderilir; Google ya da Microsoft dahil kimse içini göremez. Açmak için şifre anahtarı gerekir: anahtar kaybolursa yedek açılamaz. Anahtarı bir sonraki adımda kaydedersin.') }}</span></span></label>
                            <label class="flex cursor-pointer items-start gap-3 rounded-xl border p-3" style="border-color:{{ $mode === 'plain' ? 'var(--warning)' : 'var(--border)' }}"><input type="radio" wire:model.live="mode" value="plain" class="mt-1">
                                <span><span class="block text-sm font-semibold">{{ __('Şifresiz') }}</span><span class="block text-[13px] np-muted">{{ __('Her yedek bir .tar.gz arşivi olarak gönderilir; NonePanel olmadan da indirip açabilirsin. Anahtar kaybolma derdi yoktur.') }}</span></span></label>
                        </fieldset>
                        @if ($mode === 'plain')
                            <div class="rounded-xl px-4 py-3 text-[13px]" style="background:var(--warning-soft)">{{ __('Dikkat: bulut hesabına erişen herkes (çalınan bir oturum ya da paylaşılan bir klasör dahil) sitelerin dosyalarını, veritabanlarını, e-postaları ve ayar dosyalarındaki parolaları okuyabilir. Bu hesabı iki aşamalı doğrulamayla koru.') }}</div>
                            <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="plainAck" class="mt-1"><span class="text-sm font-semibold">{{ __('Riski anlıyorum: yedeklerim şifresiz saklanacak.') }}</span></label>
                        @else
                        <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model.live="existing" class="mt-1">
                            <span><span class="block text-sm font-semibold">{{ __('Bu klasörde zaten bir yedeğim var, ona bağlan') }}</span><span class="block text-[13px] np-muted">{{ __('Yeni bir sunucuya taşınırken: eski sunucudaki klasör adını ve kaydettiğin şifre anahtarını gir.') }}</span></span></label>
                        @endif
                        @if ($existing && $mode === 'enc')
                            <div class="flex flex-col gap-1.5"><label for="w-pass" class="text-[12px] font-semibold np-muted">{{ __('Şifre anahtarı') }}</label>
                                <input id="w-pass" type="password" wire:model="password" class="np-input font-mono" autocomplete="off"></div>
                        @endif
                        {!! $err('wizard') !!}
                        <div class="flex justify-end gap-2">
                            <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                            <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="create"><span wire:loading.remove wire:target="create">{{ __('Bağla ve oluştur') }}</span><span wire:loading wire:target="create">{{ __('Hazırlanıyor…') }}</span></button>
                        </div>
                    </form>

                @elseif ($step === 'key')
                    <h2 id="w-title" class="mt-3 text-xl font-bold">{{ __('Şifre anahtarını kaydet') }}</h2>
                    <div class="mt-4 rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">{{ __('Yedekler bu anahtarla şifrelenir. Google ya da Microsoft bile içini göremez. Sunucu tamamen giderse yedeği yeni sunucuda açmanın tek yolu bu anahtardır; kaybolursa yedek açılamaz. Parola yöneticine ya da güvenli bir yere kaydet. Bu ekran bir daha gösterilmez.') }}</div>
                    <div class="mt-4 break-all rounded-2xl p-4 text-center font-mono text-[17px] font-bold" style="background:var(--surface-2)">{{ $newKey }}</div>
                    <div class="mt-3 flex flex-wrap justify-center gap-2" x-data="npDownload">
                        <button type="button" class="np-btn" data-v="{{ $newKey }}" x-on:click="{{ $copy }}">{{ __('Kopyala') }}</button>
                        <button type="button" class="np-btn" x-on:click="dl('nonepanel-yedek-anahtari-{{ $f['folder'] ?: 'sunucu' }}.txt', @js(__('NonePanel dış yedek şifre anahtarı')."\n".($pname[$provider] ?? '').' '.$login."\n".__('Klasör').': '.($f['folder'] ?: '')."\n".__('Anahtar').': '.$newKey."\n"))">{{ __('Dosya olarak indir') }}</button>
                    </div>
                    <label class="mt-5 flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="keySaved" class="mt-1"><span class="text-sm font-semibold">{{ __('Anahtarı güvenli bir yere kaydettim.') }}</span></label>
                    {!! $err('wizard') !!}
                    <div class="mt-6 flex justify-end"><button type="button" wire:click="finishKey" class="np-btn np-btn-primary">{{ __('Bitir') }}</button></div>
                @endif
            </div>
        </div>
    @endif

    @if ($editing)
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-edit">
            <form wire:submit="saveEdit" role="dialog" aria-modal="true" aria-labelledby="e-title" class="{{ $modal }} max-w-[620px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="e-title" class="text-xl font-bold">{{ __('Hedef ayarları') }}</h2>
                <div class="mt-5 flex flex-col gap-4">
                    @include('livewire.backup.partials.dest-form', ['withFolder' => false])
                    {!! $err('edit') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="saveEdit">{{ __('Kaydet') }}</button>
                </div>
            </form>
        </div>
    @endif

    @if ($browsing && ! $restore)
        @php $bd = collect($dests)->firstWhere('id', $browsing); @endphp
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-browse">
            <div role="dialog" aria-modal="true" aria-labelledby="b-title" class="{{ $modal }} max-w-[760px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <div class="flex flex-wrap items-center justify-between gap-3">
                    <h2 id="b-title" class="text-xl font-bold">{{ $bd['name'] ?? '' }}</h2>
                    @if (! ($bd['owner'] ?? ''))
                        <select wire:model.live="snapAccount" class="np-input max-w-[220px]" aria-label="{{ __('Hesaba göre süz') }}"><option value="">{{ __('Tümü') }}</option>@foreach ($st['accounts'] ?? [] as $a)<option value="{{ $a }}">{{ $a }}</option>@endforeach</select>
                    @endif
                </div>
                <div class="mt-4 max-h-[55vh] overflow-y-auto" wire:loading.class="opacity-50" wire:target="snapAccount,browse">
                    {!! $err('snaps') !!}
                    <table class="w-full text-sm">
                        <thead><tr class="text-left text-[12px] np-muted"><th class="py-2 pr-4 font-semibold">{{ __('Tarih (en yeni üstte)') }}</th><th class="py-2 pr-4 font-semibold">{{ __('İçerik') }}</th><th class="py-2 pr-4 font-semibold">{{ __('Boyut') }}</th><th></th></tr></thead>
                        <tbody>
                        @php $npSeen = []; @endphp
                        @forelse ($snaps as $s)
                            @php $npNewest = ! isset($npSeen[$s['kind'].':'.$s['account']]); $npSeen[$s['kind'].':'.$s['account']] = true; @endphp
                            <tr wire:key="s-{{ $s['id'] }}" class="border-t" style="border-color:var(--border)">
                                <td class="py-2.5 pr-4">{{ $fmt($s['time']) }}@if ($npNewest) <span class="np-badge np-badge-ok ml-1.5">{{ __('en yeni') }}</span>@endif @if (($s['host'] ?? '') !== gethostname())<div class="text-[11px] np-muted">{{ $s['host'] }}</div>@endif</td>
                                <td class="py-2.5 pr-4">@if ($s['kind'] === 'account')<span class="font-mono font-semibold">{{ $s['account'] }}</span>@else<span class="np-muted">{{ __('Sunucu ayarları') }}</span>@endif</td>
                                <td class="py-2.5 pr-4">{{ $hb($s['size']) }}</td>
                                <td class="py-2.5 text-right">@if ($s['kind'] === 'account' && in_array($s['account'], $st['accounts'] ?? [], true))<button type="button" wire:click="openRestore('{{ $s['id'] }}')" class="np-btn !py-1.5 text-[13px]" @disabled($running)>{{ __('Geri yükle') }}</button>@endif</td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="py-8 text-center np-muted">{{ __('Bu hedefte henüz yedek yok.') }}</td></tr>
                        @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="mt-5 flex justify-end"><button type="button" wire:click="closeModals" class="np-btn">{{ __('Kapat') }}</button></div>
            </div>
        </div>
    @endif

    @if ($restore)
        <div class="{{ $scrim }}" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('restore', null)" wire:key="m-restore">
            <form wire:submit="startRestore" role="dialog" aria-modal="true" aria-labelledby="r-title" class="{{ $modal }} max-w-[560px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="r-title" class="text-xl font-bold">{{ __('Geri yükle') }}</h2>
                <p class="mt-1 text-sm np-muted">{!! \App\Support\Locale::html(':account hesabı, :date yedeğinden', ['account' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e($restore['account']).'</span>', 'date' => e($fmt($restore['time']))]) !!}</p>
                <div class="mt-5 flex flex-col gap-3">
                    <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="rWhat" value="all" class="mt-1"><span><span class="block text-sm font-semibold">{{ __('Her şey') }}</span><span class="block text-[13px] np-muted">{{ __('Tüm dosyalar ve tüm veritabanları') }}</span></span></label>
                    <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="rWhat" value="files" class="mt-1"><span><span class="block text-sm font-semibold">{{ __('Yalnızca dosyalar') }}</span><span class="block text-[13px] np-muted">{{ __('Tümü ya da tek bir klasör') }}</span></span></label>
                    @if ($rWhat === 'files')
                        <div class="ml-7 flex flex-col gap-1.5"><label for="r-path" class="text-[12px] font-semibold np-muted">{{ __('Klasör (boş = tüm dosyalar)') }}</label>
                            <input id="r-path" wire:model="rPath" class="np-input font-mono" placeholder="public_html" spellcheck="false"></div>
                    @endif
                    <label class="flex cursor-pointer items-start gap-3"><input type="radio" wire:model.live="rWhat" value="db" class="mt-1"><span class="text-sm font-semibold">{{ __('Tek veritabanı') }}</span></label>
                    @if ($rWhat === 'db')
                        <div class="ml-7"><input wire:model="rDB" class="np-input font-mono" placeholder="{{ $restore['account'] }}_wp" aria-label="{{ __('Veritabanı') }}" spellcheck="false"></div>
                    @endif
                    <div class="rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">{{ __('Yedekteki dosyalar mevcutların üzerine yazılır; yedekte olmayan yeni dosyalar silinmez. Geri yüklenen veritabanının mevcut hali önce karantinaya alınır.') }}</div>
                    <label class="flex cursor-pointer items-start gap-3"><input type="checkbox" wire:model="rAck" class="mt-1"><span class="text-sm">{{ __('Mevcut içeriğin üzerine yazılacağını anladım.') }}</span></label>
                    {!! $err('restore') !!}
                </div>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('restore', null)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="startRestore">{{ __('Geri yükle') }}</button>
                </div>
            </form>
        </div>
    @endif

    @if ($deleting)
        @php $dd = collect($dests)->firstWhere('id', $deleting); @endphp
        <div class="{{ $scrim }} sm:pt-[12vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-del">
            <div role="dialog" aria-modal="true" aria-labelledby="dl-title" class="{{ $modal }} max-w-[480px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="dl-title" class="text-xl font-bold">{{ __('Hedefi kaldır') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __(':n bağlantısı ve sunucudaki erişim bilgileri silinecek; yeni yedek gönderilmeyecek. Buluttaki yedekler silinmez: istersen oradan elle silebilir ya da şifre anahtarıyla yeniden bağlanabilirsin.', ['n' => $dd['name'] ?? '']) }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="doDelete" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="doDelete">{{ __('Kaldır') }}</button>
                </div>
            </div>
        </div>
    @endif

    @if ($keyDest)
        @php $kd = collect($dests)->firstWhere('id', $keyDest); @endphp
        <div class="{{ $scrim }} sm:pt-[12vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.closeModals()" wire:key="m-key">
            <div role="dialog" aria-modal="true" aria-labelledby="k-title" class="{{ $modal }} max-w-[520px]" style="{{ $mstyle }}" x-trap.noscroll="true">
                <h2 id="k-title" class="text-xl font-bold">{{ __('Şifre anahtarı') }}</h2>
                <p class="mt-1 text-sm np-muted">{{ $kd['name'] ?? '' }}</p>
                @if ($keyShown)
                    <div class="mt-4 rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">{{ __('Sunucu giderse yedeği yeni sunucuda açmanın tek yolu bu anahtardır. Güvenli bir yere kaydet ve kimseyle paylaşma.') }}</div>
                    <div class="mt-4 break-all rounded-2xl p-4 text-center font-mono text-[17px] font-bold" style="background:var(--surface-2)">{{ $keyShown['key'] }}</div>
                    <p class="mt-2 text-center text-[12px] np-muted">{{ __('Klasör') }}: <span class="font-mono">{{ $keyShown['folder'] }}</span> · {{ $keyShown['login'] }}</p>
                    <div class="mt-6 flex justify-end gap-2">
                        <button type="button" class="np-btn" data-v="{{ $keyShown['key'] }}" x-on:click="{{ $copy }}">{{ __('Kopyala') }}</button>
                        <button type="button" wire:click="closeModals" class="np-btn np-btn-primary">{{ __('Kapat') }}</button>
                    </div>
                @else
                    <form wire:submit="revealKey" class="mt-4 flex flex-col gap-3">
                        @if ($isUser && session()->has('np_impersonator'))
                            <p class="text-sm np-muted">{{ __('Yönetici olarak girdin; anahtar doğrudan gösterilecek.') }}</p>
                        @elseif ($isUser)
                            <label for="k-proof" class="text-[13px] font-semibold">{{ __('Göstermek için panel parolanı gir') }}</label>
                            <input id="k-proof" type="password" wire:model="keyProof" class="np-input" autocomplete="current-password" autofocus>
                        @else
                            <label for="k-proof" class="text-[13px] font-semibold">{{ __('Göstermek için iki adımlı doğrulama kodunu gir') }}</label>
                            <input id="k-proof" wire:model="keyProof" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="np-input font-mono text-lg tracking-[6px]" autofocus>
                        @endif
                        {!! $err('keyProof') !!}
                        <div class="mt-3 flex justify-end gap-2">
                            <button type="button" wire:click="closeModals" class="np-btn">{{ __('Vazgeç') }}</button>
                            <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="revealKey">{{ __('Göster') }}</button>
                        </div>
                    </form>
                @endif
            </div>
        </div>
    @endif
</div>
