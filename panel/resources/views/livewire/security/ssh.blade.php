@php
    $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : '';
    $pd = $st['pending'] ?? null;
    $cur = $st['settings'] ?? [];
    $roots = [
        'yes' => [__('Parola ya da anahtarla'), __('Varsayılan. En az korumalı seçenek.')],
        'prohibit-password' => [__('Yalnızca SSH anahtarıyla'), __('Root parolası bilinse bile giriş yapılamaz. Önerilen.')],
        'no' => [__('Kapalı'), __('Root ile doğrudan girilemez; wheel grubundaki bir kullanıcıyla girip sudo kullanılır.')],
    ];
@endphp
<div class="flex flex-col gap-6" @if ($pd) wire:poll.5s="poll" @endif>
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('SSH ayarları') }}</h1>
        <p class="mt-1.5 max-w-[780px] text-[15px] np-muted">{{ __('Sunucuya SSH ile nasıl girileceğini belirle. Değişiklikler önce denemeye açılır: yeni bir bağlantıyla girebildiğini gördükten sonra onaylarsın; 3 dakika içinde onaylamazsan eski ayarlara kendiliğinden dönülür. Hesapların SFTP girişi bu ayarlardan etkilenmez.') }}</p>
    </section>

    @if ($error)
        <div class="np-card flex items-center gap-3" role="alert" style="border-color:var(--accent)"><span style="color:var(--accent-text)"><x-icon name="alert" :size="22" /></span><div class="text-sm">{{ $error }}</div></div>
    @endif

    @if ($pd)
        @php $left = max(0, \Illuminate\Support\Carbon::parse($pd['deadline'])->getTimestamp() - time()); @endphp
        <section class="np-card np-rise flex flex-col gap-4 !p-6" style="border-color:var(--warning)" role="alert"
            x-data="{ s: {{ $left }}, init() { setInterval(() => { if (this.s > 0) this.s-- }, 1000) } }">
            <div class="flex items-start gap-3">
                <span class="grid h-11 w-11 shrink-0 place-items-center rounded-xl" style="background:var(--warning-soft);color:var(--warning)"><x-icon name="clock" :size="20" /></span>
                <div class="min-w-0 flex-1">
                    <h2 class="text-lg font-bold">{{ __('Yeni SSH ayarları deneniyor') }}</h2>
                    <p class="mt-1 text-sm np-muted">{{ __('Bu oturumu kapatmadan yeni bir terminal aç ve aşağıdaki komutla girmeyi dene. Girebiliyorsan onayla.') }}</p>
                    <div class="mt-3 rounded-xl px-4 py-3 font-mono text-[14px]" style="background:var(--surface-2)">ssh -p {{ $pd['next']['port'] }} root@{{ $serverIp }}</div>
                    <div class="mt-2 text-[13px] np-muted">
                        @if ($pd['next']['port'] !== $pd['prev']['port']){{ __('Eski port (:p) onaylayana kadar açık kalır.', ['p' => $pd['prev']['port']]) }} @endif
                        <span x-text="'{{ __('Kalan süre') }}: ' + Math.floor(s / 60) + ':' + String(s % 60).padStart(2, '0')"></span>
                    </div>
                </div>
            </div>
            <div class="flex flex-wrap justify-end gap-2.5">
                <button type="button" wire:click="revert" wire:loading.attr="disabled" class="np-btn">{{ __('Geri al') }}</button>
                <button type="button" wire:click="confirm" wire:loading.attr="disabled" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="key" :size="16" /><span wire:loading.remove wire:target="confirm">{{ __('Girebiliyorum, onayla') }}</span><span wire:loading wire:target="confirm">{{ __('Uygulanıyor…') }}</span></button>
            </div>
        </section>
    @endif

    <form wire:submit="ask" class="np-card np-rise flex flex-col gap-5 !p-6">
        <div class="flex flex-col gap-2 sm:max-w-[240px]">
            <label for="ssh-port" class="text-[13px] font-semibold">{{ __('SSH portu') }}</label>
            <input id="ssh-port" type="number" min="1" max="65535" wire:model="port" value="{{ $port }}" class="np-input font-mono" @disabled($pd)>
            <p class="text-[12px] np-muted">{{ __('22 dışında bir port, otomatik taramaları büyük ölçüde azaltır (ör. 2222, 22022). SELinux ve güvenlik duvarı kendiliğinden ayarlanır.') }}</p>
            {!! $err('port') !!}
        </div>

        <fieldset class="flex flex-col gap-2">
            <legend class="mb-2 text-[13px] font-semibold">{{ __('Root girişi') }}</legend>
            @foreach ($roots as $v => [$l, $d])
                @php $dis = $pd || ($v === 'prohibit-password' && ! ($st['root_has_key'] ?? false)) || ($v === 'no' && empty($st['wheel'])); @endphp
                <label class="flex cursor-pointer items-start gap-3 rounded-xl border px-4 py-3 {{ $dis ? 'opacity-55' : '' }}" style="border-color:{{ $rootLogin === $v ? 'var(--text)' : 'var(--border)' }}">
                    <input type="radio" wire:model.live="rootLogin" value="{{ $v }}" class="mt-1" @checked($rootLogin === $v) @disabled($dis)>
                    <span><span class="block text-sm font-semibold">{{ $l }}</span><span class="block text-[13px] np-muted">{{ $d }}
                        @if ($v === 'prohibit-password' && ! ($st['root_has_key'] ?? false)) {{ __('Root için kayıtlı anahtar yok.') }}@endif
                        @if ($v === 'no' && empty($st['wheel'])) {{ __('wheel grubunda kullanıcı yok.') }}@endif</span></span>
                </label>
            @endforeach
        </fieldset>

        <label class="flex cursor-pointer items-start gap-3">
            <input type="checkbox" wire:model.live="passwordAuth" class="mt-1" @checked($passwordAuth) @disabled($pd)>
            <span><span class="block text-sm font-semibold">{{ __('Parolayla giriş') }}</span>
                <span class="block text-[13px] np-muted">{{ __('Kapatılırsa yönetici kullanıcılar yalnızca SSH anahtarıyla girer. Hesapların SFTP girişi parolayla çalışmaya devam eder.') }}</span></span>
        </label>

        @unless ($pd)
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary">{{ __('Uygula…') }}</button></div>
        @endunless
    </form>

    <section class="np-card np-rise flex flex-col gap-4 !p-6">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-[15px] font-bold">{{ __('Root SSH anahtarları') }}</h2>
                <p class="mt-1 max-w-[640px] text-[13px] np-muted">{{ __('Bu anahtarlarla root olarak parolasız girilir. Bilgisayarındaki açık anahtarı yapıştırabilir ya da burada yeni bir anahtar çifti üretip PuTTY (.ppk) veya OpenSSH dosyası olarak indirebilirsin.') }}</p>
            </div>
            <div class="flex flex-wrap gap-2">
                <button type="button" wire:click="openKey('add')" class="np-btn inline-flex items-center gap-2"><x-icon name="plus" :size="16" />{{ __('Anahtar ekle') }}</button>
                <button type="button" wire:click="openKey('generate')" class="np-btn np-btn-primary inline-flex items-center gap-2"><x-icon name="key" :size="16" />{{ __('Yeni anahtar üret') }}</button>
            </div>
        </div>
        <div class="flex flex-col gap-2">
            @forelse ($keys as $i => $k)
                <div wire:key="sk-{{ $k['fingerprint'] }}" class="flex flex-wrap items-center gap-3 rounded-xl border px-4 py-3" style="border-color:var(--border)">
                    <span class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--surface-2)"><x-icon name="key" :size="16" /></span>
                    <div class="min-w-0 flex-1">
                        <div class="font-semibold">{{ $k['comment'] !== '' ? $k['comment'] : __('(açıklamasız)') }} <span class="np-badge ml-1" style="background:var(--surface-2)">{{ $k['type'] }}@if ($k['bits'] ?? 0) · {{ $k['bits'] }}@endif</span>@if ($k['options'])<span class="np-badge np-badge-warn ml-1">{{ __('seçenekli') }}</span>@endif</div>
                        <div class="truncate font-mono text-[12px] np-muted">{{ $k['fingerprint'] }}</div>
                    </div>
                    <button type="button" wire:click="openKey('remove', {{ $i }})" class="grid h-9 w-9 place-items-center rounded-xl" style="background:var(--accent-soft);color:var(--accent-text)" aria-label="{{ __(':k anahtarını sil', ['k' => $k['comment'] ?: $k['fingerprint']]) }}" title="{{ __('Sil') }}"><x-icon name="trash" :size="16" /></button>
                </div>
            @empty
                <div class="rounded-xl border px-4 py-6 text-center text-sm np-muted" style="border-color:var(--border)">{{ __('Root için kayıtlı SSH anahtarı yok.') }}</div>
            @endforelse
        </div>
    </section>

    <section class="np-card np-rise flex flex-col gap-4 !p-6">
        <div>
            <h2 class="text-[15px] font-bold">{{ __('Kaba kuvvet koruması') }}</h2>
            <p class="mt-1 text-[13px] np-muted">{{ __('Bir IP adresinin SSH portuna dakikada açabileceği yeni bağlantı sayısı. Aşan bağlantılar düşürülür; beyaz listedeki adresler muaftır. SFTP programları birkaç bağlantı birden açabildiği için 10 iyi bir başlangıçtır.') }}</p>
        </div>
        <div class="flex flex-wrap items-end gap-3">
            <div class="flex flex-col gap-2"><label for="ssh-rate" class="text-[13px] font-semibold">{{ __('Dakikada en fazla') }}</label>
                <select id="ssh-rate" wire:model="rate" class="np-input w-[180px]">@foreach (\App\Livewire\Security\Ssh::RATES as $v => $l)<option value="{{ $v }}" @selected($rate === $v)>{{ $v ? __(':n bağlantı', ['n' => $l]) : __($l) }}</option>@endforeach</select></div>
            <button type="button" wire:click="saveRate" wire:loading.attr="disabled" class="np-btn">{{ __('Kaydet') }}</button>
        </div>
    </section>

    @if ($confirmModal)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('confirmModal', false)" wire:key="ssh-confirm">
            <form wire:submit="apply" role="dialog" aria-modal="true" aria-labelledby="sc-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--warning-soft);color:var(--warning)"><x-icon name="terminal" :size="24" /></div>
                <h2 id="sc-title" class="mb-2 mt-4 text-xl font-bold">{{ __('SSH ayarları değiştirilsin mi?') }}</h2>
                <ul class="mt-2 flex flex-col gap-1 text-sm">
                    @if ((int) ($cur['port'] ?? 22) !== $port)<li>{{ __('Port') }}: <span class="font-mono">{{ $cur['port'] ?? 22 }}</span> → <span class="font-mono font-semibold">{{ $port }}</span></li>@endif
                    @if (($cur['root_login'] ?? '') !== $rootLogin)<li>{{ __('Root girişi') }}: <span class="font-semibold">{{ $roots[$rootLogin][0] }}</span></li>@endif
                    @if ((bool) ($cur['password_auth'] ?? true) !== $passwordAuth)<li>{{ __('Parolayla giriş') }}: <span class="font-semibold">{{ $passwordAuth ? __('açık') : __('kapalı') }}</span></li>@endif
                </ul>
                <p class="mt-3 text-sm np-muted">{{ __('Ayarlar hemen uygulanır ve 3 dakika boyunca denemede kalır. Açık SSH oturumların kapanmaz.') }}</p>
                <div class="mt-4 flex flex-col gap-2"><label for="sc-otp" class="text-[13px] font-semibold">{{ __('İki adımlı doğrulama kodu') }}</label>
                    <input id="sc-otp" wire:model="otp" inputmode="numeric" autocomplete="one-time-code" maxlength="7" x-on:input="$el.value = $el.value.replace(/\D/g, '').slice(0, 6)" class="np-input font-mono text-lg tracking-[6px]" autofocus>{!! $err('otp') !!}</div>
                <div class="mt-6 flex justify-end gap-2.5">
                    <button type="button" wire:click="$set('confirmModal', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="apply"><span wire:loading.remove wire:target="apply">{{ __('Uygula') }}</span><span wire:loading wire:target="apply">{{ __('Uygulanıyor…') }}</span></button>
                </div>
            </form>
        </div>
    @endif
    @if ($keyModal)
        <div class="fixed inset-0 z-50 flex items-end justify-center overflow-y-auto p-4 sm:items-start sm:pt-[8vh]" style="background:var(--scrim)" @if ($keyModal !== 'reveal') x-data x-on:keydown.escape.window="$wire.closeKey()" @endif wire:key="sk-{{ $keyModal }}">
            <form wire:submit="saveKey" role="dialog" aria-modal="true" aria-labelledby="sk-title" class="np-rise w-full max-w-[560px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($keyModal === 'add')
                    <h2 id="sk-title" class="text-xl font-bold">{{ __('SSH anahtarı ekle') }}</h2>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="flex flex-col gap-2"><label for="sk-text" class="text-[13px] font-semibold">{{ __('Açık anahtar') }}</label>
                            <textarea id="sk-text" wire:model="keyText" rows="4" class="np-input font-mono text-[12px]" placeholder="ssh-ed25519 AAAAC3Nza… ad@bilgisayar" spellcheck="false" autofocus></textarea>
                            <p class="text-[12px] np-muted">{{ __('OpenSSH satırı (ssh-ed25519 / ssh-rsa / ecdsa…) ya da PuTTYgen\'in "Public key" kutusundaki metin. Özel anahtarı (.ppk, id_ed25519) yapıştırma.') }}</p>
                            {!! $err('keyText') !!}</div>
                        <div class="flex flex-col gap-2"><label for="sk-c" class="text-[13px] font-semibold">{{ __('Açıklama') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                            <input id="sk-c" wire:model="keyComment" class="np-input" maxlength="64" placeholder="{{ __('ör. ofis bilgisayarı') }}">{!! $err('keyComment') !!}</div>
                        <div class="flex flex-col gap-2"><label for="sk-otp" class="text-[13px] font-semibold">{{ __('Doğrulama kodu') }}</label>
                            <input id="sk-otp" wire:model="keyOtp" class="np-input max-w-[200px] font-mono tracking-[0.3em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000">{!! $err('keyOtp') !!}</div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="closeKey" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="saveKey">{{ __('Ekle') }}</button></div>
                @elseif ($keyModal === 'generate')
                    <h2 id="sk-title" class="text-xl font-bold">{{ __('Yeni SSH anahtarı üret') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Sunucuda yeni bir Ed25519 anahtar çifti üretilir, açık anahtar root\'a eklenir. Özel anahtar yalnızca bir kez gösterilir ve sunucuda saklanmaz; indirip güvenli bir yerde tut.') }}</p>
                    <div class="mt-5 flex flex-col gap-4">
                        <div class="flex flex-col gap-2"><label for="sk-gc" class="text-[13px] font-semibold">{{ __('Açıklama') }} <span class="font-normal np-muted">{{ __('(isteğe bağlı)') }}</span></label>
                            <input id="sk-gc" wire:model="keyComment" class="np-input" maxlength="64" placeholder="{{ __('ör. ofis bilgisayarı') }}" autofocus>{!! $err('keyComment') !!}</div>
                        <div class="flex flex-col gap-2"><label for="sk-gotp" class="text-[13px] font-semibold">{{ __('Doğrulama kodu') }}</label>
                            <input id="sk-gotp" wire:model="keyOtp" class="np-input max-w-[200px] font-mono tracking-[0.3em]" inputmode="numeric" autocomplete="one-time-code" maxlength="6" placeholder="000000">{!! $err('keyOtp') !!}</div>
                    </div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="closeKey" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="saveKey"><span wire:loading.remove wire:target="saveKey">{{ __('Üret') }}</span><span wire:loading wire:target="saveKey">{{ __('Çalışıyor…') }}</span></button></div>
                @elseif ($keyModal === 'reveal' && $revealed)
                    <div x-data="{ got: false, dl(name, txt) { const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([txt], { type: 'application/octet-stream' })); a.download = name; document.body.appendChild(a); a.click(); a.remove(); this.got = true } }">
                        <div class="grid h-12 w-12 place-items-center rounded-[14px]" style="background:var(--success-soft);color:var(--success)"><x-icon name="key" :size="24" /></div>
                        <h2 id="sk-title" class="mb-2 mt-4 text-xl font-bold">{{ __('Anahtar hazır') }}</h2>
                        <p class="text-sm np-muted">{{ __('Özel anahtarı şimdi indir; bu pencere kapanınca bir daha gösterilemez. Anahtarı kaybedersen buradan silip yenisini üretirsin.') }}</p>
                        <div class="mt-4 grid gap-2.5 sm:grid-cols-2">
                            <button type="button" class="np-btn np-btn-primary inline-flex items-center justify-center gap-2" x-on:click="dl(@js($revealed['name'].'.ppk'), @js($revealed['ppk']))"><x-icon name="external" :size="16" />{{ __('PuTTY için (.ppk)') }}</button>
                            <button type="button" class="np-btn inline-flex items-center justify-center gap-2" x-on:click="dl(@js($revealed['name']), @js($revealed['openssh']))"><x-icon name="external" :size="16" />{{ __('OpenSSH için') }}</button>
                        </div>
                        <div class="mt-4 rounded-xl px-4 py-3 text-[13px]" style="background:var(--surface-2)">
                            <div class="font-semibold">{{ __('PuTTY ile bağlanmak') }}</div>
                            <div class="mt-1 np-muted">{{ __('Session: Host Name = :h, Port = :p · Connection → SSH → Auth → Credentials: indirdiğin .ppk dosyası · Connection → Data: Auto-login username = root', ['h' => $serverIp, 'p' => $st['settings']['port'] ?? 22]) }}</div>
                            <div class="mt-2 font-semibold">{{ __('Terminalden') }}</div>
                            <div class="mt-1 font-mono np-muted">ssh -i {{ $revealed['name'] }} -p {{ $st['settings']['port'] ?? 22 }} root@{{ $serverIp }}</div>
                        </div>
                        <div class="mt-3 font-mono text-[12px] np-muted">{{ $revealed['fingerprint'] }}</div>
                        <div class="mt-6 flex justify-end"><button type="button" wire:click="closeKey" class="np-btn" x-bind:class="got && 'np-btn-primary'">{{ __('İndirdim, kapat') }}</button></div>
                    </div>
                @elseif ($keyModal === 'remove' && $keyTarget)
                    <h2 id="sk-title" class="text-xl font-bold">{{ __('Anahtar silinsin mi?') }}</h2>
                    <p class="mt-2 text-sm np-muted">{!! \App\Support\Locale::html(':k anahtarıyla artık root olarak girilemez. Açık oturumlar kapanmaz.', ['k' => '<span class="font-semibold" style="color:var(--text)">'.e($keyTarget['comment'] ?: $keyTarget['fingerprint']).'</span>']) !!}</p>
                    {!! $err('keyOtp') !!}
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="closeKey" class="np-btn">{{ __('Vazgeç') }}</button>
                        <button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled" wire:target="saveKey">{{ __('Sil') }}</button></div>
                @endif
            </form>
        </div>
    @endif
</div>
