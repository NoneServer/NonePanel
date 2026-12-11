@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $open = $listening === '0.0.0.0';
@endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center justify-between gap-4">
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Uzaktan erişim') }}</h1>
            <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Bir veritabanı kullanıcısının başka bir bilgisayardan (ör. masaüstü SQL aracı, başka bir sunucu) bağlanmasına izin ver. İzin yalnızca yazdığın IP ya da ağ için açılır; güvenlik duvarı diğer herkesi engeller.') }}</p>
        </div>
        <button type="button" wire:click="open('add')" class="np-btn np-btn-primary inline-flex items-center gap-2" @disabled($accounts->isEmpty())><x-icon name="plus" :size="18" />{{ __('İzin ekle') }}</button>
    </section>

    <section class="np-card flex flex-wrap items-center gap-3 !py-4">
        <span class="grid h-10 w-10 place-items-center rounded-xl" style="background:{{ $open ? 'var(--warning-soft)' : 'var(--success-soft)' }};color:{{ $open ? 'var(--warning)' : 'var(--success)' }}"><x-icon name="shield" :size="19" /></span>
        <div class="min-w-0 flex-1 text-sm">
            @if ($open)
                <div class="font-semibold">{{ __('MariaDB dışarıdan bağlantı kabul ediyor (3306)') }}</div>
                <div class="np-muted">{{ __('Yalnızca aşağıdaki adreslere izin var. Son izni kaldırınca MariaDB yeniden yalnızca sunucunun içinden erişilebilir olur.') }}</div>
            @else
                <div class="font-semibold">{{ __('MariaDB yalnızca sunucunun içinden erişilebilir') }}</div>
                <div class="np-muted">{{ __('İlk izni eklediğinde MariaDB dışarıdan bağlantı kabul etmeye başlar (kısa bir yeniden başlatma olur).') }}</div>
            @endif
        </div>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    <section class="flex flex-col gap-3">
        @forelse ($rules as $i => $r)
            <article wire:key="rm-{{ $r['user'] }}-{{ $r['source'] }}" class="np-card np-rise grid items-center gap-4 !p-5 md:grid-cols-[minmax(0,1fr)_auto]">
                <div class="min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-mono font-bold">{{ $r['user'] }}</span><span class="np-muted">←</span>
                        @if ($r['anywhere'] ?? false)<span class="np-badge np-badge-accent inline-flex items-center gap-1"><x-icon name="globe" :size="12" />{{ __('her yerden') }}</span>@else<span class="font-mono font-semibold">{{ $r['source'] }}</span>@endif
                        @if ($r['expires'] ?? null)<span class="np-badge np-badge-warn inline-flex items-center gap-1"><x-icon name="clock" :size="12" />{{ __(':t kapanacak', ['t' => \Illuminate\Support\Carbon::parse($r['expires'])->diffForHumans()]) }}</span>@endif
                        @unless ($r['present'])<span class="np-badge np-badge-accent" title="{{ __('Kayıtlı ama MariaDB\'de bu kullanıcı kopyası yok; izni kaldırıp yeniden ekle.') }}">{{ __('sunucuda yok') }}</span>@endunless
                    </div>
                    <div class="mt-1 flex flex-wrap gap-x-3 text-[13px] np-muted">
                        <span>{{ $accounts[$r['account']]->domain ?? $r['account'] }} ({{ $r['account'] }}) @php [$qu, $ql] = $this->ipQuota($r['account']); @endphp · {{ __('IP izni :u/:l', ['u' => $qu, 'l' => $ql === -1 ? '∞' : $ql]) }}</span>
                        @if ($r['note'] ?? '')<span>{{ $r['note'] }}</span>@endif
                        <span>{{ \Illuminate\Support\Carbon::parse($r['created_at'])->translatedFormat('j M Y') }}</span>
                    </div>
                </div>
                <div class="flex justify-end"><button type="button" wire:click="open('remove', {{ $i }})" class="grid h-10 w-10 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':s kaldır', ['s' => $r['user'].' ← '.$r['source']]) }}" title="{{ __('Kaldır') }}"><x-icon name="trash" :size="17" /></button></div>
            </article>
        @empty
            <div class="np-card flex flex-col items-center gap-2 py-12 text-center">
                <span class="np-muted"><x-icon name="shield" :size="32" /></span>
                <h2 class="text-lg font-bold">{{ __('Uzaktan erişim izni yok') }}</h2>
                <p class="max-w-[520px] text-sm np-muted">{{ __('Siteler veritabanına sunucunun içinden bağlandığı için çoğu zaman gerekmez. Yalnızca dışarıdan bağlanman gerekiyorsa ekle.') }}</p>
            </div>
        @endforelse
    </section>

    @if ($modal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[10vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.close()" wire:key="rem-{{ $modal }}">
            <form wire:submit="save" role="dialog" aria-modal="true" aria-labelledby="rem-title" class="np-rise w-full max-w-[540px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($modal === 'add')
                    <h2 id="rem-title" class="text-xl font-bold">{{ __('Uzaktan erişim izni ekle') }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="grid gap-3 sm:grid-cols-2">
                            <div class="flex flex-col gap-2"><label for="re-acc" class="text-[13px] font-semibold">{{ __('Hesap') }}</label>
                                <select id="re-acc" wire:model.live="mAccount" class="np-input">@foreach ($accounts as $a)<option value="{{ $a->username }}" @selected($mAccount === $a->username)>{{ $a->domain }} ({{ $a->username }})</option>@endforeach</select></div>
                            <div class="flex flex-col gap-2"><label for="re-user" class="text-[13px] font-semibold">{{ __('Veritabanı kullanıcısı') }}</label>
                                @if ($users)
                                    <select id="re-user" wire:model="mUser" class="np-input font-mono">@foreach ($users as $u)<option value="{{ $u }}" @selected($mUser === $u)>{{ $u }}</option>@endforeach</select>
                                @else
                                    <div class="np-input flex items-center text-sm np-muted">{{ __('Bu hesapta kullanıcı yok') }}</div>
                                @endif
                                {!! $err('mUser') !!}</div>
                        </div>
                        <div class="flex flex-col gap-2">
                            <span class="text-[13px] font-semibold">{{ __('Nereden bağlanabilsin?') }}</span>
                            <div class="flex gap-1.5 rounded-[14px] border p-1" style="background:var(--surface);border-color:var(--border)" role="radiogroup">
                                <label class="flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-[10px] px-3 py-2 text-sm font-semibold" style="{{ $mMode === 'ip' ? 'background:var(--surface-2)' : '' }}"><input type="radio" wire:model.live="mMode" value="ip" class="sr-only">{{ __('Belirli IP ya da ağ') }}</label>
                                <label class="flex flex-1 cursor-pointer items-center justify-center gap-2 rounded-[10px] px-3 py-2 text-sm font-semibold" style="{{ $mMode === 'anywhere' ? 'background:var(--accent-soft);color:var(--accent-text)' : '' }}"><input type="radio" wire:model.live="mMode" value="anywhere" class="sr-only"><x-icon name="globe" :size="15" />{{ __('Her yerden') }}</label>
                            </div>
                        </div>
                        @if ($mMode === 'ip')
                            @php [$qu, $ql] = $mAccount ? $this->ipQuota($mAccount) : [0, 0]; @endphp
                            <div class="flex flex-col gap-2"><label for="re-src" class="text-[13px] font-semibold">{{ __('İzin verilen IP ya da ağ') }} <span class="font-normal np-muted">· {{ __('bu hesapta :u/:l kullanılıyor', ['u' => $qu, 'l' => $ql === -1 ? '∞' : $ql]) }}</span></label>
                                <input id="re-src" wire:model="mSource" class="np-input font-mono" placeholder="203.0.113.7 / 203.0.113.0/24" autocomplete="off" spellcheck="false">
                                <p class="text-[12px] np-muted">{{ __('Tek IPv4 adresi ya da ağ (en geniş /8). Bağlanacağın bilgisayarın dış IP\'sini yaz; ev bağlantılarında bu adres zamanla değişebilir. Hesap başına IP sayısı paketten belirlenir.') }}</p>
                                {!! $err('mSource') !!}</div>
                        @else
                            <div class="flex flex-col gap-3 rounded-xl border px-4 py-3.5" style="border-color:var(--accent);background:var(--accent-soft)">
                                <div class="flex items-start gap-2.5 text-[13px]"><span style="color:var(--accent-text)"><x-icon name="alert" :size="18" /></span>
                                    <span>{{ __('3306 portu tüm internete açılır. Botlar birkaç dakika içinde bu kullanıcının parolasını denemeye başlar. Yalnızca gerçekten gerekiyorsa ve tercihen bu iş için ayrı, az yetkili bir kullanıcıyla kullan. IP başına dakikada en fazla 120 yeni bağlantı kabul edilir; kara listedeki adresler zaten engelli.') }}</span></div>
                                <label class="flex cursor-pointer items-start gap-2.5 text-[13px]"><input type="checkbox" wire:model="mNewPassword" class="mt-0.5">
                                    <span><span class="font-semibold">{{ __('Kullanıcıya yeni, güçlü bir parola ver') }}</span> <span class="np-muted">{{ __('(önerilir; eski parolayı kullanan siteler yeni parolayla güncellenmeli)') }}</span></span></label>
                                <label class="flex cursor-pointer items-start gap-2.5 text-[13px]"><input type="checkbox" wire:model="mAck" class="mt-0.5"><span class="font-semibold">{{ __('Riski anlıyorum, bu kullanıcı her yerden bağlanabilsin') }}</span></label>
                                {!! $err('mAck') !!}
                            </div>
                        @endif
                        <div class="flex flex-col gap-2"><label for="re-h" class="text-[13px] font-semibold">{{ __('Süre') }}</label>
                            <select id="re-h" wire:model="mHours" class="np-input">@foreach (\App\Livewire\Mysql\Remote::DURATIONS as $h => $l)<option value="{{ $h }}" @selected($mHours === $h)>{{ __($l) }}</option>@endforeach</select>
                            <p class="text-[12px] np-muted">{{ __('Süre dolunca izin kendiliğinden kalkar ve açık bağlantılar kapanır.') }}</p></div>
                        <div class="flex flex-col gap-2"><label for="re-note" class="text-[13px] font-semibold">{{ __('Not') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                            <input id="re-note" wire:model="mNote" class="np-input" maxlength="80" placeholder="{{ __('ör. ofis bilgisayarı') }}">{!! $err('mNote') !!}</div>
                        <p class="rounded-xl px-3.5 py-2.5 text-[13px]" style="background:var(--warning-soft)">{{ __('Kullanıcı bu adresten aynı parolayla ve aynı yetkilerle bağlanır; parola ya da yetki değişince bu izin de güncellenir. İlk izinde MariaDB birkaç saniye yeniden başlar.') }}</p>
                        <div class="flex flex-col gap-2"><label for="re-otp" class="text-[13px] font-semibold">{{ __('Doğrulama kodu') }}</label>
                            <input id="re-otp" wire:model="otp" class="np-input max-w-[200px] font-mono tracking-[0.3em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000">{!! $err('otp') !!}</div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save" @disabled(! $users)><span wire:loading.remove wire:target="save">{{ __('İzin ver') }}</span><span wire:loading wire:target="save">{{ __('Uygulanıyor…') }}</span></button></div>
                @elseif ($target)
                    <h2 id="rem-title" class="text-xl font-bold">{{ __('İzin kaldırılsın mı?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{!! \App\Support\Locale::html(':u artık :s adresinden bağlanamaz; açık bağlantıları da kapanır.', ['u' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e($target['user']).'</span>', 's' => '<span class="font-mono font-semibold" style="color:var(--text)">'.e(($target['anywhere'] ?? false) ? __('her yerden') : $target['source']).'</span>']) !!}</p>
                    {!! $err('otp') !!}
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="close" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="save">{{ __('Kaldır') }}</button></div>
                @endif
            </form>
        </div>
    @endif
    @if ($revealed)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" wire:key="rem-reveal">
            <div role="dialog" aria-modal="true" aria-labelledby="rr-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--success-soft);color:var(--success)"><x-icon name="key" :size="24" /></div>
                <h2 id="rr-title" class="mb-2 mt-4 text-xl font-bold">{{ __('Yeni veritabanı parolası') }}</h2>
                <p class="text-sm leading-relaxed np-muted">{{ __('Bu pencere kapandıktan sonra parola bir daha gösterilemez. Bu kullanıcıyı kullanan siteler varsa yapılandırmalarını (ör. wp-config.php) yeni parolayla güncelle.') }}</p>
                <x-copy-field label="Kullanıcı" :value="$revealed['user']" class="mt-4" />
                <x-copy-field label="Parola" :value="$revealed['password']" class="mt-3" />
                <div class="mt-6 flex justify-end"><button type="button" wire:click="$set('revealed', null)" class="np-btn np-btn-primary">{{ __('Kaydettim, kapat') }}</button></div>
            </div>
        </div>
    @endif
</div>
