@php $err = fn ($f) => $errors->has($f) ? '<p class="text-[13px] font-semibold" style="color:var(--accent-text)" role="alert">'.e($errors->first($f)).'</p>' : ''; @endphp
<div class="flex flex-col gap-6">
    <section class="np-rise flex flex-wrap items-center gap-4">
        <div class="grid h-16 w-16 place-items-center rounded-2xl border-2 text-xl font-bold" style="background:var(--ink);color:#fff;border-color:var(--signal)">{{ mb_strtoupper(collect(explode(' ', $user->name))->map(fn ($p) => mb_substr($p, 0, 1))->take(2)->join('')) }}</div>
        <div>
            <h1 class="text-[30px] font-bold tracking-[-0.6px]">{{ $user->name }}</h1>
            <p class="mt-0.5 text-[15px] np-muted">{{ __('Root yönetici') }} · {{ $user->email }}</p>
        </div>
    </section>

    <section class="grid items-start gap-4 lg:grid-cols-2">
        <form wire:submit="saveProfile" class="np-card flex flex-col gap-4">
            <h2 class="text-lg font-bold">{{ __('Bilgiler') }}</h2>
            <div class="flex flex-col gap-2"><label for="pf-name" class="text-[13px] font-semibold">{{ __('Ad') }}</label><input id="pf-name" wire:model="name" value="{{ __($name) }}" class="np-input" autocomplete="name">{!! $err('name') !!}</div>
            <div class="flex flex-col gap-2"><label for="pf-mail" class="text-[13px] font-semibold">{{ __('E-posta') }}</label><input id="pf-mail" type="email" wire:model="email" value="{{ $email }}" class="np-input" autocomplete="email">{!! $err('email') !!}<p class="text-[12px] np-muted">{{ __('Giriş ve bildirimler için.') }}</p></div>
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary">{{ __('Kaydet') }}</button></div>
        </form>

        <form wire:submit="savePassword" class="np-card flex flex-col gap-4">
            <h2 class="text-lg font-bold">{{ __('Parola') }}</h2>
            <div class="flex flex-col gap-2"><label for="pf-cur" class="text-[13px] font-semibold">{{ __('Mevcut parola') }}</label><input id="pf-cur" type="password" wire:model="currentPassword" class="np-input" autocomplete="current-password">{!! $err('currentPassword') !!}</div>
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="flex flex-col gap-2"><label for="pf-new" class="text-[13px] font-semibold">{{ __('Yeni parola') }}</label><input id="pf-new" type="password" wire:model="newPassword" class="np-input" autocomplete="new-password">{!! $err('newPassword') !!}</div>
                <div class="flex flex-col gap-2"><label for="pf-new2" class="text-[13px] font-semibold">{{ __('Yeni parola (tekrar)') }}</label><input id="pf-new2" type="password" wire:model="newPassword_confirmation" class="np-input" autocomplete="new-password"></div>
            </div>
            <p class="text-[12px] np-muted">{{ \App\Support\PasswordPolicy::describe('admin') }} {{ __('Değişince diğer cihazlardaki oturumlar kapanır.') }}</p>
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary">{{ __('Parolayı değiştir') }}</button></div>
        </form>

        <form wire:submit="saveLanguage" class="np-card flex flex-col gap-4 lg:col-span-2">
            <div><h2 class="text-lg font-bold">{{ __('Dil') }}</h2><p class="mt-0.5 text-[13px] np-muted">{{ __('Panelin ve sana gelen bildirim e-postalarının dili.') }}</p></div>
            <div class="grid gap-3 sm:grid-cols-2">
                <div class="flex flex-col gap-2"><label for="p-loc" class="text-[13px] font-semibold">{{ __('Benim dilim') }}</label>
                    <select id="p-loc" wire:model="locale" class="np-input">
                        <option value="" @selected($locale === '')>{{ __('Panelin varsayılanı') }} ({{ \App\Support\Locale::SUPPORTED[$panelLocale] }})</option>
                        @foreach (\App\Support\Locale::SUPPORTED as $c => $n)<option value="{{ $c }}" @selected($locale === $c)>{{ $n }}</option>@endforeach
                    </select></div>
                <div class="flex flex-col gap-2"><label for="p-ploc" class="text-[13px] font-semibold">{{ __('Panelin varsayılan dili') }}</label>
                    <select id="p-ploc" wire:model="panelLocale" class="np-input">
                        @foreach (\App\Support\Locale::SUPPORTED as $c => $n)<option value="{{ $c }}" @selected($panelLocale === $c)>{{ $n }}</option>@endforeach
                    </select>
                    <p class="text-[12px] np-muted">{{ __('Dil seçmemiş yöneticiler, giriş ekranı ve müşterilere giden e-postalar bu dili kullanır.') }}</p></div>
            </div>
            <div class="flex justify-end"><button type="submit" class="np-btn np-btn-primary">{{ __('Kaydet') }}</button></div>
        </form>
        <section class="np-card flex flex-col gap-4">
            <div class="flex items-center gap-3">
                <span class="grid h-11 w-11 place-items-center rounded-[14px]" style="background:var(--success-soft);color:var(--success)"><x-icon name="shield" :size="22" /></span>
                <div><h2 class="text-lg font-bold">{{ __('İki adımlı doğrulama') }}</h2><p class="text-[13px] np-muted">{{ __('Açık · :d tarihinde kuruldu · :n kurtarma kodu kaldı', ['d' => $user->two_factor_confirmed_at?->translatedFormat('j F Y'), 'n' => $recoveryLeft]) }}</p></div>
            </div>
            @if ($recoveryLeft <= 3)<p class="rounded-xl px-3.5 py-2.5 text-[13px]" style="background:var(--warning-soft);color:var(--warning)">{{ __('Kurtarma kodun azaldı; yenilerini üretip güvenli bir yere kaydet.') }}</p>@endif
            <div class="flex flex-wrap gap-2.5">
                <button type="button" wire:click="ask('recovery')" class="np-btn">{{ __('Yeni kurtarma kodları üret') }}</button>
                <button type="button" wire:click="ask('reset2fa')" class="np-btn" style="color:var(--accent-text)">{{ __('Telefonu değiştir (2FA\'yı yeniden kur)') }}</button>
            </div>
        </section>

        <section class="np-card flex flex-col gap-3">
            <div class="flex items-center justify-between gap-3"><h2 class="text-lg font-bold">{{ __('Açık oturumlar') }}</h2>
                @if ($sessions->count() > 1)<button type="button" wire:click="ask('logoutOthers')" class="np-btn !h-9 !px-3 text-[13px]">{{ __('Diğerlerini kapat') }}</button>@endif</div>
            @foreach ($sessions as $s)
                <div class="flex items-center gap-3 rounded-xl px-3.5 py-2.5" style="background:var(--surface-2)" wire:key="ss-{{ $loop->index }}">
                    <div class="min-w-0 flex-1">
                        <div class="text-sm font-semibold">{{ \App\Livewire\Profile::agent($s->user_agent) }} @if ($s->id === $currentId)<span class="np-badge np-badge-ok ml-1">{{ __('bu cihaz') }}</span>@endif</div>
                        <div class="font-mono text-[12px] np-muted">{{ $s->ip_address }} · {{ \Illuminate\Support\Carbon::createFromTimestamp($s->last_activity)->timezone(config('app.timezone'))->diffForHumans() }}</div>
                    </div>
                </div>
            @endforeach
            <p class="text-[12px] np-muted">{{ __('Önceki giriş') }}: {{ $user->previous_login_at?->timezone(config('app.timezone'))->translatedFormat('j F H:i') ?? '—' }} · <span class="font-mono">{{ $user->previous_login_ip ?? '—' }}</span></p>
        </section>
    </section>

    @if ($confirming)
        <div class="fixed inset-0 z-50 flex items-end justify-center p-4 sm:items-start sm:pt-[16vh]" style="background:var(--scrim)" x-data x-on:keydown.escape.window="$wire.cancel()" wire:key="pf-modal">
            <div role="dialog" aria-modal="true" aria-labelledby="pf-title" class="np-rise w-full max-w-[480px] rounded-3xl border p-7" style="background:var(--surface);border-color:var(--border);box-shadow:var(--shadow-modal)" x-trap.noscroll="true">
                @if ($codes)
                    <h2 id="pf-title" class="text-xl font-bold">{{ __('Yeni kurtarma kodların') }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ __('Eski kodlar artık geçersiz. Bunları güvenli bir yere kaydet; bu pencere kapanınca bir daha gösterilmez. Her kod bir kez kullanılır.') }}</p>
                    <div class="mt-4 grid grid-cols-2 gap-2 rounded-xl p-4 font-mono text-sm" style="background:var(--surface-2)">@foreach ($codes as $c)<span>{{ $c }}</span>@endforeach</div>
                    <x-copy-field label="Tümünü kopyala" :value="implode(PHP_EOL, $codes)" class="mt-3" />
                    <div class="mt-6 flex justify-end"><button type="button" wire:click="cancel" class="np-btn np-btn-primary">{{ __('Kaydettim, kapat') }}</button></div>
                @else
                    <h2 id="pf-title" class="text-xl font-bold">{{ ['recovery' => __('Yeni kurtarma kodları'), 'reset2fa' => __('İki adımlı doğrulamayı yeniden kur'), 'logoutOthers' => __('Diğer oturumları kapat')][$confirming] }}</h2>
                    <p class="mt-2 text-sm np-muted">{{ ['recovery' => __('Mevcut kurtarma kodların geçersiz olur.'), 'reset2fa' => __('Mevcut doğrulama uygulaman çalışmayı bırakır; hemen yeni telefonla QR kodunu okutman gerekir. Kurulum bitene kadar panel kullanılamaz.'), 'logoutOthers' => __('Bu cihaz dışındaki tüm oturumlar kapanır.')][$confirming] }}</p>
                    <div class="mt-4 flex flex-col gap-2"><label for="pf-cp" class="text-[13px] font-semibold">{{ __('Parolan') }}</label>
                        <input id="pf-cp" type="password" wire:model="confirmPassword" class="np-input" autocomplete="current-password" autofocus wire:keydown.enter="confirm">{!! $err('confirmPassword') !!}</div>
                    <div class="mt-6 flex justify-end gap-2.5"><button type="button" wire:click="cancel" class="np-btn">{{ __('Vazgeç') }}</button><button type="button" wire:click="confirm" class="np-btn np-btn-primary" wire:loading.attr="disabled">{{ __('Onayla') }}</button></div>
                @endif
            </div>
        </div>
    @endif
</div>
