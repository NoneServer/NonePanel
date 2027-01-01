@php $mb = fn ($v) => $v < 0 ? __('Sınırsız') : ($v >= 1024 ? rtrim(rtrim(\App\Support\Locale::num($v / 1024, 1), '0'), ',.').' GB' : $v.' MB'); @endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <a href="{{ route('accounts.index') }}" wire:navigate class="text-[13px] font-semibold np-muted hover:underline">{{ __('← Hesaplar') }}</a>
            <h1 class="mt-1 text-[30px] font-bold tracking-[-0.6px]">{{ __('Yeni hesap') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">{{ __('Her hesap kendi kafesinde çalışır: diğer hesapları göremez, sistemi etkileyemez.') }}</p>
        </div>
    </section>

    @if ($created)
        <section class="np-card np-rise mx-auto w-full max-w-[640px]">
            <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--success-soft);color:var(--success)"><svg width="28" height="28" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg></div>
            <h2 class="mt-4 text-2xl font-bold">{{ __(':d hazır', ['d' => $created['domain']]) }}</h2>
            <p class="mt-1.5 text-sm np-muted">{{ __(':p paketi', ['p' => $created['package']]) }} · PHP {{ $created['php'] }}. {!! \App\Support\Locale::html('Parola (SFTP ve müşteri paneli) :now gösteriliyor; düz hali saklanmaz. Unutulursa hesap listesinden yenisini üretebilirsin.', ['now' => '<strong>'.e(__('yalnızca şimdi')).'</strong>']) !!}</p>
            <div class="mt-5 grid gap-3 sm:grid-cols-2">
                <x-copy-field label="SFTP sunucusu" :value="$created['host']" />
                <x-copy-field label="Port" value="22" />
                <x-copy-field label="Kullanıcı" :value="$created['username']" />
                <x-copy-field label="Parola" :value="$created['password']" />
                <x-copy-field label="Müşteri paneli" :value="\App\Support\Panel::userPublicUrl()" />
            </div>
            <div class="mt-4 rounded-xl p-3.5 text-[13px]" style="background:var(--info-soft);color:var(--text)">
                {!! \App\Support\Locale::html('Dosyaları :dir klasörüne yükle. Alan adı bu sunucuyu gösterdiğinde (DNS kaydı ya da nameserver) SSL sertifikası otomatik alınır; durumunu Alan adları → SSL sayfasında görebilirsin.', ['dir' => '<span class="font-mono">public_html</span>']) !!}
            </div>
            <div class="mt-4 rounded-xl border p-3.5" style="border-color:var(--border)">
                <div class="text-[13px] font-semibold">{{ __('Bilgileri müşteriye ilet') }}</div>
                @if (! empty($created['mailed']))<p class="mt-1 text-[12px] font-semibold" style="color:var(--success)">{{ __('Hesap bilgileri :to adresine gönderildi.', ['to' => $created['mailed']]) }}</p>@endif
                <p class="mt-0.5 text-[12px] np-muted">{{ __('Parola bu ekrandan çıkınca bir daha gösterilmez. İndir ya da e-postayla gönder; e-posta Bildirimler → E-posta şablonları\'ndaki "Müşteri: hesap bilgileri" şablonuyla gider.') }}</p>
                <form wire:submit="sendInfo" class="mt-3 flex flex-wrap items-start gap-2">
                    <div class="min-w-[220px] flex-1">
                        <input type="email" wire:model="sendTo" class="np-input w-full" placeholder="{{ __('musteri@ornek.com') }}" aria-label="{{ __('Gönderilecek e-posta') }}">
                        @error('sendTo')<p class="mt-1 text-[12px]" style="color:var(--danger)">{{ $message }}</p>@enderror
                    </div>
                    <button type="submit" class="np-btn inline-flex items-center gap-2" wire:loading.attr="disabled" wire:target="sendInfo">
                        <x-icon name="mail" :size="16" /><span wire:loading.remove wire:target="sendInfo">{{ __('E-postayla gönder') }}</span><span wire:loading wire:target="sendInfo">{{ __('Gönderiliyor…') }}</span>
                    </button>
                    <button type="button" wire:click="downloadInfo" class="np-btn inline-flex items-center gap-2"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M12 4v11m0 0 4.5-4.5M12 15l-4.5-4.5M5 19h14"/></svg>{{ __('İndir (.txt)') }}</button>
                </form>
            </div>
            <div class="mt-6 flex flex-wrap justify-end gap-2.5">
                <button type="button" wire:click="another" class="np-btn">{{ __('Bir hesap daha') }}</button>
                <a href="{{ route('accounts.index') }}" wire:navigate class="np-btn np-btn-primary inline-flex items-center">{{ __('Hesaplara git') }}</a>
            </div>
        </section>
    @else
    <form wire:submit="save" class="grid items-start gap-6 xl:grid-cols-[minmax(0,1fr)_380px]">
        <section class="np-card flex flex-col gap-5">
            @error('form')
                <div class="flex items-start gap-3 rounded-xl p-3.5 text-sm" role="alert" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="alert" :size="20" /><span>{{ $message }}</span></div>
            @enderror

            <div class="flex flex-col gap-2">
                <label for="domain" class="text-[13px] font-semibold">{{ __('Alan adı') }}</label>
                <input id="domain" wire:model.live.blur="domain" class="np-input" placeholder="{{ __('ornek.com') }}" autocomplete="off" autocapitalize="off" spellcheck="false" inputmode="url" required autofocus>
                @error('domain')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else<p class="text-[12px] np-muted">{{ __('www öneki ve http:// gerekmez; :www otomatik eklenir.', ['www' => 'www.'.($domain ?: __('ornek.com'))]) }}</p>@enderror
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="flex flex-col gap-2">
                    <label for="username" class="text-[13px] font-semibold">{{ __('Kullanıcı adı') }}</label>
                    <input id="username" wire:model.live.blur="username" class="np-input font-mono" placeholder="{{ __('ornek') }}" maxlength="16" autocomplete="off" autocapitalize="off" spellcheck="false" required>
                    @error('username')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else<p class="text-[12px] np-muted">{{ __('SFTP girişi ve sistem kullanıcısı. Sonradan değiştirilemez.') }}</p>@enderror
                </div>
                <div class="flex flex-col gap-2">
                    <label for="email" class="text-[13px] font-semibold">{{ __('E-posta') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                    <input id="email" type="email" wire:model.blur="email" class="np-input" placeholder="{{ __('musteri@ornek.com') }}" autocomplete="off">
                    @error('email')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else<p class="text-[12px] np-muted">{{ __('Bildirimler için (kota dolması, SSL yenileme).') }}</p>@enderror
                    @if ($mailReady)
                        <label class="mt-1 flex items-center gap-2 text-[13px]"><input type="checkbox" wire:model="welcome" class="h-4 w-4"> {{ __('Hesap bilgilerini bu adrese e-postayla gönder') }}</label>
                    @else
                        <p class="text-[12px] np-muted">{{ __('Hesap bilgilerini e-postayla göndermek için önce Bildirimler → E-posta ayarlarını yap.') }}</p>
                    @endif
                </div>
            </div>

            <fieldset class="flex flex-col gap-2">
                <legend class="mb-2 text-[13px] font-semibold">{{ __('Paket') }}</legend>
                <div class="grid gap-2.5 sm:grid-cols-3">
                    @foreach ($packages as $p)
                        <label wire:key="pkg-{{ $p->id }}" class="relative flex cursor-pointer flex-col gap-1 rounded-2xl border-2 p-4 transition-colors"
                            style="border-color:{{ ! $custom && $packageId === $p->id ? 'var(--accent)' : 'var(--border)' }};background:{{ ! $custom && $packageId === $p->id ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                            <input type="radio" wire:model.live="packageId" value="{{ $p->id }}" class="sr-only">
                            <span class="font-bold">{{ $p->label() }}</span>
                            <span class="font-mono text-[13px]">{{ $mb($p->disk_mb) }} · {{ $mb($p->memory_mb) }} RAM</span>
                            <span class="text-[12px] np-muted">{{ $p->blurb() }}</span>
                        </label>
                    @endforeach
                    <button type="button" wire:click="useCustom" aria-pressed="{{ $custom ? 'true' : 'false' }}" class="flex flex-col items-start gap-1 rounded-2xl border-2 border-dashed p-4 text-left transition-colors"
                        style="border-color:{{ $custom ? 'var(--accent)' : 'var(--border)' }};background:{{ $custom ? 'var(--accent-soft)' : 'transparent' }}">
                        <span class="font-bold">{{ __('Özel') }}</span>
                        <span class="text-[12px] np-muted">{{ __('Paket seçmeden bu hesaba özel sınırlar') }}</span>
                    </button>
                </div>
                @if ($custom)
                    @php $limF = [['disk_mb', __('Disk'), 'MB'], ['memory_mb', 'RAM', 'MB'], ['cpu_percent', 'CPU', __('% (100 = 1 çekirdek)')], ['inodes', __('Dosya sayısı'), ''], ['tasks', __('İşlem sınırı'), ''], ['fpm_children', __('PHP işçisi'), ''], ['io_weight', __('Disk önceliği'), '1–10000']]; @endphp
                    <div class="mt-2 grid gap-3 rounded-2xl border p-4 sm:grid-cols-2 lg:grid-cols-4" style="border-color:var(--border);background:var(--surface-2)">
                        @foreach ($limF as [$k, $l, $u])
                            <div class="flex flex-col gap-1.5">
                                <label for="lim-{{ $k }}" class="text-[12px] font-semibold">{{ $l }} @if ($u)<span class="font-normal np-muted">{{ $u }}</span>@endif</label>
                                <input id="lim-{{ $k }}" type="number" inputmode="numeric" wire:model.live.blur="lim.{{ $k }}" class="np-input font-mono" @if (in_array($k, \App\Support\LimitHelp::UNLIMITABLE, true)) min="-1" title="{{ __('-1 = sınırsız') }}" @endif>
                                @error('lim.'.$k)<p class="text-[12px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                            </div>
                        @endforeach
                        <p class="text-[12px] np-muted sm:col-span-2 lg:col-span-4">{{ __('Disk, RAM, CPU, dosya ve işlem sınırında -1 sınırsız demektir.') }} {{ __('Diğer özellikler (e-posta, SFTP, yedek…) varsayılan paketten kopyalanır. Sonradan Paketler sayfasında "Hesaba özel" bölümünden değiştirebilirsin.') }}</p>
                    </div>
                @endif
                @error('packageId')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                <a href="{{ route('accounts.packages') }}" wire:navigate class="self-start text-[13px] font-semibold hover:underline" style="color:var(--accent-text)">{{ __('Paketleri düzenle') }}</a>
            </fieldset>

            <div class="grid gap-5 sm:grid-cols-2">
                <div class="flex flex-col gap-2">
                    <label for="php" class="text-[13px] font-semibold">{{ __('PHP sürümü') }}</label>
                    <select id="php" wire:model="php" class="np-input" @disabled(! $phpVersions)>
                        @forelse ($phpVersions as $v)<option value="{{ $v }}" @selected($v === $php)>PHP {{ $v }}{{ $v === \App\Models\Setting::get('php.default') ? ' ('.__('varsayılan').')' : '' }}</option>@empty<option value="">{{ __('Bu pakete izin verilen kurulu PHP yok') }}</option>@endforelse
                    </select>
                    @error('php')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror
                    @if ($phpError)<p class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ $phpError }}</p>@endif
                </div>
                @if ($ipChoices)
                    <div class="flex flex-col gap-2 sm:order-last">
                        <label for="ip" class="text-[13px] font-semibold">{{ __('IP adresi') }}</label>
                        <select id="ip" wire:model="ip" class="np-input font-mono">
                            <option value="">{{ __('Ana IP (paylaşımlı)') }}</option>
                            @foreach ($ipChoices as $a => $l)<option value="{{ $a }}" @selected($ip === $a)>{{ __($l) }}</option>@endforeach
                        </select>
                    </div>
                @endif
                <div class="flex flex-col gap-2" x-data="{ show: false }">
                    <label for="password" class="text-[13px] font-semibold">{{ __('SFTP parolası') }}</label>
                    <div class="relative">
                        <input id="password" wire:model="password" x-bind:type="show ? 'text' : 'password'" class="np-input pr-[88px] font-mono" autocomplete="new-password" spellcheck="false" required>
                        <div class="absolute right-1.5 top-1/2 flex -translate-y-1/2 gap-1">
                            <button type="button" x-on:click="show = !show" class="grid h-9 w-9 place-items-center rounded-lg np-muted" x-bind:aria-label="show ? @js(__('Parolayı gizle')) : @js(__('Parolayı göster'))"><x-icon name="eye" :size="17" /></button>
                            <button type="button" wire:click="regeneratePassword" class="grid h-9 w-9 place-items-center rounded-lg np-muted" aria-label="{{ __('Yeni parola üret') }}" title="{{ __('Yeni parola üret') }}"><x-icon name="refresh" :size="17" /></button>
                        </div>
                    </div>
                    @error('password')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@else<p class="text-[12px] np-muted">{{ \App\Support\PasswordPolicy::describe('customer') }} {{ __('Panel saklamaz, oluşturunca bir kez gösterilir.') }}</p>@enderror
                </div>
            </div>

            <fieldset class="flex flex-col gap-3 border-t pt-5" style="border-color:var(--border)">
                <legend class="sr-only">{{ __('Kullanım süresi') }}</legend>
                <div class="text-[13px] font-semibold">{{ __('Kullanım süresi') }}</div>
                <div class="grid grid-cols-2 gap-2 sm:grid-cols-4">
                    @foreach (\App\Models\Account::CYCLES as $k => $l)
                        <label class="cursor-pointer rounded-xl border-2 px-3 py-2.5 text-center text-sm font-semibold" style="border-color:{{ $cycle === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $cycle === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                            <input type="radio" wire:model.live="cycle" value="{{ $k }}" class="sr-only" @checked($cycle === $k)>{{ __($l) }}
                        </label>
                    @endforeach
                </div>
                @if ($cycle === 'custom')
                    <div class="flex flex-col gap-2 sm:max-w-[260px]"><label for="exp" class="text-[13px] font-semibold">{{ __('Bitiş tarihi') }}</label>
                        <input id="exp" type="date" wire:model.live="expiresAt" min="{{ now()->addDay()->toDateString() }}" class="np-input font-mono">
                        @error('expiresAt')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                @endif
                @if ($cycle !== 'none')
                    <p class="text-[13px] np-muted">@if ($this->computedExpiry()) {{ __('Bitiş') }}: <strong style="color:var(--text)">{{ \Illuminate\Support\Carbon::parse($this->computedExpiry())->translatedFormat('j F Y') }}</strong>. @endif {{ __('Bitişe 15, 7, 3 ve 1 gün kala bildirim gelir.') }}</p>
                    <div class="grid gap-3 sm:grid-cols-[minmax(0,1fr)_200px]">
                        <div class="flex flex-col gap-2"><span class="text-[13px] font-semibold">{{ __('Süre dolunca') }}</span>
                            <div class="grid grid-cols-2 gap-2">
                                @foreach (['suspend' => __('Askıya al'), 'warn' => __('Yalnızca uyar')] as $k => $l)
                                    <label class="cursor-pointer rounded-xl border-2 px-3 py-2.5 text-center text-sm font-semibold" style="border-color:{{ $onExpire === $k ? 'var(--accent)' : 'var(--border)' }};background:{{ $onExpire === $k ? 'var(--accent-soft)' : 'var(--surface-2)' }}">
                                        <input type="radio" wire:model.live="onExpire" value="{{ $k }}" class="sr-only" @checked($onExpire === $k)>{{ __($l) }}
                                    </label>
                                @endforeach
                            </div></div>
                        @if ($onExpire === 'suspend')
                            <div class="flex flex-col gap-2"><label for="grace" class="text-[13px] font-semibold">{{ __('Tolerans (gün)') }}</label>
                                <input id="grace" type="number" min="0" max="60" wire:model="graceDays" value="{{ $graceDays }}" class="np-input font-mono">
                                @error('graceDays')<p class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror</div>
                        @endif
                    </div>
                @endif
            </fieldset>

            <div class="flex justify-end border-t pt-5" style="border-color:var(--border)">
                <button type="submit" wire:loading.attr="disabled" class="np-btn np-btn-primary inline-flex h-[50px] items-center gap-2 px-6 text-base" @disabled(! $phpVersions)>
                    <span wire:loading.remove wire:target="save" class="inline-flex items-center gap-2"><x-icon name="plus" :size="18" />{{ __('Hesabı oluştur') }}</span>
                    <span wire:loading wire:target="save">{{ __('Hesap oluşturuluyor…') }}</span>
                </button>
            </div>
        </section>

        {{-- Özet --}}
        <aside class="flex flex-col gap-4 xl:sticky xl:top-6">
            @php $sl = $selected ? $selected->limits() : ($custom ? array_map('intval', $lim) : null); @endphp
            @if ($sl)
            <section class="np-card">
                <h2 class="text-lg font-bold">{{ $selected ? $selected->label() : __('Özel sınırlar') }}</h2>
                <dl class="mt-3 grid grid-cols-2 gap-2.5 text-sm">
                    @foreach ([['Disk', $mb($sl['disk_mb'])], [__('Dosya sayısı'), \App\Support\LimitHelp::fmt('inodes', $sl['inodes'])], ['RAM', $mb($sl['memory_mb'])], ['CPU', \App\Support\LimitHelp::fmt('cpu_percent', $sl['cpu_percent'])], [__('İşlem sınırı'), \App\Support\LimitHelp::fmt('tasks', $sl['tasks'])], [__('PHP işçisi'), $sl['fpm_children']]] as [$k, $v])
                        <div class="np-tile !p-3"><dt class="text-[12px] np-muted">{{ $k }}</dt><dd class="mt-0.5 font-mono font-semibold">{{ $v }}</dd></div>
                    @endforeach
                </dl>
            </section>
            @endif
            <section class="np-card">
                <h2 class="flex items-center gap-2 text-lg font-bold"><span style="color:var(--success)"><x-icon name="shield" :size="20" /></span>{{ __('Hesabın yalıtımı') }}</h2>
                <ul class="mt-3 flex flex-col gap-2.5 text-[13px]">
                    @foreach ([
                        [__('Dosya'), __('Ayrı Linux kullanıcısı; diğer hesaplar dizinini göremez')],
                        [__('Süreç'), __('Kendi PHP-FPM\'i, sistem salt okunur, /tmp hesaba özel')],
                        [__('Kaynak'), __('CPU, RAM, işlem ve disk kotası')],
                        [__('Ağ'), __('Dışarıya yalnızca web ve DNS; doğrudan e-posta (25) kapalı')],
                        [__('Erişim'), __('Yalnızca kendi klasörüne kapalı SFTP; kabuk yok')],
                    ] as [$k, $v])
                        <li class="flex gap-2.5"><span class="mt-0.5 flex-none" style="color:var(--success)"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="m5 12 5 5 9-10"/></svg></span><span><strong>{{ $k }}:</strong> <span class="np-muted">{{ $v }}</span></span></li>
                    @endforeach
                </ul>
            </section>
        </aside>
    </form>
    @endif
</div>
