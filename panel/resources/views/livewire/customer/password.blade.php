@php $err = fn ($k) => $errors->has($k) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($k)).'</p>' : ''; @endphp
<div class="flex flex-col gap-6">
    <section class="np-rise">
        <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ __('Parola ve güvenlik') }}</h1>
        <p class="mt-1.5 max-w-[720px] text-[15px] np-muted">{{ __('Panel girişi ve SFTP aynı parolayı kullanır; buradan değiştirince ikisi birlikte değişir.') }}</p>
    </section>
    <form wire:submit="save" class="np-card np-rise flex max-w-[560px] flex-col gap-4 !p-6">
        @unless (session()->has('np_impersonator'))
            <div class="flex flex-col gap-2"><label for="p-cur" class="text-[13px] font-semibold">{{ __('Mevcut parola') }}</label>
                <input id="p-cur" type="password" wire:model="current" class="np-input" autocomplete="current-password">{!! $err('current') !!}</div>
        @endunless
        <div class="flex flex-col gap-2"><label for="p-new" class="text-[13px] font-semibold">{{ __('Yeni parola') }}</label>
            <input id="p-new" type="password" wire:model="password" class="np-input" autocomplete="new-password">
            <p class="text-[12px] np-muted">{{ \App\Support\PasswordPolicy::describe('customer') }} {{ __('Kullanıcı adını ya da alan adını içeremez.') }}</p>{!! $err('password') !!}</div>
        <div class="flex flex-col gap-2"><label for="p-rep" class="text-[13px] font-semibold">{{ __('Yeni parola (tekrar)') }}</label>
            <input id="p-rep" type="password" wire:model="password_confirmation" class="np-input" autocomplete="new-password"></div>
        <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Parolayı değiştir') }}</button></div>
    </form>

    {{-- iki aşamalı doğrulama (karar #95) --}}
    <section class="np-card np-rise flex max-w-[560px] flex-col gap-4 !p-6">
        <div class="flex items-start gap-3">
            <span class="grid h-10 w-10 shrink-0 place-items-center rounded-xl" style="background:{{ $tfaOn ? 'var(--success-soft)' : 'var(--surface-2)' }};color:{{ $tfaOn ? 'var(--success)' : 'inherit' }}"><x-icon name="shield" :size="18" /></span>
            <div class="min-w-0 flex-1">
                <h2 class="text-[16px] font-bold">{{ __('İki aşamalı doğrulama') }}</h2>
                <p class="mt-0.5 text-[13px] np-muted">{{ $tfaOn ? __('Açık. Girişte parolanın yanında telefonundaki kod da sorulur. Kalan kurtarma kodu: :n', ['n' => $left]) : __('Parolan ele geçse bile hesabına girilemesin: girişte telefonundaki kimlik doğrulama uygulaması (Google Authenticator, Microsoft Authenticator vb.) bir kod da ister.') }}</p>
            </div>
        </div>

        @if ($codes)
            <div class="rounded-xl p-4" style="background:var(--surface-2)">
                <p class="text-[13px] font-semibold">{{ __('Kurtarma kodların') }}</p>
                <p class="mt-1 text-[12px] np-muted">{{ __('Telefonunu kaybedersen bu kodlarla girersin; her biri bir kez kullanılır. Güvenli bir yere kaydet — bu ekran bir daha gösterilmez.') }}</p>
                <div class="mt-3 grid grid-cols-2 gap-1.5 font-mono text-[14px]">@foreach ($codes as $c)<span>{{ $c }}</span>@endforeach</div>
                <div class="mt-3 flex gap-2" x-data>
                    <button type="button" class="np-btn !py-1.5 text-[13px]" data-v="{{ implode("\n", $codes) }}" x-on:click="navigator.clipboard.writeText($el.dataset.v).then(() => $dispatch('toast', { type: 'ok', message: @js(__('Kopyalandı.')) }))">{{ __('Kopyala') }}</button>
                    <button type="button" class="np-btn !py-1.5 text-[13px]" wire:click="$set('codes', [])">{{ __('Kaydettim') }}</button>
                </div>
            </div>
        @endif

        @if ($impersonating)
            <p class="text-[13px] np-muted">{{ __('Yönetici olarak girildiğinde iki aşamalı doğrulama değiştirilemez; müşteri kendisi yapmalı.') }}</p>
        @elseif ($tfaSetup)
            <ol class="flex list-decimal flex-col gap-1 pl-5 text-[13px]">
                <li>{{ __('Kimlik doğrulama uygulamasıyla aşağıdaki kodu tara (ya da anahtarı elle gir).') }}</li>
                <li>{{ __('Uygulamanın gösterdiği 6 haneli kodu yaz ve onayla.') }}</li>
            </ol>
            <div class="flex flex-wrap items-center gap-5">
                <div class="rounded-xl bg-white p-2">{!! $qr !!}</div>
                <div class="min-w-0 flex-1"><p class="text-[12px] np-muted">{{ __('Anahtar') }}</p><p class="break-all font-mono text-[14px] font-semibold">{{ trim(chunk_split($secret, 4, ' ')) }}</p></div>
            </div>
            <form wire:submit="confirm2fa" class="flex flex-col gap-2">
                <input wire:model="code" inputmode="numeric" autocomplete="one-time-code" maxlength="7" class="np-input font-mono text-lg tracking-[6px]" placeholder="000000" aria-label="{{ __('Doğrulama kodu') }}">{!! $err('code') !!}
                <div class="flex justify-end gap-2"><button type="button" wire:click="cancel2fa" class="np-btn">{{ __('Vazgeç') }}</button><button type="submit" class="np-btn np-btn-primary">{{ __('Onayla ve aç') }}</button></div>
            </form>
        @elseif ($tfaOn)
            <form wire:submit="disable2fa" class="flex flex-col gap-2">
                <label for="t-code" class="text-[13px] font-semibold">{{ __('Değişiklik için uygulamadaki kodu ya da bir kurtarma kodunu gir') }}</label>
                <input id="t-code" wire:model="code" autocomplete="one-time-code" class="np-input font-mono" placeholder="000000">{!! $err('code') !!}
                <div class="flex flex-wrap justify-end gap-2">
                    <button type="button" wire:click="regenCodes" class="np-btn">{{ __('Yeni kurtarma kodları') }}</button>
                    <button type="submit" class="np-btn">{{ __('Kapat') }}</button>
                </div>
            </form>
        @else
            <div class="flex justify-end"><button type="button" wire:click="start2fa" class="np-btn np-btn-primary">{{ __('Aç') }}</button></div>
        @endif
    </section>
    {{-- oturumlar ve son girişler (karar #104) --}}
    <section class="np-card np-rise flex max-w-[760px] flex-col gap-4 !p-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-[16px] font-bold">{{ __('Açık oturumlar') }}</h2>
            @if (count($sessions) > 1)<button type="button" wire:click="$set('askSessions', true)" class="np-btn !py-2 text-[13px]">{{ __('Diğer oturumları kapat') }}</button>@endif
        </div>
        <ul class="flex flex-col gap-2 text-sm">
            @foreach ($sessions as $s)
                <li class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold">{{ $s['device'] }}</span><span class="font-mono text-[12px] np-muted">{{ $s['ip'] }}</span>
                    <span class="text-[12px] np-muted">· {{ \Illuminate\Support\Carbon::createFromTimestamp($s['last'])->diffForHumans() }}</span>
                    @if ($s['current'])<span class="np-badge" style="background:var(--success-soft);color:var(--success)">{{ __('bu oturum') }}</span>@endif
                    @if ($s['admin'])<span class="np-badge" style="background:var(--surface-2)">{{ __('hizmet sağlayıcın') }}</span>@endif
                </li>
            @endforeach
        </ul>
        <h2 class="mt-2 text-[16px] font-bold">{{ __('Son girişler') }}</h2>
        <ul class="flex flex-col gap-2 text-sm">
            @forelse ($logins as $l)
                <li class="flex flex-wrap items-center gap-2">
                    <span class="np-badge" style="{{ $l['result'] === 'ok' ? 'background:var(--success-soft);color:var(--success)' : 'background:var(--accent-soft);color:var(--accent-text)' }}">{{ $l['result'] === 'ok' ? __('Başarılı') : ($l['result'] === '2fa_failed' ? __('Hatalı doğrulama kodu') : __('Hatalı parola')) }}</span>
                    <span>{{ \Illuminate\Support\Carbon::parse($l['at'])->timezone(config('app.timezone'))->translatedFormat('j M Y H:i') }}</span>
                    <span class="font-mono text-[12px] np-muted">{{ $l['ip'] }}</span><span class="text-[12px] np-muted">{{ $l['device'] }}</span>
                    @if ($l['new'])<span class="np-badge" style="background:var(--surface-2)">{{ __('yeni cihaz') }}</span>@endif
                </li>
            @empty
                <li class="np-muted">{{ __('Kayıt yok') }}</li>
            @endforelse
        </ul>
        <p class="text-[12px] np-muted">{{ __('Tanımadığın bir giriş görürsen hemen parolanı değiştir ve diğer oturumları kapat.') }}</p>
    </section>

    @if ($askSessions)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[14vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.set('askSessions', false)" wire:key="m-sess">
            <div role="dialog" aria-modal="true" aria-labelledby="ses-title" class="np-rise w-full max-w-[440px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                <h2 id="ses-title" class="text-xl font-bold">{{ __('Diğer oturumları kapat') }}</h2>
                <p class="mt-2 text-sm np-muted">{{ __('Bu tarayıcı dışındaki tüm oturumların kapanır; o cihazlarda yeniden giriş gerekir.') }}</p>
                <div class="mt-6 flex justify-end gap-2">
                    <button type="button" wire:click="$set('askSessions', false)" class="np-btn">{{ __('Vazgeç') }}</button>
                    <button type="button" wire:click="closeOthers" class="np-btn np-btn-primary">{{ __('Kapat') }}</button>
                </div>
            </div>
        </div>
    @endif
</div>
