@php
    $pct = fn ($u, $m) => $m > 0 ? min(100, round($u / $m * 100)) : 0;
    $mb = fn ($v) => $v < 0 ? '∞' : ($v >= 1024 ? \App\Support\Locale::num($v / 1024, 1).' GB' : $v.' MB');
@endphp
<div @if (! $pending && ! $revealed) wire:poll.15s="load" @endif class="flex flex-col gap-6">

    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Hesaplar') }}</h1>
            <p class="mt-1.5 text-[15px] np-muted">
                {{ __(':a hesap · :b etkin', ['a' => $counts['all'], 'b' => $counts['active']]) }} @if ($counts['suspended']) · {{ __(':n askıda', ['n' => $counts['suspended']]) }} @endif
            </p>
        </div>
        <a href="{{ route('accounts.create') }}" wire:navigate class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="plus" :size="18" />{{ __('Yeni hesap') }}</a>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)">
            <span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span>
            <div><div class="font-bold">{{ __('Hesap listesi alınamadı') }}</div><div class="text-sm np-muted">{{ $error }}</div></div>
        </div>
    @endif

    {{-- Arama ve filtre --}}
    <section class="flex flex-wrap items-center gap-3">
        <label class="relative min-w-[220px] flex-1">
            <span class="sr-only">{{ __('Hesap ara') }}</span>
            <span class="pointer-events-none absolute left-4 top-1/2 -translate-y-1/2 np-muted"><x-icon name="search" :size="18" /></span>
            <input type="search" wire:model.live.debounce.250ms="q" placeholder="{{ __('Kullanıcı adı, alan adı veya e-posta') }}" class="np-input pl-11" autocomplete="off">
        </label>
        <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="tablist" aria-label="{{ __('Duruma göre') }}">
            @foreach (['all' => __('Tümü'), 'active' => __('Etkin'), 'suspended' => __('Askıda'), 'expiring' => __('Süresi doluyor')] as $k => $label)
                <button type="button" role="tab" aria-selected="{{ $status === $k ? 'true' : 'false' }}" wire:click="$set('status', '{{ $k }}')"
                    class="rounded-[10px] px-3.5 py-2 text-sm font-semibold transition-colors"
                    style="{{ $status === $k ? 'background:var(--surface-2);color:var(--text)' : 'color:var(--text-muted)' }}">
                    {{ __($label) }} <span class="ml-1 font-mono text-xs np-muted">{{ $counts[$k] }}</span>
                </button>
            @endforeach
        </div>
    </section>

    {{-- Liste --}}
    <section class="flex flex-col gap-3">
        @forelse ($list as $r)
            @php $susp = $r['status'] === 'suspended'; @endphp
            <article wire:key="acct-{{ $r['username'] }}" class="np-card np-rise grid items-center gap-x-6 gap-y-4 !p-5 lg:grid-cols-[minmax(0,1.6fr)_minmax(0,1fr)_minmax(0,1fr)_auto]" @if ($susp) style="border-style:dashed" @endif>
                <div class="flex min-w-0 items-center gap-3.5">
                    <div class="grid h-11 w-11 flex-none place-items-center rounded-[14px] text-base font-bold uppercase" style="background:{{ $susp ? 'var(--neutral-soft)' : 'var(--accent-soft)' }};color:{{ $susp ? 'var(--text-muted)' : 'var(--accent-text)' }}">{{ mb_substr($r['domain'], 0, 1) }}</div>
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <a href="http://{{ $r['domain'] }}" target="_blank" rel="noopener noreferrer" class="truncate text-[15px] font-bold hover:underline">{{ $r['domain'] }}</a>
                            @if ($r['php_missing'])<a href="{{ route('php.versions') }}" wire:navigate class="np-badge np-badge-accent" title="{{ __('Bu hesabın PHP sürümü sunucuda yok; site PHP çalıştıramaz') }}">{{ __('PHP :v kurulu değil', ['v' => $r['php']]) }}</a>
                            @elseif ($susp && $r['delete_at'])<span class="np-badge np-badge-accent" title="{{ $r['delete_by'] }}">{{ __(':d tarihinde silinecek', ['d' => \Illuminate\Support\Carbon::parse($r['delete_at'])->timezone(config('app.timezone'))->translatedFormat('j F')]) }}</span>
                            @elseif ($susp)<span class="np-badge np-badge-warn">{{ __('askıda') }}</span>
                            @elseif ($r['fpm'] !== 'active')<span class="np-badge np-badge-accent" title="PHP-FPM: {{ $r['fpm'] }}">{{ __('PHP durdu') }}</span>
                            @else<span class="np-badge np-badge-ok">{{ __('etkin') }}</span>@endif
                            @if ($r['days_left'] !== null)
                                @php $dl = $r['days_left']; @endphp
                                <button type="button" wire:click="ask('extend', '{{ $r['username'] }}')" title="{{ __('Bitiş') }}: {{ \Illuminate\Support\Carbon::parse($r['expires'])->translatedFormat('j F Y') }} — {{ __('uzatmak için tıkla') }}"
                                    class="np-badge {{ $dl < 0 ? 'np-badge-accent' : ($dl <= 7 ? 'np-badge-warn' : 'np-badge-off') }}">{{ $dl < 0 ? __('süresi :n gün önce doldu', ['n' => abs($dl)]) : ($dl === 0 ? __('bugün bitiyor') : __(':n gün kaldı', ['n' => $dl])) }}</button>
                            @endif
                        </div>
                        <div class="mt-0.5 flex flex-wrap gap-x-3 text-[13px] np-muted">
                            <span class="font-mono">{{ $r['username'] }}</span>
                            <span>{{ $r['package'] ?? __('Paketsiz') }}</span>
                            <span>PHP {{ $r['php'] }}</span>
                            @if (! empty($r['ip']))<span class="font-mono" title="{{ ! empty($r['dedicated_ip']) ? __('Özel IP') : __('Paylaşımlı IP') }}">{{ $r['ip'] }}{{ ! empty($r['dedicated_ip']) ? ' · '.__('özel') : '' }}</span>@endif
                        </div>
                        @if ($susp && $r['reason'])<div class="mt-1 text-[13px]" style="color:var(--warning)">{{ __('Neden') }}: {{ $r['reason'] }}</div>@endif
                    </div>
                </div>

                <div>
                    <div class="mb-1.5 flex justify-between text-[13px]"><span class="np-muted">{{ __('Disk') }}</span><span class="font-mono">{{ $mb($r['disk_used']) }} / {{ $mb($r['disk_max']) }}</span></div>
                    @php $d = $pct($r['disk_used'], $r['disk_max']); @endphp
                    <div class="h-2 overflow-hidden rounded-full" style="background:var(--track)" role="progressbar" aria-valuenow="{{ $d }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Disk kullanımı') }}"><div class="h-full rounded-full transition-all duration-500" style="width:{{ max(1, $d) }}%;background:{{ $d >= 90 ? 'var(--accent)' : ($d >= 75 ? 'var(--warning)' : 'var(--success)') }}"></div></div>
                </div>
                <div>
                    <div class="mb-1.5 flex justify-between text-[13px]"><span class="np-muted">RAM</span><span class="font-mono">{{ $mb($r['mem_used']) }} / {{ $mb($r['mem_max']) }}</span></div>
                    @php $m = $pct($r['mem_used'], $r['mem_max']); @endphp
                    <div class="h-2 overflow-hidden rounded-full" style="background:var(--track)" role="progressbar" aria-valuenow="{{ $m }}" aria-valuemin="0" aria-valuemax="100" aria-label="{{ __('Bellek kullanımı') }}"><div class="h-full rounded-full transition-all duration-500" style="width:{{ max(1, $m) }}%;background:{{ $m >= 90 ? 'var(--accent)' : 'var(--info)' }}"></div></div>
                </div>

                <div class="flex gap-2 lg:justify-end">
                    <form method="POST" action="{{ route('accounts.customer-panel', $r['username']) }}" target="_blank" class="contents">@csrf
                        <button type="submit" class="grid h-10 w-10 place-items-center rounded-xl border" style="background:var(--surface-2);border-color:var(--border)" title="{{ __('Müşteri paneline gir') }}" aria-label="{{ __(':u müşteri paneline gir', ['u' => $r['username']]) }}"><x-icon name="external" :size="18" /></button>
                    </form>
                    <button type="button" wire:click="ask('edit', '{{ $r['username'] }}')" class="grid h-10 w-10 place-items-center rounded-xl border" style="background:var(--surface-2);border-color:var(--border)" title="{{ __('Düzenle') }}" aria-label="{{ __(':u düzenle', ['u' => $r['username']]) }}"><x-icon name="edit" :size="18" /></button>
                    <button type="button" wire:click="ask('password', '{{ $r['username'] }}')" class="grid h-10 w-10 place-items-center rounded-xl border" style="background:var(--surface-2);border-color:var(--border)" title="{{ __('SFTP parolasını yenile') }}" aria-label="{{ __(':u SFTP parolasını yenile', ['u' => $r['username']]) }}"><x-icon name="key" :size="18" /></button>
                    @if ($susp)
                        <button type="button" wire:click="ask('unsuspend', '{{ $r['username'] }}')" class="grid h-10 w-10 place-items-center rounded-xl border" style="background:var(--success-soft);border-color:transparent;color:var(--success)" title="{{ __('Etkinleştir') }}" aria-label="{{ __(':u etkinleştir', ['u' => $r['username']]) }}"><x-icon name="play" :size="18" /></button>
                    @else
                        <button type="button" wire:click="ask('suspend', '{{ $r['username'] }}')" class="grid h-10 w-10 place-items-center rounded-xl border" style="background:var(--warning-soft);border-color:transparent;color:var(--warning)" title="{{ __('Askıya al') }}" aria-label="{{ __(':u askıya al', ['u' => $r['username']]) }}"><x-icon name="pause" :size="18" /></button>
                    @endif
                    <button type="button" wire:click="ask('delete', '{{ $r['username'] }}')" class="grid h-10 w-10 place-items-center rounded-xl border" style="background:var(--accent-soft);border-color:transparent;color:var(--accent-text)" title="{{ __('Sil') }}" aria-label="{{ __(':u sil', ['u' => $r['username']]) }}"><x-icon name="trash" :size="18" /></button>
                </div>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-3 py-12 text-center">
                <div class="grid h-14 w-14 place-items-center rounded-2xl" style="background:var(--accent-soft);color:var(--accent-text)"><x-icon name="users" :size="26" /></div>
                @if ($counts['all'] === 0)
                    <h2 class="text-lg font-bold">{{ __('Henüz hesap yok') }}</h2>
                    <p class="max-w-sm text-sm np-muted">{{ __('İlk barındırma hesabını oluştur. Her hesap kendi kafesinde çalışır: diğer hesapları göremez, sistemi etkileyemez.') }}</p>
                    <a href="{{ route('accounts.create') }}" wire:navigate class="np-btn np-btn-primary mt-2 inline-flex items-center gap-2"><x-icon name="plus" :size="18" />{{ __('Yeni hesap') }}</a>
                @else
                    <h2 class="text-lg font-bold">{{ __('Eşleşen hesap yok') }}</h2>
                    <p class="text-sm np-muted">{{ __('Aramayı ya da filtreyi değiştir.') }}</p>
                @endif
            </div>
        @endforelse
    </section>

    {{-- Onay modal'ı --}}
    @if ($pending)
        @php
            $u = $pending['username'];
            [$mt, $mb2, $mc, $tone] = match ($pending['kind']) {
                'suspend' => [__(':u askıya alınsın mı?', ['u' => $u]), __('Site "askıda" sayfası gösterir, PHP durur, SFTP girişi ve dış bağlantılar kapanır. Dosyalar ve veritabanları silinmez; istediğin zaman etkinleştirebilirsin.'), __('Askıya al'), 'warning'],
                'unsuspend' => [__(':u etkinleştirilsin mi?', ['u' => $u]), (collect($this->rows)->firstWhere('username', $u)['delete_at'] ?? null) ? __('Hesap silinmek üzere işaretli; etkinleştirince silme iptal olur. Site, PHP, SFTP ve dış bağlantılar yeniden açılır.') : __('Site, PHP, SFTP ve dış bağlantılar yeniden açılır.'), __('Etkinleştir'), 'success'],
                'password' => [__(':u için yeni SFTP parolası', ['u' => $u]), __('Yeni bir parola üretilecek ve eskisi hemen geçersiz olacak. Yeni parola yalnızca bir kez gösterilir; panel parolayı saklamaz.'), __('Parolayı yenile'), 'info'],
                'extend' => [__(':u süresini uzat', ['u' => $u]), __('Yeni bitiş tarihini seç ya da hızlı düğmelerle dönem ekle. Süre yüzünden askıdaysa hesap kendiliğinden açılır.'), __('Kaydet'), 'success'],
                'edit' => [__(':u düzenle', ['u' => $u]), __('Paket değişirse yeni disk, RAM, CPU ve işlem sınırları hemen uygulanır. PHP sürümü değişirse sitenin PHP\'si birkaç saniye içinde yeniden başlar.'), __('Kaydet'), 'info'],
                'delete' => [__(':u kalıcı olarak silinsin mi?', ['u' => $u]), __('Site kapanır, kullanıcı ve tüm ayarları silinir. Dosyalar ve veritabanı yedekleri karantinada tutulur (Sunucu işlemleri → Karantina), saklama süresi dolunca kalıcı olarak silinir.'), __('Hesabı sil'), 'accent'],
            };
        @endphp
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.cancel()" wire:key="acct-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="am-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--{{ $tone }}-soft);color:var(--{{ $tone === 'accent' ? 'accent-text' : $tone }})">
                    <x-icon :name="['suspend' => 'pause', 'unsuspend' => 'play', 'password' => 'key', 'delete' => 'trash', 'edit' => 'edit', 'extend' => 'refresh'][$pending['kind']]" :size="24" />
                </div>
                <h2 id="am-title" class="mb-2 mt-4 text-xl font-bold">{{ $mt }}</h2>
                <p class="text-sm leading-relaxed np-muted">{{ $mb2 }}</p>

                @if ($pending['kind'] === 'suspend')
                    <div class="mt-4 flex flex-col gap-2"><label for="reason" class="text-[13px] font-semibold">{{ __('Neden') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı, listede görünür)') }}</span></label>
                        <input id="reason" wire:model="reason" maxlength="200" class="np-input" placeholder="{{ __('ör. ödeme gecikti') }}" autofocus>
                        @error('reason')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                @elseif ($pending['kind'] === 'extend')
                    <div class="mt-4 flex flex-col gap-2"><label for="ext" class="text-[13px] font-semibold">{{ __('Yeni bitiş tarihi') }}</label>
                        <input id="ext" type="date" wire:model.live="extendDate" value="{{ $extendDate }}" min="{{ now()->addDay()->toDateString() }}" class="np-input font-mono">
                        <div class="flex gap-2"><button type="button" wire:click="bump('month')" class="np-btn !h-9 !px-3 text-[13px]">{{ __('+1 ay') }}</button><button type="button" wire:click="bump('year')" class="np-btn !h-9 !px-3 text-[13px]">{{ __('+1 yıl') }}</button></div>
                        @error('extendDate')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                @elseif ($pending['kind'] === 'edit')
                    <div class="mt-4 flex flex-col gap-2"><label for="e-pkg" class="text-[13px] font-semibold">{{ __('Paket') }}</label>
                        <select id="e-pkg" wire:model="editPackage" class="np-input">
                            @if (! $editPackage)<option value="">{{ __('Paketsiz (mevcut sınırlar korunur)') }}</option>@endif
                            @foreach (\App\Models\Package::where(fn ($q) => $q->whereNull('custom_for')->orWhere('custom_for', $pending['username'] ?? ''))->orderBy('disk_mb')->get() as $pk)<option value="{{ $pk->id }}" @selected($pk->id === $editPackage)>{{ $pk->label() }} · {{ $mb($pk->disk_mb) }} · {{ $mb($pk->memory_mb) }} RAM</option>@endforeach
                        </select>
                        @error('editPackage')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                    <div class="mt-3 flex flex-col gap-2"><label for="e-php" class="text-[13px] font-semibold">{{ __('PHP sürümü') }}</label>
                        <select id="e-php" wire:model="editPhp" class="np-input">@foreach ($phpVersions as $v)<option value="{{ $v }}" @selected($v === $editPhp)>PHP {{ $v }}</option>@endforeach</select>
                        @error('editPhp')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                    <div class="mt-3 grid gap-3 sm:grid-cols-2">
                        <div class="flex flex-col gap-2"><label for="e-cyc" class="text-[13px] font-semibold">{{ __('Kullanım süresi') }}</label>
                            <select id="e-cyc" wire:model.live="editCycle" class="np-input">@foreach (\App\Models\Account::CYCLES as $k => $l)<option value="{{ $k }}" @selected($editCycle === $k)>{{ __($l) }}</option>@endforeach</select></div>
                        @if ($editCycle !== 'none')
                            <div class="flex flex-col gap-2"><label for="e-exp" class="text-[13px] font-semibold">{{ __('Bitiş') }}</label><input id="e-exp" type="date" wire:model="editExpires" value="{{ $editExpires }}" class="np-input font-mono">
                                @error('editExpires')<p class="text-[13px] font-semibold" style="color:var(--accent-text)">{{ $message }}</p>@enderror</div>
                            <div class="flex flex-col gap-2"><label for="e-oe" class="text-[13px] font-semibold">{{ __('Süre dolunca') }}</label>
                                <select id="e-oe" wire:model.live="editOnExpire" class="np-input"><option value="suspend" @selected($editOnExpire === 'suspend')>{{ __('Askıya al') }}</option><option value="warn" @selected($editOnExpire === 'warn')>{{ __('Yalnızca uyar') }}</option></select></div>
                            @if ($editOnExpire === 'suspend')<div class="flex flex-col gap-2"><label for="e-gr" class="text-[13px] font-semibold">{{ __('Tolerans (gün)') }}</label><input id="e-gr" type="number" min="0" max="60" wire:model="editGrace" value="{{ $editGrace }}" class="np-input font-mono"></div>@endif
                        @endif
                    </div>
                    <div class="mt-3 flex flex-col gap-2"><label for="e-mail" class="text-[13px] font-semibold">{{ __('E-posta') }}</label>
                        <input id="e-mail" type="email" wire:model="editEmail" class="np-input" placeholder="{{ __('musteri@ornek.com') }}">
                        @error('editEmail')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                    @if ($editHas2fa)
                        <label class="mt-3 flex cursor-pointer items-start gap-3 rounded-xl p-3" style="background:var(--surface-2)"><input type="checkbox" wire:model="editReset2fa" class="mt-1">
                            <span><span class="block text-[13px] font-semibold">{{ __('Müşterinin iki aşamalı doğrulamasını kapat') }}</span><span class="block text-[12px] np-muted">{{ __('Telefonunu ve kurtarma kodlarını kaybettiyse. Kimliğinden emin olduktan sonra yap; müşteri panelden yeniden açabilir.') }}</span></span></label>
                    @endif
                @elseif ($pending['kind'] === 'delete')
                    <div class="mt-4 flex flex-col gap-2"><label for="cname" class="text-[13px] font-semibold">{!! \App\Support\Locale::html('Onaylamak için :x yaz', ['x' => '<span class="font-mono">'.e($u).'</span>']) !!}</label>
                        <input id="cname" wire:model="confirmName" autocomplete="off" autocapitalize="off" spellcheck="false" class="np-input font-mono" autofocus>
                        @error('confirmName')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                    <div class="mt-3 flex flex-col gap-2"><label for="otp" class="text-[13px] font-semibold">{{ __('İki adımlı doğrulama kodu') }}</label>
                        <input id="otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-np-digits="6" class="np-input font-mono text-lg tracking-[6px]">
                        @error('otp')<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">{{ $message }}</p>@enderror</div>
                @endif

                <div class="mt-6 flex justify-end gap-2.5">
                    <button type="button" wire:click="cancel" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="confirm" wire:loading.attr="disabled" class="np-btn np-btn-primary" @if ($tone === 'success') style="background:var(--success)" @endif>
                        <span wire:loading.remove wire:target="confirm">{{ $mc }}</span><span wire:loading wire:target="confirm">{{ __('Çalışıyor…') }}</span>
                    </button>
                </div>
            </div>
        </div>
    @endif

    {{-- Yeni parola: bir kez gösterilir --}}
    @if ($revealed)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" wire:key="acct-reveal">
            <div role="dialog" aria-modal="true" aria-labelledby="rv-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--success-soft);color:var(--success)"><x-icon name="key" :size="24" /></div>
                <h2 id="rv-title" class="mb-2 mt-4 text-xl font-bold">{{ __('Yeni SFTP parolası') }}</h2>
                <p class="text-sm leading-relaxed np-muted">{{ __('Bu pencere kapandıktan sonra parola bir daha gösterilemez. Müşteriye güvenli bir kanaldan ilet.') }}</p>
                <x-copy-field label="Kullanıcı" :value="$revealed['username']" class="mt-4" />
                <x-copy-field label="Parola" :value="$revealed['password']" class="mt-3" />
                <div class="mt-6 flex justify-end"><button type="button" wire:click="closeReveal" class="np-btn np-btn-primary">{{ __('Kaydettim, kapat') }}</button></div>
            </div>
        </div>
    @endif
</div>
